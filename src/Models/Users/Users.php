<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models\Users;

use Elabftw\AuditEvent\PasswordChanged;
use Elabftw\AuditEvent\TosAccepted;
use Elabftw\AuditEvent\UserAttributeChanged;
use Elabftw\AuditEvent\UserDeleted;
use Elabftw\AuditEvent\UserRegister;
use Elabftw\Auth\MfaEnrollment;
use Elabftw\Auth\Local;
use Elabftw\Elabftw\BuildInfo;
use Elabftw\Elabftw\Db;
use Elabftw\Elabftw\LocalPassword;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\PasswordComplexity;
use Elabftw\Enums\State;
use Elabftw\Enums\Usergroup;
use Elabftw\Enums\UsersColumn;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidCredentialsException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Hash\LocalPasswordHash;
use Elabftw\Interfaces\PasswordInterface;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\AbstractRest;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Config;
use Elabftw\Models\Notifications\OnboardingEmail;
use Elabftw\Models\Notifications\SelfIsValidated;
use Elabftw\Models\Notifications\SelfNeedValidation;
use Elabftw\Models\Notifications\UserCreated;
use Elabftw\Models\Notifications\UserNeedValidation;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Users2Teams;
use Elabftw\Params\UserParams;
use Elabftw\Services\EmailValidator;
use Elabftw\Services\Filter;
use Elabftw\Services\PasswordValidator;
use Elabftw\Services\TeamsHelper;
use Elabftw\Services\UserCreator;
use Elabftw\Services\UsersHelper;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Override;
use RuntimeException;

use function _;
use function array_column;
use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_values;
use function implode;
use function in_array;
use function json_decode;
use function sprintf;
use function strtolower;
use function strlen;
use function strrpos;
use function substr;

/**
 * Users
 */
class Users extends AbstractRest
{
    public bool $needValidation = false;

    public array $userData = array();

    public self $requester;

    public bool $isAdmin = false;

    /**
     * Id of the api key used to authenticate this request, if any. Not a secret: it is the
     * primary key of the api_keys row, and it lets a webhook subscriber recognise the changes
     * it made itself through its own key.
     */
    public ?int $apiKeyId = null;

    /**
     * Userid of the Sysadmin or Admin currently impersonating this user, if any.
     * Only set for session based requests, it makes the session read-only (see ImpersonationGuard).
     */
    public ?int $impersonatorId = null;

    // ids of the team groups of the user, read once per request, see getTeamGroupIds()
    private ?array $teamGroupIds = null;

    public function __construct(public ?int $userid = null, public ?int $team = null, ?self $requester = null)
    {
        parent::__construct();
        if ($userid !== null) {
            $this->readOneFull();
            if ($team !== null) {
                // the memberships come with the user data, so no need for another query like TeamsHelper::isAdmin()
                $this->isAdmin = $this->isActiveAdminInTeam($team);
            }
        }
        $this->requester = $requester === null ? $this : $requester;
    }

    /**
     * Create a new user
     */
    public function createOne(
        string $email,
        array $teams,
        PasswordInterface $localPassword,
        string $firstname = '',
        string $lastname = '',
        ?Usergroup $usergroup = null,
        bool $automaticValidationEnabled = false,
        bool $alertAdmin = true,
        ?string $validUntil = null,
        ?string $orgid = null,
        ?string $orcid = null,
        bool $allowTeamCreation = false,
        bool $skipDomainValidation = false,
        BinaryValue $canManageCompounds = BinaryValue::False,
        BinaryValue $canManageInventoryLocations = BinaryValue::False,
        bool $includeHiddenTeams = false,
    ): int {
        $Config = Config::getConfig();
        $Teams = new Teams($this);

        // make sure that all the teams in which the user will be are created/exist
        // this might throw an exception if the team doesn't exist and we can't create it on the fly
        $teams = $Teams->getTeamsFromIdOrNameOrOrgidArray(
            $teams,
            $allowTeamCreation,
            $includeHiddenTeams,
        );
        $TeamsHelper = new TeamsHelper($teams[0]['id']);

        // make email lowercase every time
        $email = strtolower($email);
        $EmailValidator = new EmailValidator($email, (bool) $Config->configArr['admins_import_users'], $Config->configArr['email_domain'], skipDomainValidation: $skipDomainValidation);
        $EmailValidator->validate();

        $firstname = Filter::toPureString($firstname);
        $lastname = Filter::toPureString($lastname);

        // get the user group for the new users
        $usergroup ??= $TeamsHelper->getGroup();

        $isSysadmin = $usergroup === Usergroup::Sysadmin;

        // is user validated automatically (true) or by an admin (false)?
        $isValidated = $automaticValidationEnabled || !$Config->configArr['admin_validate'] || $usergroup !== Usergroup::User;

        $defaultCan = AbstractEntity::EMPTY_CAN_JSON;

        $sql = 'INSERT INTO users (
            `email`,
            `password_hash`,
            `firstname`,
            `lastname`,
            `validated`,
            `lang`,
            `valid_until`,
            `orgid`,
            `orcid`,
            `is_sysadmin`,
            `default_read`,
            `default_write`,
            `last_seen_version`,
            `can_manage_compounds`,
            `can_manage_inventory_locations`
        ) VALUES (
            :email,
            :password_hash,
            :firstname,
            :lastname,
            :validated,
            :lang,
            :valid_until,
            :orgid,
            :orcid,
            :is_sysadmin,
            :default_read,
            :default_write,
            :last_seen_version,
            :can_manage_compounds,
            :can_manage_inventory_locations);';
        $req = $this->Db->prepare($sql);

