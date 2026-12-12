<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Make;

use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\ExtraFieldReference;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Params\EntityParams;
use Elabftw\Services\UsersHelper;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use ZipStream\ZipStream;
use ReflectionMethod;
use ReflectionParameter;

use function array_column;
use function array_filter;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_values;
use function json_decode;
use function json_encode;
use function preg_match;
use function str_ends_with;

class MakeElnTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private MakeEln $Make;

    private ZipStream&MockObject $Zip;

    protected function setUp(): void
    {
        $targets = array(
            $this->getFreshExperiment(),
            $this->getFreshExperiment(),
            $this->getFreshItem(),
        );
        $Users = new Users(1, 1);
        $this->Zip = $this->createMock(ZipStream::class);
        $this->Make = new MakeEln(
            $this->createMock(LoggerInterface::class),
            $this->Zip,
            $Users,
            $targets,
            new Instance2Rors(),
            new Teams2Rors($Users->getTeam(), false),
            new Users2Rors($Users->getUserid(), false),
            CompoundsFactory::getCompounds($Users),
        );
    }

    public function testGetFileName(): void
    {
        $this->assertStringEndsWith('-export.eln', $this->Make->getFileName());
    }

    public function testGetElnExp(): void
    {
        $this->Zip->expects($this->once())->method('finish');
        $this->Make->getStreamZip();
    }

    public function testPermissionsToJsonLd(): void
    {
        $User = $this->getRegularUserInTeam(1);
        $teamgroupId = new TeamGroups(new Users(1, 1))->create('Export permissions group');
        $e = array(
            'team' => 1,
            'canread_base' => BasePermissions::User->value,
            'canwrite_base' => BasePermissions::UserOnly->value,
            'canread' => json_encode(array('teams' => array(1), 'teamgroups' => array($teamgroupId), 'users' => array($User->getUserid())), JSON_THROW_ON_ERROR),
            'canwrite' => AbstractEntity::EMPTY_CAN_JSON,
            'canread_is_immutable' => 1,
            'canwrite_is_immutable' => 0,
        );
        $res = new ReflectionMethod($this->Make, 'permissionsToJsonLd')->invoke($this->Make, $e);

        // an experiment has no target or booking permissions
        $this->assertSame(array('canread', 'canwrite'), array_keys($res));
        $this->assertSame(BasePermissions::User->value, $res['canread']['base']);
        $this->assertSame(BasePermissions::UserOnly->value, $res['canwrite']['base']);
        $this->assertTrue($res['canread']['is_immutable']);
        $this->assertFalse($res['canwrite']['is_immutable']);
        // database ids are not exported: teams by name, users as Person nodes
        $this->assertCount(1, $res['canread']['teams']);
        $this->assertNotSame('', $res['canread']['teams'][0]['name']);
        $this->assertTrue($res['canread']['teams'][0]['is_entity_team']);
        // a teamgroup name is only unique in its team
        $this->assertSame(array(array(
            'name' => 'Export permissions group',
            'team_name' => $res['canread']['teams'][0]['name'],
            'is_entity_team' => true,
        )), $res['canread']['teamgroups']);
        $this->assertCount(1, $res['canread']['users']);
        $this->assertStringStartsWith('person://', $res['canread']['users'][0]['@id']);
        $this->assertSame(array(), $res['canwrite']['users']);
    }

    public function testPermissionsToJsonLdTemplateAndBookable(): void
    {
        $e = array(
            'team' => 1,
            'canread_base' => BasePermissions::Team->value,
            'canwrite_base' => BasePermissions::User->value,
            'canread' => AbstractEntity::EMPTY_CAN_JSON,
            'canwrite' => AbstractEntity::EMPTY_CAN_JSON,
            'canread_is_immutable' => 0,
            'canwrite_is_immutable' => 1,
            'canread_target_base' => BasePermissions::UserOnly->value,
            'canwrite_target_base' => BasePermissions::UserOnly->value,
            'canread_target' => AbstractEntity::EMPTY_CAN_JSON,
            'canwrite_target' => AbstractEntity::EMPTY_CAN_JSON,
            'canbook_base' => BasePermissions::Organization->value,
            'canbook' => AbstractEntity::EMPTY_CAN_JSON,
        );
        $res = new ReflectionMethod($this->Make, 'permissionsToJsonLd')->invoke($this->Make, $e);

        $this->assertSame(array('canread', 'canwrite', 'canread_target', 'canwrite_target', 'canbook'), array_keys($res));
        $this->assertSame(BasePermissions::UserOnly->value, $res['canread_target']['base']);
        $this->assertSame(BasePermissions::Organization->value, $res['canbook']['base']);
        // immutability belongs to the entry itself, not to its targets or booking
        $this->assertArrayNotHasKey('is_immutable', $res['canread_target']);
        $this->assertArrayNotHasKey('is_immutable', $res['canbook']);
        $this->assertTrue($res['canwrite']['is_immutable']);
    }

    /**
     * Every permission column of the entity table has its counterpart in the export
     */
    #[DataProvider('entityTypes')]
    public function testPermissionsCoverAllColumns(EntityType $type): void
    {
        $entityData = $this->getFreshEntityWithGivenUser($type, new Users(1, 1))->readOne();
        $res = new ReflectionMethod($this->Make, 'permissionsToJsonLd')->invoke($this->Make, $entityData);

        $columns = array_values(array_filter(
            array_keys($entityData),
            fn(string $key): bool => preg_match('/^can(read|write|book)(_target)?$/', $key) === 1,
        ));
        $this->assertNotEmpty($columns);
        $this->assertEqualsCanonicalizing($columns, array_keys($res));
        foreach ($columns as $column) {
            $this->assertSame($entityData[$column . '_base'], $res[$column]['base']);
            $this->assertArrayHasKey('teams', $res[$column]);
            $this->assertArrayHasKey('teamgroups', $res[$column]);
            $this->assertArrayHasKey('users', $res[$column]);
            $this->assertSame(array_key_exists($column . '_is_immutable', $entityData), array_key_exists('is_immutable', $res[$column]));
        }
    }

    public function testHiddenTeamAndGroupAreNotExported(): void
    {
        $Sysadmin = new Users(1, 1);
        $teamId = new Teams($Sysadmin)->postAction(Action::Create, array('name' => 'Hidden team in permissions'));
        $HiddenTeam = new Teams($Sysadmin, $teamId);
        $HiddenTeam->patch(Action::Update, array('visible' => 0));
        $teamgroupId = new TeamGroups(new Users(1, $teamId))->create('Hidden group in permissions');
        $e = array(
            'team' => 1,
            'canread_base' => BasePermissions::User->value,
            'canread' => json_encode(array('teams' => array($teamId), 'teamgroups' => array($teamgroupId), 'users' => array()), JSON_THROW_ON_ERROR),
        );
        try {
            // what the permissions dialog does not show to a user outside of that team is not exported either
            $res = new ReflectionMethod(MakeEln::class, 'permissionsToJsonLd')->invoke($this->getMakeEln($this->getUserInTeam(2)), $e);
            $this->assertSame(array(), $res['canread']['teams']);
            $this->assertSame(array(), $res['canread']['teamgroups']);

            // the command line export sees everything
            $res = new ReflectionMethod(MakeEln::class, 'permissionsToJsonLd')->invoke($this->getMakeEln(new UltraAdmin(team: 1)), $e);
            $this->assertSame(array(array('name' => 'Hidden team in permissions', 'is_entity_team' => false)), $res['canread']['teams']);
            $this->assertSame(array(array(
                'name' => 'Hidden group in permissions',
                'team_name' => 'Hidden team in permissions',
                'is_entity_team' => false,
            )), $res['canread']['teamgroups']);
        } finally {
            // the group is removed by the foreign key
            $HiddenTeam->destroy();
        }
    }

    public function testUnexportableUserIsDropped(): void
    {
        // two regular users of different teams
        $requesterId = $this->getUserIdFromEmail('user2@demo.elabftw.net');
        $requesterTeams = new UsersHelper($requesterId)->getTeamsIdFromUserid();
        $Requester = new Users($requesterId, $requesterTeams[0]);
        $userId = $this->getUserIdFromEmail('user3@demo.elabftw.net');
        $this->assertSame(array(), array_intersect($requesterTeams, new UsersHelper($userId)->getTeamsIdFromUserid()));
        $e = array(
            'team' => 1,
            'canread_base' => BasePermissions::User->value,
            'canread' => json_encode(array('teams' => array(), 'teamgroups' => array(), 'users' => array($userId)), JSON_THROW_ON_ERROR),
        );
        // dropped, and not replaced by anyone
        $res = new ReflectionMethod(MakeEln::class, 'permissionsToJsonLd')->invoke($this->getMakeEln($Requester), $e);
        $this->assertSame(array(), $res['canread']['users']);

        // the command line export keeps them
        $res = new ReflectionMethod(MakeEln::class, 'permissionsToJsonLd')->invoke($this->getMakeEln(new UltraAdmin(team: 1)), $e);
        $this->assertCount(1, $res['canread']['users']);
    }

    /**
     * A deleted user can stay in a permissions JSON column: it must not break the whole export
     */
    public function testUnknownUserIsDropped(): void
    {
        $Logger = $this->createMock(LoggerInterface::class);
        $Logger->expects($this->once())->method('warning')
            ->with('Skipping permissions user: 999999999 during ELN export: not found');
        $e = array(
            'team' => 1,
            'canread_base' => BasePermissions::User->value,
            'canread' => json_encode(array('teams' => array(), 'teamgroups' => array(), 'users' => array(999999999)), JSON_THROW_ON_ERROR),
        );
        $res = new ReflectionMethod(MakeEln::class, 'permissionsToJsonLd')->invoke($this->getMakeEln(new UltraAdmin(team: 1), $Logger), $e);
        $this->assertSame(array(), $res['canread']['users']);
    }

    public function testUnknownMetadataUserMessageIsUnchanged(): void
    {
        $Logger = $this->createMock(LoggerInterface::class);
        $Logger->expects($this->once())->method('warning')
            ->with('Skipping metadata reference users: 999999999 during ELN export: not found');
        $res = new ReflectionMethod(MakeEln::class, 'processMetadataReference')
            ->invoke($this->getMakeEln(new UltraAdmin(team: 1), $Logger), ExtraFieldReference::Users, 999999999);
        $this->assertNull($res);
    }

    public function testExportContainsPermissions(): void
    {
        $Experiment = $this->getFreshExperiment();
        $Experiment->update(new EntityParams('canread_base', BasePermissions::User->value));
        $Experiment->update(new EntityParams('canwrite_base', BasePermissions::UserOnly->value));
        $User = $this->getRegularUserInTeam(1);
        $Experiment->patch(Action::Update, array('canread' => json_encode(array('teams' => array(), 'teamgroups' => array(), 'users' => array($User->getUserid())), JSON_THROW_ON_ERROR)));
        // update() does not refresh entityData, which is what the export reads
        $Experiment->readOne();
        $graph = $this->exportGraph($Experiment);
        $dataset = $this->getDataset($graph);
        $permissions = $dataset[MakeEln::PERMISSIONS_PROPERTY];
        $this->assertSame('@json', $permissions['@type']);
        $this->assertSame(BasePermissions::User->value, $permissions['@value']['canread']['base']);
        $this->assertSame(BasePermissions::UserOnly->value, $permissions['@value']['canwrite']['base']);
        // the user is a reference to a Person node of the crate, as authors and users in extra fields
        $personId = $permissions['@value']['canread']['users'][0]['@id'];
        $persons = array_values(array_filter($graph, fn(array $node): bool => $node['@id'] === $personId));
        $this->assertCount(1, $persons);
        $this->assertSame('Person', $persons[0]['@type']);
        $this->assertSame($User->userData['email'], $persons[0]['email']);
    }

    public function testExportWithoutPermissions(): void
    {
        $dataset = $this->getDataset($this->exportGraph($this->getFreshExperiment(), includePermissions: false));
        $this->assertArrayNotHasKey(MakeEln::PERMISSIONS_PROPERTY, $dataset);
        // the exports from the web interface and the api only include them when asked for, the CLI export always does (MakeTeamEln)
        $this->assertFalse(new ReflectionParameter(array(MakeEln::class, '__construct'), 'includePermissions')->getDefaultValue());
    }

    public function testMetadataToJsonLd(): void
    {
        $metadata = json_encode(array('extra_fields' => array(
            'Text field' => array('type' => 'text', 'value' => 'The value', 'description' => 'Some description'),
            'Number field' => array('type' => 'number', 'value' => '12', 'unit' => 'mL'),
            'Empty field' => array('type' => 'text'),
            'Multi field' => array(
                'type' => 'text',
                'value' => array('First value', 'Second value'),
                'value_labels' => array('First label', ''),
                'allow_multi_values' => true,
            ),
        )), JSON_THROW_ON_ERROR);
        $res = new ReflectionMethod($this->Make, 'metadataToJsonLd')->invoke($this->Make, $metadata);

        // the full metadata, then one node per single-value field and one node per value of the multi-value field
        $this->assertCount(6, $res['nodes']);
        $this->assertSame(array_column($res['nodes'], '@id'), array_column($res['ids'], '@id'));
        $nodes = array_column($res['nodes'], null, 'propertyID');
        $this->assertSame($metadata, $nodes['elabftw_metadata']['value']);

        foreach ($res['nodes'] as $node) {
            $this->assertSame('PropertyValue', $node['@type']);
            $this->assertArrayNotHasKey('valueReference', $node);
            $this->assertIsNotArray($node['value']);
        }

        $this->assertSame('The value', $nodes['Text field']['value']);
        $this->assertSame('text', $nodes['Text field']['additionalType']);
        $this->assertSame('Some description', $nodes['Text field']['description']);
        $this->assertSame('mL', $nodes['Number field']['unitText']);
        $this->assertSame('', $nodes['Empty field']['value']);

        $this->assertArrayNotHasKey('Multi field', $nodes);
        $this->assertSame('First value', $nodes['Multi field.0']['value']);
        $this->assertSame('Multi field', $nodes['Multi field.0']['name']);
        $this->assertSame('First label', $nodes['Multi field.0']['alternateName']);
        $this->assertSame('Second value', $nodes['Multi field.1']['value']);
        $this->assertArrayNotHasKey('alternateName', $nodes['Multi field.1']);
    }

    public function testMetadataToJsonLdWithReferences(): void
    {
        $metadata = json_encode(array('extra_fields' => array(
            'Experiment' => array('type' => 'experiments', 'value' => 3),
            'Experiments' => array('type' => 'experiments', 'value' => array(4, 3), 'value_labels' => array('Four', 'Three'), 'allow_multi_values' => true),
            'Not exported' => array('type' => 'items', 'value' => 3),
        )), JSON_THROW_ON_ERROR);
        $references = array(
            'experiments' => array(3 => array('@id' => './experiment-3/')),
        );
        $res = new ReflectionMethod($this->Make, 'metadataToJsonLd')->invoke($this->Make, $metadata, $references);
        $nodes = array_column($res['nodes'], null, 'propertyID');

        $this->assertSame(array('@id' => './experiment-3/'), $nodes['Experiment']['value']);
        $this->assertSame('experiments', $nodes['Experiment']['additionalType']);
        // a value that could not be exported keeps its database id
        $this->assertSame(4, $nodes['Experiments.0']['value']);
        $this->assertSame('Four', $nodes['Experiments.0']['alternateName']);
        $this->assertSame(array('@id' => './experiment-3/'), $nodes['Experiments.1']['value']);
        $this->assertSame('Experiments', $nodes['Experiments.1']['name']);
        // only references of the type of the field are used
        $this->assertSame(3, $nodes['Not exported']['value']);
    }

    private function getMakeEln(Users $requester, ?LoggerInterface $logger = null): MakeEln
    {
        return new MakeEln(
            $logger ?? $this->createMock(LoggerInterface::class),
            $this->createMock(ZipStream::class),
            $requester,
            array(),
            new Instance2Rors(),
            new Teams2Rors($requester->getTeam(), false),
            new Users2Rors($requester->getUserid(), false),
            CompoundsFactory::getCompounds($requester),
        );
    }

    /**
     * Export a single entity and return the @graph of the generated ro-crate-metadata.json
     */
    private function exportGraph(AbstractEntity $entity, bool $includePermissions = true): array
    {
        $Users = new Users(1, 1);
        $Zip = $this->createMock(ZipStream::class);
        $files = array();
        $Zip->method('addFile')->willReturnCallback(function (string $fileName, string $data) use (&$files): void {
            $files[$fileName] = $data;
        });
        $Make = new MakeEln(
            $this->createMock(LoggerInterface::class),
            $Zip,
            $Users,
            array($entity),
            new Instance2Rors(),
            new Teams2Rors($Users->getTeam(), false),
            new Users2Rors($Users->getUserid(), false),
            CompoundsFactory::getCompounds($Users),
            includePermissions: $includePermissions,
        );
        $Make->getStreamZip();

        $metadataFile = array_values(array_filter(array_keys($files), fn(string $name): bool => str_ends_with($name, '/ro-crate-metadata.json')));
        $this->assertCount(1, $metadataFile);
        return json_decode($files[$metadataFile[0]], true, 512, JSON_THROW_ON_ERROR)['@graph'];
    }

    /**
     * The Dataset node of the single exported entity
     */
    private function getDataset(array $graph): array
    {
        $datasets = array_values(array_filter($graph, fn(array $node): bool => ($node['@type'] ?? '') === 'Dataset' && $node['@id'] !== './'));
        $this->assertCount(1, $datasets);
        return $datasets[0];
    }
}
