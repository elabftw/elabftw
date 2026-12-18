<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\AuditEvent\PermissionLevelChanged;
use Elabftw\AuditEvent\TeamAddition;
use Elabftw\AuditEvent\TeamRemoval;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\Users2TeamsTargets;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Notifications\OnboardingEmail;
use Elabftw\Models\Users\Users;
use Elabftw\Services\UsersHelper;
use Elabftw\Services\TeamsHelper;
use Elabftw\Services\UserArchiver;
use PDO;

use function count;
use function _;

/**
 * Manage the link between users and teams
 */
final class Users2Teams
{
    protected Db $Db;

    public function __construct(private Users $requester)
    {
        $this->Db = Db::getConnection();
    }

    /**
     * Add one user to one team
     */
    public function create(int $userid, int $teamid, BinaryValue $isAdmin = BinaryValue::False, bool $isValidated = false): bool
    {
        // primary key will take care of ensuring there are no duplicate tuples
        $sql = 'INSERT IGNORE INTO users2teams (`users_id`, `teams_id`, `is_admin`) VALUES (:userid, :team, :is_admin);';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':team', $teamid, PDO::PARAM_INT);
        $req->bindValue(':is_admin', $isAdmin->value, PDO::PARAM_INT);
        $this->Db->execute($req);
        // INSERT IGNORE silently skips duplicate rows; rowCount() = 0 means the user was already in the team
        $wasInserted = $req->rowCount() > 0;

        // only audit and notify when an actual new assignment was created
        if ($wasInserted) {
            AuditLogs::create(new TeamAddition($teamid, $isAdmin->value, $this->requester->userid ?? 0, $userid));
            if ($isValidated) {
                new Teams($this->requester, $teamid)->sendOnboardingEmailToUser($userid, $isAdmin);
            }
        }

