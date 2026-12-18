<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Enums\AccessType;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\SqlBuilderInterface;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\AbstractTemplateEntity;
use Elabftw\Models\Experiments;
use Elabftw\Models\Items;
use Elabftw\Models\Users\AnonymousUser;
use Override;

use function array_column;
use function array_unique;
use function implode;
use function sprintf;

final class EntitySqlBuilder implements SqlBuilderInterface
{
    protected array $selectSql = array();

    protected array $joinsSql = array();

    private string $searchJoinSql = '';

    public function __construct(private AbstractEntity $entity) {}

    public function setSearchJoinSql(string $sql): void
    {
        $this->searchJoinSql = $sql;
    }

    /**
     * Select the page of entity IDs before hydrating the show-mode projection.
     *
     * Pinned and unpinned entities are separate ordered streams so the normal
     * entity ordering indexes can be used without sorting the complete result.
     */
    public function getReadPageSql(
        string $displayFilterSql,
        string $stateSql,
        string $can,
        int $limit,
        int $offset,
        bool $skipPinned,
        bool $withDeleted = true,
    ): string {
        $table = $this->entity->entityType->value;
        $membershipJoinSql = $this->getUserTeamMembershipJoinSql();
        $canFilterSql = $this->getCanFilter($can, $withDeleted);

        if ($skipPinned) {
            return sprintf(
                'SELECT entity.id, entity.modified_at, 0 AS is_pinned
                FROM %1$s AS entity
                %2$s
                WHERE 1=1
                    %3$s
                    %4$s
                    %5$s
                ORDER BY entity.modified_at DESC, entity.id DESC
                LIMIT %6$d OFFSET %7$d',
                $table,
                $membershipJoinSql,
                $displayFilterSql,
                $canFilterSql,
                $stateSql,
                $limit,
                $offset,
            );
        }

        $candidateLimit = $limit + $offset;
        $pinTable = sprintf('pin_%s2users', $table);
        $userid = $this->entity->Users->getUserid();
        $pinnedSql = sprintf(
            'SELECT entity.id, entity.modified_at, 1 AS is_pinned
            FROM %1$s AS candidate_pin
            INNER JOIN %2$s AS entity
                ON entity.id = candidate_pin.entity_id
            %3$s
            WHERE candidate_pin.users_id = %4$d
                %5$s
                %6$s
                %7$s
            ORDER BY entity.modified_at DESC, entity.id DESC
            LIMIT %8$d',
            $pinTable,
            $table,
            $membershipJoinSql,
            $userid,
            $displayFilterSql,
            $canFilterSql,
            $stateSql,
            $candidateLimit,
        );
        $unpinnedSql = sprintf(
            'SELECT entity.id, entity.modified_at, 0 AS is_pinned
            FROM %1$s AS entity
            LEFT JOIN %2$s AS candidate_pin
                ON (candidate_pin.entity_id = entity.id
                    AND candidate_pin.users_id = %3$d)
            %4$s
            WHERE candidate_pin.entity_id IS NULL
                %5$s
                %6$s
                %7$s
            ORDER BY entity.modified_at DESC, entity.id DESC
            LIMIT %8$d',
            $table,
            $pinTable,
            $userid,
            $membershipJoinSql,
            $displayFilterSql,
            $canFilterSql,
            $stateSql,
            $candidateLimit,
        );

        return sprintf(
            'SELECT candidate.id, candidate.modified_at, candidate.is_pinned
            FROM ((%1$s) UNION ALL (%2$s)) AS candidate
            ORDER BY candidate.is_pinned DESC, candidate.modified_at DESC, candidate.id DESC
            LIMIT %3$d OFFSET %4$d',
            $pinnedSql,
            $unpinnedSql,
            $limit,
            $offset,
        );
    }

