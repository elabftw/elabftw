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

use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Make\MakeEln;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Experiments;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\Items;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Templates;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\Users;
use Elabftw\Params\EntityParams;
use Elabftw\Storage\Cache\ElabCache;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipStream\ZipStream;

use function count;
use function json_decode;
use function json_encode;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class ElnPermissionsTest extends TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    protected function setUp(): void
    {
        $this->Users = new Users(1, 1);
    }

    public function testTrustedImportRestoresPermissions(): void
    {
        $userid = $this->getRegularUserInTeam(1)->getUserid();
        $canread = json_encode(array('teams' => array(1), 'teamgroups' => array(), 'users' => array($userid)), JSON_THROW_ON_ERROR);

        $Experiment = new Experiments($this->Users);
        $Experiment->setId($Experiment->create(
            canreadBase: BasePermissions::User,
            canwriteBase: BasePermissions::UserOnly,
            canread: $canread,
            canreadIsImmutable: true,
        ));

        $Template = new Templates($this->Users);
        $Template->setId($Template->create(canwriteIsImmutable: true));
        $Template->update(new EntityParams('canread_target_base', BasePermissions::UserOnly->value));
        $Template->update(new EntityParams('canread_target', $canread));
        // update() does not refresh entityData, which is what the export reads
        $Template->readOne();

        $Item = new Items($this->Users);
        $Item->setId($Item->create(canbookBase: BasePermissions::User));

        $imported = $this->roundTrip(array($Experiment, $Template, $Item), trusted: true);

        $experiment = $imported[EntityType::Experiments->value];
        $this->assertSame(BasePermissions::User->value, $experiment['canread_base']);
        $this->assertSame(BasePermissions::UserOnly->value, $experiment['canwrite_base']);
        $this->assertSame(1, $experiment['canread_is_immutable']);
        $this->assertSame(0, $experiment['canwrite_is_immutable']);
        $experimentCanread = json_decode($experiment['canread'], true, 3, JSON_THROW_ON_ERROR);
        $this->assertSame(array(1), $experimentCanread['teams']);
        $this->assertSame(array($userid), $experimentCanread['users']);

        $template = $imported[EntityType::Templates->value];
        $this->assertSame(BasePermissions::UserOnly->value, $template['canread_target_base']);
        $this->assertSame(array($userid), json_decode($template['canread_target'], true, 3, JSON_THROW_ON_ERROR)['users']);
        $this->assertSame(1, $template['canwrite_is_immutable']);

        $this->assertSame(BasePermissions::User->value, $imported[EntityType::Items->value]['canbook_base']);
    }

    public function testUntrustedImportKeepsGivenPermissions(): void
    {
        $Experiment = new Experiments($this->Users);
        $Experiment->setId($Experiment->create(
            canreadBase: BasePermissions::UserOnly,
            canwriteBase: BasePermissions::UserOnly,
            canreadIsImmutable: true,
        ));

        $experiment = $this->roundTrip(array($Experiment), trusted: false)[EntityType::Experiments->value];

        // the defaults of the importer constructor, as chosen in the web interface
        $this->assertSame(BasePermissions::Team->value, $experiment['canread_base']);
        $this->assertSame(BasePermissions::User->value, $experiment['canwrite_base']);
        $this->assertSame(0, $experiment['canread_is_immutable']);
    }

    public function testUntrustedImportRestoresPermissionsWhenAsked(): void
    {
        $userid = $this->getRegularUserInTeam(1)->getUserid();
        $Experiment = new Experiments($this->Users);
        $Experiment->setId($Experiment->create(
            canreadBase: BasePermissions::User,
            canwriteBase: BasePermissions::UserOnly,
            canread: json_encode(array('teams' => array(1), 'teamgroups' => array(), 'users' => array($userid)), JSON_THROW_ON_ERROR),
            canreadIsImmutable: true,
        ));

        $experiment = $this->roundTrip(array($Experiment), trusted: false, restorePermissions: true)[EntityType::Experiments->value];

        $this->assertSame(BasePermissions::User->value, $experiment['canread_base']);
        $this->assertSame(BasePermissions::UserOnly->value, $experiment['canwrite_base']);
        // an existing user keeps their access, but the ELN archive cannot impose immutability
        $this->assertSame(array($userid), json_decode($experiment['canread'], true, 3, JSON_THROW_ON_ERROR)['users']);
        $this->assertSame(0, $experiment['canread_is_immutable']);
    }

    public function testGetClosestActiveBase(): void
    {
        $method = new ReflectionMethod(Eln::class, 'getClosestActiveBase');
        $all = array(10, 20, 30, 40, 50);
        $this->assertSame(BasePermissions::User, $method->invoke(null, 20, $all));
        // never more open than requested
        $this->assertSame(BasePermissions::Team, $method->invoke(null, 50, array(10, 20, 30)));
        $this->assertSame(BasePermissions::UserOnly, $method->invoke(null, 30, array(10, 40)));
        // nothing allowed below: any allowed base would widen the access
        $this->expectException(ImproperActionException::class);
        $method->invoke(null, 20, array(30, 40));
    }

    /**
     * Export the entities in an .eln, import it back and return the imported entityData by entity type
     *
     * @param list<AbstractEntity> $entities
     */
    private function roundTrip(array $entities, bool $trusted, bool $restorePermissions = false): array
    {
        $logger = $this->createStub(LoggerInterface::class);
        $compounds = CompoundsFactory::getCompounds($this->Users);
        $maker = new MakeEln($logger, $this->createStub(ZipStream::class), $this->Users, $entities, new Instance2Rors(), new Teams2Rors(1), new Users2Rors(1), $compounds, includeLinkedEntities: false);
        $path = tempnam(sys_get_temp_dir(), 'permissions-eln-');
        $this->assertIsString($path);
        try {
            $maker->writeToFile($path);
            $file = new UploadedFile($path, 'permissions.eln', test: true);
            $import = $trusted
                ? new TrustedEln($this->Users, $this->Users, $file, new ElabCache()->getFs(), $logger, $compounds)
                : new Eln($this->Users, $this->Users, $file, new ElabCache()->getFs(), $logger, $compounds, restorePermissions: $restorePermissions);
            $import->import();
        } finally {
            unlink($path);
        }
        $inserted = new ReflectionProperty(Eln::class, 'insertedEntities')->getValue($import);
        $this->assertCount(count($entities), $inserted);
        $imported = array();
        foreach ($inserted as $entry) {
            $imported[$entry['entity_type']->value] = $entry['entity_type']->toInstance($this->Users, $entry['id'])->entityData;
        }
        return $imported;
    }
}
