<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Import;

use Elabftw\Elabftw\Db;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Make\MakeEln;
use Elabftw\Models\Experiments;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Services\UsersHelper;
use Elabftw\Storage\Cache\ElabCache;
use Elabftw\Traits\TestsUtilsTrait;
use League\Flysystem\FilesystemOperator;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;
use ZipStream\ZipStream;

use function array_filter;
use function array_find;
use function basename;
use function bin2hex;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sprintf;
use function str_contains;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * A team migration with the CLI (export:eln then import:eln) keeps the admin, archived, owner and restricted status of the users in the team
 */
final class ElnMembershipTest extends TestCase
{
    use TestsUtilsTrait;

    private const int SOURCE_TEAM = 1;

    private const int DESTINATION_TEAM = 2;

    private const int OTHER_TEAM = 3;

    private FilesystemOperator $fs;

    private LoggerInterface $logger;

    /** @var list<string> */
    private array $warnings = array();

    /** @var list<string> */
    private array $paths = array();

    protected function setUp(): void
    {
        $this->fs = new ElabCache()->getFs();
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string $message): void {
            $this->warnings[] = $message;
        });
        $this->logger = $logger;
        Db::getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        Db::getConnection()->rollBack();
        foreach ($this->paths as $path) {
            unlink($path);
        }
    }

    /**
     * Every membership is exported, and only the exported team is marked
     */
    public function testAllMembershipsAreExported(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(isAdmin: 1, isArchived: 0, isOwner: 1, isRestricted: 0);
        $this->setTeamMembership($User->getUserid(), self::DESTINATION_TEAM, isArchived: 1, isRestricted: 1);
        $this->setTeamMembership($User->getUserid(), self::OTHER_TEAM);

        [, , $crate] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));
        $roles = $this->getPerson($crate, $User)['memberOf'];

        $this->assertSame(array(true, false, true, false, true), $this->getRoleFlags($roles, $User, self::SOURCE_TEAM));
        $this->assertSame(array(false, true, false, true, false), $this->getRoleFlags($roles, $User, self::DESTINATION_TEAM));
        $this->assertSame(array(false, false, false, false, false), $this->getRoleFlags($roles, $User, self::OTHER_TEAM));
        $this->assertCount(1, array_filter($roles, fn(array $role): bool => $role[MakeEln::IS_EXPORTED_TEAM_PROPERTY]));
    }

    /**
     * An export from the web interface or the API does not expose the memberships
     */
    public function testUserExportHasNoMemberships(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(isAdmin: 1, isArchived: 0, isOwner: 1, isRestricted: 1);

        [, , $crate] = $this->export($Experiment, $User);

        $this->assertArrayNotHasKey('memberOf', $this->getPerson($crate, $User));
    }

    public static function statusProvider(): array
    {
        return array(
            'no status' => array(0, 0, 0, 0),
            'admin and archived' => array(1, 1, 0, 0),
            'owner' => array(0, 0, 1, 0),
            'restricted' => array(0, 0, 0, 1),
            'all statuses' => array(1, 1, 1, 1),
        );
    }

    /**
     * The user does not exist on the destination instance: they are created with their status in the exported team
     */
    #[DataProvider('statusProvider')]
    public function testCreatedUserKeepsTheirStatus(int $isAdmin, int $isArchived, int $isOwner, int $isRestricted): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus($isAdmin, $isArchived, $isOwner, $isRestricted);
        [$path, $metadataPath, $crate] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));
        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);

        $this->trustedImport($path);

        $userid = $this->getUserIdFromEmail($email);
        $this->assertSame(array($isAdmin, $isArchived, $isOwner, $isRestricted), $this->getStatus($userid, self::DESTINATION_TEAM));
        $this->assertSame(0, new Users($userid)->userData['is_sysadmin']);
    }

    public static function existingMembershipProvider(): array
    {
        return array(
            'all statuses in source, none in destination' => array(array(1, 1, 1, 1), array(0, 0, 0, 0)),
            'no status in source, all in destination' => array(array(0, 0, 0, 0), array(1, 1, 1, 1)),
        );
    }

    /**
     * The user already belongs to the destination team: their membership is not modified
     *
     * @param array{int, int, int, int} $source is_admin, is_archived, is_owner and is_restricted in the source team
     * @param array{int, int, int, int} $destination is_admin, is_archived, is_owner and is_restricted in the destination team
     */
    #[DataProvider('existingMembershipProvider')]
    public function testExistingMembershipIsNotModified(array $source, array $destination): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(...$source);
        $this->setTeamMembership($User->getUserid(), self::DESTINATION_TEAM, ...$destination);
        [$path] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));

        $this->trustedImport($path);

        $this->assertSame($destination, $this->getStatus($User->getUserid(), self::DESTINATION_TEAM));
        $this->assertSame($source, $this->getStatus($User->getUserid(), self::SOURCE_TEAM));
    }

    /**
     * The user exists but is not in the destination team: they join it with their status in the exported team,
     * without a new account, an onboarding email or a change to their other memberships
     */
    #[DataProvider('statusProvider')]
    public function testExistingUserJoinsWithTheirStatus(int $isAdmin, int $isArchived, int $isOwner, int $isRestricted): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus($isAdmin, $isArchived, $isOwner, $isRestricted);
        $userid = $User->getUserid();
        $this->setTeamMembership($userid, self::OTHER_TEAM, isOwner: 1, isRestricted: 1);
        $this->removeTeamMembership($userid, self::DESTINATION_TEAM);
        [$path] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));
        $notifications = $this->countNotifications($userid);

        $this->trustedImport($path);

        $this->assertSame(array($isAdmin, $isArchived, $isOwner, $isRestricted), $this->getStatus($userid, self::DESTINATION_TEAM));
        $this->assertSame(array($isAdmin, $isArchived, $isOwner, $isRestricted), $this->getStatus($userid, self::SOURCE_TEAM));
        $this->assertSame(array(0, 0, 1, 1), $this->getStatus($userid, self::OTHER_TEAM));
        $this->assertSame($userid, $this->getUserIdFromEmail($User->userData['email']));
        $this->assertSame($notifications, $this->countNotifications($userid));
        $this->assertSame(0, new Users($userid)->userData['is_sysadmin']);
    }

    /**
     * A second import does not modify the membership created by the first one
     */
    public function testSecondImportDoesNotModifyMembership(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(isAdmin: 1, isArchived: 1, isOwner: 1, isRestricted: 1);
        [$path, $metadataPath, $crate] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));
        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);
        $this->trustedImport($path);
        $userid = $this->getUserIdFromEmail($email);
        $this->setTeamMembership($userid, self::DESTINATION_TEAM);

        $this->trustedImport($path);

        $this->assertSame(array(0, 0, 0, 0), $this->getStatus($userid, self::DESTINATION_TEAM));
    }

    /**
     * When UserArchiver refuses to archive (here a sysadmin), the membership stays active and the import goes on
     */
    public function testArchiverRefusalIsLogged(): void
    {
        $User = $this->getFreshSysadminInTeam(self::SOURCE_TEAM);
        $Experiment = $this->getFreshExperimentWithGivenUser($User);
        $Experiment->readOne();
        $this->setTeamMembership($User->getUserid(), self::SOURCE_TEAM, isArchived: 1);
        $this->removeTeamMembership($User->getUserid(), self::DESTINATION_TEAM);
        [$path] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));

        $this->trustedImport($path);

        $this->assertSame(array(0, 0, 0, 0), $this->getStatus($User->getUserid(), self::DESTINATION_TEAM));
        $this->assertNotNull(array_find($this->warnings, fn(string $warning): bool => str_contains($warning, 'Could not archive user')));
    }

    /**
     * A .eln without the memberships (older versions, or exported from the web interface) is still imported as before
     */
    public function testCrateWithoutMembershipsKeepsCurrentBehavior(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(isAdmin: 1, isArchived: 1, isOwner: 1, isRestricted: 1);
        $this->removeTeamMembership($User->getUserid(), self::DESTINATION_TEAM);
        [$path, $metadataPath, $crate] = $this->export($Experiment, $User);

        $this->trustedImport($path);
        $this->assertNull($this->findMembership($User->getUserid(), self::DESTINATION_TEAM));

        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);
        $this->trustedImport($path);
        $this->assertSame(array(0, 0, 0, 0), $this->getStatus($this->getUserIdFromEmail($email), self::DESTINATION_TEAM));
    }

    /**
     * The web interface import never creates users nor memberships
     */
    public function testWebImportIgnoresMemberships(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(isAdmin: 1, isArchived: 0, isOwner: 1, isRestricted: 1);
        $this->removeTeamMembership($User->getUserid(), self::DESTINATION_TEAM);
        [$path] = $this->export($Experiment, new UltraAdmin(team: self::SOURCE_TEAM));
        $Importer = $this->getRegularUserInTeam(self::DESTINATION_TEAM);

        new Eln($Importer, $Importer, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($Importer))->import();

        $this->assertNull($this->findMembership($User->getUserid(), self::DESTINATION_TEAM));
    }

    /**
     * A user of the source team with an experiment, created before the status is set
     *
     * @return array{Users, Experiments}
     */
    private function getAuthorWithStatus(int $isAdmin, int $isArchived, int $isOwner = 0, int $isRestricted = 0): array
    {
        $User = $this->getRegularUserInTeam(self::SOURCE_TEAM);
        $Experiment = $this->getFreshExperimentWithGivenUser($User);
        // the export reads entityData
        $Experiment->readOne();
        $this->setTeamMembership($User->getUserid(), self::SOURCE_TEAM, $isAdmin, $isArchived, $isOwner, $isRestricted);
        return array($User, $Experiment);
    }

    /**
     * Export like MakeTeamEln does (with an UltraAdmin) or like the web interface does (with a user), but only this experiment
     */
    private function export(Experiments $Experiment, Users $Requester): array
    {
        $Make = new MakeEln(
            $this->logger,
            $this->createStub(ZipStream::class),
            $Requester,
            array($Experiment),
            new Instance2Rors(),
            new Teams2Rors(self::SOURCE_TEAM, false),
            new Users2Rors($Requester->getUserid(), false),
            CompoundsFactory::getCompounds($Requester),
            includeLinkedEntities: false,
            includePermissions: true,
        );
        $path = tempnam(sys_get_temp_dir(), 'elabftw-eln-membership-');
        $this->assertIsString($path);
        $this->paths[] = $path;
        $Make->writeToFile($path);
        $metadataPath = basename($Make->getFileName(), '.eln') . '/ro-crate-metadata.json';
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $metadata = $archive->getFromName($metadataPath);
        $this->assertIsString($metadata);
        $archive->close();
        return array($path, $metadataPath, json_decode($metadata, true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * A new email for the user, so they do not exist where the .eln is imported, as on another instance
     */
    private function moveToAnotherInstance(string $path, string $metadataPath, array $crate, Users $User): string
    {
        $email = sprintf('migrated-%s@example.com', bin2hex(random_bytes(6)));
        foreach ($crate['@graph'] as &$node) {
            if (($node['@type'] ?? '') === 'Person' && $node['email'] === $User->userData['email']) {
                $node['email'] = $email;
            }
        }
        unset($node);
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $this->assertTrue($archive->addFromString($metadataPath, json_encode($crate, JSON_THROW_ON_ERROR)));
        $this->assertTrue($archive->close());
        return $email;
    }

    private function trustedImport(string $path): void
    {
        $Admin = new UltraAdmin(team: self::DESTINATION_TEAM);
        new TrustedEln($Admin, $Admin, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($Admin))->import();
    }

    private function file(string $path): UploadedFile
    {
        return new UploadedFile($path, 'membership.eln', test: true);
    }

    private function getPerson(array $crate, Users $User): array
    {
        $person = array_find($crate['@graph'], fn(array $node): bool => ($node['@type'] ?? '') === 'Person' && $node['email'] === $User->userData['email']);
        $this->assertIsArray($person);
        return $person;
    }

    /**
     * @return array{bool, bool, bool, bool, bool} admin, archived, owner, restricted and exported team flags of the role in that team
     */
    private function getRoleFlags(array $roles, Users $User, int $teamId): array
    {
        $name = $this->getMembership($User->getUserid(), $teamId)['name'];
        $role = array_find($roles, fn(array $role): bool => $role['memberOf']['name'] === $name);
        $this->assertIsArray($role);
        return array(
            $role[MakeEln::IS_ADMIN_PROPERTY],
            $role[MakeEln::IS_ARCHIVED_PROPERTY],
            $role[MakeEln::IS_OWNER_PROPERTY],
            $role[MakeEln::IS_RESTRICTED_PROPERTY],
            $role[MakeEln::IS_EXPORTED_TEAM_PROPERTY],
        );
    }

    /**
     * @return array{int, int, int, int} is_admin, is_archived, is_owner and is_restricted
     */
    private function getStatus(int $userid, int $teamId): array
    {
        $team = $this->getMembership($userid, $teamId);
        return array($team['is_admin'], $team['is_archived'], $team['is_owner'], $team['is_restricted']);
    }

    private function getMembership(int $userid, int $teamId): array
    {
        $team = $this->findMembership($userid, $teamId);
        $this->assertIsArray($team, sprintf('User %d is not in team %d', $userid, $teamId));
        return $team;
    }

    private function findMembership(int $userid, int $teamId): ?array
    {
        return array_find(new UsersHelper($userid)->getTeamsFromUserid(), fn(array $team): bool => $team['id'] === $teamId);
    }

    private function countNotifications(int $userid): int
    {
        $Db = Db::getConnection();
        $req = $Db->prepare('SELECT COUNT(id) FROM notifications WHERE userid = :userid');
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $Db->execute($req);
        return (int) $req->fetchColumn();
    }
}
