<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use DateTimeImmutable;
use Elabftw\Elabftw\Permissions;
use Elabftw\Elabftw\Tools;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\BookingApprovalStatus;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\FilterableColumn;
use Elabftw\Enums\AccessType;
use Elabftw\Enums\Scope;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Links\Items2ItemsLinks;
use Elabftw\Params\DisplayParams;
use Elabftw\Services\BookingApproval;
use Elabftw\Services\Check;
use Elabftw\Services\Filter;
use Elabftw\Traits\InsertTagsTrait;
use PDO;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Override;
use Throwable;

use function _;
use function array_key_exists;
use function json_decode;
use function sort;
use function usort;
use function array_map;
use function array_values;
use function is_array;
use function is_numeric;
use function is_string;

/**
 * All about the database items
 */
final class Items extends AbstractConcreteEntity
{
    use InsertTagsTrait;

    protected const string FORCE_TEMPLATE_KEY = 'force_res_tpl';

    public EntityType $entityType = EntityType::Items;

    #[Override]
    public function readOne(): array
    {
        $this->entityData = parent::readOne();
        $this->decodeBookingSettings($this->entityData);
        return $this->entityData;
    }

    #[Override]
    public function readShow(QueryParamsInterface $displayParams, bool $extended = false, string $can = 'canread'): array
    {
        $items = parent::readShow($displayParams, $extended, $can);
        // decodeBookingSettings() works by reference and returns void: it cannot be used as an array_map() callback
        foreach ($items as &$item) {
            $this->decodeBookingSettings($item);
        }
        unset($item);
        return $items;
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $hasApproval = isset($params['requires_booking_approval']);
        $hasHours = array_key_exists('booking_hours', $params);
        if ($action !== Action::Update || (!$hasApproval && !$hasHours)) {
            return parent::patch($action, $params);
        }
        $this->canOrExplode(AccessType::Write);
        $this->ExclusiveEditMode->canPatchOrExplode($action);
        $bookingHours = $hasHours ? Check::bookingHours($params['booking_hours']) : array();
        $approval = $hasApproval ? $this->getApprovalSettings($params) : null;
        unset($params['requires_booking_approval'], $params['approvers'], $params['booking_hours'], $params['action']);

        // Save all the booking settings together or roll back all of them.
        $this->Db->beginTransaction();
        try {
            if ($approval !== null) {
                new BookingApproval($this->Users)->updateSettings($this, ...$approval);
            }
            if ($hasHours) {
                $this->replaceBookingHours($bookingHours);
            }
            if ($params) {
                parent::patch($action, $params);
            }
            $this->Db->commit();
        } catch (Throwable $e) {
            $this->Db->rollBack();
            throw $e;
        }
        return $this->readOne();
    }

