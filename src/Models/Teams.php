<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012, 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Enums\Action;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Notifications\OnboardingEmail;
use Elabftw\Models\Users\Users;
use Elabftw\Params\TeamParam;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamsHelper;
use Elabftw\Services\UsersHelper;
use Elabftw\Traits\SetIdTrait;
use Override;
use PDO;
use PDOStatement;

use function array_diff;
use function trim;
use function array_column;
use function array_filter;
use function array_intersect;
use function array_map;
use function array_values;
use function implode;
use function is_array;

/**
 * All about the teams
 */
final class Teams extends AbstractRest
{
    use SetIdTrait;

    public array $teamArr = array();

    public function __construct(public Users $Users, ?int $id = null)
    {
        parent::__construct();
        $this->setId($id);
        if ($this->id) {
            $this->teamArr = $this->selectOne();
        }
    }

    /**
     * Make sure that the teams exist. Input can be an array of team name, id or orgid
     * and the response is an array of teams, with id and name for each
     * Input can come from external auth and reference an uncreated team
     * so with this the team will be created on the fly (if it's allowed)
     * Hidden teams stay excluded by default so external authentication cannot target them.
     */
    public function getTeamsFromIdOrNameOrOrgidArray(
        array $teams,
        bool $allowTeamCreation = false,
        bool $includeHiddenTeams = false,
    ): array {
        $res = array();
        $visibilitySql = $includeHiddenTeams ? '' : 'visible = 1 AND ';
        $sql = 'SELECT id, name FROM teams WHERE ' . $visibilitySql . '(id = :query OR name = :query OR orgid = :query)';
        $existsSql = 'SELECT 1 FROM teams WHERE id = :query OR name = :query OR orgid = :query LIMIT 1';
        $req = $this->Db->prepare($sql);
        $existsReq = $this->Db->prepare($existsSql);
        foreach ($teams as $query) {
            $identifier = trim((string) $query);
            $req->bindValue(':query', $identifier);
            $this->Db->execute($req);
            $team = $req->fetch();
            // team was not found, we need to create it, but only if we're allowed to
            if ($team === false && $allowTeamCreation === true) {
                $existsReq->bindValue(':query', $identifier);
                $this->Db->execute($existsReq);
                // Only create if the team does not already exist, including hidden teams.
                if ($existsReq->fetch() === false) {
                    $freshTeam = new self($this->Users, $this->create($identifier));
                    $team = $freshTeam->selectOne();
                }
            }
            // this prevents adding a bool(false)
            if (is_array($team)) {
                $res[] = $team;
            }
        }
        if (empty($res)) {
            throw new ImproperActionException('At least one team must be provided: none were found.');
        }
        return $res;
    }

    /**
     * When the user logs in, make sure that the teams they are part of
     * are the same teams than the one sent by an external auth
     *
     * @param array<array-key, mixed> $teams
     */
    public function synchronize(int $userid, array $teams): void
    {
        $Users2Teams = new Users2Teams($this->Users);
        $teamIdArr = array_column($teams, 'id');
        // get the difference between the teams sent by idp
        // and the teams that the user is in
        $UsersHelper = new UsersHelper($userid);
        $currentTeams = $UsersHelper->getTeamsIdFromUserid();

        $addToTeams = array_diff($teamIdArr, $currentTeams);
        $isValidated = $this->Users->userData['validated'] === 1;
        foreach ($addToTeams as $teamId) {
            $isAdmin = (new TeamsHelper($teamId))->isFirstUserInTeam()
                ? BinaryValue::True
                : BinaryValue::False;
            $Users2Teams->create($userid, $teamId, $isAdmin, $isValidated);
        }
        $currentTeams = $UsersHelper->getTeamsIdFromUserid();

        $rmFromTeams = array_diff($currentTeams, $teamIdArr);
        $Users2Teams->rmUserFromTeams($userid, $rmFromTeams);
    }

