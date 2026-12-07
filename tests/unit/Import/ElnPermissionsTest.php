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

use Elabftw\Controllers\Apiv2Controller;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Make\MakeEln;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Storage\Cache\ElabCache;
use Elabftw\Traits\TestsUtilsTrait;
use League\Flysystem\FilesystemOperator;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;
use ZipStream\ZipStream;

use function array_map;
use function basename;
use function bin2hex;
use function intval;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class ElnPermissionsTest extends TestCase
{
    use TestsUtilsTrait;

    private FilesystemOperator $fs;

    private LoggerInterface $logger;

    private Users $Sysadmin;

    /** @var list<string> */
    private array $paths = array();

    protected function setUp(): void
    {
        $this->fs = new ElabCache()->getFs();
        $this->logger = $this->createStub(LoggerInterface::class);
        $this->Sysadmin = new Users(1, 1);
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            unlink($path);
        }
    }

    public function testWithoutExportedPermissionsKeepsDefaults(): void
    {
        $Source = $this->createExperiment(BasePermissions::UserOnly, BasePermissions::UserOnly, $this->can(users: array(2)), true);
        [$path] = $this->export(array($Source), includePermissions: false);
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::Team, $this->can());
        $this->assertPermissions($Target, 'canwrite', BasePermissions::User, $this->can());
        $this->assertSame(0, $Target->entityData['canread_is_immutable']);
    }

    public function testReplacingPermissionsIgnoresExportedOnes(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(teams: array(1), users: array(2)), true);
        [$path] = $this->export(array($Source));
        $Maria = $this->getRegularUserInTeam(1);
        $User = $this->getRegularUserInTeam(1, array($Maria->getUserid()));

        $Target = $this->import(new Eln(
            $User,
            $User,
            $this->file($path),
            $this->fs,
            $this->logger,
            CompoundsFactory::getCompounds($User),
            canreadBase: BasePermissions::UserOnly,
            canread: json_encode($this->can(users: array($Maria->getUserid())), JSON_THROW_ON_ERROR),
        ))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::UserOnly, $this->can(users: array($Maria->getUserid())));
        // the base not passed gets the default, not the exported one
        $this->assertPermissions($Target, 'canwrite', BasePermissions::User, $this->can());
        $this->assertSame(0, $Target->entityData['canread_is_immutable']);
    }

    public function testImportRestoresPermissionsOnACopyOwnedByTheImporter(): void
    {
        $teamgroupId = new TeamGroups($this->Sysadmin)->create($this->uniqueName('Group'));
        $Maria = $this->getRegularUserInTeam(1);
        $can = $this->can(teams: array(1), teamgroups: array($teamgroupId), users: array($Maria->getUserid()));
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::UserOnly, $can, true);
        [$path] = $this->export(array($Source));
        $Bob = $this->getRegularUserInTeam(1, array($Maria->getUserid()));

        $Target = $this->import(new Eln($Bob, $Bob, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($Bob)))[0];

        $this->assertSame($Bob->getUserid(), $Target->entityData['userid']);
        $this->assertPermissions($Target, 'canread', BasePermissions::User, $can);
        $this->assertPermissions($Target, 'canwrite', BasePermissions::UserOnly, $this->can());
        // the copy is independent from the original
        $this->assertSame(0, $Target->entityData['canread_is_immutable']);
    }

    public function testImportDropsWhatTheImporterCannotPick(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), false);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $hiddenTeamName = $this->uniqueName('Hidden team');
        $this->createHiddenTeam($hiddenTeamName);
        $crate['@graph'][] = array('@id' => 'person://unknown', '@type' => 'Person', 'email' => $this->uniqueName('unknown') . '@example.com', 'givenName' => 'Un', 'familyName' => 'Known');
        $crate = $this->setExportedPermission($crate, 'canread', array(
            'base' => BasePermissions::User->value,
            'teams' => array(array('name' => $hiddenTeamName, 'is_entity_team' => false), array('name' => $this->uniqueName('Missing team'), 'is_entity_team' => false)),
            'teamgroups' => array(array('name' => $this->uniqueName('Missing group'), 'team_name' => 'Alpha', 'is_entity_team' => false)),
            'users' => array(array('@id' => 'person://unknown'), array('@id' => 'person://not-in-the-crate')),
        ));
        $this->replaceMetadata($path, $metadataPath, $crate);
        $counts = $this->countTeamsGroupsUsers();
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::User, $this->can());
        $this->assertSame($counts, $this->countTeamsGroupsUsers());
    }

    public function testEntityTeamIsTheDestinationTeam(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), false);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $teamgroupName = $this->uniqueName('Group of team 2');
        $teamgroupId = new TeamGroups(new UltraAdmin(team: 2))->create($teamgroupName);
        $crate = $this->setExportedPermission($crate, 'canread', array(
            'base' => BasePermissions::User->value,
            'teams' => array(array('name' => 'Another name on the source instance', 'is_entity_team' => true)),
            'teamgroups' => array(array('name' => $teamgroupName, 'team_name' => 'Another name on the source instance', 'is_entity_team' => true)),
            'users' => array(),
        ));
        $this->replaceMetadata($path, $metadataPath, $crate);
        $User = $this->getRegularUserInTeam(2);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::User, $this->can(teams: array(2), teamgroups: array($teamgroupId)));
    }

    public function testInvalidPermissionsKeepDefaults(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), false);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $crate = $this->setExportedPermission($crate, 'canread', array('base' => 35, 'teams' => array(), 'teamgroups' => array(), 'users' => array()));
        $crate = $this->setExportedPermission($crate, 'canwrite', array('base' => '10', 'teams' => 'not a list', 'teamgroups' => array(), 'users' => array()));
        $this->replaceMetadata($path, $metadataPath, $crate);
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::Team, $this->can());
        $this->assertPermissions($Target, 'canwrite', BasePermissions::User, $this->can());
    }

    public function testInvalidReferencesAreDropped(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), false);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $crate = $this->setExportedPermission($crate, 'canread', array(
            'base' => BasePermissions::UserOnly->value,
            'teams' => array('Alpha', array('name' => 1), array('is_entity_team' => 'yes')),
            'teamgroups' => array(array('team_name' => 'Alpha')),
            'users' => array(array('@id' => 2), 'person://unknown'),
        ));
        $this->replaceMetadata($path, $metadataPath, $crate);
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::UserOnly, $this->can());
    }

    public function testTemplateTargetPermissions(): void
    {
        $Template = $this->getFreshTemplate();
        $Template->patch(Action::Update, array(
            'canread_target_base' => BasePermissions::UserOnly->value,
            'canwrite_target_base' => BasePermissions::UserOnly->value,
            'canread_target' => json_encode($this->can(teams: array(1)), JSON_THROW_ON_ERROR),
            'canread_is_immutable' => 1,
        ));
        [$path] = $this->export(array($Template));
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertSame(EntityType::Templates, $Target->entityType);
        $this->assertPermissions($Target, 'canread_target', BasePermissions::UserOnly, $this->can(teams: array(1)));
        $this->assertPermissions($Target, 'canwrite_target', BasePermissions::UserOnly, $this->can());
        // the lockdown of the derived entries is kept: the importer owns the template and can change it
        $this->assertSame(1, $Target->entityData['canread_is_immutable']);
        $this->assertSame(0, $Target->entityData['canwrite_is_immutable']);
    }

    public function testTemplateImportedAsExperimentIgnoresTargetPermissions(): void
    {
        $Template = $this->getFreshTemplate();
        $Template->patch(Action::Update, array('canread_target_base' => BasePermissions::UserOnly->value));
        [$path] = $this->export(array($Template));
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User), EntityType::Experiments))[0];

        $this->assertSame(EntityType::Experiments, $Target->entityType);
        $this->assertArrayNotHasKey('canread_target', $Target->entityData);
    }

    public function testBookingPermissions(): void
    {
        $Item = $this->getFreshItem();
        $Item->patch(Action::Update, array('canbook_base' => BasePermissions::UserOnly->value));
        [$path] = $this->export(array($Item));
        $User = $this->getRegularUserInTeam(1);

        $Target = $this->import(new Eln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User)))[0];

        $this->assertPermissions($Target, 'canbook', BasePermissions::UserOnly, $this->can());

        $Replaced = $this->import(new Eln(
            $User,
            $User,
            $this->file($path),
            $this->fs,
            $this->logger,
            CompoundsFactory::getCompounds($User),
            canreadBase: BasePermissions::Team,
            canbookBase: BasePermissions::User,
            canbook: json_encode($this->can(teams: array(1)), JSON_THROW_ON_ERROR),
        ))[0];

        $this->assertPermissions($Replaced, 'canbook', BasePermissions::User, $this->can(teams: array(1)));
    }

    public function testApiImportKeepsExportedPermissionsWhenNoBaseIsSent(): void
    {
        $Source = $this->createExperiment(BasePermissions::UserOnly, BasePermissions::UserOnly, $this->can(), false);
        [$path] = $this->export(array($Source));

        $Target = $this->apiImport($Source, $path, array());

        $this->assertPermissions($Target, 'canread', BasePermissions::UserOnly, $this->can());
        $this->assertPermissions($Target, 'canwrite', BasePermissions::UserOnly, $this->can());
    }

    public function testApiImportUsesSentBases(): void
    {
        $Maria = $this->getRegularUserInTeam(1);
        $Source = $this->createExperiment(BasePermissions::UserOnly, BasePermissions::UserOnly, $this->can(users: array($Maria->getUserid())), false);
        [$path] = $this->export(array($Source));

        $Target = $this->apiImport($Source, $path, array(
            'canread_base' => (string) BasePermissions::Organization->value,
            'canwrite_base' => (string) BasePermissions::User->value,
            'canread' => json_encode($this->can(teams: array(1)), JSON_THROW_ON_ERROR),
            'canwrite' => json_encode($this->can(users: array($Maria->getUserid())), JSON_THROW_ON_ERROR),
        ));

        $this->assertPermissions($Target, 'canread', BasePermissions::Organization, $this->can(teams: array(1)));
        $this->assertPermissions($Target, 'canwrite', BasePermissions::User, $this->can(users: array($Maria->getUserid())));
    }

    public function testTrustedImportKeepsExportedBases(): void
    {
        $Source = $this->createExperiment(BasePermissions::UserOnly, BasePermissions::UserOnly, $this->can(), false);
        [$path] = $this->export(array($Source));

        $Target = $this->trustedImport($path);

        $this->assertPermissions($Target, 'canread', BasePermissions::UserOnly, $this->can());
        $this->assertPermissions($Target, 'canwrite', BasePermissions::UserOnly, $this->can());
    }

    /**
     * Like import:eln with --userid: the requester is a regular user, who cannot see the groups of a hidden team
     */
    public function testTrustedImportFindsGroupsTheImporterCannotSee(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), false);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $hiddenTeamName = $this->uniqueName('Hidden team');
        $hiddenTeamId = $this->createHiddenTeam($hiddenTeamName);
        $teamgroupName = $this->uniqueName('Group of a hidden team');
        $teamgroupId = new TeamGroups(new UltraAdmin(team: $hiddenTeamId))->create($teamgroupName);
        $crate = $this->setExportedPermission($crate, 'canread', array(
            'base' => BasePermissions::User->value,
            'teams' => array(),
            'teamgroups' => array(array('name' => $teamgroupName, 'team_name' => $hiddenTeamName, 'is_entity_team' => false)),
            'users' => array(),
        ));
        $this->replaceMetadata($path, $metadataPath, $crate);
        $User = $this->getRegularUserInTeam(1);
        $Import = new TrustedEln($User, $User, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($User));
        $Import->requesterIsAuthor = true;

        $Target = $this->import($Import)[0];

        $this->assertPermissions($Target, 'canread', BasePermissions::User, $this->can(teamgroups: array($teamgroupId)));
        $this->assertSame(array($teamgroupId), $this->idsFromName('team_groups', $teamgroupName));
    }

    public function testTrustedImportRestoresImmutabilityAndCreatesWhatIsMissing(): void
    {
        $Source = $this->createExperiment(BasePermissions::User, BasePermissions::User, $this->can(), true);
        [$path, $metadataPath, $crate] = $this->export(array($Source));
        $teamName = $this->uniqueName('Team from another instance');
        $teamgroupName = $this->uniqueName('Group from another instance');
        // uniqueName() has a space, not allowed in an email
        $email = sprintf('person-%s@example.com', bin2hex(random_bytes(6)));
        $crate['@graph'][] = array('@id' => 'person://new', '@type' => 'Person', 'email' => $email, 'givenName' => 'New', 'familyName' => 'Person');
        $crate = $this->setExportedPermission($crate, 'canread', array(
            'base' => BasePermissions::User->value,
            'teams' => array(array('name' => $teamName, 'is_entity_team' => false)),
            'teamgroups' => array(array('name' => $teamgroupName, 'team_name' => $teamName, 'is_entity_team' => false)),
            'users' => array(array('@id' => 'person://new')),
            'is_immutable' => true,
        ));
        $this->replaceMetadata($path, $metadataPath, $crate);

        $first = $this->trustedImport($path);
        $second = $this->trustedImport($path);

        $teamIds = $this->idsFromName('teams', $teamName);
        $teamgroupIds = $this->idsFromName('team_groups', $teamgroupName);
        $this->assertCount(1, $teamIds);
        $this->assertCount(1, $teamgroupIds);
        $this->assertSame($teamIds[0], (int) new TeamGroups($this->Sysadmin, $teamgroupIds[0])->readOne()['team']);
        $can = $this->can(teams: $teamIds, teamgroups: $teamgroupIds, users: array($this->getUserIdFromEmail($email)));
        foreach (array($first, $second) as $Target) {
            $this->assertPermissions($Target, 'canread', BasePermissions::User, $can);
            $this->assertSame(1, $Target->entityData['canread_is_immutable']);
            $this->assertSame(1, $Target->entityData['canwrite_is_immutable']);
        }
    }

    private function createExperiment(BasePermissions $canreadBase, BasePermissions $canwriteBase, array $canread, bool $isImmutable): AbstractEntity
    {
        $Entity = EntityType::Experiments->toInstance($this->Sysadmin);
        $Entity->setId($Entity->create(
            // unique, to find the copy imported through the api
            title: $this->uniqueName('Permissions'),
            canreadBase: $canreadBase,
            canwriteBase: $canwriteBase,
            canread: json_encode($canread, JSON_THROW_ON_ERROR),
            canreadIsImmutable: $isImmutable,
            canwriteIsImmutable: $isImmutable,
        ));
        return $Entity;
    }

    private function can(array $teams = array(), array $teamgroups = array(), array $users = array()): array
    {
        return array('teams' => $teams, 'teamgroups' => $teamgroups, 'users' => $users);
    }

    private function assertPermissions(AbstractEntity $Entity, string $column, BasePermissions $base, array $can): void
    {
        $this->assertSame($base->value, $Entity->entityData[$column . '_base']);
        $this->assertEquals($can, json_decode($Entity->entityData[$column], true, 512, JSON_THROW_ON_ERROR));
    }

    private function createHiddenTeam(string $name): int
    {
        $teamId = new Teams($this->Sysadmin)->create($name);
        $req = Db::getConnection()->prepare('UPDATE teams SET visible = 0 WHERE id = :id');
        $req->bindValue(':id', $teamId, PDO::PARAM_INT);
        Db::getConnection()->execute($req);
        return $teamId;
    }

    private function uniqueName(string $prefix): string
    {
        return sprintf('%s %s', $prefix, bin2hex(random_bytes(6)));
    }

    private function idsFromName(string $table, string $name): array
    {
        $req = Db::getConnection()->prepare(sprintf('SELECT id FROM %s WHERE name = :name', $table));
        $req->bindValue(':name', $name);
        Db::getConnection()->execute($req);
        return array_map(intval(...), $req->fetchAll(PDO::FETCH_COLUMN));
    }

    private function countTeamsGroupsUsers(): array
    {
        $Db = Db::getConnection();
        return array_map(static function (string $table) use ($Db): int {
            $req = $Db->prepare(sprintf('SELECT COUNT(*) FROM %s', $table));
            $Db->execute($req);
            return (int) $req->fetchColumn();
        }, array('teams', 'team_groups', 'users'));
    }

    private function setExportedPermission(array $crate, string $column, mixed $permission): array
    {
        foreach ($crate['@graph'] as &$node) {
            if ($node['@type'] === 'Dataset' && $node['@id'] !== './') {
                $node[MakeEln::PERMISSIONS_PROPERTY]['@value'][$column] = $permission;
            }
        }
        unset($node);
        return $crate;
    }

    private function export(array $entities, bool $includePermissions = true): array
    {
        foreach ($entities as $Entity) {
            $Entity->readOne();
        }
        $Make = new MakeEln($this->logger, $this->createStub(ZipStream::class), $this->Sysadmin, $entities, new Instance2Rors(), new Teams2Rors(1), new Users2Rors(1), CompoundsFactory::getCompounds($this->Sysadmin), includeLinkedEntities: false, includePermissions: $includePermissions);
        $path = tempnam(sys_get_temp_dir(), 'elabftw-eln-permissions-');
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

    private function replaceMetadata(string $path, string $metadataPath, array $crate): void
    {
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $this->assertTrue($archive->addFromString($metadataPath, json_encode($crate, JSON_THROW_ON_ERROR)));
        $this->assertTrue($archive->close());
    }

    private function file(string $path): UploadedFile
    {
        return new UploadedFile($path, 'permissions.eln', test: true);
    }

    /**
     * Go through the api like the import form does: the bases are only sent when the permissions of the .eln are replaced
     */
    private function apiImport(AbstractEntity $Source, string $path, array $parameters): AbstractEntity
    {
        $User = $this->getRegularUserInTeam(1);
        $Controller = new Apiv2Controller($User, Request::create(
            '/api/v2/import',
            Request::METHOD_POST,
            $parameters,
            files: array('file' => $this->file($path)),
            server: array('CONTENT_TYPE' => 'multipart/form-data; boundary=test'),
        ));
        // a POST needs a key with write access
        $Controller->canWrite = true;
        $this->assertSame(Response::HTTP_CREATED, $Controller->getResponse()->getStatusCode());
        // the api only gives the number of imported entries: find the copy by its title
        $req = Db::getConnection()->prepare('SELECT id FROM experiments WHERE title = :title AND id != :id');
        $req->bindValue(':title', $Source->entityData['title']);
        $req->bindValue(':id', $Source->id, PDO::PARAM_INT);
        Db::getConnection()->execute($req);
        $ids = $req->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $ids);
        return EntityType::Experiments->toInstance($this->Sysadmin, (int) $ids[0], bypassReadPermission: true);
    }

    private function trustedImport(string $path): AbstractEntity
    {
        $Admin = new UltraAdmin(team: 1);
        return $this->import(new TrustedEln($Admin, $Admin, $this->file($path), $this->fs, $this->logger, CompoundsFactory::getCompounds($Admin)))[0];
    }

    private function import(Eln $Import): array
    {
        $Import->import();
        $inserted = new ReflectionProperty(Eln::class, 'insertedEntities')->getValue($Import);
        // the copy can be restricted to its owner: read it whatever its permissions, they are what the tests check
        return array_map(fn(array $entity): AbstractEntity => $entity['entity_type']->toInstance($this->Sysadmin, $entity['id'], bypassReadPermission: true), $inserted);
    }
}
