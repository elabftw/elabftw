<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\CanScope;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;

use function array_unshift;
use function implode;
use function sprintf;

/**
 * The SQL conditions granting an access type (read, write, book) on entries: the only place they are written,
 * so all the queries apply the same rules. The query must bind :userid.
 */
final class CanSqlBuilder
{
    /**
     * @param bool $withOwner the owner of an entry has access to it. Always true with CanScope::Access, like Permissions::getCan().
     *                        A restricted user always has access to their entries.
     */
    public function __construct(
        private readonly Users $requester,
        private readonly PermissionColumns $columns,
        private readonly CanScope $scope = CanScope::Access,
        private readonly bool $withOwner = true,
    ) {}

    public function getCanFilter(): string
    {
        return ' AND ' . $this->getCanCondition();
    }

    /**
     * The condition alone, for a JOIN or a CASE
     */
    public function getCanCondition(): string
    {
        $sql = sprintf('(%s)', implode(' OR ', $this->getRules()));
        if ($this->requester instanceof AnonymousUser) {
            return sprintf('(%s AND %s)', $this->canAnon(), $sql);
        }
        return $sql;
    }

    private function getRules(): array
    {
        // a restricted user only gets access through ownership or explicit sharing with them or one of their teamgroups
        if ($this->requester->isRestricted()) {
            return array(
                $this->canOwner(),
                $this->canTeamGroups(),
                $this->canUsers(),
            );
        }
        $rules = array(
            $this->canBasePubOrg(),
            $this->canBaseTeam(),
            $this->canBaseUser(),
            $this->canBaseUserOnly(),
            $this->canTeams(),
            $this->canTeamGroups(),
            $this->canUsers(),
        );
        if ($this->withOwner || $this->scope === CanScope::Access) {
            array_unshift($rules, $this->canOwner());
        }
        return $rules;
    }

    /**
     * anon filter
     */
    private function canAnon(): string
    {
        return sprintf(
            '%s = %d',
            $this->columns->readBase,
            BasePermissions::Full->value,
        );
    }

    private function canOwner(): string
    {
        return sprintf('%s = :userid', $this->columns->userid);
    }

    /**
     * base pub / org filter
     */
    private function canBasePubOrg(): string
    {
        return sprintf(
            '%s IN (%d, %d)',
            $this->columns->base,
            BasePermissions::Full->value,
            BasePermissions::Organization->value,
        );
    }

    /**
     * base team filter
     */
    private function canBaseTeam(): string
    {
        if ($this->scope === CanScope::Listing) {
            return sprintf(
                '(%s = %d
                    AND users2teams.teams_id = %s)',
                $this->columns->base,
                BasePermissions::Team->value,
                $this->columns->team,
            );
        }
        return sprintf(
            '(%s = %d
                AND %s = %d)',
            $this->columns->base,
            BasePermissions::Team->value,
            $this->columns->team,
            $this->requester->team ?? 0,
        );
    }

    /**
     * base user filter
     * entities are accessible for admins too
     */
    private function canBaseUser(): string
    {
        if ($this->scope === CanScope::Listing) {
            // the users2teams join is on the owner: for an Admin of the current team, any owner in it matches
            return sprintf(
                '(%s = %d
                    AND %s = %s
                    AND users2teams.teams_id = %s)',
                $this->columns->base,
                BasePermissions::User->value,
                $this->columns->userid,
                $this->requester->isAdmin ? 'users2teams.users_id' : ':userid',
                $this->columns->team,
            );
        }
        return sprintf(
            '(%1$s = %2$d
                AND (%3$s = :userid
                    OR EXISTS (
                        SELECT 1
                        FROM users2teams u2t
                        WHERE u2t.users_id = :userid
                          AND u2t.teams_id = %4$s
                          AND u2t.is_admin = 1
                          AND u2t.is_archived = 0
                      )
                )
            )',
            $this->columns->base,
            BasePermissions::User->value,
            $this->columns->userid,
            $this->columns->team,
        );
    }

    /**
     * base user only filter
     * entities are listed only if we own them
     */
    private function canBaseUserOnly(): string
    {
        return sprintf(
            '(%s = %d
                AND %s = :userid%s)',
            $this->columns->base,
            BasePermissions::UserOnly->value,
            $this->columns->userid,
            $this->scope === CanScope::Listing
                ? sprintf(' AND users2teams.teams_id = %s', $this->columns->team)
                : '',
        );
    }

    /**
     * teams filter
     */
    private function canTeams(): string
    {
        // only active memberships where the user is not restricted grant access: an archived team must no longer grant access
        $teamsOfUser = $this->requester->getTeamIdsForSharing();
        // UltraAdmin used by cli exports has no regular team membership data
        // so preserve the current team as a fallback for that special case
        if ($this->scope === CanScope::Listing && $this->requester->userid === null && $this->requester->team !== null) {
            $teamsOfUser = array($this->requester->team);
        }
        if (empty($teamsOfUser)) {
            return '0';
        }
        // JSON_OVERLAPS checks for the intersection of two arrays
        // for instance [4,5,6] vs [2,6] has 6 in common -> 1 (true)
        // JSON_EXTRACT and not the -> operator, which only works on a column
        return sprintf(
            "JSON_OVERLAPS(JSON_EXTRACT(%s, '$.teams'), CAST('[%s]' AS JSON))",
            $this->columns->can,
            implode(', ', $teamsOfUser),
        );
    }

    /**
     * teamgroups filter
     */
    private function canTeamGroups(): string
    {
        $teamgroupsOfUser = $this->requester->getTeamGroupIds();
        if (empty($teamgroupsOfUser)) {
            return '0';
        }
        return sprintf(
            "JSON_OVERLAPS(JSON_EXTRACT(%s, '$.teamgroups'), CAST('[%s]' AS JSON))",
            $this->columns->can,
            implode(', ', $teamgroupsOfUser),
        );
    }

    /**
     * users filter
     */
    private function canUsers(): string
    {
        // JSON_UNQUOTE(JSON_EXTRACT()) is the ->> operator, which only works on a column
        return sprintf(
            ":userid MEMBER OF (JSON_UNQUOTE(JSON_EXTRACT(%s, '$.users')))",
            $this->columns->can,
        );
    }
}