    #[Override]
    public function getApiPath(): string
    {
        return 'api/v2/teams/';
    }

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        $this->canWriteOrExplode();
        return match ($action) {
            Action::Create => $this->create($reqBody['name'] ?? 'New team name'),
            default => throw new ImproperActionException('Incorrect action for teams.'),
        };
    }

    /**
     * Read one team
     */
    #[Override]
    public function readOne(): array
    {
        // allow sysadmin to read any team from api, but a non sysadmin can only query a team they are part of
        $TeamsHelper = new TeamsHelper($this->id ?? -1);

        if (!$TeamsHelper->isUserInTeam($this->Users->getUserid()) && !$this->Users->userData['is_sysadmin']) {
            throw new ImproperActionException('Cannot query team information if not part of that team or not Sysadmin!');
        }
        return $this->selectOne();
    }

    public function selectOne(): array
    {
        $sql = 'SELECT * FROM `teams` WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        return $this->Db->fetch($req);
    }

    /**
     * Read all teams: Sysadmin will get a complete response with all columns, user will get simple result
     */
    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        if ($this->Users->requester->isSysadmin()) {
            return $this->selectAll();
        }
        return $this->readAllVisible();
    }

    // for sysadmin via api or if we need all
    public function selectAll(): array
    {
        $sql = 'SELECT * FROM teams ORDER BY name ASC';
        $req = $this->Db->prepare($sql);
        $this->Db->execute($req);

        return $req->fetchAll();
    }

    /**
     * Resolve team ids (from a permissions json) into names for display
     * A hidden team is only resolved for its members and for Sysadmins
     */
    public function readNamesFromIds(array $idArr): array
    {
        $onlyIds = array_values(array_filter(array_map('intval', $idArr), fn(int $id): bool => $id > 0));
        if (empty($onlyIds)) {
            return array();
        }
        $sql = 'SELECT teams.id, teams.name FROM teams WHERE teams.id IN (' . implode(',', $onlyIds) . ')' . $this->getVisibilitySql() . ' ORDER BY teams.name ASC';
        $req = $this->Db->prepare($sql);
        $this->bindVisibility($req);
        $this->Db->execute($req);

        return $req->fetchAll();
    }

    /**
     * Id and name of the teams the requester can know about: visible teams and the teams they are part of
     * A Sysadmin gets all the teams
     */
    public function readAllForRequester(): array
    {
        $sql = 'SELECT teams.id, teams.name FROM teams WHERE 1 = 1' . $this->getVisibilitySql() . ' ORDER BY teams.name ASC';
        $req = $this->Db->prepare($sql);
        $this->bindVisibility($req);
        $this->Db->execute($req);

        return $req->fetchAll();
    }

    // if all you need is a name/id for all visible teams
    public function readAllVisible(): array
    {
        $sql = 'SELECT id, name FROM teams WHERE visible = 1 ORDER BY name ASC';
        $req = $this->Db->prepare($sql);
        $this->Db->execute($req);

        return $req->fetchAll();
    }

    public function sendOnboardingEmailToUser(int $userid, BinaryValue $forAdmin): int
    {
        if ($this->teamArr['onboarding_email_active'] === 1) {
            $targetUser = new Users($userid);
            return new OnboardingEmail($targetUser, $this->id ?? -1, $forAdmin->toBoolean())->create();
        }
        return 0;
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $this->canWriteOrExplode();

        match ($action) {
            Action::Archive => throw new ImproperActionException('Feature not implemented.'),
            Action::Update => (
                function () use ($params) {
                    foreach ($params as $key => $value) {
                        // make sure the selected ontology provider exists, a 0 or empty value removes it
                        if ($key === 'ontology_provider' && (int) $value > 0) {
                            new OntologyProviders($this->Users, (int) $value)->readOne();
                        }
                        $this->update(new TeamParam($key, (string) $value));
                    }
                }
            )(),
            Action::SendOnboardingEmails => $this->sendOnboardingEmails($params['userids']),
            default => throw new ImproperActionException('Incorrect action for teams.'),
        };
        return $this->readOne();
    }

    /**
     * Delete a team only if all the stats are at zero
     */
    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->canWriteOrExplode();

        // check for stats, should be 0
        $count = $this->getStats($this->id ?? 0);

        if ($count['totxp'] !== 0 || $count['totdb'] !== 0 || $count['all_users_count'] !== 0) {
            throw new ImproperActionException('The team is not empty! Aborting deletion!');
        }

        /*
         * foreign keys will take care of deleting associated data (like status or experiments_templates)
         * IMPORTANT NOTE: the deletion of status will delete the experiments that have this status, too!
         * so even if the experiments have been moved around, if the status still belongs to the deleted team,
         * the experiment will get deleted.
         * so don't rely on fk to delete the status, but run it through the Status->delete first,
         * it will check if experiments have the status and show an error
         */
        $sql = 'SELECT id FROM experiments_status WHERE team = :team';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':team', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        $statusArr = $req->fetchAll();
        $Status = new ExperimentsStatus($this);
        foreach ($statusArr as $status) {
            $Status->setId($status['id']);
            $Status->destroy();
        }

        $sql = 'DELETE FROM teams WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    /**
     * Get statistics for a team
     */
    public function getStats(?int $team = null): array
    {
        $sql = 'SELECT
            (
                SELECT COUNT(users2teams.users_id) FROM users2teams WHERE users2teams.teams_id = :team AND users2teams.is_archived = 0
            ) AS active_users_count,
            (SELECT COUNT(users.userid)
                FROM users
                CROSS JOIN users2teams
                    ON (users2teams.users_id = users.userid)
                WHERE users2teams.teams_id = :team
            ) AS all_users_count,
            (SELECT COUNT(users.userid)
                FROM users
                CROSS JOIN users2teams
                    ON (users2teams.users_id = users.userid)
                WHERE users2teams.teams_id = :team AND users2teams.is_admin = 1
            ) AS active_admins_count,
            (SELECT COUNT(items.id)
                FROM items
                WHERE items.team = :team
                    AND items.state IN (:state_normal, :state_archived)
            ) AS totdb,
            (SELECT COUNT(experiments.id)
                FROM experiments
                WHERE experiments.team = :team
                    AND experiments.state IN (:state_normal, :state_archived)
            ) AS totxp,
            (SELECT COUNT(experiments.id)
                FROM experiments
                WHERE experiments.team = :team
                    AND experiments.state IN (:state_normal, :state_archived)
                    AND experiments.timestamped = 1
            ) AS totxpts';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':team', $team ?? $this->id, PDO::PARAM_INT);
        $req->bindValue(':state_normal', State::Normal->value, PDO::PARAM_INT);
        $req->bindValue(':state_archived', State::Archived->value, PDO::PARAM_INT);
        $this->Db->execute($req);

        $res = $req->fetch(PDO::FETCH_NAMED);
        if ($res === false) {
            return array();
        }

        return $res;
    }

    public function canWrite(): bool
    {
        if ($this->Users->isSysadmin()) {
            return true;
        }
        if ($this->id === null) {
            return false;
        }
        $TeamsHelper = new TeamsHelper($this->id);

        if ($TeamsHelper->isAdminInTeam($this->Users->getUserid())) {
            return true;
        }
        return false;
    }

    public function canWriteOrExplode(): void
    {
        if (!$this->canWrite()) {
            throw new ForbiddenException('User tried to update a team setting but they are not admin of that team.');
        }
    }

    public function create(string $name): int
    {
        $name = Filter::title($name);

        $sql = 'INSERT INTO teams (name) VALUES (:name)';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':name', $name);
        $this->Db->execute($req);
        // grab the team ID
        $newId = $this->Db->lastInsertId();
        $this->setId($newId);

        // create default experiments status set
        $Status = new ExperimentsStatus($this);
        $Status->createDefault();

        return $newId;
    }

    public function update(TeamParam $params): bool
    {
        $sql = 'UPDATE teams SET ' . $params->getColumn() . ' = :content WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $params->getContent());
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    /**
     * Restrict teams to the ones the requester can know about: visible teams and teams they are part of
     * Without this, the name of hidden teams is disclosed to anyone. Sysadmins see all the teams.
     */
    private function getVisibilitySql(): string
    {
        if ($this->Users->requester->isSysadmin()) {
            return '';
        }
        return ' AND (teams.visible = 1 OR teams.id IN (SELECT users2teams.teams_id FROM users2teams WHERE users2teams.users_id = :visibility_userid))';
    }

    private function bindVisibility(PDOStatement $req): void
    {
        if ($this->Users->requester->isSysadmin()) {
            return;
        }
        $req->bindValue(':visibility_userid', $this->Users->requester->userid ?? 0, PDO::PARAM_INT);
    }

    private function sendOnboardingEmails(array $userids): void
    {
        // validate that userid is part of team and active
        foreach (array_intersect(array_column($this->Users->readAllActiveFromTeam(), 'userid'), $userids) as $userid) {
            $targetUser = new Users($userid);
            /** @psalm-suppress PossiblyNullArgument */
            (new OnboardingEmail($targetUser, $this->id))->create();
        }
    }
}