        return $wasInserted;
    }

    // archive user in all teams
    public function archive(int $targetUserid): int
    {
        $this->requester->isSysadminOrExplode();
        $UsersHelper = new UsersHelper($targetUserid);
        $teams = $UsersHelper->getTeamsFromUserid();
        foreach ($teams as $team) {
            $this->patchIsArchivedNoPermCheck($targetUserid, $team['id'], BinaryValue::True);
        }
        return count($teams);
    }

    public function patchUser2Team(array $params, int $targetUserid): int
    {
        return $this->patchIsSomething(
            Users2TeamsTargets::from($params['target']),
            $targetUserid,
            (int) $params['team'],
            BinaryValue::from((int) $params['content']),
        );
    }

    /**
     * Add one user to n teams
     *
     * @param array<array-key, int> $teamIdArr this is the validated array of teams that exist
     */
    public function addUserToTeams(int $userid, array $teamIdArr, BinaryValue $isAdmin = BinaryValue::False, bool $isValidated = false): void
    {
        foreach ($teamIdArr as $teamId) {
            $this->create($userid, $teamId, $isAdmin, $isValidated);
        }
    }

    /**
     * Remove a user from teams
     *
     * @param array<array-key, int> $teamIdArr this is the validated array of teams that exist
     */
    public function rmUserFromTeams(int $userid, array $teamIdArr): void
    {
        foreach ($teamIdArr as $teamId) {
            $this->removeUserFromTeam($userid, $teamId);
        }
    }

    /**
     * Remove one user from a team
     */
    public function destroy(int $userid, int $teamid): array
    {
        // removing a membership can make a user's data look like it vanished from a team, so team Admins should archive instead
        if (!$this->requester->isSysadmin() && $this->requester->userData['can_manage_users2teams'] !== 1) {
            throw new ForbiddenException(_('Only a Sysadmin or a user with the "Can manage users/teams association" permission can remove a user from a team. Use the "Is Archived" property instead to mark them as inactive.'));
        }
        return $this->removeUserFromTeam($userid, $teamid);
    }

    private function removeUserFromTeam(int $userid, int $teamid): array
    {
        // make sure that the user is in more than one team before removing the team
        $UsersHelper = new UsersHelper($userid);
        if (count($UsersHelper->getTeamsFromUserid()) === 1) {
            throw new ImproperActionException('Cannot remove last team from user: users must belong to at least one team.');
        }
        $sql = 'DELETE FROM users2teams WHERE `users_id` = :userid AND `teams_id` = :team';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':team', $teamid, PDO::PARAM_INT);
        $this->Db->execute($req);
        // also remove any api key for that user in that team
        $ApiKeys = new ApiKeys(new Users($userid, $teamid));
        $ApiKeys->destroyInTeam($teamid);

        AuditLogs::create(new TeamRemoval($teamid, $this->requester->userid ?? 0, $userid));
        $Users = new Users($userid);
        return $Users->readOne();
    }

    private function requesterCanModifyInTeamOrExplode(int $teamid): void
    {
        $TeamsHelper = new TeamsHelper($teamid);
        if (!(
            $this->requester->isSysadmin()
            || $this->requester->userData['can_manage_users2teams']
            || $TeamsHelper->isAdminInTeam($this->requester->userData['userid'])
        )) {
            throw new ForbiddenException('User tried to modify a team where they are not admin');
        }
    }

    private function patchIsAdmin(int $userid, int $teamid, BinaryValue $isAdmin): int
    {
        // Sysadmins keep their management access after dropping a team Admin role.
        if ($userid === $this->requester->userid && $isAdmin === BinaryValue::False && !$this->requester->isSysadmin()) {
            throw new ForbiddenException(_('You cannot demote yourself.'));
        }
        $this->requesterCanModifyInTeamOrExplode($teamid);
        $promoteToAdmin = $isAdmin->toBoolean() && !$this->wasAdminAlready($userid);

        $sql = 'UPDATE users2teams SET is_admin = :is_admin WHERE `users_id` = :userid AND `teams_id` = :team';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':is_admin', $isAdmin->value, PDO::PARAM_INT);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':team', $teamid, PDO::PARAM_INT);

        $this->Db->execute($req);

        // send the admin onboarding email only when user becomes admin the first time
        if ($promoteToAdmin
            && (Config::getConfig())->configArr['onboarding_email_active'] === '1'
        ) {
            $targetUser = new Users($userid);
            (new OnboardingEmail($targetUser, -1, $promoteToAdmin))->create();
        }
        /** @psalm-suppress PossiblyNullArgument */
        AuditLogs::create(new PermissionLevelChanged($this->requester->userid, $userid, Users2TeamsTargets::IsAdmin, $isAdmin->value, $teamid));
        return $isAdmin->value;
    }

    private function patchIsArchived(int $userid, int $teamid, BinaryValue $content): int
    {
        $this->requesterCanModifyInTeamOrExplode($teamid);
        return $this->patchIsArchivedNoPermCheck($userid, $teamid, $content);
    }

    private function patchIsArchivedNoPermCheck(int $userid, int $teamid, BinaryValue $content): int
    {
        return new UserArchiver($this->requester, new Users($userid, $teamid))
            ->setArchived($content)->value;
    }

    // Admins of the team can restrict a user (e.g. a student) so they only see their own entries and explicitly shared ones
    private function patchIsRestricted(int $userid, int $teamid, BinaryValue $isRestricted): int
    {
        $this->requesterCanModifyInTeamOrExplode($teamid);
        $sql = 'UPDATE users2teams SET is_restricted = :is_restricted WHERE `users_id` = :userid AND `teams_id` = :team';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':is_restricted', $isRestricted->value, PDO::PARAM_INT);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':team', $teamid, PDO::PARAM_INT);
        $this->Db->execute($req);
        /** @psalm-suppress PossiblyNullArgument */
        AuditLogs::create(new PermissionLevelChanged($this->requester->userid, $userid, Users2TeamsTargets::IsRestricted, $isRestricted->value, $teamid));
        return $isRestricted->value;
    }

    private function patchIsSomething(Users2TeamsTargets $what, int $userid, int $teamid, BinaryValue $content): int
    {
        if ($what === Users2TeamsTargets::IsAdmin) {
            return $this->patchIsAdmin($userid, $teamid, $content);
        }
        if ($what === Users2TeamsTargets::IsArchived) {
            return $this->patchIsArchived($userid, $teamid, $content);
        }
        if ($what === Users2TeamsTargets::IsRestricted) {
            return $this->patchIsRestricted($userid, $teamid, $content);
        }
        // only sysdamin can do that
        if (!$this->requester->isSysadmin()) {
            throw new ForbiddenException('Only a sysadmin can modify is_owner value.');
        }
        $sql = 'UPDATE users2teams SET ' . $what->value . ' = :content WHERE `users_id` = :userid AND `teams_id` = :team';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $content->value, PDO::PARAM_INT);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':team', $teamid, PDO::PARAM_INT);

        $this->Db->execute($req);
        return $content->value;
    }

    private function wasAdminAlready(int $userid): bool
    {
        $sql = 'SELECT COUNT(users_id)
                FROM users2teams
                WHERE `users_id` = :userid
                    AND `is_admin` = 1';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchColumn() > 0;
    }
}