    /**
     * Get the SQL string for read before the WHERE
     *
     * @param bool $fullSelect select all the columns of entity
     * @param null|EntityType $relatedOrigin Are we looking for related entries, what is the origin, experiments or items?
     * @param bool $withWriteAccess add a has_write_access column telling if the user can write to each entity
     * @param bool $withUploads join the uploads table, only needed when searching attachments
     */
    #[Override]
    public function getReadSqlBeforeWhere(
        bool $fullSelect = false,
        ?EntityType $relatedOrigin = null,
        bool $withCompounds = false,
        bool $withWriteAccess = false,
        bool $withUploads = false,
    ): string {
        $this->entitySelect($fullSelect);
        $this->userTeamMembership();

        if ($withWriteAccess) {
            $this->writeAccess();
        }

        if ($withCompounds) {
            $this->compounds();
        }

        if ($withUploads) {
            $this->uploads();
        }

        $this->status();
        $this->category();
        $this->comments();

        if ($fullSelect) {
            $this->teamEvents();
        }

        $this->steps();

        if ($relatedOrigin !== null) {
            $this->links($relatedOrigin);
        }

        $this->usersTeams();

        $sql = array(
            'SELECT',
            implode(', ', $this->selectSql),
            'FROM %1$s AS entity',
            $this->searchJoinSql,
            implode(' ', $this->joinsSql),
        );

        return sprintf(implode(' ', $sql), $this->entity->entityType->value);
    }

    /**
     * @param bool $withDeleted false when the caller's state filter already excludes deleted entries, to skip the extra conditions
     */
    #[Override]
    public function getCanFilter(string $can, bool $withDeleted = true): string
    {
        $sql = '';
        if ($this->entity->Users instanceof AnonymousUser) {
            $sql .= ' AND ' . $this->canAnon();
        }
        $sql .= sprintf(
            ' AND (%s %s)',
            $this->getCanSql($can),
            $this->entity->alwaysShowOwned ? 'OR entity.userid = :userid' : '',
        );
        if ($withDeleted && $can === AccessType::Read->value) {
            $sql .= $this->canSeeDeleted();
        }

        return $sql;
    }