    #[Override]
    public function create(
        ?string $title = null,
        ?string $body = null,
        ?DateTimeImmutable $date = null,
        BasePermissions $canreadBase = BasePermissions::Team,
        BasePermissions $canwriteBase = BasePermissions::User,
        string $canread = self::EMPTY_CAN_JSON,
        string $canwrite = self::EMPTY_CAN_JSON,
        bool $canreadIsImmutable = false,
        bool $canwriteIsImmutable = false,
        array $tags = array(),
        ?int $category = null,
        ?int $status = null,
        ?int $customId = null,
        ?string $metadata = null,
        BinaryValue $hideMainText = BinaryValue::False,
        int $rating = 0,
        BodyContentType $contentType = BodyContentType::Html,
        ?EntityType $createdFromType = null,
        ?int $createdFromId = null,
        // specific to Items
        string $canbook = self::EMPTY_CAN_JSON,
        BasePermissions $canbookBase = BasePermissions::Team,
        BinaryValue $isBookable = BinaryValue::False,
    ): int {
        $title = Filter::title($title ?? _('Untitled'));
        $date ??= new DateTimeImmutable();
        $body = $contentType === BodyContentType::Markdown
            ? Filter::bodyMarkdown($body)
            : Filter::body($body);
        if (empty($body)) {
            $body = null;
        }
        // figure out the custom id
        $customId ??= $this->getNextCustomId($category);

        $sql = 'INSERT INTO items(team, title, date, status, body, userid, category, elabid, canread_base, canwrite_base, canbook_base, canread, canwrite, canread_is_immutable, canwrite_is_immutable, canbook, metadata, custom_id, content_type, rating, hide_main_text, created_from_type, created_from_id, is_bookable)
            VALUES(:team, :title, :date, :status, :body, :userid, :category, :elabid, :canread_base, :canwrite_base, :canbook_base, :canread, :canwrite, :canread_is_immutable, :canwrite_is_immutable, :canbook, :metadata, :custom_id, :content_type, :rating, :hide_main_text, :created_from_type, :created_from_id, :is_bookable)';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':team', $this->Users->team, PDO::PARAM_INT);
        $req->bindParam(':title', $title);
        $req->bindValue(':date', $date->format('Y-m-d'));
        $req->bindParam(':status', $status);
        $req->bindParam(':body', $body);
        $req->bindParam(':userid', $this->Users->userid, PDO::PARAM_INT);
        $req->bindParam(':category', $category, PDO::PARAM_INT);
        $req->bindValue(':elabid', Tools::generateElabid());
        $req->bindValue(':canread_base', $canreadBase->value, PDO::PARAM_INT);
        $req->bindValue(':canwrite_base', $canwriteBase->value, PDO::PARAM_INT);
        $req->bindValue(':canbook_base', $canbookBase->value, PDO::PARAM_INT);
        $req->bindParam(':canread', $canread);
        $req->bindParam(':canwrite', $canwrite);
        $req->bindParam(':canread_is_immutable', $canreadIsImmutable, PDO::PARAM_INT);
        $req->bindParam(':canwrite_is_immutable', $canwriteIsImmutable, PDO::PARAM_INT);
        $req->bindParam(':canbook', $canbook);
        $req->bindParam(':metadata', $metadata);
        $req->bindParam(':custom_id', $customId, PDO::PARAM_INT);
        $req->bindValue(':content_type', $contentType->value, PDO::PARAM_INT);
        $req->bindParam(':rating', $rating, PDO::PARAM_INT);
        $req->bindValue(':hide_main_text', $hideMainText->value, PDO::PARAM_INT);
        $req->bindValue(':is_bookable', $isBookable->value, PDO::PARAM_INT);
        $this->Db->bindNullableInt($req, ':created_from_type', $createdFromType?->toInt());
        $this->Db->bindNullableInt($req, ':created_from_id', $createdFromId);
        $this->Db->execute($req);
        $newId = $this->Db->lastInsertId();

        $this->insertTags($tags, $newId);
        $this->addCreationToChangelog($newId, $createdFromType, $createdFromId);

        return $newId;
    }

    /**
     * Get all items with is_bookable that we can read
     */
    public function readBookable(?Scope $scope = null, ?InputBag $query = null): array
    {
        $query ??= Request::createFromGlobals()->query;
        if ($scope !== null) {
            $query->set('scope', $scope->value);
        }
        $DisplayParams = new DisplayParams($this->Users, EntityType::Items, $query);
        // we only want the bookable type of items
        $DisplayParams->appendFilterSql(FilterableColumn::Bookable, 1);
        // filter on the canbook or canread depending on query param
        if ($query->has('canbook')) {
            return $this->readShow($DisplayParams, true, 'canbook');
        }
        return $this->readShow($DisplayParams, true);
    }

