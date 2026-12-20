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

use DateInterval;
use DateTime;
use DateTimeImmutable;
use Elabftw\Elabftw\EntitySqlBuilder;
use Elabftw\Elabftw\Tools;
use Elabftw\Enums\Action;
use Elabftw\Enums\BookingApprovalStatus;
use Elabftw\Enums\Scope;
use Elabftw\Enums\Weekday;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Notifications\BookingApprovalUpdated;
use Elabftw\Models\Notifications\EventDeleted;
use Elabftw\Models\Users\Users;
use Elabftw\Services\BookingApproval;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamsHelper;
use Elabftw\Traits\EntityTrait;
use Override;
use PDO;
use Throwable;

use function preg_replace;
use function ksort;
use function _;
use function array_filter;
use function array_key_exists;
use function array_pop;
use function array_map;
use function array_unique;
use function count;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function sort;
use function sprintf;
use function str_replace;
use function trim;
use function usort;
use function array_values;
use function date;
use function array_column;
use function array_diff;
use function explode;

/**
 * All about the team's scheduler
 */
final class Scheduler extends AbstractRest
{
    use EntityTrait;

    public const string EVENT_START = '2012-12-31 00:00:00';

    public const string EVENT_END = '2037-12-31 00:00:00';

    public const int MAX_RECURRENCE_OCCURRENCES = 100;

    private const string DATETIME_FORMAT = 'Y-m-d H:i:s';

    private const int GRACE_PERIOD_MINUTES = 5;

    private const int MAX_RECURRENCE_INTERVAL = 365;

    private const int MAX_RECURRENCE_SPAN_YEARS = 10;

    public Items $Items;

    public readonly EventsRecurrence $EventsRecurrence;

    private string $start = self::EVENT_START;

    private string $end = self::EVENT_END;

    private array $filterSqlParts = array();

    private array $filterBindings = array();

    public function __construct(
        AbstractEntity $Items,
        ?int $id = null,
        ?string $start = null,
        ?string $end = null,
    ) {
        if (!$Items instanceof Items) {
            throw new ImproperActionException('Scheduler can only work with resources (items).');
        }
        $this->Items = $Items;
        parent::__construct();
        $this->setId($id);
        if ($start !== null) {
            $this->start = $start;
        }
        if ($end !== null) {
            $this->end = $end;
        }
        $this->EventsRecurrence = new EventsRecurrence($this);
    }

    #[Override]
    public function getApiPath(): string
    {
        // We don't use team.php?item= because the id will be the id of the event upon creation
        return 'api/v2/event/';
    }

    /**
     * Add an event for an item in the team
     * No other action than Create
     * Date format: 'Y-m-d H:i:s' (self::DATETIME_FORMAT) instead of DateTime::ATOM to comply with MySql format
     * e.g., 2016-07-22 13:37:00
     * reqBody :
     * - ?title
     * - start
     * - end
     */
    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        if ($this->Items->id === null) {
            throw new ImproperActionException('An item id is needed.');
        }
        if (!$this->Items->canBook()) {
            throw new ImproperActionException(_('You do not have the permission to book this entry.'));
        }
        $start = $this->normalizeDate($reqBody['start']);
        $end = $this->normalizeDate($reqBody['end'], true);

        // users won't be able to create an entry in the past
        $this->isFutureOrExplode(DateTime::createFromFormat(self::DATETIME_FORMAT, $start));