    protected function entitySelect(bool $fullSelect): void
    {
        if ($fullSelect) {
            // get all the columns of entity table
            $this->selectSql[] = 'entity.*';
            // the access key gives anonymous read access to the entry: whoever sees it can keep reading the entry after losing access
            // (permissions tightened, removed from the team, entry moved to another team). So only show it to those who can toggle it:
            // the users with write access. An impersonator could keep it and read the entry once the impersonation is over.
            // Same column name after entity.* so it replaces it in the fetched row.
            if ($this->entity->Users->impersonatorId !== null || $this->entity->Users instanceof AnonymousUser) {
                $this->selectSql[] = 'NULL AS access_key';
            } else {
                $this->selectSql[] = sprintf(
                    'CASE WHEN (%s OR entity.userid = :userid) THEN entity.access_key ELSE NULL END AS access_key',
                    $this->getCanSql(AccessType::Write->value),
                );
            }
            // add a literal string for the page that can be used by the mention tinymce plugin code
            $this->selectSql[] = sprintf(
                "'%s' AS page, '%s' AS type",
                $this->entity->entityType->toPage(),
                $this->entity->entityType->value,
            );
        } else {
            // only get the columns interesting for show mode
            $this->selectSql[] = 'entity.id,
                entity.title,
                entity.custom_id,
                entity.date,
                entity.category,
                entity.status,
                entity.team,
                entity.rating,
                entity.userid,
                entity.locked,
                entity.state,
                entity.canread,
                entity.canwrite,
                entity.canread_base,
                entity.canwrite_base,
                entity.canread_is_immutable,
                entity.canwrite_is_immutable,
                entity.created_at,
                entity.modified_at,
                entity.signature_count,
                entity.last_signed_at,
                entity.last_signed_by,
                entity.timestamped,
                entity.timestampedby';
            // only include columns (created_at, locked_at, timestamped_at, entity.metadata) if actually searching for it
            if (!empty(array_column($this->entity->extendedValues, 'additional_columns'))) {
                $this->selectSql[] = implode(', ', array_unique(array_column($this->entity->extendedValues, 'additional_columns')));
            }
        }
        $this->selectSql[] = sprintf('(pin_%s2users.entity_id IS NOT NULL) AS is_pinned', $this->entity->entityType->value);
        $this->joinsSql[] = sprintf('LEFT JOIN pin_%1$s2users
            ON (entity.id = pin_%1$s2users.entity_id
                AND pin_%1$s2users.users_id = %2$d)', $this->entity->entityType->value, $this->entity->Users->userData['userid']);
    }

    protected function category(): void
    {
        $this->selectSql[] = 'categoryt.title AS category_title,
            categoryt.color AS category_color,
            categoryt.color_fg AS category_color_fg';
        $this->joinsSql[] = sprintf(
            'LEFT JOIN %s AS categoryt ON (categoryt.id = entity.category)',
            $this->entity->entityType->toCategoryTable()
        );
    }

    protected function compounds(): void
    {
        // a compound the requester cannot read is not joined: an entry cannot be found from what it hides
        $this->joinsSql[] = 'LEFT JOIN compounds2%1$s AS compoundslinks ON compoundslinks.entity_id = entity.id
            LEFT JOIN compounds ON (compoundslinks.compound_id = compounds.id AND '
            . new CompoundPermissions($this->entity->Users)->getCanCondition('compounds') . ')';
    }

    protected function uploads(): void
    {
        $this->joinsSql[] = sprintf(
            'LEFT JOIN uploads ON (uploads.item_id = entity.id AND uploads.type = \'%%1$s\' AND uploads.state IN (%d, %d))',
            State::Normal->value,
            State::Archived->value,
        );
    }

    protected function status(): void
    {
        $this->selectSql[] = 'statust.title AS status_title, statust.color AS status_color';
        $this->joinsSql[] = sprintf(
            'LEFT JOIN %s AS statust ON (statust.id = entity.status)',
            $this->entity->entityType->toStatusTable()
        );
    }

    protected function links(EntityType $relatedOrigin): void
    {
        $table = 'items';
        if ($this->entity->entityType === EntityType::Experiments) {
            $table = 'experiments';
        }

        $related = '2items';
        if ($relatedOrigin === EntityType::Experiments) {
            $related = '2experiments';
        }

        $this->joinsSql[] = "LEFT JOIN $table$related AS linkst
            ON (linkst.item_id = entity.id)";
    }

    protected function steps(): void
    {
        // Keep next_step consistent with the order shown in the Steps UI:
        // Default group first, then named groups in group order
        $this->selectSql[] = '(SELECT st.body
            FROM %1$s_steps AS st
            LEFT JOIN %1$s_step_groups AS sg
                ON sg.id = st.group_id
                AND sg.entity_id = st.item_id
            WHERE st.item_id = entity.id
                AND st.finished = 0
            ORDER BY (st.group_id IS NOT NULL) ASC,
                sg.ordering ASC,
                sg.id ASC,
                st.ordering ASC,
                st.id ASC
            LIMIT 1) AS next_step';
    }

    protected function comments(): void
    {
        $this->selectSql[] = '(SELECT MAX(cmt.created_at)
            FROM %1$s_comments AS cmt
            WHERE cmt.item_id = entity.id) AS recent_comment';
    }

    /**
     * anon filter
     */
    protected function canAnon(): string
    {
        return sprintf(
            'entity.canread_base = %d',
            BasePermissions::Full->value,
        );
    }

    /**
     * base pub filter
     */
    protected function canBasePub(string $can): string
    {
        return sprintf(
            'entity.%s_base = %d',
            $can,
            BasePermissions::Full->value,
        );
    }

    /**
     * base org filter
     */
    protected function canBaseOrg(string $can): string
    {
        return sprintf(
            'entity.%s_base = %d',
            $can,
            BasePermissions::Organization->value,
        );
    }

