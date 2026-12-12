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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;
use ZipStream\ZipStream;

use function array_find;
use function basename;
use function bin2hex;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * A team migration with the CLI (export:eln then import:eln) keeps the archived status of the users in the team
 */
final class ElnMembershipTest extends TestCase
{
    use TestsUtilsTrait;

    private const int SOURCE_TEAM = 1;

    private const int DESTINATION_TEAM = 2;

    private FilesystemOperator $fs;

    private LoggerInterface $logger;

    /** @var list<string> */
    private array $paths = array();

    protected function setUp(): void
    {
        $this->fs = new ElabCache()->getFs();
        $this->logger = $this->createStub(LoggerInterface::class);
        Db::getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        Db::getConnection()->rollBack();
        foreach ($this->paths as $path) {
            unlink($path);
        }
    }

    public static function statusProvider(): array
    {
        return array(
            'archived stays archived' => array(1),
            'active stays active' => array(0),
        );
    }

    /**
     * The user does not exist on the destination instance: they are created with their status in the exported team
     */
    #[DataProvider('statusProvider')]
    public function testCreatedUserKeepsTheirStatus(int $isArchived): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus($isArchived);
        [$path, $metadataPath, $crate] = $this->export($Experiment, self::SOURCE_TEAM);
        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);

        $this->trustedImport($path);

        $this->assertSame($isArchived, $this->getIsArchived($this->getUserIdFromEmail($email), self::DESTINATION_TEAM));
    }

    public static function existingMembershipProvider(): array
    {
        return array(
            'archived in source, active in destination' => array(1, 0),
            'active in source, archived in destination' => array(0, 1),
        );
    }

    /**
     * The user already belongs to the destination team: the destination instance decides
     */
    #[DataProvider('existingMembershipProvider')]
    public function testExistingUserKeepsTheirMembership(int $sourceIsArchived, int $destinationIsArchived): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus($sourceIsArchived);
        $this->setTeamMembership($User->getUserid(), self::DESTINATION_TEAM, isArchived: $destinationIsArchived);
        [$path] = $this->export($Experiment, self::SOURCE_TEAM);

        $this->trustedImport($path);

        $this->assertSame($destinationIsArchived, $this->getIsArchived($User->getUserid(), self::DESTINATION_TEAM));
        $this->assertSame($sourceIsArchived, $this->getIsArchived($User->getUserid(), self::SOURCE_TEAM));
    }

    /**
     * Only the status in the exported team is exported, whatever the status in the other teams
     */
    public function testOnlyTheExportedTeamStatusIsExported(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(1);
        $this->setTeamMembership($User->getUserid(), self::DESTINATION_TEAM);

        [, , $crate] = $this->export($Experiment, self::SOURCE_TEAM);
        $this->assertSame(array(array(
            '@type' => 'OrganizationRole',
            'memberOf' => array('@type' => 'Organization', 'name' => $this->getTeamName($User, self::SOURCE_TEAM)),
            MakeEln::ARCHIVED_PROPERTY => true,
        )), $this->getPerson($crate, $User)['memberOf']);

        [, , $crate] = $this->export($Experiment, self::DESTINATION_TEAM);
        $this->assertFalse($this->getPerson($crate, $User)['memberOf'][0][MakeEln::ARCHIVED_PROPERTY]);
    }

    /**
     * A .eln without the status (older versions, or exported from the web interface) is still imported, users are created active
     */
    public function testCrateWithoutStatusCreatesActiveUser(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(1);
        [$path, $metadataPath, $crate] = $this->export($Experiment, null);
        $this->assertArrayNotHasKey('memberOf', $this->getPerson($crate, $User));
        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);

        $this->trustedImport($path);

        $this->assertSame(0, $this->getIsArchived($this->getUserIdFromEmail($email), self::DESTINATION_TEAM));
    }

    /**
     * The web interface import never creates users, so the status is not used
     */
    public function testWebImportIgnoresStatus(): void
    {
        [$User, $Experiment] = $this->getAuthorWithStatus(1);
        [$path, $metadataPath, $crate] = $this->export($Experiment, self::SOURCE_TEAM);
        $email = $this->moveToAnotherInstance($path, $metadataPath, $crate, $User);
        $Importer = $this->getRegularUserInTeam(self::DESTINATION_TEAM);

        new Eln($Importer, $Importer, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($Importer))->import();

        $this->assertSame(0, $this->getUserIdFromEmail($email));
    }

    /**
     * A user of the source team with an experiment, created before the status is set
     *
     * @return array{Users, Experiments}
     */
    private function getAuthorWithStatus(int $isArchived): array
    {
        $User = $this->getRegularUserInTeam(self::SOURCE_TEAM);
        $Experiment = $this->getFreshExperimentWithGivenUser($User);
        // the export reads entityData
        $Experiment->readOne();
        $this->setTeamMembership($User->getUserid(), self::SOURCE_TEAM, isArchived: $isArchived);
        return array($User, $Experiment);
    }

    /**
     * Export like MakeTeamEln does, but only this experiment
     */
    private function export(Experiments $Experiment, ?int $membershipTeam): array
    {
        $Requester = new UltraAdmin(team: self::SOURCE_TEAM);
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
            membershipTeam: $membershipTeam,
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

    private function getTeamName(Users $User, int $teamId): string
    {
        return $this->getMembership($User->getUserid(), $teamId)['name'];
    }

    private function getIsArchived(int $userid, int $teamId): int
    {
        return $this->getMembership($userid, $teamId)['is_archived'];
    }

    private function getMembership(int $userid, int $teamId): array
    {
        $team = array_find(new UsersHelper($userid)->getTeamsFromUserid(), fn(array $team): bool => $team['id'] === $teamId);
        $this->assertIsArray($team, sprintf('User %d is not in team %d', $userid, $teamId));
        return $team;
    }
}
