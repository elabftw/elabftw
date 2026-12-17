<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Models\Links\AbstractLinks;
use Elabftw\Models\Links\Experiments2ExperimentsLinks;
use Elabftw\Models\Links\Experiments2ItemsLinks;
use Elabftw\Models\Links\ItemsTypes2ItemsLinks;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;

use function array_column;
use function count;
use function sprintf;

class LinksTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Db $Db;

    private Experiments $Experiments;

    private Items $Items;

    private Templates $Templates;

    private ItemsTypes $ItemsTypes;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $user = $this->getRandomUserInTeam(1);
        $this->Experiments = $this->getFreshExperimentWithGivenUser($user);
        $this->Items = $this->getFreshItemWithGivenUser($user);
        $this->Experiments->ExperimentsLinks->setId($this->Experiments->id);
        $this->Templates = $this->getFreshTemplate();
        $this->ItemsTypes = $this->getFreshItemType();
    }

    public function testGetApiPath(): void
    {
        $this->assertEquals(sprintf('api/v2/experiments/%d/experiments2experiments/', $this->Experiments->id), $this->Experiments->ExperimentsLinks->getApiPath());
    }

    public function testCreateReadDestroy(): void
    {
        $this->assertLinkLifecycle($this->Experiments->ItemsLinks, $this->Items->id);
        $this->assertLinkLifecycle($this->Experiments->ExperimentsLinks, $this->Experiments->id - 1);
        $this->assertLinkLifecycle($this->Templates->ExperimentsLinks, $this->Experiments->id);
        $this->assertLinkLifecycle($this->ItemsTypes->ExperimentsLinks, $this->Experiments->id);
        $this->assertLinkLifecycle($this->ItemsTypes->ItemsLinks, $this->Items->id);
    }

    public function testImport(): void
    {
        // create a link in a db item
        $Items1 = $this->getFreshItem();
        $Items2 = $this->getFreshItem();
        $Items1->ItemsLinks->setId($Items2->id);
        $Items1->ItemsLinks->postAction(Action::Create, array());
        // now import this in our experiment like if we click the import links button
        $Links = new Experiments2ItemsLinks($this->Experiments, $Items1->id);
        $this->assertIsInt($Links->postAction(Action::Duplicate, array()));
        $this->Experiments->ItemsLinks->setId($Items1->id);
        $this->assertIsInt($this->Experiments->ItemsLinks->postAction(Action::Duplicate, array()));
        $this->Experiments->ExperimentsLinks->setId($this->Experiments->id);
        $this->assertIsInt($this->Experiments->ExperimentsLinks->postAction(Action::Duplicate, array()));
        // try with a resource template
        $Links = new ItemsTypes2ItemsLinks($this->Experiments, $Items1->id);
        $this->assertIsInt($Links->postAction(Action::Duplicate, array()));
        $this->ItemsTypes->ItemsLinks->setId($Items1->id);
        $this->assertIsInt($this->ItemsTypes->ItemsLinks->postAction(Action::Duplicate, array()));
        $this->ItemsTypes->ExperimentsLinks->setId($this->Experiments->id);
        $this->assertIsInt($this->ItemsTypes->ExperimentsLinks->postAction(Action::Duplicate, array()));
    }

    public function testReadOne(): void
    {
        $this->assertIsArray($this->Experiments->ItemsLinks->readOne());
        $this->assertIsArray($this->Experiments->ExperimentsLinks->readOne());
    }

    public function testReadRelated(): void
    {
        $this->assertIsArray($this->Experiments->ItemsLinks->readRelated());
        $this->assertIsArray($this->Experiments->ExperimentsLinks->readRelated());
        $this->assertIsArray($this->Items->ItemsLinks->readRelated());
        $this->assertIsArray($this->Items->ExperimentsLinks->readRelated());
    }

    public function testLinksFromTemplate(): void
    {
        $Templates = new Templates($this->getRandomUserInTeam(1));
        // create a template
        $id = $Templates->create(title: 'some template');
        $Templates->setId($id);
        // add an item link
        $Item = $this->getFreshItemWithGivenUser($Templates->Users);
        $Templates->ItemsLinks->setId($Item->id);
        $Templates->ItemsLinks->postAction(Action::Create, array());
        // now create an experiment from that template
        $expid = $this->Experiments->postAction(Action::Create, array('template' => $id));
        $this->Experiments->setId($expid);
        $this->assertEquals(1, count($this->Experiments->ItemsLinks->readAll()));
    }

    public function testReadExperimentsLinksFromTemplate(): void
    {
        $Templates = new Templates($this->getRandomUserInTeam(1));
        $tplid = $Templates->create();
        $Templates->setId($tplid);
        $this->assertEmpty($Templates->ExperimentsLinks->readAll());
        $Templates->ExperimentsLinks->setId($this->Experiments->id);
        $Templates->ExperimentsLinks->postAction(Action::Create, array());
        $this->assertEquals(1, count($Templates->ExperimentsLinks->readAll()));
    }

    public function testObeyReadPermissionAfterLinksImportWithinTeam(): void
    {
        $this->assertImportedLinkVisibility(new Users(2, 1), new Users(1, 1), BasePermissions::Team, BasePermissions::User);
    }

    public function testObeyReadPermissionAfterLinksImportAcrossTeams(): void
    {
        // Organization-wide access requires AuthenticatedUser (see Permissions::getCan).
        $this->assertImportedLinkVisibility(
            new AuthenticatedUser(5, 2),
            new AuthenticatedUser(1, 1),
            BasePermissions::Organization,
            BasePermissions::Team,
        );
    }

    public function testCreateIgnoresSelfLinking(): void
    {
        $titles = array_column($this->Experiments->ExperimentsLinks->readAll(), 'title');
        $this->Experiments->ExperimentsLinks->setId($this->Experiments->id);
        $result = $this->Experiments->ExperimentsLinks->postAction(Action::Create, array());
        $this->assertSame(0, $result);
        $titlesAfter = array_column($this->Experiments->ExperimentsLinks->readAll(), 'title');
        $this->assertSame(count($titles), count($titlesAfter));
    }

    /*
     * Ensure ItemsTypes related links are not bound to wrong entities (see #5875).
     *
     * Before fix #6280, creating an ItemsType whose ID collided with an existing Item
     * caused ItemsTypes->ItemsLinks->readRelated() to return the Item’s links.
     * We reproduce this by force-inserting a template with the exact same ID as ItemB.
     */
    public function testItemsTypesRelatedLinksAreNotCorrupted(): void
    {
        // create A → B link so ItemB has related links for the collision test.
        $ItemA = $this->getFreshItem();
        $ItemB = $this->getFreshItem();
        $ItemA->ItemsLinks->setId($ItemB->id);
        $ItemA->ItemsLinks->postAction(Action::Create, array());

        // insert an ItemsType with the exact same ID as ItemB.
        // We must insert manually: create() cannot create entities with a preassigned ID.
        $User = $this->getRandomUserInTeam(1);
        $req = $this->Db->prepare('INSERT INTO items_types (id, title, userid, team, canread, canwrite, canbook, canread_target, canwrite_target) VALUES (:id, :title, :userid, :team, :canread, :canwrite, :canbook, :canread_target, :canwrite_target)');
        $req->bindValue(':id', $ItemB->id, PDO::PARAM_INT);
        $req->bindValue(':title', 'Template X');
        $req->bindValue(':userid', $User->userData['userid'], PDO::PARAM_INT);
        $req->bindValue(':team', $User->team, PDO::PARAM_INT);
        $req->bindValue(':canread', AbstractEntity::EMPTY_CAN_JSON);
        $req->bindValue(':canwrite', AbstractEntity::EMPTY_CAN_JSON);
        $req->bindValue(':canbook', AbstractEntity::EMPTY_CAN_JSON);
        $req->bindValue(':canread_target', AbstractEntity::EMPTY_CAN_JSON);
        $req->bindValue(':canwrite_target', AbstractEntity::EMPTY_CAN_JSON);
        $this->Db->execute($req);

        $ItemsTypes = new ItemsTypes($User, $ItemB->id);
        $this->assertSame($ItemsTypes->id, $ItemB->id);

        // before fix #5875, this returned the link from items2items. Now, must return ZERO links.
        $itemsLinks = $ItemB->ItemsLinks->readRelated();
        $templateLinks = $ItemsTypes->ItemsLinks->readRelated();
        $this->assertNotEquals($itemsLinks, $templateLinks);
        $this->assertEmpty($ItemsTypes->ItemsLinks->readAll());
    }

    public function testLinkingToEntryWithoutReadAccessToTarget(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Experiments = new Experiments($user);
        // default permissions will make it unreadable from a user from another team: no need to restrict permissions further
        $targetId = $Experiments->postAction(Action::Create, array());

        $attacker = $this->getRandomUserInTeam(2);
        $Experiments = new Experiments($attacker);
        $id = $Experiments->postAction(Action::Create, array());
        $Experiments->setId($id);
        $this->expectException(ForbiddenException::class);
        new Experiments2ExperimentsLinks($Experiments, $targetId)->postAction(Action::Create, array());
    }

    // regression test for links prior to issue #6633
    public function testTemplatesDoNotInheritIncomingLinksFromEntitiesWithSameId(): void
    {
        $User = $this->getRandomUserInTeam(1);

        /**
         * Experiment template and experiment sharing the same ID. Create incoming links to the experiment from:
         * - another experiment;
         * - a resource. */
        $TargetExperiment = $this->getFreshExperimentWithGivenUser($User);
        $SourceExperiment = $this->getFreshExperimentWithGivenUser($User);
        $SourceExperiment->ExperimentsLinks->setId($TargetExperiment->id);
        $SourceExperiment->ExperimentsLinks->postAction(Action::Create, array());

        $SourceItem = $this->getFreshItemWithGivenUser($User);
        $SourceItem->ExperimentsLinks->setId($TargetExperiment->id);
        $SourceItem->ExperimentsLinks->postAction(Action::Create, array());

        // Move a fresh experiment template onto the experiment's numeric ID.
        // IDs may legitimately collide because they belong to different tables.
        $Template = $this->getFreshTemplate();
        $req = $this->Db->prepare('UPDATE experiments_templates SET id = :collision_id WHERE id = :template_id');
        $req->bindValue(':collision_id', $TargetExperiment->id, PDO::PARAM_INT);
        $req->bindValue(':template_id', $Template->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        $Template = new Templates($Template->Users, $TargetExperiment->id);
        $this->assertNotEmpty($TargetExperiment->ExperimentsLinks->readRelated());
        $this->assertNotEmpty($TargetExperiment->ItemsLinks->readRelated());
        $this->assertSame(array(), $Template->ExperimentsLinks->readRelated());
        $this->assertSame(array(), $Template->ItemsLinks->readRelated());

        // same for resources & resources templates
        $TargetItem = $this->getFreshItemWithGivenUser($User);

        $SourceExperiment = $this->getFreshExperimentWithGivenUser($User);
        $SourceExperiment->ItemsLinks->setId($TargetItem->id);
        $SourceExperiment->ItemsLinks->postAction(Action::Create, array());

        $SourceItem = $this->getFreshItemWithGivenUser($User);
        $SourceItem->ItemsLinks->setId($TargetItem->id);
        $SourceItem->ItemsLinks->postAction(Action::Create, array());

        $ItemsType = $this->getFreshItemType();
        $req = $this->Db->prepare('UPDATE items_types SET id = :collision_id WHERE id = :template_id');
        $req->bindValue(':collision_id', $TargetItem->id, PDO::PARAM_INT);
        $req->bindValue(':template_id', $ItemsType->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        $ItemsType = new ItemsTypes($ItemsType->Users, $TargetItem->id);

        $this->assertNotEmpty($TargetItem->ExperimentsLinks->readRelated());
        $this->assertNotEmpty($TargetItem->ItemsLinks->readRelated());
        $this->assertSame(array(), $ItemsType->ExperimentsLinks->readRelated());
        $this->assertSame(array(), $ItemsType->ItemsLinks->readRelated());
    }

    private function assertLinkLifecycle(AbstractLinks $Links, int $targetId): void
    {
        $Links->setId($targetId);
        $Links->postAction(Action::Create, array());
        $this->assertCount(1, $Links->readAll());
        $Links->destroy();
        $this->assertCount(0, $Links->readAll());
    }

    // #5523, #5524: importing links must preserve the read restrictions on their targets.
    private function assertImportedLinkVisibility(
        Users $importer,
        Users $owner,
        BasePermissions $shared,
        BasePermissions $restricted,
    ): void {
        $Experiments = $this->getFreshExperiment();
        $sourceId = $Experiments->create(title: 'Experiment A', canreadBase: $shared);
        $secretTitle = sprintf('Experiment B - This title shall not be visible to user %d after importing links', $importer->userid);
        $secretId = $Experiments->create(title: $secretTitle, canreadBase: $restricted);
        $Experiments->setId($sourceId);
        $Experiments->ExperimentsLinks->setId($secretId);
        $Experiments->ExperimentsLinks->postAction(Action::Create, array());

        $Destination = new Experiments($importer);
        $destinationId = $Destination->create(title: 'Experiment C', canreadBase: $shared);
        $Destination->setId($destinationId);
        $Destination->ExperimentsLinks->setId($sourceId);
        $Destination->ExperimentsLinks->postAction(Action::Create, array());
        $Destination->ExperimentsLinks->postAction(Action::Duplicate, array());

        $titles = array_column($Destination->ExperimentsLinks->readAll(), 'title');
        $this->assertCount(1, $titles);
        $this->assertNotContains($secretTitle, $titles);

        $OwnerView = new Experiments($owner, $destinationId);
        $titles = array_column($OwnerView->ExperimentsLinks->readAll(), 'title');
        $this->assertCount(2, $titles);
        $this->assertContains($secretTitle, $titles);
        $this->assertContains('Experiment A', $titles);
    }
}
