<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Controllers\Apiv2Controller;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Factories\LinksFactory;
use Elabftw\Models\Links\AbstractLinks;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_column;
use function count;
use function in_array;
use function json_decode;
use function sprintf;

/**
 * Changing and deleting directed links
 */
class LinksDirectionalityTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    public static function linkedTypes(): array
    {
        return array(
            'experiment to experiment' => array(EntityType::Experiments, EntityType::Experiments),
            'experiment to resource' => array(EntityType::Experiments, EntityType::Items),
            'resource to experiment' => array(EntityType::Items, EntityType::Experiments),
            'resource to resource' => array(EntityType::Items, EntityType::Items),
        );
    }

    #[DataProvider('linkedTypes')]
    public function testCycle(EntityType $entityType, EntityType $targetType): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshEntityWithGivenUser($entityType, $user);
        $Target = $this->getFreshEntityWithGivenUser($targetType, $user);
        $this->getLinks($Entity, $Target)->postAction(Action::Create, array());
        $this->assertSame('outgoing', $this->getDirectionality($Entity, $Target));

        foreach (array('incoming', 'bidirectional', 'outgoing') as $directionality) {
            $this->assertSame(
                array('directionality' => $directionality),
                $this->getLinks($Entity, $Target)->patch(Action::Update, array('directionality' => $directionality)),
            );
            $this->assertSame($directionality, $this->getDirectionality($Entity, $Target));
        }
    }

    #[DataProvider('linkedTypes')]
    public function testDeleteBothDirectionsThroughApi(EntityType $entityType, EntityType $targetType): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshEntityWithGivenUser($entityType, $user);
        $Target = $this->getFreshEntityWithGivenUser($targetType, $user);
        $this->getLinks($Entity, $Target)->patch(Action::Update, array('directionality' => 'bidirectional'));
        $this->assertSame('bidirectional', $this->getDirectionality($Entity, $Target));

        $response = $this->deleteLink($Entity, $Target, true);
        $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $this->assertNull($this->getDirectionality($Entity, $Target));
        $this->assertNull($this->getDirectionality($Target, $Entity));
    }

    public function testDeleteBothDirectionsRollsBackWhenTargetIsReadOnly(): void
    {
        $requester = $this->getRegularUserInTeam(1);
        $owner = $this->getRegularUserInTeam(1, array($requester->userid));
        $Entity = $this->getFreshExperimentWithGivenUser($requester);
        $Target = $this->getFreshExperimentWithGivenUser($owner);
        // Each owner creates the direction they can write.
        $this->getLinks($Entity, $Target)->create();
        $this->getLinks($Target, $Entity)->create();
        $this->assertSame('bidirectional', $this->getDirectionality($Entity, $Target));
        $Changelog = new Changelog($Entity);
        $before = $Changelog->readAll();

        $response = $this->deleteLink($Entity, $Target, true);
        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertSame('bidirectional', $this->getDirectionality($Entity, $Target));
        $this->assertCount(count($before), $Changelog->readAll());

        // The original DELETE still removes only the requester's outgoing link.
        $response = $this->deleteLink($Entity, $Target, false);
        $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $this->assertSame('incoming', $this->getDirectionality($Entity, $Target));
    }

    public function testDirectionChangesAndDeletionJoinOuterTransaction(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Target = $this->getFreshItemWithGivenUser($user);
        $Links = $this->getLinks($Entity, $Target);
        $Links->create();

        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $Links->patch(Action::Update, array('directionality' => 'bidirectional'));
            $this->assertTrue($Links->destroy(recursive: true));
            $this->assertNull($this->getDirectionality($Entity, $Target));
            $this->assertTrue($Db->inTransaction());
        } finally {
            if ($Db->inTransaction()) {
                $Db->rollBack();
            }
        }
        $this->assertSame('outgoing', $this->getDirectionality($Entity, $Target));
    }

    public function testSameDirectionTwice(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Target = $this->getFreshItemWithGivenUser($user);
        $this->getLinks($Entity, $Target)->postAction(Action::Create, array());

        // a request sent again, e.g. from a double click, gives the same result
        $this->getLinks($Entity, $Target)->patch(Action::Update, array('directionality' => 'incoming'));
        $this->getLinks($Entity, $Target)->patch(Action::Update, array('directionality' => 'incoming'));
        $this->assertSame('incoming', $this->getDirectionality($Entity, $Target));
    }

    public function testOutdatedPagesCannotRemoveTheLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $A = $this->getFreshExperimentWithGivenUser($user);
        $B = $this->getFreshExperimentWithGivenUser($user);
        $this->getLinks($A, $B)->patch(Action::Update, array('directionality' => 'bidirectional'));

        // both pages show a bidirectional link and both set it to outgoing, each from its own side
        $this->getLinks($A, $B)->patch(Action::Update, array('directionality' => 'outgoing'));
        $this->getLinks($B, $A)->patch(Action::Update, array('directionality' => 'outgoing'));

        // the last request wins, the link is kept
        $this->assertSame('outgoing', $this->getDirectionality($B, $A));
        $this->assertSame('incoming', $this->getDirectionality($A, $B));
    }

    public function testIncomingRequiresWriteAccessToTarget(): void
    {
        $requester = $this->getRegularUserInTeam(1);
        $owner = $this->getRegularUserInTeam(1, array($requester->userid));
        $Entity = $this->getFreshExperimentWithGivenUser($requester);
        // the default permissions of an experiment: readable by the team, writable by its owner only
        $Target = $this->getFreshExperimentWithGivenUser($owner);
        $this->getLinks($Entity, $Target)->postAction(Action::Create, array());

        try {
            $this->getLinks($Entity, $Target)->patch(Action::Update, array('directionality' => 'incoming'));
            $this->fail('Changed the links of an experiment without write access to it');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
        // nothing was changed
        $this->assertSame('outgoing', $this->getDirectionality($Entity, $Target));
    }

    #[DataProvider('templateEntityTypes')]
    public function testTemplateLinksCanOnlyBeOutgoing(EntityType $type): void
    {
        $user = new Users(1, 1);
        $Template = $this->getFreshEntityWithGivenUser($type, $user);
        $Target = $this->getFreshItemWithGivenUser($user);
        $Links = LinksFactory::getItemsLinks($Template, $Target->id);

        $this->assertSame(array('directionality' => 'outgoing'), $Links->patch(Action::Update, array('directionality' => 'outgoing')));
        $this->assertContains($Target->id, array_column($Links->readAll(), 'entityid'));
        $this->expectException(ImproperActionException::class);
        $Links->patch(Action::Update, array('directionality' => 'bidirectional'));
    }

    #[DataProvider('concreteEntityTypes')]
    public function testSelfLinkIsRefused(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->getRandomUserInTeam(1));
        $this->expectException(ImproperActionException::class);
        $this->getLinks($Entity, $Entity)->patch(Action::Update, array('directionality' => 'outgoing'));
    }

    public function testSameIdOfAnotherTypeIsNotASelfLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Experiment = $this->getFreshExperimentWithGivenUser($user);
        $Item = $this->getFreshItemWithGivenUser($user);
        // ids live in different tables and can collide: move both onto the same unused id
        $Db = Db::getConnection();
        $sharedId = (int) $Db->q('SELECT GREATEST((SELECT MAX(id) FROM experiments), (SELECT MAX(id) FROM items)) + 1')->fetchColumn();
        foreach (array('experiments' => $Experiment->id, 'items' => $Item->id) as $table => $id) {
            $req = $Db->prepare(sprintf('UPDATE %s SET id = :shared_id WHERE id = :id', $table));
            $req->bindValue(':shared_id', $sharedId, PDO::PARAM_INT);
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            $Db->execute($req);
        }
        $Experiment = new Experiments($user, $sharedId);
        $Item = new Items($user, $sharedId);

        $this->getLinks($Experiment, $Item)->patch(Action::Update, array('directionality' => 'bidirectional'));
        $this->assertSame('bidirectional', $this->getDirectionality($Experiment, $Item));
    }

    public function testInvalidDirectionality(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Links = $this->getLinks($this->getFreshExperimentWithGivenUser($user), $this->getFreshItemWithGivenUser($user));
        $this->expectException(ImproperActionException::class);
        $Links->patch(Action::Update, array('directionality' => 'sideways'));
    }

    public function testInvalidAction(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Links = $this->getLinks($this->getFreshExperimentWithGivenUser($user), $this->getFreshItemWithGivenUser($user));
        $this->expectException(ImproperActionException::class);
        $Links->patch(Action::Lock, array('directionality' => 'outgoing'));
    }

    public function testPatchThroughApi(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Target = $this->getFreshItemWithGivenUser($user);
        $this->getLinks($Entity, $Target)->postAction(Action::Create, array());

        $Controller = new Apiv2Controller($user, Request::create(
            sprintf('/api/v2/experiments/%d/items_links/%d', $Entity->id, $Target->id),
            'PATCH',
            server: array('CONTENT_TYPE' => 'application/json'),
            content: '{"action": "update", "directionality": "bidirectional"}',
        ));
        $Controller->canWrite = true;
        $response = $Controller->getResponse();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame(array('directionality' => 'bidirectional'), json_decode((string) $response->getContent(), true));
        $this->assertSame('bidirectional', $this->getDirectionality($Entity, $Target));
    }

    private function deleteLink(AbstractEntity $Entity, AbstractEntity $Target, bool $recursive): Response
    {
        $path = sprintf('/api/v2/%s/%d/%s_links/%d', $Entity->entityType->value, $Entity->id, $Target->entityType->value, $Target->id);
        $Controller = new Apiv2Controller($Entity->Users, Request::create($recursive ? $path . '?recursive=true' : $path, 'DELETE'));
        $Controller->canWrite = true;
        return $Controller->getResponse();
    }

    private function getLinks(AbstractEntity $Entity, AbstractEntity $Target): AbstractLinks
    {
        return $Target->entityType === EntityType::Experiments
            ? LinksFactory::getExperimentsLinks($Entity, $Target->id)
            : LinksFactory::getItemsLinks($Entity, $Target->id);
    }

    /**
     * Direction of the link from the entity to the target, as the entity's user sees it
     */
    private function getDirectionality(AbstractEntity $Entity, AbstractEntity $Target): ?string
    {
        $Links = $this->getLinks($Entity, $Target);
        $outgoing = in_array($Target->id, array_column($Links->readAll(), 'entityid'), true);
        $incoming = in_array($Target->id, array_column($Links->readRelated(), 'entityid'), true);
        return match (true) {
            $outgoing && $incoming => 'bidirectional',
            $outgoing => 'outgoing',
            $incoming => 'incoming',
            default => null,
        };
    }
}