        $req->bindParam(':email', $email);
        $req->bindValue(':password_hash', $localPassword->toHash());
        $req->bindParam(':firstname', $firstname);
        $req->bindParam(':lastname', $lastname);
        $req->bindValue(':validated', $isValidated, PDO::PARAM_INT);
        $req->bindValue(':lang', $Config->configArr['lang']);
        $req->bindValue(':valid_until', $validUntil);
        $req->bindValue(':orgid', $orgid);
        $req->bindValue(':orcid', $orcid);
        $req->bindValue(':is_sysadmin', $isSysadmin, PDO::PARAM_INT);
        $req->bindValue(':default_read', $defaultCan);
        $req->bindValue(':default_write', $defaultCan);
        $req->bindValue(':last_seen_version', BuildInfo::VERSION_INT);
        $req->bindValue(':can_manage_compounds', $canManageCompounds->value);
        $req->bindValue(':can_manage_inventory_locations', $canManageInventoryLocations->value);
        $this->Db->execute($req);
        $this->userid = $this->Db->lastInsertId();

        // check if the team never had any member (archived ones included) before adding the user to the team
        $isFirstUser = $TeamsHelper->isFirstUserInTeam();
        // now add the user to the team
        $Users2Teams = new Users2Teams($this->requester);
        $Users2Teams->addUserToTeams(
            $this->userid,
            array_column($teams, 'id'),
            // transform Sysadmin to Admin because users2teams.is_admin is 1 (Admin) or 0 (User)
            ($usergroup === Usergroup::Sysadmin || $usergroup === Usergroup::Admin)
                ? BinaryValue::True
                : BinaryValue::False,
            $isValidated,
        );
        if ($alertAdmin && !$isFirstUser) {
            $this->notifyAdmins($TeamsHelper->getAllAdminsUserid(), $this->userid, $isValidated, $teams[0]['name']);
        }
        $targetUser = new self($this->userid);
        if ($isValidated) {
            // send the instance level onboarding email
            if ($Config->configArr['onboarding_email_active'] === '1') {
                new OnboardingEmail($targetUser, -1)->create();
            }
        } else {
            $Notifications = new SelfNeedValidation($targetUser);
            $Notifications->create();
            // set a flag to show correct message to user
            $this->needValidation = true;
        }
        // it's okay to not have requester for this (register page)
        AuditLogs::create(new UserRegister($this->requester->userid ?? 0, $this->userid));
        return $this->userid;
    }

    /**
     * Associate a teamless user with a visible team through the access-request flow.
     *
     * @return bool Whether an admin must validate the request before login
     */
    public function requestTeamAccess(int $teamId): bool
    {
        $TeamsHelper = new TeamsHelper($teamId);
        $TeamsHelper->teamIsVisibleOrExplode();
        $requiresValidation = (bool) Config::getConfig()->configArr['admin_validate'];
        $userid = $this->getUserid();

        return $this->Db->transaction(function () use ($teamId, $userid, $requiresValidation, $TeamsHelper): bool {
            // Serialize requests for this user so concurrent submissions cannot
            // associate the same account with several teams.
            $lockReq = $this->Db->prepare(
                'SELECT validated FROM users WHERE userid = :userid FOR UPDATE',
            );
            $lockReq->bindValue(':userid', $userid, PDO::PARAM_INT);
            $this->Db->execute($lockReq);
            $validated = $lockReq->fetchColumn();
            if ($validated === false) {
                throw new ResourceNotFoundException();
            }
            if ($validated !== 1) {
                throw new ImproperActionException(
                    'Cannot request team access: the user is not validated.',
                );
            }

            $membershipReq = $this->Db->prepare(
                'SELECT 1 FROM users2teams
                    WHERE users_id = :userid AND is_archived = 0
                    LIMIT 1',
            );
            $membershipReq->bindValue(':userid', $userid, PDO::PARAM_INT);
            $this->Db->execute($membershipReq);
            if ($membershipReq->fetchColumn() !== false) {
                throw new ImproperActionException(
                    'Cannot request team access: the user already has an active team.',
                );
            }

            // Recreate an archived target membership so its former permissions
            // cannot be restored by this self-service flow.
            $archivedMembershipReq = $this->Db->prepare(
                'DELETE FROM users2teams
                    WHERE users_id = :userid AND teams_id = :team AND is_archived = 1',
            );
            $archivedMembershipReq->bindValue(':userid', $userid, PDO::PARAM_INT);
            $archivedMembershipReq->bindValue(':team', $teamId, PDO::PARAM_INT);
            $this->Db->execute($archivedMembershipReq);

            $wasInserted = new Users2Teams($this)->create(
                $userid,
                $teamId,
                isValidated: !$requiresValidation,
            );
            if (!$wasInserted) {
                throw new ImproperActionException(
                    'Cannot request team access: this team is already associated with the user.',
                );
            }

            if ($requiresValidation) {
                $this->rawUpdate(UsersColumn::Validated, 0);
            }

            $this->notifyAdmins(
                $TeamsHelper->getAllAdminsUserid(),
                $userid,
                !$requiresValidation,
                new Teams($this, $teamId)->teamArr['name'],
            );
            if ($requiresValidation) {
                new SelfNeedValidation($this)->create();
            }
            return $requiresValidation;
        });
    }

    /**
     * Search users based on query. It searches in email, firstname, lastname
     *
     * @param string $query the searched term
     * @param int $teamId limit search to a given team or search all teams if 0
     */
    public function readFromQuery(
        string $query = '',
        int $teamId = 0,
        bool $onlyAdmins = false,
        bool $onlyArchived = false,
        bool $onlyActive = false,
    ): array {
        $teamFilterSql = '';
        if ($teamId > 0) {
            $teamFilterSql = 'JOIN users2teams AS u2t_filter
                              ON u2t_filter.users_id = u.userid
                              AND u2t_filter.teams_id = :team';
        }

        $archived = '';
        if ($onlyArchived) {
            $archived = 'AND u2t_all.is_archived = 1';
        }
        if ($onlyActive) {
            // when filtering on a team, the user must be active in that team, not just in any team
            $archived = $teamId > 0
                ? 'AND u2t_filter.is_archived = 0'
                : 'AND u2t_all.is_archived = 0';
        }

        $admins = '';
        if ($onlyAdmins) {
            $admins = 'AND u2t_all.is_admin = 1';
        }

        $sql = "SELECT
          u.userid,
          u.firstname,
          u.lastname,
          u.created_at,
          u.modified_at,
          u.orgid,
          u.email,
          (u.mfa_secret IS NOT NULL OR EXISTS (SELECT 1 FROM webauthn_credentials AS wc WHERE wc.users_id = u.userid)) AS has_mfa_enabled,
          u.validated,
          u.last_login,
          u.valid_until,
          u.is_sysadmin,
          u.can_manage_users2teams,
          u.can_manage_compounds,
          u.can_manage_inventory_locations,
          CONCAT(u.firstname, ' ', u.lastname) AS fullname,
          CONCAT(
            LEFT(IFNULL(u.firstname, 'Anonymous'),  1),
            LEFT(IFNULL(u.lastname,  'Anonymous'),  1)
          ) AS initials,
          u.orcid,
          u.validated,
          u.auth_service,
          sk.pubkey AS sig_pubkey,
          JSON_ARRAYAGG(
             JSON_OBJECT(
               'id',   u2t_all.teams_id,
               'name', t.name,
               'is_admin', u2t_all.is_admin,
               'is_owner', u2t_all.is_owner,
               'is_archived', u2t_all.is_archived,
               'is_restricted', u2t_all.is_restricted
             )
           ) AS teams

        FROM users AS u

        LEFT JOIN sig_keys AS sk
          ON sk.userid = u.userid
          AND sk.state  = :state

        " . $teamFilterSql . '

        LEFT JOIN users2teams AS u2t_all
          ON u2t_all.users_id = u.userid

        LEFT JOIN teams AS t
          ON t.id = u2t_all.teams_id

        WHERE
          (u.email      LIKE :query
           OR u.firstname LIKE :query
           OR u.lastname  LIKE :query)
        ' . $admins . ' ' . $archived . '

        GROUP BY
          u.userid,
          u.firstname,
          u.lastname,
          u.created_at,
          u.modified_at,
          u.orgid,
          u.email,
          has_mfa_enabled,
          u.validated,
          u.last_login,
          u.valid_until,
          u.is_sysadmin,
          u.can_manage_users2teams,
          u.can_manage_compounds,
          u.can_manage_inventory_locations,
          fullname,
          initials,
          u.orcid,
          u.validated,
          u.auth_service,
          sk.pubkey

        ORDER BY u.userid ASC;';

        $req = $this->Db->prepare($sql);
        $req->bindValue(':query', '%' . $query . '%');
        $req->bindValue(':state', State::Normal->value, PDO::PARAM_INT);
        if ($teamId > 0) {
            $req->bindValue(':team', $teamId);
        }
        $this->Db->execute($req);

        $res = $req->fetchAll();
        return array_map(function (array $user): array {
            $user['teams'] = json_decode($user['teams'], true, 3, JSON_THROW_ON_ERROR);
            return $user;
        }, $res);
    }

    public function readAllFromTeam(): array
    {
        $teamId = $this->userData['team'];
        $users = $this->readFromQuery(teamId: $teamId);
        // add a key to know if user is archived in current team
        return array_map(function (array $user) use ($teamId): array {
            $isArchivedInCurrentTeam = 0;
            foreach ($user['teams'] as $team) {
                if ($team['id'] === $teamId) {
                    $isArchivedInCurrentTeam = $team['is_archived'];
                    break;
                }
            }
            $user['is_archived_in_current_team'] = $isArchivedInCurrentTeam;
            return $user;
        }, $users);
    }

    public function readAllActiveFromTeam(): array
    {
        return $this->readFromQuery(teamId: $this->userData['team'], onlyActive: true);
    }

    public function getTeam(): int
    {
        return $this->team ?? throw new RuntimeException('User has no team attribute!');
    }

    public function getUserid(): int
    {
        return $this->userid ?? throw new RuntimeException('User has no userid attribute!');
    }

    /**
     * This can be called from api and only contains "safe" values
     */
    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $Request = Request::createFromGlobals();

        $team = Filter::intFromBag($Request->query, 'team');
        $currentTeam = Filter::intFromBag($Request->query, 'currentTeam');
        if ($currentTeam === 1) {
            $team = $this->requester->team ?? 0;
        } else {
            $this->canListTeamMembersOrExplode($team);
        }
        $users = $this->readFromQuery(
            $Request->query->getString('q'),
            $team,
            $Request->query->getBoolean('onlyAdmins'),
            $Request->query->getBoolean('onlyArchived'),
            $Request->query->getBoolean('onlyActive'),
        );
        $isSysadmin = $this->requester->isSysadmin();
        $removeKeys = array('auth_service', 'created_at', 'orgid', 'has_mfa_enabled', 'validated', 'valid_until', 'is_sysadmin', 'teams');
        // Admins can see other users' teams only when importing users is enabled.
        if ($this->requester->isAdmin && Config::getConfig()->configArr['admins_import_users'] === '1') {
            $removeKeys = array_diff($removeKeys, array('teams'));
        }
        return array_map(function (array $user) use ($isSysadmin, $removeKeys): array {
            // modified_at changes on every login, so it is as sensitive as last_login
            if (!$isSysadmin) {
                unset($user['last_login'], $user['modified_at']);
            }
            if ($isSysadmin || $this->requester->isAdminOf($user['userid'])) {
                return $user;
            }
            // Keep the requester's own email visible, but mask other users' emails.
            if ($this->requester->getUserid() !== (int) $user['userid']) {
                $user['email'] = self::maskEmail($user['email']);
            }
            // return only basic data when the requester is not an Admin of this user
            foreach ($removeKeys as $k) {
                unset($user[$k]);
            }
            return $user;
        }, $users);
    }

    /**
     * This can be called from api and only contains "safe" values
     */
    #[Override]
    public function readOne(): array
    {
        $userData = $this->readOneFull();
        if (!$this->canReadFullProfile()) {
            return array(
                'firstname' => $userData['firstname'],
                'lastname' => $userData['lastname'],
                'fullname' => $userData['fullname'],
                'email' => self::maskEmail($userData['email']),
            );
        }

        unset($userData['password']);
        unset($userData['password_hash']);
        unset($userData['salt']);
        unset($userData['mfa_secret']);
        unset($userData['token_hash']);
        unset($userData['inveniordm_token']);
        // modified_at changes on every login, so it is as sensitive as last_login
        if (!$this->requester->isSysadmin()) {
            unset($userData['last_login'], $userData['modified_at']);
        }
        // keep sig_privkey in response if requester is target, but never for an impersonator: it could be kept and cracked offline
        if ($this->requester->getUserid() !== $this->getUserid() || $this->requester->impersonatorId !== null) {
            unset($userData['sig_privkey']);
        }
        return $userData;
    }

    /**
     * Resolve user ids (from a permissions json) into names for display
     * The email is masked unless the requester could already see it in clear (self, Admin of that user or Sysadmin)
     */
    public function readNamesFromIds(array $idArr): array
    {
        $onlyIds = self::keepValidIds($idArr);
        if (empty($onlyIds)) {
            return array();
        }
        $sql = "SELECT CONCAT(users.firstname, ' ', users.lastname) AS fullname, userid, email FROM users WHERE userid IN (" . implode(',', $onlyIds) . ') ORDER BY fullname ASC';
        $req = $this->Db->prepare($sql);
        $this->Db->execute($req);

        return array_map(function (array $user): array {
            if (!$this->requesterCanSeeEmailOf((int) $user['userid'])) {
                $user['email'] = self::maskEmail($user['email']);
            }
            return $user;
        }, $req->fetchAll());
    }

    /**
     * Resolve user ids into names only, in a single query: use it when the email is not needed,
     * as readNamesFromIds() runs a query per user to know if the email must be masked
     */
    public function readFullnamesFromIds(array $idArr): array
    {
        $onlyIds = self::keepValidIds($idArr);
        if (empty($onlyIds)) {
            return array();
        }
        $sql = "SELECT userid, CONCAT(users.firstname, ' ', users.lastname) AS fullname FROM users WHERE userid IN (" . implode(',', $onlyIds) . ') ORDER BY fullname ASC';
        $req = $this->Db->prepare($sql);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    public function isAdminSomewhere(): bool
    {
        // TODO use the existing userData instead of making a query
        $sql = 'SELECT users_id FROM users2teams WHERE users_id = :userid AND is_admin = 1 AND is_archived = 0';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->rowCount() >= 1;
    }

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        $Creator = new UserCreator($this->requester, $reqBody);
        return $Creator->create();
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $this->canWriteOrExplode($action);
        match ($action) {
            Action::Add => (
                function () use ($params) {
                    // check instance config if admins are allowed to do that (if requester is not sysadmin)
                    $Config = Config::getConfig();
                    $hasPermission = $this->requester->isSysadmin() || $this->requester->userData['can_manage_users2teams'] === 1;
                    if (!$hasPermission && $Config->configArr['admins_import_users'] === '0') {
                        throw new ForbiddenException('Adding a user in your team is disabled at the instance level (config: admins_import_users)');
                    }
                    // need to be admin to "import" a user in a team
                    $team = (int) ($params['team'] ?? $this->requester->userData['team']);
                    if (!$hasPermission && !$this->requester->isActiveAdminInTeam($team)) {
                        throw new ForbiddenException('Only Admin can add a user to a team (where they are Admin)');
                    }
                    new Users2Teams($this->requester)->create($this->userData['userid'], $team, isValidated: $this->userData['validated'] === 1);
                }
            )(),
            Action::Archive => (new Users2Teams($this->requester))->archive($this->getUserid()),
            Action::Disable2fa => $this->disable2fa(),
            Action::PatchUser2Team => (new Users2Teams($this->requester))->patchUser2Team($params, $this->getUserid()),
            Action::Unreference => (new Users2Teams($this->requester))->destroy($this->userData['userid'], (int) $params['team']),
            Action::UpdatePassword => $this->updatePassword($params),
            Action::Update => (
                function () use ($params) {
                    // only a sysadmin can edit anything about another sysadmin
                    if (!$this->requester->isSysadmin() && $this->getUserid() !== $this->requester->getUserid() && $this->isSysadmin()) {
                        throw new ForbiddenException('A sysadmin level account is required to edit another sysadmin account.');
                    }
                    if ($this->isSelf() && $this->isSysadmin() && array_key_exists('is_sysadmin', $params)
                        && Filter::toBinary((string) $params['is_sysadmin']) === 0
                    ) {
                        throw new ForbiddenException(_('You cannot demote yourself.'));
                    }
                    $Config = Config::getConfig();
                    foreach ($params as $target => $content) {
                        if ($target === 'mfa_secret') {
                            throw new ImproperActionException('Cannot update MFA secret through PATCH');
                        }
                        // prevent modification of identity fields if we are not sysadmin
                        if (in_array($target, array('email', 'firstname', 'lastname', 'orgid'), true)
                            && $Config->configArr['allow_users_change_identity'] === '0'
                            && !$this->requester->isSysadmin()
                        ) {
                            throw new ImproperActionException('Identity information can only be modified by Sysadmin.');
                        }
                        $this->update(new UserParams($target, (string) $content));
                    }
                }
            )(),
            Action::Validate => $this->validate(),
            default => throw new ImproperActionException('Invalid action parameter.'),
        };
        return $this->readOne();
    }

    #[Override]
    public function getApiPath(): string
    {
        return 'api/v2/users/';
    }

    /**
     * Invalidate token on logout action
     */
    public function invalidateToken(): bool
    {
        $sql = 'UPDATE users SET token_hash = NULL, token_created_at = NULL WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    public function allowUntrustedLogin(): bool
    {
        $sql = 'SELECT allow_untrusted, auth_lock_time > (NOW() - INTERVAL 1 HOUR) AS currently_locked FROM users WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);
        $res = $req->fetch();

        if ($res['allow_untrusted'] === 1) {
            return true;
        }
        // check for the time when it was locked
        return $res['currently_locked'] === 0;
    }

    /**
     * Destroy user. Will completely remove everything from the user.
     */
    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->canWriteOrExplode();

        $UsersHelper = new UsersHelper($this->userData['userid']);
        if ($UsersHelper->cannotBeDeleted()) {
            throw new ImproperActionException('Cannot delete a user that owns experiments, items, comments, templates or uploads!');
        }

        // Due to the InnoDB cascading actions of the foreign key constraints the deletion will also happen in the other tables
        $sql = 'DELETE FROM users WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        $res = $this->Db->execute($req);
        if ($res) {
            AuditLogs::create(new UserDeleted($this->requester->getUserid(), $this->getUserid()));
        }
        return $res;
    }

    /**
     * Check if this instance's user is admin of the userid in function argument
     */
    public function isAdminOf(int $userid): bool
    {
        // consider that we are admin of ourselves and that if you have can_manage_users2teams you're kinda an Admin of the user
        if ($this->getUserid() === $userid || $this->isSysadmin() || $this->userData['can_manage_users2teams']) {
            return true;
        }
        // check if in the teams we have in common, the potential admin is admin
        $sql = 'SELECT *
                FROM users2teams u1
                INNER JOIN users2teams u2
                    ON (u1.teams_id = u2.teams_id)
                WHERE u1.users_id = :admin_userid
                    AND u2.users_id = :user_userid
                    AND u1.is_admin = 1
                    AND u1.is_archived = 0';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':admin_userid', $this->getUserid(), PDO::PARAM_INT);
        $req->bindParam(':user_userid', $userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->rowCount() >= 1;
    }

    /**
     * For when password must be different than older one
     * Here the happy path is in the catch... Not great, not terrible...
     */
    public function requireResetPassword(string $password): bool
    {
        $LocalAuth = new Local($this->userData['email'], $password);
        try {
            $LocalAuth->verifyPassword();
        } catch (InvalidCredentialsException) {
            return $this->updatePassword(array('password' => $password), true);
        }
        throw new ImproperActionException(_('New password must not be the same as the current one.'));
    }

    /**
     * This function allows us to set a new password without having to provide the old password
     */
    public function resetPassword(string $password): bool
    {
        return $this->updatePassword(array('password' => $password), true);
    }

    public function checkCurrentPasswordOrExplode(?string $currentPassword): void
    {
        if (empty($currentPassword)) {
            throw new ImproperActionException('Current password must be provided by "current_password" parameter.');
        }
        // set a high maxLoginAttempts because we're just trying to match current password here
        $LocalAuth = new Local($this->userData['email'], $currentPassword, maxLoginAttempts: 999);
        try {
            $LocalAuth->verifyPassword();
        } catch (InvalidCredentialsException) {
            throw new ImproperActionException('The current password is not valid!');
        }
    }

    /**
     * Make an update directly, bypassing all checks, useful for Populate script and other internal calls with trusted values
     * WARNING: This method is intended ONLY for internal scripts (e.g., Populate) with trusted values.
     * Callers MUST ensure proper authorization before calling this method.
     * Using this method with user-controlled input may create a security vulnerability.
     */
    public function rawUpdate(UsersColumn $column, string | int | null $content): bool
    {
        $sql = sprintf('UPDATE users SET %s = :content WHERE userid = :userid', $column->value);
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $content);
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        $res = $this->Db->execute($req);

        // create audit event
        $auditLoggableTargets = array(
            'can_manage_compounds',
            'can_manage_users2teams',
            'can_manage_inventory_locations',
            'email',
            'is_sysadmin',
            'orgid',
            'valid_until',
            'validated',
        );

        if ($res
            && in_array($column->value, $auditLoggableTargets, true)
            && (string) $this->userData[$column->value] !== (string) $content
        ) {
            AuditLogs::create(new UserAttributeChanged(
                $this->requester->getUserid(),
                $this->getUserid(),
                $column->value,
                (string) $this->userData[$column->value],
                (string) $content,
            ));
        }
        return $res;
    }

    public function update(UserParams $params): bool
    {
        if ($params->getTarget() === 'password') {
            throw new ImproperActionException('Use action:updatepassword to update the password');
        }
        // email is filtered here because otherwise the check for existing email will throw exception
        if ($params->getTarget() === 'email' && $params->getContent() !== strtolower($this->userData['email'])) {
            // we can only edit our own email, or be sysadmin
            if (!$this->isSelf() && !$this->requester->isSysadmin()) {
                throw new ForbiddenException('User tried to edit email of another user but is not sysadmin.');
            }
            // run email validator
            $Config = Config::getConfig();
            $EmailValidator = new EmailValidator($params->getStringContent(), (bool) $Config->configArr['admins_import_users'], $Config->configArr['email_domain']);
            $EmailValidator->validate();
        }

        if ($params->getTarget() === UsersColumn::DefaultTeam->value) {
            $this->isSelfOrExplode();
            $teamId = $params->getContent();
            if ($teamId !== null && !in_array($teamId, $this->getActiveTeamIds(), true)) {
                throw new ForbiddenException();
            }
        }

        // the InvenioRDM token is personal, and an impersonator must not be able to plant one
        if ($params->getTarget() === UsersColumn::InvenioRdmToken->value) {
            $this->isSelfOrExplode();
            if ($this->requester->impersonatorId !== null) {
                throw new ForbiddenException();
            }
        }

        // columns that can only be modified by Sysadmin requester
        if (in_array($params->getTarget(), array('can_manage_compounds', 'can_manage_inventory_locations', 'can_manage_users2teams', 'is_sysadmin'), true)) {
            $this->requester->isSysadminOrExplode();
        }
        // columns that can only be modified by admin requester
        if (in_array($params->getTarget(), array('validated', 'valid_until'), true)) {
            $this->requester->isAdminOrExplode();
        }
        // early bail out if existing and new values are the same
        if ($params->getContent() === $this->userData[$params->getColumn()]) {
            return true;
        }

        $column = UsersColumn::tryFrom($params->getColumn());
        if ($column === null) {
            throw new ImproperActionException(sprintf('Invalid column for updating users table: %s', $params->getColumn()));
        }
        return $this->rawUpdate($column, $params->getContent());
    }

    /**
     * Read all the columns (including sensitive ones) of the current user
     */
    public function readOneFull(): array
    {
        $sql = "SELECT u.*, sig_keys.privkey AS sig_privkey, sig_keys.pubkey AS sig_pubkey,
            CONCAT(u.firstname, ' ', u.lastname) AS fullname,
            CONCAT(
                LEFT(IFNULL(u.firstname, 'Anonymous'), 1),
                LEFT(IFNULL(u.lastname, 'Anonymous'), 1)
            ) AS initials,
          (u.mfa_secret IS NOT NULL OR EXISTS (SELECT 1 FROM webauthn_credentials AS wc WHERE wc.users_id = u.userid)) AS has_mfa_enabled,
          JSON_ARRAYAGG(
             JSON_OBJECT(
               'id',   u2t.teams_id,
               'name', t.name,
               'is_admin', u2t.is_admin,
               'is_owner', u2t.is_owner,
               'is_archived', u2t.is_archived,
               'is_restricted', u2t.is_restricted
             )
           ) AS teams
            FROM users AS u
            LEFT JOIN sig_keys ON (sig_keys.userid = u.userid AND state = :state)
            LEFT JOIN users2teams AS u2t
              ON u2t.users_id = :userid
            LEFT JOIN teams AS t
              ON t.id = u2t.teams_id
            WHERE u.userid = :userid
            GROUP BY
              u.userid,
              u.firstname,
              u.lastname,
              u.created_at,
              u.orgid,
              u.email,
              u.validated,
              u.last_login,
              u.valid_until,
              u.is_sysadmin,
              fullname,
              initials,
              u.orcid,
              u.validated,
              u.auth_service,
              sig_keys.pubkey,
              sig_keys.privkey";
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->getUserid(), PDO::PARAM_INT);
        $req->bindValue(':state', State::Normal->value, PDO::PARAM_INT);
        $this->Db->execute($req);

        $this->userData = $this->Db->fetch($req);
        // fresh user data: the team groups are read again too
        $this->teamGroupIds = null;
        $this->userData['team'] = $this->team;
        $this->userData['teams'] = json_decode($this->userData['teams'], true, 3, JSON_THROW_ON_ERROR);
        $this->userData['default_read_base_human'] = BasePermissions::from($this->userData['default_read_base'])->toHuman();
        $this->userData['default_write_base_human'] = BasePermissions::from($this->userData['default_write_base'])->toHuman();
        return $this->userData;
    }

    public function isSysadmin(): bool
    {
        return ($this->userData['is_sysadmin'] ?? 0) === 1;
    }

    /**
     * A user restricted in the team they are acting in only has access to entries they own
     * or that are explicitly shared with them (user or teamgroup)
     * Base permissions (public, organization, team, user + admins) and team-wide sharing are ignored for them
     */
    public function isRestricted(): bool
    {
        if ($this->team === null) {
            return false;
        }
        foreach ($this->userData['teams'] ?? array() as $team) {
            if ((int) $team['id'] === $this->team) {
                return (int) ($team['is_restricted'] ?? 0) === 1;
            }
        }
        return false;
    }

    public function isSysadminOrExplode(): void
    {
        if ($this->isSysadmin() === false) {
            throw new ForbiddenException();
        }
    }

    public function isAdmin(): bool
    {
        return $this->isAdmin === true;
    }

    /**
     * Is the user Admin of a given team? The isAdmin property only applies to the team the user is logged in,
     * so use this when acting on something that belongs to a team, like an entity or a category
     */
    public function isAdminOfTeam(int $team): bool
    {
        if ($team === $this->team) {
            return $this->isAdmin;
        }
        return $this->isActiveAdminInTeam($team);
    }

    public function isAdminOrExplode(): void
    {
        if (!$this->isSysadmin() && !$this->isAdmin()) {
            throw new ForbiddenException();
        }
    }

    public function isSelf(): bool
    {
        return $this->userData['userid'] === $this->requester->userData['userid'];
    }

    public function isSelfOrExplode(): void
    {
        if ($this->isSelf() === false) {
            throw new ForbiddenException();
        }
    }

    /**
     * Ids of the team groups the user is in. The permission checks and the can filters of every query
     * need them, so they are read once and kept, like the teams of the user in userData
     */
    public function getTeamGroupIds(): array
    {
        if ($this->teamGroupIds === null) {
            $this->teamGroupIds = array_map('intval', array_column(new TeamGroups($this)->readGroupsFromUser(), 'id'));
        }
        return $this->teamGroupIds;
    }

    // Return IDs of teams where the user has an active membership
    public function getActiveTeamIds(): array
    {
        $teamIds = array();
        foreach ($this->userData['teams'] ?? array() as $team) {
            if ((int) $team['is_archived'] === 0) {
                $teamIds[] = (int) $team['id'];
            }
        }
        return $teamIds;
    }

    /**
     * IDs of the teams through which an entry explicitly shared with a team grants access
     * Being restricted in a team means sharing with that team must not include this user
     */
    public function getTeamIdsForSharing(): array
    {
        $teamIds = array();
        foreach ($this->userData['teams'] ?? array() as $team) {
            if ((int) $team['is_archived'] === 0 && (int) ($team['is_restricted'] ?? 0) === 0) {
                $teamIds[] = (int) $team['id'];
            }
        }
        return $teamIds;
    }

    /**
     * Record that this user explicitly accepted the terms of service identified by this hash.
     * Not reachable through update(): it is only called by the login flow on the user's own behalf.
     */
    public function acceptTos(string $tosHash): void
    {
        $sql = 'UPDATE users SET tos_accepted_at = NOW(), tos_accepted_hash = :hash WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':hash', $tosHash);
        $req->bindValue(':userid', $this->getUserid(), PDO::PARAM_INT);
        $this->Db->execute($req);
        AuditLogs::create(new TosAccepted($this->getUserid(), $tosHash));
        $this->readOneFull();
    }

    protected static function search(UsersColumn $column, string $term, bool $filterValidated = false): self
    {
        $Db = Db::getConnection();
        // Prefer an active account, but return an archived account if it is the only match.
        $sql = sprintf(
            'SELECT userid FROM users WHERE %s = :term
             AND CAST(LOWER(%s) AS BINARY) = CAST(LOWER(:exact_term) AS BINARY) %s
             ORDER BY EXISTS (
              SELECT 1
              FROM users2teams AS ut
              WHERE ut.users_id = users.userid
                AND ut.is_archived = 0
            ) DESC, users.userid ASC
            LIMIT 1',
            $column->value,
            $column->value,
            $filterValidated ? 'AND validated = 1' : 'AND 1=1',
        );
        $req = $Db->prepare($sql);
        $req->bindParam(':term', $term);
        $req->bindParam(':exact_term', $term);
        $Db->execute($req);
        $res = (int) $req->fetchColumn();
        if ($res === 0) {
            throw new ResourceNotFoundException();
        }
        return new self($res);
    }

    private function disable2fa(): void
    {
        if ($this->isSelf()) {
            $this->update(new UserParams('mfa_secret', null));
            return;
        }
        if ($this->requester->isSysadmin()) {
            new MfaEnrollment($this->getUserid())->resetAll($this->requester->getUserid());
            return;
        }
        throw new ForbiddenException('User tried to disable 2fa but is not sysadmin or same user.');
    }

    private function canReadFullProfile(): bool
    {
        return $this->requester->isAdminOf($this->getUserid());
    }

    private function updatePassword(array $params, bool $isReset = false): bool
    {
        // a sysadmin or reset password page request doesn't need to provide the current password
        if (!$this->requester->isSysadmin() && $isReset === false) {
            $this->checkCurrentPasswordOrExplode($params['current_password'] ?? null);
        }
        if (empty($params['password'])) {
            throw new ImproperActionException('New password must be provided by "password" parameter.');
        }
        // when updating the password, we need to check for the presence and validity of the current_password
        // special case for password: we invalidate the stored token
        $this->invalidateToken();

        $cleartextPassword = $params['password'];
        $LocalPassword = new LocalPassword(
            new PasswordValidator(
                (int) Config::getConfig()->configArr['min_password_length'],
                PasswordComplexity::from((int) Config::getConfig()->configArr['password_complexity_requirement']),
                $cleartextPassword,
            ),
            new LocalPasswordHash($cleartextPassword),
        );

        // don't use the update() function so it cannot be bypassed by setting Action::Update instead of Action::UpdatePassword
        $sql = 'UPDATE users SET password_hash = :content, password_modified_at = NOW() WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $LocalPassword->toHash());
        $req->bindParam(':userid', $this->userData['userid'], PDO::PARAM_INT);
        $res = $this->Db->execute($req);
        AuditLogs::create(new PasswordChanged(
            $this->requester->getUserid(),
            $this->getUserid(),
            'password',
            'the old password',
            'the new password',
        ));
        return $res;
    }

    /**
     * Check if requester can act on this User
     */
    private function canWriteOrExplode(?Action $action = null): void
    {
        if ($this->requester->isSysadmin()) {
            return;
        }
        // if you have can_manage_users2teams you can add/unreference user
        if (($action === Action::Add || $action === Action::Unreference) && $this->requester->userData['can_manage_users2teams'] === 1) {
            return;
        }
        if (!$this->requester->isAdminOf($this->userData['userid']) && $action !== Action::Add) {
            throw new ForbiddenException();
        }
    }

    /**
     * Validate current user instance
     * Note: this could also be PATCHed?
     */
    private function validate(): array
    {
        $this->requester->isAdminOrExplode();
        $this->rawUpdate(UsersColumn::Validated, 1);
        $Notifications = new SelfIsValidated($this);
        $Notifications->create();
        // send the instance level onboarding email only once the user is validated (avoid infoleak for untrusted users)
        if (Config::getConfig()->configArr['onboarding_email_active'] === '1') {
            new OnboardingEmail($this, -1)->create();
        }
        // now send an email for each team the user is in
        foreach ($this->userData['teams'] as $team) {
            new Teams($this, $team['id'])
                ->sendOnboardingEmailToUser($this->userData['userid'], BinaryValue::from($team['is_admin']));
        }
        return $this->readOne();
    }

    private function notifyAdmins(array $admins, int $userid, bool $isValidated, string $team): void
    {
        foreach ($admins as $admin) {
            $adminUser = new self($admin);
            $Notifications = $isValidated ? new UserCreated($adminUser, $userid, $team) : new UserNeedValidation($adminUser, $userid, $team);
            $Notifications->create();
        }
    }

    /**
     * Filtering the users list on a team discloses its members, so it is reserved to Sysadmins, members of that team,
     * and Admins (who can transfer ownership across teams) but only for visible teams: a hidden team stays hidden from Admins of other teams.
     * A hidden team and a team that does not exist get the same response.
     */
    private function canListTeamMembersOrExplode(int $team): void
    {
        if ($team <= 0 || $this->requester->isSysadmin()) {
            return;
        }
        $TeamsHelper = new TeamsHelper($team);
        if ($this->requester->userid !== null && $TeamsHelper->isUserInTeam($this->requester->userid)) {
            return;
        }
        if ($this->requester->isAdmin && $TeamsHelper->isVisible()) {
            return;
        }
        throw new ForbiddenException('Cannot list the users of a team you are not part of (Admins can only list visible teams)!');
    }

    private function requesterCanSeeEmailOf(int $userid): bool
    {
        // anonymous requesters have no userid and never see emails
        if ($this->requester->userid === null) {
            return false;
        }
        // isAdminOf() also covers the requester themselves and can_manage_users2teams
        return $this->requester->isSysadmin() || $this->requester->isAdminOf($userid);
    }

    // only positive integers can be user ids, and casting them makes them safe to put in an IN () clause
    private static function keepValidIds(array $idArr): array
    {
        return array_values(array_filter(array_map('intval', $idArr), fn(int $id): bool => $id > 0));
    }

    private static function maskEmail(string $email): string
    {
        $separatorPosition = strrpos($email, '@');
        if ($separatorPosition === false) {
            return '***';
        }
        $localPart = substr($email, 0, $separatorPosition);
        $domain = substr($email, $separatorPosition + 1);
        $length = strlen($localPart);

        $maskedLocalPart = match (true) {
            $length <= 1 => '*',
            $length === 2 => $localPart[0] . '***',
            $length >= 8 => substr($localPart, 0, 2) . '***' . substr($localPart, -2),
            default => $localPart[0] . '***' . substr($localPart, -1),
        };
        return sprintf('%s@%s', $maskedLocalPart, $domain);
    }

    // same as TeamsHelper::isAdmin(), but from the teams of userData: an archived membership does not count
    private function isActiveAdminInTeam(int $teamId): bool
    {
        foreach ($this->userData['teams'] ?? array() as $team) {
            if ((int) $team['id'] === $teamId) {
                return (int) $team['is_admin'] === 1 && (int) $team['is_archived'] === 0;
            }
        }
        return false;
    }
}