    /**
     * base team filter
     */
    protected function canBaseTeam(string $can): string
    {
        return sprintf(
            '(entity.%s_base = %d
                AND users2teams.teams_id = entity.team)',
            $can,
            BasePermissions::Team->value,
        );
    }

    /**
     * base user filter
     * entities are accessible for admins too
     */
    protected function canBaseUser(string $can): string
    {
        return sprintf(
            '(entity.%s_base = %d
                AND entity.userid = %s
                AND users2teams.teams_id = entity.team)',
            $can,
            BasePermissions::User->value,
            $this->entity->Users->isAdmin
                ? 'users2teams.users_id'
                : ':userid',
        );
    }

    /**
     * base user only filter
     * entities are listed only if we own them
     */
    protected function canBaseUserOnly(string $can): string
    {
        return sprintf(
            '(entity.%s_base = %d
                AND entity.userid = :userid
                AND users2teams.teams_id = entity.team)',
            $can,
            BasePermissions::UserOnly->value,
        );
    }

    /**
     * teams filter
     */
    protected function canTeams(string $can): string
    {
        // cross-team permissions must only consider active memberships where the user is not restricted
        $teamsOfUser = $this->entity->Users->getTeamIdsForSharing();
        // UltraAdmin used by cli exports has no regular team membership data
        // so preserve the current team as a fallback for that special case
        if ($this->entity->Users->userid === null && $this->entity->Users->team !== null) {
            $teamsOfUser = array($this->entity->Users->team);
        }

        if (!empty($teamsOfUser)) {
            // JSON_OVERLAPS checks for the intersection of two arrays
            // for instance [4,5,6] vs [2,6] has 6 in common -> 1 (true)
            return sprintf(
                "JSON_OVERLAPS(entity.%s->'$.teams', CAST('[%s]' AS JSON))",
                $can,
                implode(', ', $teamsOfUser),
            );
        }
        // no active team membership = no explicit cross-team permission
        return '0';
    }

    /**
     * teamgroups filter
     */
    protected function canTeamGroups(string $can): string
    {
        $teamgroupsOfUser = $this->entity->Users->getTeamGroupIds();
        if (!empty($teamgroupsOfUser)) {
            // JSON_OVERLAPS checks for the intersection of two arrays
            // for instance [4,5,6] vs [2,6] has 6 in common -> 1 (true)
            return sprintf(
                "JSON_OVERLAPS(entity.%s->'$.teamgroups', CAST('[%s]' AS JSON))",
                $can,
                implode(', ', $teamgroupsOfUser),
            );
        }
        return '0';
    }

    /**
     * users filter
     */
    protected function canUsers(string $can): string
    {
        return ":userid MEMBER OF (entity.$can->>'$.users')";
    }

    /**
     * Get the conditions granting an access type (canread, canwrite, canbook) on the entity
     */
    private function getCanSql(string $can): string
    {
        // a restricted user only gets access through ownership or explicit sharing with them or one of their teamgroups
        if ($this->entity->Users->isRestricted()) {
            return implode(' OR ', array(
                'entity.userid = :userid',
                $this->canTeamGroups($can),
                $this->canUsers($can),
            ));
        }
        return implode(' OR ', array(
            $this->canBasePub($can),
            $this->canBaseOrg($can),
            $this->canBaseTeam($can),
            $this->canBaseUser($can),
            $this->canBaseUserOnly($can),
            $this->canTeams($can),
            $this->canTeamGroups($can),
            $this->canUsers($can),
        ));
    }

    /**
     * When listing entities, we only know that we can read them, so also compute if we can write to them
     * This way the correct action buttons can be displayed. It follows the logic of Permissions::getWrite()
     * Note: it relies on the users2teams join from userTeamMembership()
     */
    private function writeAccess(): void
    {
        // anonymous users cannot write anything
        if ($this->entity->Users instanceof AnonymousUser) {
            $this->selectSql[] = '0 AS has_write_access';
            return;
        }
        $this->selectSql[] = sprintf(
            'CASE WHEN (%s) AND (%s OR entity.userid = :userid) THEN 1 ELSE 0 END AS has_write_access',
            $this->canWriteIfLocked(),
            $this->getCanSql(AccessType::Write->value),
        );
    }

    /**
     * A locked entity can only be written to by the user who locked it or by an Admin of the entity team
     */
    private function canWriteIfLocked(): string
    {
        return 'entity.locked = 0
            OR entity.lockedby = :userid
            OR EXISTS (
                SELECT 1
                FROM users2teams AS admin_u2t
                WHERE admin_u2t.users_id = :userid
                    AND admin_u2t.teams_id = entity.team
                    AND admin_u2t.is_admin = 1
                    AND admin_u2t.is_archived = 0
            )';
    }

    /**
     * Deleted entries are only listed to those who can restore them: the owner or users with write access
     * Write access follows Permissions::getWrite(), so a locked entry needs the locker or an Admin of its team
     * Keep in sync with AbstractEntity::canOrExplode()
     */
    private function canSeeDeleted(): string
    {
        if ($this->entity->Users instanceof AnonymousUser) {
            return sprintf(' AND entity.state != %d', State::Deleted->value);
        }
        return sprintf(
            ' AND (entity.state != %d OR entity.userid = :userid OR ((%s) AND (%s)))',
            State::Deleted->value,
            $this->canWriteIfLocked(),
            $this->getCanSql(AccessType::Write->value),
        );
    }

    private function userTeamMembership(): void
    {
        $this->joinsSql[] = $this->getUserTeamMembershipJoinSql();
    }

    private function getUserTeamMembershipJoinSql(): string
    {
        return sprintf(
            'LEFT JOIN users2teams
                ON (users2teams.users_id = entity.userid
                    AND users2teams.teams_id = %d)',
            $this->entity->Users->getTeam(),
        );
    }

    private function teamEvents(): void
    {
        if ($this->entity instanceof Experiments) {
            $eventsColumn = 'experiment';
        } elseif ($this->entity instanceof Items) {
            $this->selectSql[] = 'entity.is_bookable';
            $this->selectSql[] = 'COALESCE((
                SELECT JSON_ARRAYAGG(userid)
                FROM items_booking_approvers
                WHERE entity_id = entity.id
            ), JSON_ARRAY()) AS approvers';
            // LEFT() turns the TIME into HH:MM, as Check::bookingHours() expects it, without a % that would trip the sprintf() of getReadSqlBeforeWhere()
            $this->selectSql[] = "COALESCE((
                SELECT JSON_ARRAYAGG(JSON_OBJECT('day', weekday, 'start', LEFT(start_time, 5), 'end', LEFT(end_time, 5)))
                FROM items_booking_hours
                WHERE entity_id = entity.id
            ), JSON_ARRAY()) AS booking_hours";
            $eventsColumn = 'item_link = entity.id OR team_events.item';
        } elseif ($this->entity instanceof AbstractTemplateEntity) {
            return;
        } else {
            throw new ImproperActionException('Nope.');
        }
        $this->selectSql[] = "GROUP_CONCAT(
                DISTINCT team_events.start
                ORDER BY team_events.start
                SEPARATOR '|'
            ) AS events_start,
            GROUP_CONCAT(
                DISTINCT team_events.item
                ORDER BY team_events.start
                SEPARATOR '|'
            ) AS events_start_itemid";

        // only select events from the future
        $this->joinsSql[] = "LEFT JOIN team_events
            ON ((team_events.$eventsColumn = entity.id)
                AND team_events.start > NOW())";
    }

    private function usersTeams(): void
    {
        $this->selectSql[] = "users.firstname,
            users.lastname,
            users.orcid,
            CONCAT(users.firstname, ' ', users.lastname) AS fullname,
            teams.name AS team_name";

        $this->joinsSql[] = 'LEFT JOIN users
            ON (users.userid = entity.userid)';

        $this->joinsSql[] = 'LEFT JOIN teams
            ON (entity.team = teams.id)';
    }
}