        $start = $this->adjustMidnight($start);
        $recurrence = $reqBody['recurrence'] ?? null;
        $occurrences = $this->generateOccurrences($start, $end, $recurrence);
        $recurrenceId = $recurrence === null ? null : Tools::getUuidv4();
        $recurrenceFrequency = is_array($recurrence) ? (string) ($recurrence['frequency'] ?? '') : null;
        $recurrenceInterval = is_array($recurrence) ? (int) ($recurrence['interval'] ?? 0) : null;
        // Store a normalized rule so the API and UI can describe the whole original recurrence
        // Allows for 'This event occurs once every X days and ends by X/X/X"
        $recurrenceRule = null;
        if (is_array($recurrence)) {
            $recurrenceRule = array(
                'frequency' => $recurrenceFrequency,
                'interval' => $recurrenceInterval,
            );
            if ($recurrenceFrequency === 'weekly') {
                $startWeekday = (int) $this->formatDate($start)->format('N');
                $recurrenceRule['weekdays'] = $this->getRecurrenceWeekdays($recurrence, $startWeekday);
            }
            if (array_key_exists('count', $recurrence)) {
                $recurrenceRule['count'] = (int) $recurrence['count'];
            } else {
                $recurrenceRule['until'] = (string) $recurrence['until'];
            }
        }
        // Validate the complete set before inserting anything so recurring creation is all-or-nothing
        $this->Db->beginTransaction();
        try {
            // Serialize concurrent booking attempts for the same resource.
            $this->lockItemForBooking();
            foreach ($occurrences as $occurrence) {
                $this->checkConstraints($occurrence['start'], $occurrence['end'], includeOccurrence: $recurrenceId !== null);
            }
            $this->checkCandidateOverlaps($occurrences);
            $this->checkMaxSlots(count($occurrences));
            $requesterId = $this->Items->Users->userData['userid'];
            $approval = new BookingApproval($this->Items->Users);
            $status = $approval->initialStatus($this->Items->id, (bool) $this->Items->entityData['requires_booking_approval'], $requesterId);
            $selfApproved = $status === BookingApprovalStatus::Approved;

            $sql = 'INSERT INTO team_events(team, item, start, end, userid, title, recurrence_id, recurrence_index, recurrence_frequency, recurrence_interval, recurrence_rule, approval_status, approved_by, approved_at)
                VALUES(:team, :item, :start, :end, :userid, :title, :recurrence_id, :recurrence_index, :recurrence_frequency, :recurrence_interval, :recurrence_rule, :approval_status, :approved_by, :approved_at)';
            $req = $this->Db->prepare($sql);
            $req->bindParam(':team', $this->Items->Users->userData['team'], PDO::PARAM_INT);
            $req->bindParam(':item', $this->Items->id, PDO::PARAM_INT);
            $req->bindValue(':title', $this->filterTitle($reqBody['title'] ?? ''));
            $req->bindParam(':userid', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
            $req->bindValue(':approval_status', $status->value, PDO::PARAM_INT);
            $req->bindValue(':approved_by', $selfApproved ? $requesterId : null, $selfApproved ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $req->bindValue(':approved_at', $selfApproved ? date('Y-m-d H:i:s') : null, $selfApproved ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $req->bindValue(':recurrence_id', $recurrenceId, $recurrenceId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $req->bindValue(':recurrence_frequency', $recurrenceFrequency, $recurrenceId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $req->bindValue(':recurrence_interval', $recurrenceInterval, $recurrenceId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $req->bindValue(
                ':recurrence_rule',
                $recurrenceRule === null ? null : json_encode($recurrenceRule, JSON_THROW_ON_ERROR),
                $recurrenceId === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
            );
            // Reuse one prepared statement and return the id of the first occurrence
            $eventId = 0;
            foreach (array_values($occurrences) as $index => $occurrence) {
                $req->bindValue(':start', $occurrence['start']);
                $req->bindValue(':end', $occurrence['end']);
                $req->bindValue(':recurrence_index', $recurrenceId === null ? null : $index + 1, $recurrenceId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $this->Db->execute($req);
                $eventId = $eventId ?: $this->Db->lastInsertId();
            }
            $approval->notifySubmission(
                $this->Items->entityData,
                $eventId,
                $occurrences,
                $recurrenceId,
                $status,
            );
            $this->Db->commit();
            return $eventId;
        } catch (Throwable $e) {
            $this->Db->rollback();
            throw $e;
        }
    }

    /**
     * Read info from an event id or read the events from an item
     * The api controller doesn't know what kind of read we want
     */
    #[Override]
    public function readOne(?QueryParamsInterface $queryParams = null): array
    {
        if ($this->id !== null) {
            return $this->readOneEvent();
        }
        return $this->read($queryParams);
    }

    /**
     * Return an array with events for all items of the team
     */
    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null, bool $maskPending = true): array
    {
        $this->filterSqlParts = array();
        $this->filterBindings = array();
        $query = $queryParams?->getQuery();
        $statuses = $query?->getString('approval_status') ?? '';
        if ($statuses !== '' && array_diff(explode(',', $statuses), array_column(BookingApprovalStatus::cases(), 'value'))) {
            throw new ImproperActionException('Invalid approval_status filter.');
        }
        $userid = $query?->getInt('userid') ?? 0;
        $approver = $query?->getInt('approver') ?? 0;
        $isRequestList = $statuses !== '' || $userid > 0 || $approver > 0;
        // By default exclude rejected bookings from the calendar.
        $this->filterSqlParts[] = 'AND team_events.approval_status IN (' . ($statuses !== '' ? $statuses : BookingApprovalStatus::slotBlockingSqlList()) . ')';
        $this->appendFilterSql('team_events.userid', 'booking_userid', $userid);
        if ($approver > 0) {
            $this->filterBindings['approver'] = $approver;
        }
        $itemParams = $query?->all('items') ?? array();
        if ($query !== null) {
            $this->appendFilterSql('items.category', 'category', $query->getInt('category'));
            $this->appendFilterSql('team_events.userid', 'ownerid', $query->getInt('eventOwner'));
            $this->appendItemsIdsToSql(array_filter(array_map('intval', $itemParams)));
        }
        // if an item is selected, we force the events scope to 'Everything'
        $scopeInt = (int) ($itemParams[0] ?? 0) > 0 ? Scope::Everything->value
            : ($this->Items->Users->userData['scope_events'] ?? Scope::Everything->value);
        // Explicit booking filters bypass the saved scheduler scope.
        if (!$isRequestList && $scopeInt === Scope::User->value) {
            $this->appendFilterSql('team_events.userid', 'scope_userid', $this->Items->Users->userData['userid']);
        } elseif (!$isRequestList && $scopeInt === Scope::Team->value) {
            $this->appendFilterSql('team_events.team', 'team', $this->Items->Users->userData['team']);
        }

        $builder = new EntitySqlBuilder($this->Items);
        // Approvers can be any user of the instance: they must see the bookings of the resources they approve,
        // even without read access to these resources, or they could never decide on them.
        $canReadFilter = str_replace('entity.', 'items.', $builder->getCanFilter('canread'));
        $canReadExpr = trim(preg_replace('/^\s*AND\s*/', '', $canReadFilter, 1) ?? '');
        $this->filterSqlParts[] = $canReadExpr === ''
            ? ''
            : sprintf('AND ((%s) OR requester_approver.userid IS NOT NULL)', $canReadExpr);
        $this->filterBindings['userid'] = $this->Items->Users->userData['userid']; // needed for :userid in builder SQL
        $this->filterBindings['team'] = $this->Items->Users->userData['team']; // same

        // 'canbook' boolean to display events that user can read but not book
        $canBookFilter = str_replace('entity.', 'items.', $builder->getCanFilter('canbook'));
        $canBookExpr = trim(preg_replace('/^\s*AND\s*/', '', $canBookFilter, 1) ?? '');
        if ($canBookExpr === '') {
            $canBookExpr = '0';
        }
        $boundSelects = $this->getBoundSelects();
        // the title of the event is title + Firstname Lastname of the user who booked it
        $sql = sprintf(
            "SELECT
                team_events.id,
                team_events.team,
                teams.name AS team_name,
                team_events.title AS title_only,
                team_events.start,
                team_events.end,
                team_events.userid,
                team_events.created_at,
                team_events.modified_at,
                team_events.approval_status,
                team_events.approved_by,
                team_events.approved_at,
                CASE WHEN team_events.userid = :requester THEN team_events.approval_comment ELSE NULL END AS approval_comment,
                team_events.recurrence_id,
                team_events.recurrence_index,
                team_events.recurrence_frequency,
                team_events.recurrence_interval,
                team_events.recurrence_rule,
                TIMESTAMPDIFF(MINUTE, team_events.start, team_events.end) AS event_duration_minutes,
                CONCAT(u.firstname, ' ', u.lastname) AS fullname,
                CONCAT('[', items.title, '] ', team_events.title, ' (', u.firstname, ' ', u.lastname, ')') AS title,
                items.title AS item_title,
                items.book_is_cancellable,
                items.booking_hourly_rate_notax,
                items.booking_hourly_rate_tax,
                (items.booking_hourly_rate_notax * TIMESTAMPDIFF(MINUTE, team_events.start, team_events.end)) / 60.0 AS booking_cost_notax,
                (items.booking_hourly_rate_tax * TIMESTAMPDIFF(MINUTE, team_events.start, team_events.end)) / 60.0 AS booking_cost_tax,
                COALESCE(NULLIF(CONCAT('#', items_categories.color), '#'), '#0c58ab') AS color,
                items_categories.title AS items_category_title,
                %s,
                items.category AS items_category,
                items.id AS items_id,
                %s,
                CASE WHEN %s THEN 1 ELSE 0 END AS canbook,
                CASE WHEN team_events.approval_status = :pending_status
                    AND requester_approver.userid IS NOT NULL THEN 1 ELSE 0 END AS canapprove
            FROM team_events
            LEFT JOIN teams ON (team_events.team = teams.id)
            LEFT JOIN experiments ON (team_events.experiment = experiments.id)
            LEFT JOIN items ON (team_events.item = items.id)
            LEFT JOIN items AS items_linkt ON (team_events.item_link = items_linkt.id)
            LEFT JOIN items_categories ON (items.category = items_categories.id)
            LEFT JOIN users AS u ON (team_events.userid = u.userid)
            LEFT JOIN users2teams ON (users2teams.users_id = items.userid AND users2teams.teams_id = :team)
            LEFT JOIN items_booking_approvers AS requester_approver ON (requester_approver.entity_id = items.id AND requester_approver.userid = :requester_approver)
            %s
            WHERE 1 = 1
                AND team_events.start <= :end
                AND team_events.end >= :start
                %s",
            $boundSelects['experiment'],
            $boundSelects['item_link'],
            $canBookExpr,
            $approver > 0 ? 'INNER JOIN items_booking_approvers AS requested_approver ON (requested_approver.entity_id = items.id AND requested_approver.userid = :approver)' : '',
            implode(' ', $this->filterSqlParts)
        );
        $req = $this->Db->prepare($sql);
        $allDates = $isRequestList && $query !== null && !$query->has('start') && !$query->has('end');
        $req->bindValue(':start', $allDates ? '1000-01-01 00:00:00' : $this->normalizeDate($this->start));
        $req->bindValue(':end', $allDates ? '9999-12-31 23:59:59' : $this->normalizeDate($this->end, true));
        $req->bindValue(':requester', $this->Items->Users->userid, PDO::PARAM_INT);
        $req->bindValue(':requester_approver', $this->Items->Users->userid, PDO::PARAM_INT);
        $req->bindValue(':pending_status', BookingApprovalStatus::Pending->value, PDO::PARAM_INT);
        foreach ($this->filterBindings as $param => $value) {
            $req->bindValue(":$param", $value, PDO::PARAM_INT);
        }
        $this->Db->execute($req);
        $events = array_map(
            fn(array $event): array => $this->decodeRecurrenceRule($event),
            $req->fetchAll(),
        );
        // Pending reservations are non-interactive ghost events in the calendar.
        if (!$isRequestList && $maskPending) {
            foreach ($events as &$event) {
                if ((int) $event['approval_status'] === BookingApprovalStatus::Pending->value) {
                    $event['title'] = sprintf('[%s] %s', _('Pending approval'), $event['title']);
                    $event['title_only'] = '';
                    $event['fullname'] = '';
                }
            }
            unset($event);
        }
        return $events;
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        if (($params['target'] ?? null) === 'approval') {
            if ($this->id === null || $action !== Action::Update) {
                throw new ImproperActionException('An event and Update action are required for booking approval.');
            }
            (new BookingApproval($this->Items->Users))->decide(
                $this->id,
                (string) ($params['decision'] ?? ''),
                isset($params['comment']) ? (string) $params['comment'] : null,
            );
            return $this->readOne();
        }
        $this->canWriteOrExplode();
        match ($params['target']) {
            'experiment' => $this->bind('experiment', $params['id']),
            'item_link' => $this->bind('item_link', $params['id']),
            'item' => $this->updateItem((int) ($params['id'] ?? 0)),
            'title', 'datetime' => $this->update($params),
            default => throw new ImproperActionException('Incorrect target parameter.'),
        };
        return $this->readOne();
    }

    /**
     * Remove an event
     */
    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->canWriteOrExplode();
        $event = $this->readOne();
        $this->assertCanDestroy($event);
        $this->Db->beginTransaction();
        try {
            $result = $this->deleteEvent($event);
            $this->notifyApproversOfCancellation($event);
            $this->notifyAdminsOfDeletion($event);
            $this->Db->commit();
            return $result;
        } catch (Throwable $e) {
            $this->Db->rollback();
            throw $e;
        }
    }

    // Ensure the current user is allowed to delete this booking
    public function assertCanDestroy(array $event): void
    {
        if ((int) $event['approval_status'] === BookingApprovalStatus::Pending->value) {
            return; // a request is not yet an approved reservation
        }
        $createdAt = new DateTimeImmutable($event['created_at']);
        $start = new DateTimeImmutable($event['start']);
        $this->isEditableOrExplode($createdAt, $start);

        if ($event['book_is_cancellable'] === 0 && !$this->Items->Users->isAdmin) {
            throw new ImproperActionException(_('Event cancellation is not permitted.'));
        }
        if ($event['book_cancel_minutes'] !== 0 && !$this->Items->Users->isAdmin) {
            $now = new DateTimeImmutable();
            $eventStart = new DateTimeImmutable($event['start']);
            $interval = $now->diff($eventStart);
            // h and i only hold what remains after whole days, so days must be counted too
            $totalMinutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
            if ($totalMinutes < $event['book_cancel_minutes']) {
                throw new ImproperActionException(sprintf(_('Cannot cancel slot less than %d minutes before its start.'), $event['book_cancel_minutes']));
            }
        }
    }

    public function notifyApproversOfCancellation(array $event): void
    {
        if ((int) $event['approval_status'] !== BookingApprovalStatus::Pending->value
            || (int) $event['userid'] !== (int) $this->Items->Users->userid) {
            return;
        }
        $details = array(
            'status' => 'cancelled',
            'requester_fullname' => $this->Items->Users->userData['fullname'],
            'item_title' => $this->Items->entityData['title'],
            'start' => $event['start'],
            'end' => $event['end'],
        );
        $approvers = new BookingApproval($this->Items->Users)->getApprovers((int) $this->Items->id);
        foreach ($approvers as $userid) {
            new BookingApprovalUpdated(new Users($userid), $details)->create();
        }
    }

    // send a notification to all team admins
    public function notifyAdminsOfDeletion(array $event): void
    {
        $TeamsHelper = new TeamsHelper($this->Items->Users->userData['team']);
        $admins = $TeamsHelper->getAllAdminsUserid();
        foreach ($admins as $adminId) {
            if ($adminId === $this->Items->Users->userData['userid']) {
                continue;
            }
            $adminUser = new Users($adminId);
            $Notif = new EventDeleted($adminUser, $event, $this->Items->Users->userData['fullname']);
            $Notif->create();
        }
    }

    // Prevent other booking operations from modifying this resource until the current transaction is finished
    public function lockItemForBooking(): void
    {
        $sql = 'SELECT id FROM items WHERE id = :item FOR UPDATE';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':item', $this->Items->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        if ($req->fetchColumn() === false) {
            throw new ImproperActionException('Could not lock item for booking.');
        }
    }

    // the title (comment) can be an empty string
    public function filterTitle(string $title): string
    {
        $filteredTitle = '';
        if (!empty($title)) {
            $filteredTitle = Filter::title($title);
        }
        return $filteredTitle;
    }

    public function checkConstraints(
        string $start,
        string $end,
        ?string $excludedRecurrenceId = null,
        bool $includeOccurrence = false,
    ): void {
        $this->checkOverlap($start, $end, $excludedRecurrenceId, $includeOccurrence);
        $this->checkSlotTime($start, $end);
        $this->checkEndAfterStart($start, $end);
        $this->checkBookingWindow($start);
        $this->checkBookingHours($start, $end);
    }

    public function formatDate(string $input): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(self::DATETIME_FORMAT, $input);
        if ($date === false) {
            throw new ImproperActionException('Could not understand date format!');
        }
        return $date;
    }

    public function checkEndAfterStart(string $start, string $end): void
    {
        $startDate = $this->formatDate($start);
        $endDate = $this->formatDate($end);
        if ($endDate < $startDate) {
            throw new UnprocessableContentException(sprintf(
                _('End time %s cannot be before start time %s.'),
                $endDate->format(self::DATETIME_FORMAT),
                $startDate->format(self::DATETIME_FORMAT)
            ));
        }
    }

    public function adjustMidnight(string $start): string
    {
        // Booking exactly at midnight historically fails at the Monday boundary. See #2765.
        return str_replace('00:00:00', '00:00:01', $start);
    }

    public function checkCandidateOverlaps(array $occurrences): void
    {
        // Same rule as checkOverlap(): approval-controlled resources cannot overlap, even when book_can_overlap is enabled.
        if ($this->Items->entityData['book_can_overlap'] === 1
            && $this->Items->entityData['requires_booking_approval'] === 0) {
            return;
        }
        $ordered = $occurrences;
        // After sorting, only adjacent occurrences need to be compared
        usort($ordered, static fn(array $left, array $right): int => $left['start'] <=> $right['start']);
        $previousEnd = null;
        foreach ($ordered as $occurrence) {
            if ($previousEnd !== null && $occurrence['start'] < $previousEnd) {
                throw new ImproperActionException(sprintf(
                    _('The occurrence from %s to %s overlaps another occurrence in this recurrence.'),
                    $occurrence['start'],
                    $occurrence['end'],
                ));
            }
            $previousEnd = $occurrence['end'];
        }
    }

    /**
     * Check that the date is in the future
     * Unlike Admins, Users can't create/modify something in the past, unless book_users_can_in_past is truthy
     * Input can be false because DateTime::createFromFormat will return false on failure
     */
    public function isFutureOrExplode(DateTime|DateTimeImmutable|false $date): void
    {
        if ($this->Items->canBookInPast()) {
            return;
        }
        if ($date === false) {
            throw new ImproperActionException('Could not understand date format!');
        }
        $now = new DateTime();
        if ($now > $date) {
            throw new ImproperActionException(_('Creation/modification of events in the past is not allowed!'));
        }
    }

    // Date can be DateTime::ATOM, 'Y-m-d H:i:s' (MySQL DATETIME), or 'Y-m-d' (date-only)
    public function normalizeDate(string $date, bool $rmDay = false): string
    {
        // Try ISO 8601
        $dt = DateTimeImmutable::createFromFormat(DateTime::ATOM, $date);
        // fallback: MySQL style DATETIME
        if ($dt === false) {
            $dt = DateTimeImmutable::createFromFormat(self::DATETIME_FORMAT, $date);
        }
        // fallback: date-only
        if ($dt === false) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
            if ($dt === false) {
                throw new ImproperActionException('Could not understand date format!');
            }
            $dt = $dt->setTime(0, 1);
            // we don't want the end date to go over one day
            if ($rmDay) {
                $dt = $dt->modify('-3 minutes');
            }
        }
        return $dt->format(self::DATETIME_FORMAT);
    }

    public function canWriteOrExplode(): void
    {
        if ($this->canWrite() === false) {
            throw new ForbiddenException();
        }
    }

    private function deleteEvent(array $event): bool
    {
        $sql = 'DELETE FROM team_events WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':id', $event['id'], PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    private function update(array $params): void
    {
        $this->Db->beginTransaction();
        try {
            $this->lockItemForBooking();
            // read once under the lock, so both checks see the same state
            $event = $this->readOne();
            $updates = array();
            $bindings = array();
            $this->updateTitle($event, $params, $updates, $bindings);
            $this->updateDateTime($event, $params, $updates, $bindings);
            if (!empty($updates)) {
                $sql = 'UPDATE team_events SET ' . implode(', ', $updates) . ' WHERE team = :team AND id = :id';
                $req = $this->Db->prepare($sql);
                foreach ($bindings as $key => $value) {
                    $req->bindValue($key, $value);
                }
                $req->bindParam(':team', $this->Items->Users->userData['team'], PDO::PARAM_INT);
                $req->bindParam(':id', $this->id, PDO::PARAM_INT);
                $this->Db->execute($req);
            }
            $this->Db->commit();
        } catch (Throwable $e) {
            $this->Db->rollBack();
            throw $e;
        }
    }

    private function updateTitle(array $event, array $params, array &$updates, array &$bindings): void
    {
        if (array_key_exists('title', $params)) {
            if ((int) $event['approval_status'] === BookingApprovalStatus::Pending->value) {
                throw new ImproperActionException('Cannot modify the comment of a pending booking.');
            }
            $updates[] = 'title = :title';
            $bindings[':title'] = $this->filterTitle((string) $params['title']);
        }
    }

    private function updateDateTime(array $event, array $params, array &$updates, array &$bindings): void
    {
        if (array_key_exists('start', $params) || array_key_exists('end', $params)) {
            if (!isset($params['start'], $params['end'])) {
                throw new ImproperActionException('Start and end must both be provided.');
            }
            // the current slot must be checked too, or a past booking could be moved to the future and then deleted
            $this->isEditableOrExplode(new DateTimeImmutable($event['created_at']), new DateTimeImmutable($event['start']));
            $start = $this->normalizeDate($params['start']);
            $end = $this->normalizeDate($params['end'], true);
            // Changing dates would bypass the approval granted for the original slot.
            if ((int) $event['approval_status'] !== BookingApprovalStatus::NoApproval->value
                && ($start !== $event['start'] || $end !== $event['end'])) {
                throw new ImproperActionException('The time of an approval-controlled booking cannot be changed.');
            }
            $this->isFutureOrExplode(new DateTimeImmutable($start));
            $this->isFutureOrExplode(new DateTimeImmutable($end));
            $this->checkConstraints($start, $end);
            $updates[] = 'start = :start';
            $updates[] = 'end = :end';
            $bindings[':start'] = $start;
            $bindings[':end'] = $end;
        }
    }

    private function appendItemsIdsToSql(array $itemsIds): void
    {
        if (empty($itemsIds)) {
            return;
        }
        $placeholders = array();
        foreach ($itemsIds as $index => $id) {
            $key = "itemid$index";
            $placeholders[] = ":$key";
            $this->filterBindings[$key] = $id;
        }
        $this->filterSqlParts[] = 'AND items.id IN (' . implode(',', $placeholders) . ')';
    }

    /**
     * Return an array with events for this item
     * Supports the eventOwner query parameter, like readAll()
     */
    private function read(?QueryParamsInterface $queryParams = null): array
    {
        $eventOwner = $queryParams?->getQuery()->getInt('eventOwner') ?? 0;
        // the title of the event is title + Firstname Lastname of the user who booked it
        // the color is used by fullcalendar for the bg color of the event
        $boundSelects = $this->getBoundSelects();
        $sql = sprintf(
            "SELECT team_events.*,
            CONCAT(team_events.title, ' (', u.firstname, ' ', u.lastname, ')') AS title,
            team_events.title AS title_only,
            COALESCE(NULLIF(CONCAT('#', items_categories.color), '#'), '#0c58ab') AS color,
            %s, %s,
            items.title AS item_title,
            items.book_is_cancellable,
            -- the decision comment is only for the booking owner, like in readAll()
            CASE WHEN team_events.userid = :requester THEN team_events.approval_comment ELSE NULL END AS approval_comment
            FROM team_events
            LEFT JOIN items ON (team_events.item = items.id)
            LEFT JOIN items AS items_linkt ON (team_events.item_link = items_linkt.id)
            LEFT JOIN experiments ON (experiments.id = team_events.experiment)
            LEFT JOIN items_categories ON (items.category = items_categories.id)
            LEFT JOIN users AS u ON team_events.userid = u.userid
            LEFT JOIN users2teams ON (users2teams.users_id = :userid AND users2teams.teams_id = team_events.team)
            WHERE team_events.item = :item
                AND team_events.start <= :end
                AND team_events.end >= :start
                AND team_events.approval_status IN (%s)
                %s",
            $boundSelects['experiment'],
            $boundSelects['item_link'],
            BookingApprovalStatus::slotBlockingSqlList(),
            $eventOwner > 0 ? 'AND team_events.userid = :ownerid' : '',
        );

        $req = $this->Db->prepare($sql);
        $req->bindParam(':item', $this->Items->id, PDO::PARAM_INT);
        $req->bindValue(':start', $this->normalizeDate($this->start));
        $req->bindValue(':end', $this->normalizeDate($this->end, true));
        $req->bindValue(':userid', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
        $req->bindValue(':requester', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
        if ($eventOwner > 0) {
            $req->bindValue(':ownerid', $eventOwner, PDO::PARAM_INT);
        }
        $this->Db->execute($req);

        return array_map(
            fn(array $event): array => $this->decodeRecurrenceRule($event),
            $req->fetchAll(),
        );
    }

    private function readOneEvent(): array
    {
        $boundSelects = $this->getBoundSelects();
        $sql = sprintf(
            'SELECT
                team_events.id,
                team_events.team,
                team_events.item,
                team_events.start,
                team_events.end,
                team_events.title,
                team_events.userid,
                team_events.experiment,
                team_events.item_link,
                team_events.approval_status,
                team_events.approved_by,
                team_events.approved_at,
                CASE WHEN team_events.userid = :requester THEN team_events.approval_comment ELSE NULL END AS approval_comment,
                team_events.created_at,
                team_events.modified_at,
                team_events.recurrence_id,
                team_events.recurrence_index,
                team_events.recurrence_frequency,
                team_events.recurrence_interval,
                team_events.recurrence_rule,
                items.book_is_cancellable,
                items.book_cancel_minutes,
                team_events.title AS title_only,
                %s, %s
            FROM team_events
            LEFT JOIN items ON (team_events.item = items.id)
            LEFT JOIN experiments ON (experiments.id = team_events.experiment)
            LEFT JOIN items AS items_linkt ON (team_events.item_link = items_linkt.id)
            LEFT JOIN users2teams ON (users2teams.users_id = :userid AND users2teams.teams_id = team_events.team)
            WHERE team_events.id = :id',
            $boundSelects['experiment'],
            $boundSelects['item_link'],
        );
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindValue(':userid', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
        $req->bindValue(':requester', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);

        $event = $this->decodeRecurrenceRule($this->Db->fetch($req));
        $this->Items->setId($event['item']);
        ksort($event);
        return $event;
    }

    private function decodeRecurrenceRule(array $event): array
    {
        if (is_string($event['recurrence_rule'] ?? null)) {
            $event['recurrence_rule'] = json_decode(
                $event['recurrence_rule'],
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        }
        return $event;
    }

    /**
     * Bind an entity to a calendar event
     * Note: the column is set here, not taken from request
     * and the entityId can only be int so no need to validate it
     */
    private function bind(string $column, ?int $entityid = null): bool
    {
        $sql = 'UPDATE team_events SET ' . $column . ' = :entity WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':entity', $entityid, PDO::PARAM_INT);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    private function updateItem(int $itemId): void
    {
        if ($itemId < 1) {
            throw new ImproperActionException(_('A valid resource is required.'));
        }
        $event = $this->readOne();
        if ((int) $event['item'] === $itemId) {
            return;
        }

        $TargetItems = new Items($this->Items->Users, $itemId);
        if ((int) $event['approval_status'] !== BookingApprovalStatus::NoApproval->value
            || (int) ($TargetItems->entityData['requires_booking_approval'] ?? 0) !== 0) {
            throw new ImproperActionException('Approval-controlled reservations cannot change resource.');
        }
        if ((int) ($TargetItems->entityData['is_bookable'] ?? 0) !== 1 || !$TargetItems->canBook()) {
            throw new ImproperActionException(_('The selected resource cannot be booked.'));
        }

        // Validate the reservation against the new resource before moving it
        $this->Items = $TargetItems;
        $this->Db->beginTransaction();
        try {
            $this->lockItemForBooking();
            $this->checkConstraints($event['start'], $event['end']);
            if ($this->formatDate($event['start']) > new DateTimeImmutable()) {
                $this->checkMaxSlots();
            }

            // A recurrence must stay on one resource, so moving one occurrence detaches it from the recurrence
            // That behavior is displayed as a warning for the events that have a recurrence
            $sql = 'UPDATE team_events SET
                item = :item,
                recurrence_id = NULL,
                recurrence_index = NULL,
                recurrence_frequency = NULL,
                recurrence_interval = NULL,
                recurrence_rule = NULL
                WHERE team = :team AND id = :id';
            $req = $this->Db->prepare($sql);
            $req->bindValue(':item', $itemId, PDO::PARAM_INT);
            $req->bindValue(':team', $event['team'], PDO::PARAM_INT);
            $req->bindValue(':id', $event['id'], PDO::PARAM_INT);
            $this->Db->execute($req);
            $this->Db->commit();
        } catch (Throwable $e) {
            $this->Db->rollback();
            throw $e;
        }
    }

    private function checkSlotTime(string $start, string $end): void
    {
        if ($this->Items->entityData['book_max_minutes'] === 0) {
            return;
        }
        $start = new DateTimeImmutable($start);
        $end = new DateTimeImmutable($end);
        $interval = $start->diff($end);
        $totalMinutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
        if ($totalMinutes > $this->Items->entityData['book_max_minutes']) {
            throw new ImproperActionException(sprintf(_('Each time slot is limited to %d minutes.'), $this->Items->entityData['book_max_minutes']));
        }
    }

    // Check that the user has enough booking slots available for all requested occurrences
    private function checkMaxSlots(int $requestedSlots = 1): void
    {
        if ($this->Items->entityData['book_max_slots'] === 0) {
            return;
        }
        $sql = 'SELECT count(id) FROM team_events WHERE start > NOW() AND item = :item AND userid = :userid AND approval_status IN (' . BookingApprovalStatus::slotBlockingSqlList() . ')';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':item', $this->Items->id, PDO::PARAM_INT);
        $req->bindParam(':userid', $this->Items->Users->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);
        $count = (int) $req->fetchColumn();
        $maxSlots = (int) $this->Items->entityData['book_max_slots'];

        // Account for every occurrence when creating a recurring booking
        if ($count + $requestedSlots > $maxSlots) {
            throw new ImproperActionException(
                sprintf(_('You cannot book any more slots. Maximum of %d reached.'), $maxSlots),
            );
        }
    }

    private function checkBookingWindow(string $start): void
    {
        $maxDays = (int) ($this->Items->entityData['booking_window_days'] ?? 0);
        if ($maxDays <= 0) {
            return;
        }
        $startDate = $this->formatDate($start);
        $now = new DateTimeImmutable();
        $maxAllowed = $now->modify(sprintf('+%d days', $maxDays))->setTime(23, 59, 59);
        if ($startDate > $maxAllowed) {
            throw new ImproperActionException(sprintf(_('Booking is limited to %d day(s) in advance.'), $maxDays));
        }
    }

    // A resource can be restricted to time slots, see Check::bookingHours()
    private function checkBookingHours(string $start, string $end): void
    {
        /** @var list<array{day: int, start: string, end: string}> $slots sorted by day and start, see Items::decodeBookingSettings() */
        $slots = $this->Items->entityData['booking_hours'] ?? array();
        if ($slots === array()) {
            return;
        }
        $startDate = $this->formatDate($start);
        $endDate = $this->formatDate($end);
        $weekday = Weekday::from((int) $startDate->format('N'));
        // touching slots merge, so 08:00-12:00 and 12:00-14:00 accept a booking from 11:00 to 13:00
        /** @var list<array{start: string, end: string}> $ranges */
        $ranges = array();
        foreach ($slots as $slot) {
            if ($slot['day'] !== $weekday->value) {
                continue;
            }
            $previous = array_pop($ranges);
            if ($previous !== null && $previous['end'] !== $slot['start']) {
                $ranges[] = $previous;
                $previous = null;
            }
            $ranges[] = array('start' => $previous['start'] ?? $slot['start'], 'end' => $slot['end']);
        }
        if ($ranges === array()) {
            throw new ImproperActionException(sprintf(_('This resource cannot be booked on %s.'), $weekday->toHuman()));
        }
        // a slot cannot span two days: a booking that ends on another day fits in none
        $from = $startDate->format('H:i:s');
        $to = $endDate->format('Y-m-d') === $startDate->format('Y-m-d') ? $endDate->format('H:i:s') : '24:00:00';
        foreach ($ranges as $range) {
            if ($from >= $range['start'] . ':00' && $to <= $range['end'] . ':00') {
                return;
            }
        }
        throw new ImproperActionException(sprintf(
            _('On %1$s, bookings must fit within: %2$s.'),
            $weekday->toHuman(),
            implode(', ', array_map(static fn(array $range): string => $range['start'] . '–' . $range['end'], $ranges)),
        ));
    }

    /**
     * Look if another slot is present for the same item at the same time and throw exception if yes
     */
    private function checkOverlap(
        string $start,
        string $end,
        ?string $excludedRecurrenceId = null,
        bool $includeOccurrence = false,
    ): void {
        // Approval-controlled resources cannot overlap, even when book_can_overlap is enabled.
        if ($this->Items->entityData['book_can_overlap'] === 1
            && (int) $this->Items->entityData['requires_booking_approval'] === 0) {
            return;
        }
        $sql = 'SELECT id FROM team_events WHERE :start < end AND :end > start AND item = :item AND approval_status IN (' . BookingApprovalStatus::slotBlockingSqlList() . ')';
        if ($this->id !== null) {
            $sql .= ' AND id != :id';
        }
        // recurrence updates ignore existing rows here because self-overlaps are checked from candidate dates
        if ($excludedRecurrenceId !== null) {
            $sql .= ' AND (recurrence_id IS NULL OR recurrence_id != :recurrence_id)';
        }
        $req = $this->Db->prepare($sql);
        $req->bindParam(':start', $start);
        $req->bindParam(':end', $end);
        $req->bindParam(':item', $this->Items->id, PDO::PARAM_INT);
        if ($this->id !== null) {
            $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        }
        if ($excludedRecurrenceId !== null) {
            $req->bindValue(':recurrence_id', $excludedRecurrenceId);
        }
        $this->Db->execute($req);
        if (!empty($req->fetchAll())) {
            if (!$includeOccurrence) {
                throw new ImproperActionException(_('Overlapping booking slots is not permitted.'));
            }
            throw new ImproperActionException(
                sprintf(
                    _('The occurrence from %s to %s conflicts with an existing booking.'),
                    $start,
                    $end
                )
            );
        }
    }

    private function generateOccurrences(string $start, string $end, mixed $recurrence): array
    {
        if ($recurrence === null) {
            return array(array('start' => $start, 'end' => $end));
        }
        if (!is_array($recurrence)) {
            throw new ImproperActionException(_('Recurrence must be an object.'));
        }
        $frequency = $recurrence['frequency'] ?? '';
        if (!in_array($frequency, array('daily', 'weekly', 'monthly'), true)) {
            throw new ImproperActionException(_('Invalid recurrence frequency.'));
        }
        $interval = $this->getRecurrenceInteger($recurrence, 'interval', 1, self::MAX_RECURRENCE_INTERVAL);
        $hasCount = array_key_exists('count', $recurrence);
        $hasUntil = array_key_exists('until', $recurrence);
        // A finite recurrence must use exactly one end condition
        if ($hasCount === $hasUntil) {
            throw new ImproperActionException(_('Recurrence must end after a number of occurrences or on a date.'));
        }
        $count = $hasCount
            ? $this->getRecurrenceInteger($recurrence, 'count', 1, self::MAX_RECURRENCE_OCCURRENCES)
            : null;
        $until = $hasUntil ? $this->getRecurrenceUntil($recurrence) : null;
        $startDate = $this->formatDate($start);
        $duration = $startDate->diff($this->formatDate($end));
        $lastAllowed = $startDate->modify(sprintf('+%d years', self::MAX_RECURRENCE_SPAN_YEARS));
        if ($until !== null) {
            if ($until < $startDate) {
                throw new ImproperActionException(_('The last occurrence cannot be before the first occurrence.'));
            }
            if ($until > $lastAllowed) {
                throw new ImproperActionException(sprintf(
                    _('Recurring reservations cannot span more than %d years.'),
                    self::MAX_RECURRENCE_SPAN_YEARS,
                ));
            }
        }

        // weekly recurrence has its own generator because one recurrence week may contain several weekdays
        if ($frequency === 'weekly') {
            return $this->generateWeeklyOccurrences($startDate, $duration, $interval, $count, $until, $lastAllowed, $recurrence);
        }

        $occurrences = array();
        for ($index = 0; ; $index++) {
            if ($count !== null && count($occurrences) >= $count) {
                break;
            }
            $step = $index * $interval;
            $occurrenceStart = $frequency === 'daily'
                ? $startDate->modify(sprintf('+%d days', $step))
                : $this->addMonthsStrict($startDate, $step);
            if ($until !== null && $occurrenceStart > $until) {
                break;
            }
            if ($occurrenceStart > $lastAllowed) {
                throw new ImproperActionException(sprintf(
                    _('Recurring reservations cannot span more than %d years.'),
                    self::MAX_RECURRENCE_SPAN_YEARS,
                ));
            }
            if (count($occurrences) >= self::MAX_RECURRENCE_OCCURRENCES) {
                throw new ImproperActionException(sprintf(
                    _('Recurring reservations are limited to %d occurrences.'),
                    self::MAX_RECURRENCE_OCCURRENCES,
                ));
            }
            $occurrences[] = array(
                'start' => $this->adjustMidnight($occurrenceStart->format(self::DATETIME_FORMAT)),
                'end' => $occurrenceStart->add($duration)->format(self::DATETIME_FORMAT),
            );
        }
        return $occurrences;
    }

    private function generateWeeklyOccurrences(
        DateTimeImmutable $startDate,
        DateInterval $duration,
        int $interval,
        ?int $count,
        ?DateTimeImmutable $until,
        DateTimeImmutable $lastAllowed,
        array $recurrence,
    ): array {
        $weekdays = $this->getRecurrenceWeekdays($recurrence, (int) $startDate->format('N'));
        $startWeekday = (int) $startDate->format('N');
        // ISO weekday values are relative to Monday, so anchor each recurrence block to the start of its week
        $weekStart = $startDate->modify(sprintf('-%d days', $startWeekday - 1));
        $occurrences = array();
        for ($weekIndex = 0; ; $weekIndex++) {
            $recurrenceWeek = $weekStart->modify(sprintf('+%d weeks', $weekIndex * $interval));
            foreach ($weekdays as $weekday) {
                if ($count !== null && count($occurrences) >= $count) {
                    return $occurrences;
                }
                $occurrenceStart = $recurrenceWeek
                    ->modify(sprintf('+%d days', $weekday - 1))
                    ->setTime(
                        (int) $startDate->format('H'),
                        (int) $startDate->format('i'),
                        (int) $startDate->format('s'),
                    );
                // ignore selected weekdays before the anchor during the first recurrence week
                if ($occurrenceStart < $startDate) {
                    continue;
                }
                if ($until !== null && $occurrenceStart > $until) {
                    return $occurrences;
                }
                if ($occurrenceStart > $lastAllowed) {
                    throw new ImproperActionException(sprintf(
                        _('Recurring reservations cannot span more than %d years.'),
                        self::MAX_RECURRENCE_SPAN_YEARS,
                    ));
                }
                if (count($occurrences) >= self::MAX_RECURRENCE_OCCURRENCES) {
                    throw new ImproperActionException(sprintf(
                        _('Recurring reservations are limited to %d occurrences.'),
                        self::MAX_RECURRENCE_OCCURRENCES,
                    ));
                }
                $occurrences[] = array(
                    'start' => $this->adjustMidnight($occurrenceStart->format(self::DATETIME_FORMAT)),
                    'end' => $occurrenceStart->add($duration)->format(self::DATETIME_FORMAT),
                );
            }
        }
    }

    private function getRecurrenceWeekdays(array $recurrence, int $startWeekday): array
    {
        // the anchor booking is the first occurrence and must remain part of the weekly rule
        $weekdays = $recurrence['weekdays'] ?? array($startWeekday);
        if (!is_array($weekdays) || empty($weekdays)) {
            throw new ImproperActionException(_('At least one weekday is required for a weekly recurrence.'));
        }
        $validated = array();
        foreach ($weekdays as $weekday) {
            $value = filter_var($weekday, FILTER_VALIDATE_INT);
            if ($value === false || $value < 1 || $value > 7) {
                throw new ImproperActionException(_('Recurrence weekdays must be between 1 and 7.'));
            }
            $validated[] = $value;
        }
        $validated = array_values(array_unique($validated));
        sort($validated);
        if (!in_array($startWeekday, $validated, true)) {
            throw new ImproperActionException(_('The first booking day must be included in the weekly recurrence.'));
        }
        return $validated;
    }

    private function getRecurrenceUntil(array $recurrence): DateTimeImmutable
    {
        // Treat the selected date as inclusive for occurrences at any time that day
        $value = $recurrence['until'] ?? null;
        if (!is_string($value)) {
            throw new ImproperActionException(_('Recurrence end date must use the YYYY-MM-DD format.'));
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ImproperActionException(_('Recurrence end date must use the YYYY-MM-DD format.'));
        }
        return $date->setTime(23, 59, 59);
    }

    private function getRecurrenceInteger(array $recurrence, string $field, int $minimum, int $maximum): int
    {
        $value = filter_var($recurrence[$field] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            throw new ImproperActionException(sprintf(
                _('Recurrence %s must be between %d and %d.'),
                $field,
                $minimum,
                $maximum,
            ));
        }
        return $value;
    }

    private function addMonthsStrict(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        // Avoid PHP date rollover such as January 31 becoming a date in March
        $targetMonth = $date->modify('first day of this month')->modify(sprintf('+%d months', $months));
        $candidate = $targetMonth->setDate(
            (int) $targetMonth->format('Y'),
            (int) $targetMonth->format('m'),
            (int) $date->format('d'),
        )->setTime((int) $date->format('H'), (int) $date->format('i'), (int) $date->format('s'));
        if ($candidate->format('Y-m') !== $targetMonth->format('Y-m')) {
            throw new ImproperActionException(sprintf(
                _('Monthly recurrence cannot use day %s because it does not exist in every requested month.'),
                $date->format('d'),
            ));
        }
        return $candidate;
    }

    /**
     * Check that the item has been created in the last minutes (GRACE_PERIOD_MINUTES)
     * Users can't delete events in the past (see #5596) unless in this span of time.
     */
    private function isInGracePeriod(DateTimeImmutable $createdAt): bool
    {
        $now = new DateTimeImmutable();
        $gracePeriodEnd = $createdAt->modify(sprintf('+%d minutes', self::GRACE_PERIOD_MINUTES));
        return $now <= $gracePeriodEnd;
    }

    private function isEditableOrExplode(DateTimeImmutable $createdAt, DateTimeImmutable $startDate): void
    {
        if ($this->Items->Users->isAdmin) {
            return;
        }
        if ($this->isInGracePeriod($createdAt)) {
            return;
        }
        $this->isFutureOrExplode($startDate);
    }

    /**
     * Check if current logged in user can edit an event
     * Only admins can edit events from someone else
     */
    private function canWrite(): bool
    {
        $event = $this->readOne();
        // if it's our event (and it's not in the past) we can write to it for sure
        if ($event['userid'] === $this->Items->Users->userData['userid']) {
            return true;
        }

        // if it's not, we need to be admin in the same team as the event/user
        $TeamsHelper = new TeamsHelper($event['team']);
        return $TeamsHelper->isAdminInTeam($this->Items->Users->userData['userid']);
    }

    private function appendFilterSql(string $column, string $paramName, int $value): void
    {
        if ($value <= 0 || isset($this->filterBindings[$paramName])) {
            return;
        }
        $this->filterSqlParts[] = sprintf('AND %s = :%s', $column, $paramName);
        $this->filterBindings[$paramName] = $value;
    }

    /**
     * Bound entities have their own read permissions, independent from the scheduler event.
     * The event itself can be visible to the user, but the linked experiment/item may still be private.
     * Only expose the bound entity id and title when the current user can read that entity.
     */
    private function getBoundSelect(AbstractEntity $entity, string $table, string $idColumn, string $idField, string $titleField): string
    {
        $builder = new EntitySqlBuilder($entity);
        $canRead = str_replace('entity.', $table . '.', $builder->getCanFilter('canread'));
        return sprintf(
            'CASE WHEN %1$s.id IS NOT NULL %2$s THEN %3$s ELSE NULL END AS %4$s, CASE WHEN %1$s.id IS NOT NULL %2$s THEN %1$s.title ELSE NULL END AS %5$s',
            $table,
            $canRead,
            $idColumn,
            $idField,
            $titleField
        );
    }

    private function getBoundSelects(): array
    {
        return array(
            'experiment' => $this->getBoundSelect(new Experiments($this->Items->Users), 'experiments', 'team_events.experiment', 'experiment', 'experiment_title'),
            'item_link' => $this->getBoundSelect($this->Items, 'items_linkt', 'team_events.item_link', 'item_link', 'item_link_title'),
        );
    }
}
