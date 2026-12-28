<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012, 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models\Links;

use Elabftw\Elabftw\EntitySqlBuilder;
use Elabftw\Elabftw\Tools;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\LinkDirectionality;
use Elabftw\Enums\Metadata as MetadataEnum;
use Elabftw\Enums\AccessType;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Factories\LinksFactory;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\AbstractRest;
use Elabftw\Models\Changelog;
use Elabftw\Models\ItemsTypes;
use Elabftw\Models\Templates;
use Elabftw\Params\ContentParams;
use Elabftw\Params\Guard;
use Elabftw\Traits\SetIdTrait;
use Override;
use PDO;

use function intval;
use function json_encode;
use function _;
use function array_all;
use function sprintf;

/**
 * All about Links
 */
abstract class AbstractLinks extends AbstractRest
{
    use SetIdTrait;

    public function __construct(public AbstractEntity $Entity, ?int $id = null)
    {
        parent::__construct();
        // The id of the target (link_id)
        $this->setId($id);
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('%s%d/%s/', $this->Entity->getApiPath(), $this->Entity->id ?? '', $this->getTable());
    }

    // Get links for an entity
    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        return $this->prepareBindExecuteFetch($this->getSqlQuery());
    }

    // Get related entities
    public function readRelated(): array
    {
        // Templates may contain outgoing links, but regular entities cannot link
        // to templates. Therefore, templates cannot have incoming links.
        if ($this->Entity instanceof Templates || $this->Entity instanceof ItemsTypes) {
            return array();
        }

        return $this->prepareBindExecuteFetch($this->getSqlQuery(related: true));
    }

    // Copy links from one entity to another
    public function duplicate(int $id, int $newId, bool $fromTemplate = false, bool $toTemplate = false): int
    {
        $sourceTable = $fromTemplate ? $this->getTemplateTable() : $this->getTable();
        $targetTable = $toTemplate ? $this->getTemplateTable() : $this->getTable();
        $sql = 'INSERT IGNORE INTO ' . $targetTable . ' (item_id, link_id)
            SELECT :new_id, link_id
            FROM ' . $sourceTable . '
            WHERE item_id = :old_id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':new_id', $newId, PDO::PARAM_INT);
        $req->bindParam(':old_id', $id, PDO::PARAM_INT);

        return (int) $this->Db->execute($req);
    }

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        return match ($action) {
            Action::Create => $this->create(),
            Action::Duplicate => $this->import(),
            default => throw new ImproperActionException('Invalid action for links create.'),
        };
    }

    /**
     * Set the direction of the link to the target, as seen from the entity.
     * The outgoing direction is stored on the entity and the incoming one on the target: changing the incoming one requires write access to the target.
     * The state is absolute and the missing direction is added before the other one is removed, in one transaction:
     * requests from outdated pages (e.g. both sides of a bidirectional link set to outgoing) cannot remove the link.
     * Removing a link entirely is done with DELETE.
     */
    #[Override]
    public function patch(Action $action, array $params): array
    {
        if ($action !== Action::Update) {
            throw new ImproperActionException('Invalid action for links update.');
        }
        if ($this->id === null) {
            throw new ImproperActionException('No id was set!');
        }
        // creating it would silently do nothing: refuse it rather than report a direction for a link that does not exist
        if ($this->Entity->id === $this->id && $this->Entity->entityType === $this->getTargetType()) {
            throw new ImproperActionException('An entity cannot be linked to itself.');
        }
        $directionality = LinkDirectionality::tryFrom(Guard::getNonEmptyStringValueOfRequiredParam('directionality', $params))
            ?? throw new ImproperActionException('Invalid directionality: use outgoing, incoming or bidirectional.');
        $Reverse = $this->getReverseLinks();
        if ($Reverse === null && $directionality !== LinkDirectionality::Outgoing) {
            throw new ImproperActionException('A template cannot be linked to: its links can only be outgoing.');
        }
        $wantOutgoing = $directionality !== LinkDirectionality::Incoming;
        $wantIncoming = $directionality !== LinkDirectionality::Outgoing;

        $this->Db->transaction(function () use ($wantOutgoing, $wantIncoming, $Reverse): void {
            if ($wantOutgoing) {
                $this->setRowPresence(true);
            }
            if ($wantIncoming) {
                $Reverse?->setRowPresence(true);
            }
            if (!$wantOutgoing) {
                $this->setRowPresence(false);
            }
            if (!$wantIncoming) {
                $Reverse?->setRowPresence(false);
            }
        });
        return array('directionality' => $directionality->value);
    }

    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        if (!$recursive) {
            return $this->destroyOutgoing();
        }
        if ($this->id === null) {
            throw new ImproperActionException('No id was set!');
        }
        $Reverse = $this->getReverseLinks()
            ?? throw new ImproperActionException('A template cannot be linked to: its links can only be outgoing.');

        return $this->Db->transaction(function () use ($Reverse): bool {
            // Always check both permissions, even if one direction is already absent.
            $outgoing = $this->destroyOutgoing();
            $incoming = $Reverse->destroyOutgoing();
            return $outgoing || $incoming;
        });
    }

    public function isSelfLinkViaMetadata(string $extraFieldKey, string $targetId): bool
    {
        // get the extra field type for the given key
        // build json path to field type
        $jsonPath = sprintf(
            '$.%s.%s.type',
            MetadataEnum::ExtraFields->value,
            json_encode($extraFieldKey, JSON_THROW_ON_ERROR)
        );
        $sql = sprintf(
            'SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, :json_path)) FROM %s WHERE id = :id',
            $this->Entity->entityType->value,
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':json_path', $jsonPath);
        $req->bindParam(':id', $this->Entity->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        $extraFieldType = $req->fetchColumn();

        return $this->Entity->entityType->value === $extraFieldType
            && $this->Entity->id === intval($targetId);
    }

    public function create(): int
    {
        return $this->insertLinkToEntity(true);
    }

    public function createForImport(): int
    {
        return $this->insertLinkToEntity(false);
    }

    abstract protected function getTargetType(): EntityType;

    abstract protected function getCatTable(): string;

    abstract protected function getStatusTable(): string;

    abstract protected function getTable(): string;

    abstract protected function getOtherImportTypeTable(): string;

    abstract protected function getRelatedTable(): string;

    abstract protected function getTemplateTable(): string;

    abstract protected function getImportTargetTable(): string;

    abstract protected function getOtherImportTargetTable(): string;

    private function destroyOutgoing(): bool
    {
        $this->Entity->canOrExplode(AccessType::Write);

        $sql = 'DELETE FROM ' . $this->getTable() . ' WHERE link_id = :link_id AND item_id = :item_id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':link_id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':item_id', $this->Entity->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        $deleted = $req->rowCount() > 0;
        if ($deleted) {
            $this->createChangelog(Action::Destroy);
            $this->Entity->touch();
        }
        return $deleted;
    }

    private function insertLinkToEntity(bool $createChangelog): int
    {
        $this->Entity->canOrExplode(AccessType::Write);
        // don't insert a link to the same entity, make sure we check for the type too
        if ($this->Entity->id === $this->id && $this->Entity->entityType === $this->getTargetType()) {
            return 0;
        }
        // this will throw exception if we don't have read access to target entity
        $this->getTargetType()->toInstance($this->Entity->Users, $this->id);

        // use IGNORE to avoid failure due to a key constraint violations
        $sql = 'INSERT IGNORE INTO ' . $this->getTable() . ' (item_id, link_id) VALUES(:item_id, :link_id)';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':item_id', $this->Entity->id, PDO::PARAM_INT);
        $req->bindParam(':link_id', $this->id, PDO::PARAM_INT);

        $res = $this->Db->execute($req);
        if ($res && $req->rowCount() > 0) {
            if ($createChangelog) {
                $this->createChangelog();
            }
            $this->Entity->touch();
        }
        return $this->id;
    }

    // returns title of the new link
    /**
     * The links of the target to the entity, where its incoming links are stored
     * Null for a template: it cannot be the target of a link
     */
    private function getReverseLinks(): ?self
    {
        if ($this->Entity instanceof Templates || $this->Entity instanceof ItemsTypes) {
            return null;
        }
        // throws if the target cannot be read
        $Target = $this->getTargetType()->toInstance($this->Entity->Users, $this->id);
        return match ($this->Entity->entityType) {
            EntityType::Experiments => LinksFactory::getExperimentsLinks($Target, $this->Entity->id),
            default => LinksFactory::getItemsLinks($Target, $this->Entity->id),
        };
    }

    /**
     * Add or remove the row of this link, only if needed: an unchanged row does not require write access
     */
    private function setRowPresence(bool $present): void
    {
        // lock the row (or its gap) until the end of the transaction, for concurrent changes of the same link
        $req = $this->Db->prepare('SELECT COUNT(*) FROM ' . $this->getTable() . ' WHERE item_id = :item_id AND link_id = :link_id FOR UPDATE');
        $req->bindParam(':item_id', $this->Entity->id, PDO::PARAM_INT);
        $req->bindParam(':link_id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        if (((int) $req->fetchColumn() > 0) === $present) {
            return;
        }
        if ($present) {
            $this->create();
            return;
        }
        $this->destroy();
    }

    private function getTargetTitle(): string
    {
        $sql = 'SELECT title FROM ' . $this->getTargetType()->value . ' WHERE id = :id LIMIT 1';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        $res = $this->Db->fetch($req);
        return $res['title'];
    }

    // create Changelog with link to the entity. Message is different when it's a link removal
    private function createChangelog(Action $action = Action::Add): void
    {
        $verb = $action === Action::Destroy ? _('Removed') : _('Added');
        try {
            $this->getTargetType()->toInstance($this->Entity->Users, $this->id);
            $anchor = sprintf(
                '<a href="%1$s">%2$s</a>',
                Tools::eLabHtmlspecialchars(sprintf('/%s?mode=view&id=%d', $this->getTargetType()->toPage(), $this->id ?? 0)),
                Tools::eLabHtmlspecialchars($this->getTargetTitle())
            );
        } catch (ForbiddenException | ResourceNotFoundException) {
            $anchor = '';
        }
        $Changelog = new Changelog($this->Entity);
        $Changelog->create(new ContentParams(
            'links',
            sprintf(_('%s link to %s: %s'), $verb, $this->getTargetType()->toGenre(), $anchor)
        ));
    }

    // On duplicate of an entity, copy its links (experiments, resources) into the new entity
    private function import(): int
    {
        $this->Entity->canOrExplode(AccessType::Write);

        $tableTypes = array(
            // same entity type: exp2exp, res2res
            'same-entity' => array(
                'table' => $this->getTable(),
                'import-target' => $this->getImportTargetTable(),
            ),
            // other entity type: exp2res, res2exp
            'other-entity' => array(
                'table' => $this->getOtherImportTypeTable(),
                'import-target' => $this->getOtherImportTargetTable(),
            ),
        );

        $res = array();
        foreach ($tableTypes as $tables) {
            // the :item_id of the SELECT will be the same for all rows: our current entity id
            // use IGNORE to avoid failure due to a key constraint violations
            $sql = sprintf(
                'INSERT IGNORE INTO %s (item_id, link_id)
                    SELECT :item_id, link_id
                    FROM %s
                    WHERE item_id = :link_id',
                $tables['table'],
                $tables['import-target'],
            );
            $req = $this->Db->prepare($sql);
            $req->bindParam(':item_id', $this->Entity->id, PDO::PARAM_INT);
            $req->bindParam(':link_id', $this->id, PDO::PARAM_INT);

            $res[] = $this->Db->execute($req);
        }

        return (int) array_all($res, fn($v) => $v);
    }

    // Yes, the boolean is code smell, but it avoids a lot of code duplication
    private function getSqlQuery(bool $related = false): string
    {
        return sprintf(
            'SELECT entity.id AS entityid,
                    entity.title,
                    entity.custom_id,
                    %8$s
                    entity.state AS link_state,
                    %1$s
                    "%2$s" AS page,
                    "%3$s" AS type,
                    categoryt.id AS category_id,
                    categoryt.title AS category_title,
                    categoryt.color AS category_color,
                    categoryt.color_fg AS category_color_fg,
                    statust.id AS status_id,
                    statust.title AS status_title,
                    statust.color AS status_color
                FROM %4$s as entity_links
                LEFT JOIN %3$s AS entity
                    ON (entity_links.%9$s_id = entity.id)
                LEFT JOIN %5$s AS categoryt
                    ON (entity.category = categoryt.id)
                LEFT JOIN %6$s AS statust
                    ON (entity.status = statust.id)
                LEFT JOIN users
                    ON (users.userid = entity.userid)
                LEFT JOIN users2teams
                    ON (users2teams.users_id = users.userid
                        AND users2teams.teams_id = :team_id)
                WHERE entity_links.%10$s_id = :id
                    AND entity.state IN (:state_normal, :state_archived)
                %7$s
                ORDER by categoryt.title ASC, entity.date ASC, entity.title ASC',
            $this instanceof AbstractItemsLinks
                ? 'entity.is_bookable,'
                : '',
            $this->getTargetType()->toPage(),
            $this->getTargetType()->value,
            $related
                ? $this->getRelatedTable()
                : $this->getTable(),
            $this->getCatTable(),
            $this->getStatusTable(),
            // deleted entries are already excluded by the state condition
            (new EntitySqlBuilder($this->Entity))->getCanFilter('canread', false),
            $related
                ? ''
                : 'entity.elabid,',
            $related
                ? 'item'
                : 'link',
            $related
                ? 'link'
                : 'item',
        );
    }

    private function prepareBindExecuteFetch(string $sql): array
    {
        $req = $this->Db->prepare($sql);
        $req->bindValue(':team_id', $this->Entity->Users->getTeam(), PDO::PARAM_INT);
        $req->bindParam(':id', $this->Entity->id, PDO::PARAM_INT);
        $req->bindValue(':state_normal', State::Normal->value, PDO::PARAM_INT);
        $req->bindValue(':state_archived', State::Archived->value, PDO::PARAM_INT);
        $req->bindParam(':userid', $this->Entity->Users->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);

        return $req->fetchAll();
    }
}
