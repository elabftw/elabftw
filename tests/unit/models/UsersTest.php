<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use DateTimeImmutable;
use Elabftw\Auth\CookieToken;
use Elabftw\Elabftw\Db;
use Elabftw\Elabftw\NullLocalPassword;
use Elabftw\Enums\Action;
use Elabftw\Enums\Notifications;
use Elabftw\Enums\Scope;
use Elabftw\Enums\Usergroup;
use Elabftw\Enums\Users2TeamsTargets;
use Elabftw\Enums\UsersColumn;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Params\UserParams;
use Elabftw\Services\TeamsHelper;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;

use function bin2hex;
use function array_column;
use function array_keys;
use function count;
use function is_array;
use function random_bytes;
use function str_repeat;
use function strtoupper;

class UsersTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    private Config $Config;

    protected function setUp(): void
    {
        $requester = new Users(1, 1);
        $this->Users = new Users(1, 1, $requester);
        $this->Config = Config::getConfig();
        $this->Config->patch(Action::Update, array('admins_archive_users' => 1));
    }

    public function testPopulate(): void
    {
        $this->assertTrue(is_array($this->Users->userData));
        $this->expectException(ResourceNotFoundException::class);
        new Users(1337);
    }

    public function testPostAction(): void
    {
        $this->assertIsInt($this->Users->postAction(Action::Create, array(
            'team' => 1,
            'firstname' => 'test',
            'lastname' => 'post',
            'email' => 'test@example.com',
            'orgid' => 'XYZ123',
        )));
    }

    public function testAllowUntrustedLogin(): void
    {
        $this->assertTrue($this->Users->allowUntrustedLogin());
        $this->assertTrue((new Users(2, 1))->allowUntrustedLogin());
    }

    public function testReadAllFromTeam(): void
    {
        $this->assertIsArray($this->Users->readAllFromTeam());
    }

    public function testReadFromQuery(): void
    {
        $this->assertIsArray($this->Users->readFromQuery('', 0, true, true));
        $this->assertIsArray($this->Users->readFromQuery('', 0, true, false));
        $this->assertIsArray($this->Users->readFromQuery('', 0, false, true));
        $this->assertIsArray($this->Users->readFromQuery('', 0, false, false));
        $this->assertIsArray($this->Users->readFromQuery('Toto', 1, false, false));
    }

    public function testReadFromQueryOnlyActiveInGivenTeam(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $email = 'titi@yopmail.com';
            $userid = $this->getUserIdFromEmail($email);
            // active in team 1, archived in team 2
            $this->setTeamMembership($userid, 1);
            $this->setTeamMembership($userid, 2, isArchived: 1);
            $this->assertCount(1, $this->Users->readFromQuery($email, 1, onlyActive: true));
            $this->assertCount(0, $this->Users->readFromQuery($email, 2, onlyActive: true));
            $this->assertCount(1, $this->Users->readFromQuery($email, 0, onlyActive: true));
        } finally {
            $Db->rollBack();
        }
    }

    #[TestWith(array(false))]
    #[TestWith(array(true))]
    public function testCannotDemoteSelf(bool $isSysadmin): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $requester = $isSysadmin ? $this->getFreshSysadminInTeam(1) : $this->getFreshAdminInTeam(1);
            $user = new Users($requester->getUserid(), 1, $requester);
            $this->expectException(ForbiddenException::class);
            $this->expectExceptionCode(403);
            if ($isSysadmin) {
                $user->patch(Action::Update, array('is_sysadmin' => 'off'));
            } else {
                $user->patch(Action::PatchUser2Team, array('team' => 1, 'target' => 'is_admin', 'content' => 0));
            }
        } finally {
            $Db->rollBack();
        }
    }

    public function testSysadminCanDropOwnTeamAdminRole(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $requester = $this->getFreshSysadminInTeam(1);
            $userid = $requester->getUserid();
            $this->setTeamMembership($userid, 1, isAdmin: 1);
            $user = new Users($userid, 1);
            $this->assertTrue($user->isAdmin());
            $response = $user->patch(Action::PatchUser2Team, array('team' => 1, 'target' => 'is_admin', 'content' => 0));
            $this->assertSame(1, $response['is_sysadmin']);
            $this->assertFalse((new Users($userid, 1))->isAdmin());
        } finally {
            $Db->rollBack();
        }
    }

    public function testUpdateAccount(): void
    {
        // A user SHOULD NOT be able to update their own address (under default settings)
        $params = array(
            'email' => 'tatabis@yopmail.com',
            'firstname' => 'Tata',
            'lastname' => 'Yep',
            'orcid' => '0000-0002-7494-5555',
        );
        $this->expectException(ImproperActionException::class);
        (new Users(4, 2, new Users(4, 2)))->patch(Action::Update, $params);
    }

    public function testUpdateAccountAsSysadmin(): void
    {
        // A sysadmin SHOULD be able to update any email address.
        $sysadminUser = new Users(1, 1);
        $params = array(
            'email' => 'tatabis@yopmail.com',
            'firstname' => 'Tata',
            'lastname' => 'Yep',
            'orcid' => '0000-0002-7494-5555',
        );
        $result = (new Users(4, 2, $sysadminUser))->patch(Action::Update, $params);
        $this->assertEquals('tatabis@yopmail.com', $result['email']);
        $this->assertEquals('Yep', $result['lastname']);
    }

    public function testUpdateAccountWithLegacyUppercaseEmail(): void
    {
        $sysadminUser = new Users(1, 1);
        $target = new Users(4, 2, $sysadminUser);
        $expectedEmail = $target->userData['email'];
        $uppercaseEmail = strtoupper($expectedEmail);

        // Reproduce an email stored before addresses were normalized to lowercase.
        $target->rawUpdate(UsersColumn::Email, $uppercaseEmail);

        // The edit modal submits every field, including the unchanged email.
        $result = (new Users(4, 2, $sysadminUser))->patch(Action::Update, array(
            'email' => $uppercaseEmail,
        ));
        $this->assertSame($expectedEmail, $result['email']);
    }

    public function testUpdateWrongOrcid(): void
    {
        $this->expectException(ImproperActionException::class);
        (new Users(4, 2, new Users(4, 2)))->patch(Action::Update, array('orcid' => 'blah'));
    }

    public function testClearOrcid(): void
    {
        $this->Users->patch(Action::Update, array('orcid' => '0000-0002-7494-5555'));
        $this->assertEquals('0000-0002-7494-5555', $this->Users->userData['orcid']);

        $this->Users->patch(Action::Update, array('orcid' => null));
        $this->assertEmpty($this->Users->userData['orcid'], 'Orcid is not empty.');

        $this->Users->patch(Action::Update, array('orcid' => ''));
        $this->assertEmpty($this->Users->userData['orcid'], 'Orcid is not empty.');
    }

    public function testUpdatePreferences(): void
    {
        $prefsArr = array(
            'limit_nb' => 12,
            'sc_create' => 'c',
            'sc_edit' => 'e',
            'sc_favorite' => 'f',
            'sc_todo' => 't',
            'sc_search' => 's',
            'scope_experiments' => Scope::Everything->value,
            'lang' => 'en_GB',
            'pdf_format' => 'A4',
            'default_read' => AbstractEntity::EMPTY_CAN_JSON,
            'display_mode' => 'it',
            'theme_variant' => 1,
            'sort' => 'date',
            'orderby' => 'desc',
        );
        $result = $this->Users->patch(Action::Update, $prefsArr);
        $this->assertEquals(12, $result['limit_nb']);
    }

    public function testUpdateCanManageUsers2TeamsAsUser(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $this->expectException(ForbiddenException::class);
        $user->update(new UserParams('can_manage_users2teams', '1'));
    }

    public function testUpdateInvenioRdmTokenOfAnotherUser(): void
    {
        $other = $this->getRandomUserInTeam(1);
        $target = new Users($other->userData['userid'], 1, $this->Users);
        $this->expectException(ForbiddenException::class);
        $target->update(new UserParams('inveniordm_token', 'sometoken'));
    }

    public function testImpersonatorCannotSetInvenioRdmToken(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $requester = new Users($user->userData['userid'], 1);
        $requester->impersonatorId = 1;
        $self = new Users($user->userData['userid'], 1, $requester);
        $this->expectException(ForbiddenException::class);
        $self->update(new UserParams('inveniordm_token', 'sometoken'));
    }

    public function testTooLongInvenioRdmTokenThrows(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $self = new Users($user->userData['userid'], 1);
        $this->expectException(ImproperActionException::class);
        $self->update(new UserParams('inveniordm_token', str_repeat('a', 200)));
    }

    public function testClearInvenioRdmTokenStoresNull(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $self = new Users($user->userData['userid'], 1);
        $self->update(new UserParams('inveniordm_token', 'sometoken'));
        // a new request reads fresh user data
        $self = new Users($user->userData['userid'], 1);
        $this->assertNotNull($self->userData['inveniordm_token']);
        $self->update(new UserParams('inveniordm_token', ''));
        $this->assertNull((new Users($user->userData['userid'], 1))->userData['inveniordm_token']);
    }

    public function testReadAll(): void
    {
        // Sysadmins receive the extended response, including last login information.
        $res = $this->Users->readAll();
        $this->assertArrayHasKey('last_login', $res[0]);

        // Admins receive extended information only for users they administer.
        $admin = $this->getUserInTeam(team: 2, admin: 1);
        $managedUser = $this->getUserInTeam(team: 2);
        $res = array_column((new Users(null, null, $admin))->readAll(), null, 'userid');
        $this->assertArrayHasKey('auth_service', $res[$managedUser->getUserid()]);
        $this->assertArrayNotHasKey('last_login', $res[$managedUser->getUserid()]);
        $this->assertFalse($admin->isAdminOf(2));
        $this->assertArrayNotHasKey('auth_service', $res[2]);
        $this->assertArrayNotHasKey('last_login', $res[2]);

        // Regular users receive only basic information.
        $user = $this->getUserInTeam(2);
        $Users = new Users(null, null, $user);
        $res = $Users->readAll();
        $this->assertArrayNotHasKey('auth_service', $res[0]);
        $this->assertArrayNotHasKey('teams', $res[0]);
    }

    public function testReadAllTeamFilterRequiresMembership(): void
    {
        // a team that the users below are not part of
        $Teams = new Teams($this->Users);
        $teamId = $Teams->postAction(Action::Create, array('name' => 'Team for users list filter'));
        $user = $this->getUserInTeam(2);
        $Users = new Users(null, null, $user);
        try {
            // own team
            $_GET['team'] = '2';
            $this->assertNotEmpty($Users->readAll());
            // Admins and Sysadmins can list any team
            $_GET['team'] = (string) $teamId;
            $admin = $this->getUserInTeam(team: 2, admin: 1);
            $this->assertIsArray(new Users(null, null, $admin)->readAll());
            $this->assertIsArray($this->Users->readAll());
            // a user cannot list the members of a team they are not part of
            $this->expectException(ForbiddenException::class);
            $Users->readAll();
        } finally {
            unset($_GET['team']);
            new Teams($this->Users, $teamId)->destroy();
        }
    }

    public function testReadAllTeamFilterHidesHiddenTeamsFromAdmins(): void
    {
        $teamId = new Teams($this->Users)->postAction(Action::Create, array('name' => 'Hidden team for users list filter'));
        $HiddenTeam = new Teams($this->Users, $teamId);
        $HiddenTeam->patch(Action::Update, array('visible' => 0));
        $admin = $this->getUserInTeam(team: 2, admin: 1);
        $member = $this->getUserInTeam(team: 2);
        $Users2Teams = new Users2Teams($this->Users);
        $Users2Teams->create($member->getUserid(), $teamId);
        try {
            $_GET['team'] = (string) $teamId;
            // Sysadmins and members of the hidden team can list it
            $this->assertCount(1, $this->Users->readAll());
            $this->assertCount(1, new Users(null, null, $member)->readAll());
            // but not an Admin of another team
            $this->expectException(ForbiddenException::class);
            new Users(null, null, $admin)->readAll();
        } finally {
            unset($_GET['team']);
            $Users2Teams->rmUserFromTeams($member->getUserid(), array($teamId));
            $HiddenTeam->destroy();
        }
    }

    public function testReadNamesFromIdsMasksEmails(): void
    {
        $user = $this->getUserInTeam(2);
        $this->assertFalse($user->isAdminOf(1));
        $ids = array(1, $user->getUserid());

        // a user sees their own email but not the one of a user they are not Admin of
        $res = array_column($user->readNamesFromIds($ids), 'email', 'userid');
        $this->assertSame($user->userData['email'], $res[$user->getUserid()]);
        $this->assertNotSame($this->Users->userData['email'], $res[1]);
        $this->assertStringContainsString('***', $res[1]);

        // Sysadmin sees all emails
        $res = array_column($this->Users->readNamesFromIds($ids), 'email', 'userid');
        $this->assertSame($user->userData['email'], $res[$user->getUserid()]);
        $this->assertSame($this->Users->userData['email'], $res[1]);

        // no requester: everything is masked
        $res = array_column(new Users()->readNamesFromIds($ids), 'email', 'userid');
        $this->assertNotSame($user->userData['email'], $res[$user->getUserid()]);

        // invalid ids are ignored
        $this->assertEmpty($this->Users->readNamesFromIds(array(0, -42)));
    }

    public function testReadFullnamesFromIds(): void
    {
        $user = $this->getUserInTeam(2);
        $res = $user->readFullnamesFromIds(array(1, $user->getUserid()));
        $this->assertCount(2, $res);
        // names only, no email to mask
        $this->assertSame(array('userid', 'fullname'), array_keys($res[0]));
        $this->assertSame($user->userData['fullname'], array_column($res, 'fullname', 'userid')[$user->getUserid()]);

        // invalid ids are ignored
        $this->assertEmpty($this->Users->readFullnamesFromIds(array(0, -42)));
    }

    public function testReadAllTeamAssociationsFollowAdminImportSetting(): void
    {
        $admin = $this->getUserInTeam(team: 2, admin: 1);
        $user = $this->getUserInTeam(2);
        $expectedTeams = array_column($this->Users->readAll(), 'teams', 'userid')[2];
        $originalSetting = $this->Config->configArr['admins_import_users'];
        $this->assertFalse($admin->isAdminOf(2));

        try {
            foreach (array('0', '1') as $enabled) {
                $this->Config->patch(Action::Update, array('admins_import_users' => $enabled));
                $res = array_column((new Users(null, null, $admin))->readAll(), null, 'userid');
                if ($enabled === '1') {
                    $this->assertArrayHasKey('teams', $res[2]);
                    $this->assertSame($expectedTeams, $res[2]['teams']);
                } else {
                    $this->assertArrayNotHasKey('teams', $res[2]);
                }
                $this->assertArrayNotHasKey('auth_service', $res[2]);
                $this->assertArrayNotHasKey('last_login', $res[2]);

                $res = array_column((new Users(null, null, $user))->readAll(), null, 'userid');
                $this->assertArrayNotHasKey('teams', $res[2]);
            }
        } finally {
            $this->Config->patch(Action::Update, array('admins_import_users' => $originalSetting));
        }
    }

    public function testReadOneLastLoginIsRestrictedToSysadmins(): void
    {
        $this->assertArrayHasKey('last_login', $this->Users->readOne());

        $admin = $this->getUserInTeam(team: 2, admin: 1);
        $user = $this->getUserInTeam(team: 2);
        $res = (new Users($user->getUserid(), 2, $admin))->readOne();
        $this->assertArrayHasKey('auth_service', $res);
        $this->assertArrayNotHasKey('last_login', $res);

        $res = (new Users($user->getUserid(), 2, $user))->readOne();
        $this->assertArrayNotHasKey('last_login', $res);
    }

    public function testIsAdminOf(): void
    {
        $this->assertTrue($this->Users->isAdminOf(1));
        $this->assertTrue($this->Users->isAdminOf(2));
        $admin2 = $this->getUserInTeam(team: 2, admin: 1);
        $this->assertTrue($this->Users->isAdminOf($admin2->userid));
        $this->assertFalse($admin2->isAdminOf(2));
    }

    public function testIsAdminOfTeam(): void
    {
        // logged in team 2, where this user is Admin, but they are not Admin of team 1
        $admin2 = $this->getUserInTeam(team: 2, admin: 1);
        $this->assertTrue($admin2->isAdmin);
        $this->assertTrue($admin2->isAdminOfTeam(2));
        $this->assertFalse($admin2->isAdminOfTeam(1));
        $this->assertFalse(new AnonymousUser(1)->isAdminOfTeam(2));
        // cli user has full rights on everything
        $this->assertTrue(new UltraAdmin(team: 2)->isAdminOfTeam(1));
    }

    public function testArchivedRequesterIsNotAnAdmin(): void
    {
        $admin = $this->getUserInTeam(team: 2, admin: 1);
        $target = $this->getUserInTeam(team: 2);
        $this->assertTrue($admin->isAdminSomewhere());
        $this->assertTrue($admin->isAdminOf($target->userid));

        $this->updateArchiveStatus($admin->userid, 1);
        try {
            $this->assertFalse($admin->isAdminSomewhere());
            $this->assertFalse($admin->isAdminOf($target->userid));
        } finally {
            $this->updateArchiveStatus($admin->userid, 0);
        }
    }

    public function testGetApiPath(): void
    {
        $this->assertEquals('api/v2/users/', $this->Users->getApiPath());
    }

    public function testUpdateTooShortPassword(): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->expectException(ImproperActionException::class);
        $Users->patch(Action::Update, array('password' => 'short'));
    }

    public function testDisable2fa(): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->assertIsArray($Users->patch(Action::Disable2fa, array()));
        $Users = new Users(2, 1, new Users(4, 2));
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Disable2fa, array());
    }

    #[TestWith(array(array('password' => 'newPassw0rd')), 'missing current password')]
    #[TestWith(array(array('password' => 'newPassw0rd', 'current_password' => 'incorrectPassword')), 'incorrect current password')]
    #[TestWith(array(array('password' => '', 'current_password' => 'testPassword')), 'empty new password')]
    public function testInvalidPasswordChangeIsRejected(array $params): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->expectException(ImproperActionException::class);
        $Users->patch(Action::UpdatePassword, $params);
    }

    public function testUpdatePassword(): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->assertIsArray($Users->patch(Action::UpdatePassword, array('password' => 'demodemodemo', 'current_password' => 'testPassword')));
    }

    public function testUpdateValidatedAsNonAdmin(): void
    {
        $Users = $this->getUserInTeam(1);
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Update, array('validated' => 1));
    }

    public function testUpdateValidUntilAsNonAdmin(): void
    {
        $Users = $this->getUserInTeam(1);
        $date = new DateTimeImmutable('tomorrow');
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Update, array('valid_until' => $date->format('Y-m-d')));
    }

    public function testResetPassword(): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->assertTrue($Users->resetPassword('demodemodemo'));
    }

    public function testInvalidColumn(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Users->update(new UserParams('invalid_column', 23));
    }

    public function testUpdatePasswordAsSysadmin(): void
    {
        $Users = new Users(4, 2, new Users(1, 1));
        $this->assertIsArray($Users->patch(Action::UpdatePassword, array('password' => 'demodemodemo')));
    }

    public function testTryToBecomeSysadmin(): void
    {
        $Users = new Users(4, 2, new Users(4, 2));
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Update, array('is_sysadmin' => 1));
    }

    public function testInvalidateToken(): void
    {
        $this->assertTrue($this->Users->invalidateToken());
    }

    public function testValidate(): void
    {
        // current user is already validated but that's ok
        $this->assertIsArray($this->Users->patch(Action::Validate, array()));
    }

    public function testToggleArchive(): void
    {
        // tata in bravo
        $Admin = $this->getUserInTeam(team: 2, admin: 1);
        $user2 = $this->getUserInTeam(team: 2);
        // create an api key
        $ApiKeys = new ApiKeys($user2);
        $ApiKeys->create('yep', 1);
        $Users2Teams = new Users2Teams($Admin);
        $this->assertEquals(1, $Users2Teams->patchUser2Team(array(
            'target' => Users2TeamsTargets::IsArchived->value,
            'content' => '1',
            'team' => '2',
        ), $user2->userid));
        // make sure keys have been deleted after archival
        $this->assertCount(0, $ApiKeys->readAll());
    }

    public function testCreateUser(): void
    {
        // force admin validation so we can run all code paths
        $this->Config->patch(Action::Update, array('admin_validate' => 1));
        $this->assertIsInt($this->Users->createOne('blahblah@yop.fr', array('Bravo'), new NullLocalPassword(), 'yep', 'yop', Usergroup::Admin, false, false));
        $this->Config->patch(Action::Update, array('admin_validate' => 0));
        $this->assertIsInt($this->Users->createOne('blahblah2@yop.fr', array('Bravo'), new NullLocalPassword(), 'yep', 'yop', Usergroup::Admin, true, false));
    }

    public function testRequestTeamAccessHonorsAdminValidationPolicy(): void
    {
        $originalAdminValidate = $this->Config->configArr['admin_validate'];
        try {
            $this->Config->patch(Action::Update, array('admin_validate' => 1));
            $pendingUserid = $this->createTeamlessValidatedUser();
            $validationNotifications = $this->countNotifications(
                Notifications::UserNeedValidation,
            );

            $requiresValidation = (new Users($pendingUserid))
                ->requestTeamAccess(2);

            self::assertTrue($requiresValidation);
            self::assertSame(
                0,
                (new Users($pendingUserid))->userData['validated'],
            );
            self::assertTrue(
                (new TeamsHelper(2))->isUserInTeam($pendingUserid),
            );
            self::assertGreaterThan(
                $validationNotifications,
                $this->countNotifications(Notifications::UserNeedValidation),
            );

            $this->Config->patch(Action::Update, array('admin_validate' => 0));
            $validatedUserid = $this->createTeamlessValidatedUser();
            $creationNotifications = $this->countNotifications(
                Notifications::UserCreated,
            );

            $requiresValidation = (new Users($validatedUserid))
                ->requestTeamAccess(2);

            self::assertFalse($requiresValidation);
            self::assertSame(
                1,
                (new Users($validatedUserid))->userData['validated'],
            );
            self::assertTrue(
                (new TeamsHelper(2))->isUserInTeam($validatedUserid),
            );
            self::assertGreaterThan(
                $creationNotifications,
                $this->countNotifications(Notifications::UserCreated),
            );
        } finally {
            $this->Config->patch(
                Action::Update,
                array('admin_validate' => $originalAdminValidate),
            );
        }
    }

    public function testRequestTeamAccessRejectsUnvalidatedUser(): void
    {
        $userid = $this->createTeamlessValidatedUser();
        $Db = Db::getConnection();
        $req = $Db->prepare('UPDATE users SET validated = 0 WHERE userid = :userid');
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $Db->execute($req);

        try {
            (new Users($userid))->requestTeamAccess(2);
            self::fail('An unvalidated user must not be allowed to request team access.');
        } catch (ImproperActionException $e) {
            self::assertSame(
                'Cannot request team access: the user is not validated.',
                $e->getMessage(),
            );
        }
        self::assertFalse((new TeamsHelper(2))->isUserInTeam($userid));
    }

    public function testRequestTeamAccessRestoresArchivedMembership(): void
    {
        $originalAdminValidate = $this->Config->configArr['admin_validate'];
        try {
            $this->Config->patch(Action::Update, array('admin_validate' => 0));
            $userid = $this->Users->createOne(
                'team-access-' . bin2hex(random_bytes(8)) . '@example.com',
                array(2),
                new NullLocalPassword(),
                usergroup: Usergroup::User,
                automaticValidationEnabled: true,
                alertAdmin: false,
            );
            $Db = Db::getConnection();
            $req = $Db->prepare(
                'UPDATE users2teams
                    SET is_archived = 1, is_admin = 1
                    WHERE users_id = :userid AND teams_id = 2',
            );
            $req->bindValue(':userid', $userid, PDO::PARAM_INT);
            $Db->execute($req);

            self::assertFalse((new Users($userid))->requestTeamAccess(2));
            self::assertTrue((new TeamsHelper(2))->isUserInTeam($userid));
            $req = $Db->prepare(
                'SELECT is_archived, is_admin FROM users2teams
                    WHERE users_id = :userid AND teams_id = 2',
            );
            $req->bindValue(':userid', $userid, PDO::PARAM_INT);
            $Db->execute($req);
            self::assertSame(
                array('is_archived' => 0, 'is_admin' => 0),
                $Db->fetch($req),
            );
        } finally {
            $this->Config->patch(
                Action::Update,
                array('admin_validate' => $originalAdminValidate),
            );
        }
    }

    #[TestWith(array(1))]
    #[TestWith(array(2))]
    public function testSelfArchiveOnlyOutsideCurrentTeam(int $team): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $userid = $this->getFreshAdminInTeam(1)->getUserid();
            $this->setTeamMembership($userid, 2, isAdmin: 1);
            $token = CookieToken::fromScratch();
            $token->saveToken($userid);
            $user = new Users($userid, 1);
            $params = array('team' => $team, 'target' => 'is_archived', 'content' => 1);
            if ($team === 1) {
                $this->expectException(ForbiddenException::class);
                $user->patch(Action::PatchUser2Team, $params);
                return;
            }
            $user->patch(Action::PatchUser2Team, $params);
            $this->assertTrue(new TeamsHelper(1)->isActiveUserInTeam($userid));
            $this->assertFalse(new TeamsHelper(2)->isActiveUserInTeam($userid));
            $this->assertSame($token->getTokenHash(), $user->readOneFull()['token_hash']);
        } finally {
            $Db->rollBack();
        }
    }

    public function testArchiveWithoutPermission(): void
    {
        $Admin = $this->getUserInTeam(team: 2, admin: 1);
        $user2 = $this->getUserInTeam(team: 2);
        $Users = new Users($user2->userid, 2, $Admin);
        $this->Config->patch(Action::Update, array('admins_archive_users' => 0));
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Archive, array());
    }

    public function testReadAllActiveFromTeam(): void
    {
        $this->assertTrue(count($this->Users->readAllActiveFromTeam()) > 3);
    }

    public function testAddUserToTeam(): void
    {
        // add a user from team bravo into team alpha
        $user2 = $this->getUserInTeam(team: 2);
        $Users = new Users($user2->userid, 2, new Users(1, 1));
        $this->assertIsArray($Users->patch(Action::Add, array('team' => 1)));
        // try the reverse
        $Users = new Users(1, 1, new Users($user2->userid, 2));
        $this->expectException(ForbiddenException::class);
        $Users->patch(Action::Add, array('team' => 2));
    }

    public function testDestroy(): void
    {
        $Admin = $this->getUserInTeam(team: 2, admin: 1);
        $id = $Admin->createOne('testdestroy@a.fr', array('2'), new NullLocalPassword(), 'Life', 'isShort', Usergroup::User, false, false);
        $Target = new Users($id, 2, $Admin);
        $this->assertTrue($Target->destroy());
    }

    public function testDestroyWithExperiments(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Users->destroy();
    }

    public function testRegisterInFullyArchivedTeamDoesNotGrantAdmin(): void
    {
        $teamId = $this->getFreshFullyArchivedTeam();
        $originalAdminValidate = $this->Config->configArr['admin_validate'];
        try {
            $this->Config->patch(Action::Update, array('admin_validate' => 1));
            // same call as the register page: no usergroup and no automatic validation
            $Users = new Users();
            $userid = $Users->createOne(
                'newcomer-' . bin2hex(random_bytes(8)) . '@example.com',
                array($teamId),
                new NullLocalPassword(),
                'New',
                'Comer',
            );

            $TeamsHelper = new TeamsHelper($teamId);
            self::assertTrue($TeamsHelper->isUserInTeam($userid));
            self::assertFalse($TeamsHelper->isAdmin($userid));
            self::assertTrue($Users->needValidation);
            self::assertSame(0, (new Users($userid))->userData['validated']);
        } finally {
            $this->Config->patch(
                Action::Update,
                array('admin_validate' => $originalAdminValidate),
            );
        }
    }

    private function createTeamlessValidatedUser(): int
    {
        $userid = $this->Users->createOne(
            'team-access-' . bin2hex(random_bytes(8)) . '@example.com',
            array(3),
            new NullLocalPassword(),
            usergroup: Usergroup::User,
            automaticValidationEnabled: true,
            alertAdmin: false,
        );

        // The public model intentionally prevents removing a user's last team;
        // reproduce the legacy teamless-account state directly.
        $Db = Db::getConnection();
        $req = $Db->prepare(
            'DELETE FROM users2teams WHERE users_id = :userid',
        );
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $Db->execute($req);

        return $userid;
    }

    private function countNotifications(Notifications $category): int
    {
        $Db = Db::getConnection();
        $req = $Db->prepare(
            'SELECT COUNT(*) FROM notifications WHERE category = :category',
        );
        $req->bindValue(':category', $category->value, PDO::PARAM_INT);
        $Db->execute($req);
        return (int) $req->fetchColumn();
    }
}
