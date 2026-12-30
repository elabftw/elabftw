<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\State;
use Elabftw\Factories\LinksFactory;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_column;
use function array_diff_key;
use function array_flip;
use function array_is_list;
use function array_map;
use function array_search;
use function array_slice;
use function in_array;
use function json_decode;
use function sprintf;

/**
 * The unified links array in the response to GET of a single entity
 */
class Apiv2UnifiedLinksTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private const array LEGACY_KEYS = array(
        'experiments_links',
        'items_links',
        'related_experiments_links',
        'related_items_links',
        'compounds_links',
    );

    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
    }

    #[DataProvider('entityTypes')]
    public function testNoLinks(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->getRandomUserInTeam(1));
        $response = $this->getResponse($Entity);

        $this->assertStringContainsString('"links":[]', (string) $response->getContent());
        $data = $this->decode($response);
        $this->assertSame(array(), $data['links']);
        $this->assertLinksMatchLegacyArrays($data);
    }

    public function testOutgoingExperimentLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Target = $this->getFreshExperimentWithGivenUser($user);
        $this->linkExperiment($Entity, $Target->id);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('experiments', 'outgoing', $Target->id)), $this->summarize($data['links']));
    }

    public function testIncomingExperimentLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshItemWithGivenUser($user);
        $Source = $this->getFreshExperimentWithGivenUser($user);
        $this->linkItem($Source, $Entity->id);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('experiments', 'incoming', $Source->id)), $this->summarize($data['links']));
    }

    public function testOutgoingItemLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Target = $this->getFreshItemWithGivenUser($user);
        $this->linkItem($Entity, $Target->id);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('items', 'outgoing', $Target->id)), $this->summarize($data['links']));
    }

    public function testIncomingItemLink(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Source = $this->getFreshItemWithGivenUser($user);
        $this->linkExperiment($Source, $Entity->id);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('items', 'incoming', $Source->id)), $this->summarize($data['links']));
    }

    public function testLinkedCompound(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshItemWithGivenUser($user);
        $compoundId = $this->getFreshCompoundWithGivenUser($user);
        LinksFactory::getCompoundsLinks($Entity, $compoundId)->postAction(Action::Create, array());

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('compounds', 'outgoing', $compoundId)), $this->summarize($data['links']));
        // compounds keep their own id property, they are not normalized to entityid
        $this->assertArrayNotHasKey('entityid', $data['links'][0]);
        $this->assertArrayHasKey('ghs_statements', $data['links'][0]);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAllTypesOfLinks(EntityType $type): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshEntityWithGivenUser($type, $user);
        $OutExperiment = $this->getFreshExperimentWithGivenUser($user);
        $OutItem = $this->getFreshItemWithGivenUser($user);
        $InExperiment = $this->getFreshExperimentWithGivenUser($user);
        $InItem = $this->getFreshItemWithGivenUser($user);
        $compoundId = $this->getFreshCompoundWithGivenUser($user);

        $this->linkExperiment($Entity, $OutExperiment->id);
        $this->linkItem($Entity, $OutItem->id);
        $this->link($InExperiment, $Entity);
        $this->link($InItem, $Entity);
        LinksFactory::getCompoundsLinks($Entity, $compoundId)->postAction(Action::Create, array());

        $data = $this->readFromApi($Entity);
        // in the order of the legacy arrays
        $this->assertSame(array(
            array('experiments', 'outgoing', $OutExperiment->id),
            array('items', 'outgoing', $OutItem->id),
            array('experiments', 'incoming', $InExperiment->id),
            array('items', 'incoming', $InItem->id),
            array('compounds', 'outgoing', $compoundId),
        ), $this->summarize($data['links']));
        foreach (self::LEGACY_KEYS as $key) {
            $this->assertCount(1, $data[$key]);
        }
    }

    public function testLinkedInBothDirections(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $A = $this->getFreshExperimentWithGivenUser($user);
        $B = $this->getFreshExperimentWithGivenUser($user);
        $this->linkExperiment($A, $B->id);
        $this->linkExperiment($B, $A->id);

        // listed once, from both sides
        $this->assertSame(array(array('experiments', 'bidirectional', $B->id)), $this->summarize($this->readFromApi($A)['links']));
        $this->assertSame(array(array('experiments', 'bidirectional', $A->id)), $this->summarize($this->readFromApi($B)['links']));
    }

    public function testBidirectionalAmongOtherLinks(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Both = $this->getFreshItemWithGivenUser($user);
        $OutOnly = $this->getFreshItemWithGivenUser($user);
        $InOnly = $this->getFreshItemWithGivenUser($user);
        $this->linkItem($Entity, $Both->id);
        $this->linkItem($Entity, $OutOnly->id);
        $this->linkExperiment($Both, $Entity->id);
        $this->linkExperiment($InOnly, $Entity->id);

        $data = $this->readFromApi($Entity);
        $summary = $this->summarize($data['links']);
        $this->assertCount(3, $summary);
        // outgoing links keep the order of items_links, the remaining incoming one comes after them
        $outgoingIds = array_column($data['items_links'], 'entityid');
        $this->assertSame(array_map(
            static fn(int $id): array => array('items', $id === $Both->id ? 'bidirectional' : 'outgoing', $id),
            $outgoingIds,
        ), array_slice($summary, 0, 2));
        $this->assertSame(array('items', 'incoming', $InOnly->id), $summary[2]);
        // the legacy arrays still list both directions
        $this->assertContains($Both->id, array_column($data['related_items_links'], 'entityid'));
        // the bidirectional link has the properties of the outgoing one
        $bidirectional = $data['links'][array_search($Both->id, $outgoingIds, true)];
        $this->assertArrayHasKey('elabid', $bidirectional);
    }

    public function testDifferentTypesWithSameId(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $TargetExperiment = $this->getFreshExperimentWithGivenUser($user);
        $TargetItem = $this->getFreshItemWithGivenUser($user);
        // ids live in different tables and can collide: move both fresh targets onto the same unused id
        $sharedId = (int) $this->Db->q('SELECT GREATEST((SELECT MAX(id) FROM experiments), (SELECT MAX(id) FROM items)) + 1')->fetchColumn();
        foreach (array('experiments' => $TargetExperiment->id, 'items' => $TargetItem->id) as $table => $id) {
            $req = $this->Db->prepare(sprintf('UPDATE %s SET id = :shared_id WHERE id = :id', $table));
            $req->bindValue(':shared_id', $sharedId, PDO::PARAM_INT);
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            $this->Db->execute($req);
        }
        $this->linkExperiment($Entity, $sharedId);
        $this->linkItem($Entity, $sharedId);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(
            array('experiments', 'outgoing', $sharedId),
            array('items', 'outgoing', $sharedId),
        ), $this->summarize($data['links']));
    }

    #[DataProvider('templateEntityTypes')]
    public function testTemplatesOutgoingLinks(EntityType $type): void
    {
        $user = new Users(1, 1);
        $Template = $this->getFreshEntityWithGivenUser($type, $user);
        $Experiment = $this->getFreshExperimentWithGivenUser($user);
        $Item = $this->getFreshItemWithGivenUser($user);
        $compoundId = $this->getFreshCompoundWithGivenUser($user);
        $this->linkExperiment($Template, $Experiment->id);
        $this->linkItem($Template, $Item->id);
        LinksFactory::getCompoundsLinks($Template, $compoundId)->postAction(Action::Create, array());

        $data = $this->readFromApi($Template);
        $this->assertSame(array(
            array('experiments', 'outgoing', $Experiment->id),
            array('items', 'outgoing', $Item->id),
            array('compounds', 'outgoing', $compoundId),
        ), $this->summarize($data['links']));
    }

    public function testUnreadableLinksAreNotExposed(): void
    {
        $requester = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($requester);
        $Readable = $this->getFreshItemWithGivenUser($requester);
        $this->linkItem($Entity, $Readable->id);
        // default permissions make these unreadable for a user of another team
        $stranger = $this->getRandomUserInTeam(2);
        $HiddenExperiment = $this->getFreshExperimentWithGivenUser($stranger);
        $HiddenItem = $this->getFreshItemWithGivenUser($stranger);
        $hiddenCompoundId = $this->getFreshCompoundWithGivenUser($stranger, BasePermissions::UserOnly);
        // the API refuses to create these links: insert them as if they were made while the target was still readable
        $this->insertLink('experiments2experiments', 'item_id', $Entity->id, 'link_id', $HiddenExperiment->id);
        $this->insertLink('experiments2items', 'item_id', $Entity->id, 'link_id', $HiddenItem->id);
        $this->insertLink('experiments2experiments', 'item_id', $HiddenExperiment->id, 'link_id', $Entity->id);
        $this->insertLink('items2experiments', 'item_id', $HiddenItem->id, 'link_id', $Entity->id);
        $this->insertLink('compounds2experiments', 'entity_id', $Entity->id, 'compound_id', $hiddenCompoundId);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('items', 'outgoing', $Readable->id)), $this->summarize($data['links']));

        // and the other way around: the stranger cannot see the requester's experiment from the hidden one
        $hiddenExperimentData = $this->readFromApi($HiddenExperiment);
        $this->assertSame(array(), $this->summarize($hiddenExperimentData['links']));
    }

    public function testDeletedLinksAreNotExposed(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $Kept = $this->getFreshExperimentWithGivenUser($user);
        $DeletedTarget = $this->getFreshItemWithGivenUser($user);
        $DeletedSource = $this->getFreshExperimentWithGivenUser($user);
        $compoundId = $this->getFreshCompoundWithGivenUser($user);
        $this->linkExperiment($Entity, $Kept->id);
        $this->linkItem($Entity, $DeletedTarget->id);
        $this->linkExperiment($DeletedSource, $Entity->id);
        LinksFactory::getCompoundsLinks($Entity, $compoundId)->postAction(Action::Create, array());

        $DeletedTarget->destroy();
        $DeletedSource->destroy();
        // a linked compound cannot be deleted through the model
        $req = $this->Db->prepare('UPDATE compounds SET state = :state WHERE id = :id');
        $req->bindValue(':state', State::Deleted->value, PDO::PARAM_INT);
        $req->bindValue(':id', $compoundId, PDO::PARAM_INT);
        $this->Db->execute($req);

        $data = $this->readFromApi($Entity);
        $this->assertSame(array(array('experiments', 'outgoing', $Kept->id)), $this->summarize($data['links']));
    }

    public function testCollectionEndpointHasNoUnifiedLinks(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Entity = $this->getFreshExperimentWithGivenUser($user);
        $this->linkItem($Entity, $this->getFreshItemWithGivenUser($user)->id);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/experiments?limit=5'));
        $data = $this->decode($Controller->getResponse());
        $this->assertNotEmpty($data);
        foreach ($data as $entry) {
            $this->assertArrayNotHasKey('links', $entry);
        }
    }

    private function getResponse(AbstractEntity $Entity): Response
    {
        $Controller = new Apiv2Controller($Entity->Users, Request::create(sprintf('/api/v2/%s/%d', $Entity->entityType->value, $Entity->id)));
        $response = $Controller->getResponse();
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        return $response;
    }

    private function decode(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Read the entity from the API, and check the unified array against the legacy arrays of the same response
     */
    private function readFromApi(AbstractEntity $Entity): array
    {
        $data = $this->decode($this->getResponse($Entity));
        $this->assertLinksMatchLegacyArrays($data);
        return $data;
    }

    /**
     * Every link keeps all its properties and only gets the two new ones, the legacy arrays keep their elements as they are
     */
    private function assertLinksMatchLegacyArrays(array $data): void
    {
        $this->assertArrayHasKey('links', $data);
        $this->assertTrue(array_is_list($data['links']));
        // an incoming link to an entity that is also an outgoing link is merged into the outgoing one
        $outgoingIds = array(
            'related_experiments_links' => array_column($data['experiments_links'], 'entityid'),
            'related_items_links' => array_column($data['items_links'], 'entityid'),
        );
        $expected = array();
        foreach (self::LEGACY_KEYS as $key) {
            $this->assertIsArray($data[$key]);
            foreach ($data[$key] as $legacyLink) {
                $this->assertArrayNotHasKey('entity_type', $legacyLink);
                $this->assertArrayNotHasKey('directionality', $legacyLink);
                if (isset($outgoingIds[$key]) && in_array($legacyLink['entityid'], $outgoingIds[$key], true)) {
                    continue;
                }
                $expected[] = $legacyLink;
            }
        }
        $withoutNewKeys = array_map(
            static fn(array $link): array => array_diff_key($link, array_flip(array('entity_type', 'directionality'))),
            $data['links'],
        );
        $this->assertSame($expected, $withoutNewKeys);
    }

    private function summarize(array $links): array
    {
        return array_map(
            static fn(array $link): array => array($link['entity_type'], $link['directionality'], $link['entityid'] ?? $link['id']),
            $links,
        );
    }

    private function linkExperiment(AbstractEntity $Entity, int $targetId): void
    {
        $Entity->ExperimentsLinks->setId($targetId);
        $Entity->ExperimentsLinks->postAction(Action::Create, array());
    }

    private function linkItem(AbstractEntity $Entity, int $targetId): void
    {
        $Entity->ItemsLinks->setId($targetId);
        $Entity->ItemsLinks->postAction(Action::Create, array());
    }

    private function link(AbstractEntity $Source, AbstractEntity $Target): void
    {
        if ($Target->entityType === EntityType::Experiments) {
            $this->linkExperiment($Source, $Target->id);
            return;
        }
        $this->linkItem($Source, $Target->id);
    }

    private function insertLink(string $table, string $fromColumn, int $from, string $toColumn, int $to): void
    {
        $req = $this->Db->prepare(sprintf('INSERT INTO %s (%s, %s) VALUES (:from, :to)', $table, $fromColumn, $toColumn));
        $req->bindValue(':from', $from, PDO::PARAM_INT);
        $req->bindValue(':to', $to, PDO::PARAM_INT);
        $this->Db->execute($req);
    }
}