    /**
     * The next bookings shown on the page of the resource, with the ones of other resources bound to it
     * A recurring booking is one row: its next occurrence and the number of occurrences left
     */
    public function readUpcomingBookings(int $limit = 50): array
    {
        $sql = 'SELECT MIN(start) AS start, item, recurrence_frequency, recurrence_interval, COUNT(id) AS occurrences
            FROM team_events
            WHERE (item = :id OR item_link = :link_id) AND start > NOW() AND approval_status != :rejected
            GROUP BY COALESCE(recurrence_id, id), item, recurrence_frequency, recurrence_interval
            ORDER BY MIN(start)
            LIMIT :limit';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':link_id', $this->id, PDO::PARAM_INT);
        $req->bindValue(':rejected', BookingApprovalStatus::Rejected->value, PDO::PARAM_INT);
        $req->bindParam(':limit', $limit, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    public function canBook(): bool
    {
        $Permissions = new Permissions($this->Users, $this->entityData);
        return $Permissions->forEntity()->book;
    }

    public function canBookInPast(): bool
    {
        return $this->Users->isAdmin || (bool) $this->entityData['book_users_can_in_past'];
    }

    #[Override]
    public function duplicate(bool $copyFiles = false, bool $linkToOriginal = false): int
    {
        $this->canOrExplode(AccessType::Read);

        $newId = $this->copyEntityFrom(
            sourceEntity: $this,
            title: $this->entityData['title'] . ' I',
            copyFiles: $copyFiles,
            overrideCreateParams: array(
                'canbook' => $this->entityData['canbook'],
                'canbookBase' => BasePermissions::from($this->entityData['canbook_base']),
                'isBookable' => BinaryValue::from($this->entityData['is_bookable']),
            ),
        );

        if ($linkToOriginal) {
            $fresh = new self($this->Users, $newId);
            $ItemsLinks = new Items2ItemsLinks($fresh);
            $ItemsLinks->setId($this->id);
            $ItemsLinks->postAction(Action::Create, array());
        }

        return $newId;
    }

    #[Override]
    // get users who booked current item in the 4 surrounding months
    protected function getSurroundingBookers(): array
    {
        // save a sql query if the resource is not bookable
        if (!$this->entityData['is_bookable']) {
            return array();
        }
        // Note: here we select past and future bookers but skip the ones that are archived in all teams
        $sql = 'SELECT DISTINCT
                u.email,
                CONCAT(u.firstname, " ", u.lastname) AS fullname
            FROM team_events tev
            JOIN users u
              ON u.userid = tev.userid
            LEFT JOIN (
                SELECT users_id, MIN(is_archived) AS all_archived
                FROM users2teams
                GROUP BY users_id
            ) ut
              ON ut.users_id = u.userid
            WHERE tev.item = :itemid
              AND tev.start BETWEEN DATE_SUB(NOW(), INTERVAL 4 MONTH)
                              AND DATE_ADD(NOW(), INTERVAL 4 MONTH)
              AND u.validated = 1
              AND COALESCE(ut.all_archived, 0) = 0';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':itemid', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    #[Override]
    protected function getCreatePermissionKey(): string
    {
        return 'users_canwrite_resources';
    }

    /**
     * Validate the approval settings sent with a patch
     *
     * @return array{bool, list<int>} whether a booking requires an approval, and the user ids of the approvers
     */
    private function getApprovalSettings(array $params): array
    {
        $requiresApproval = is_numeric($params['requires_booking_approval'])
            ? BinaryValue::tryFrom((int) $params['requires_booking_approval'])
            : null;
        if ($requiresApproval === null) {
            throw new ImproperActionException('Invalid requires_booking_approval value.');
        }
        $approvers = $params['approvers'] ?? array();
        if (!is_array($approvers)) {
            throw new ImproperActionException('Invalid approvers value.');
        }
        $approvers = array_map(
            static fn(mixed $userid): int => is_numeric($userid) && (int) $userid > 0
                ? (int) $userid
                : throw new ImproperActionException('Invalid approver id.'),
            array_values($approvers),
        );
        return array($requiresApproval->toBoolean(), $approvers);
    }

    /**
     * Replace the time slots during which the resource can be booked
     *
     * @param list<array{day: int, start: string, end: string}> $slots as returned by Check::bookingHours()
     */
    private function replaceBookingHours(array $slots): void
    {
        $req = $this->Db->prepare('DELETE FROM items_booking_hours WHERE entity_id = :id');
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        $req = $this->Db->prepare('INSERT INTO items_booking_hours (entity_id, weekday, start_time, end_time) VALUES (:id, :weekday, :start_time, :end_time)');
        foreach ($slots as $slot) {
            $req->bindParam(':id', $this->id, PDO::PARAM_INT);
            $req->bindValue(':weekday', $slot['day'], PDO::PARAM_INT);
            $req->bindValue(':start_time', $slot['start']);
            $req->bindValue(':end_time', $slot['end']);
            $this->Db->execute($req);
        }
    }

    /** Approvers and booking hours are read as JSON arrays. See EntitySqlBuilder::teamEvents() */
    private function decodeBookingSettings(array &$item): void
    {
        if (isset($item['approvers']) && is_string($item['approvers'])) {
            $item['approvers'] = json_decode($item['approvers'], true, flags: JSON_THROW_ON_ERROR);
            sort($item['approvers'], SORT_NUMERIC);
        }
        if (isset($item['booking_hours']) && is_string($item['booking_hours'])) {
            $item['booking_hours'] = json_decode($item['booking_hours'], true, flags: JSON_THROW_ON_ERROR);
            // JSON_ARRAYAGG() cannot be ordered
            usort($item['booking_hours'], static fn(array $a, array $b): int => array($a['day'], $a['start']) <=> array($b['day'], $b['start']));
        }
    }
}
