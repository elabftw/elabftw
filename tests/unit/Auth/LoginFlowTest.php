<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Auth;

use Elabftw\Elabftw\Authentication;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\AuditCategory;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\EnforceMfa;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Users\Users;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use function hash;

final class LoginFlowTest extends TestCase
{
    private const string TERMS = '<p>Terms of service</p>';

    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->Db->execute(
            $this->Db->prepare(
                'UPDATE users SET default_team = NULL, mfa_secret = NULL, tos_accepted_hash = NULL, tos_accepted_at = NULL WHERE userid = 1',
            ),
        );
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    #[TestWith(array(AuthMethod::Local, EnforceMfa::Everyone, EnforceMfa::Disabled, false))]
    #[TestWith(array(AuthMethod::External, EnforceMfa::Disabled, EnforceMfa::Everyone, true))]
    public function testStartRequiresSecondFactor(AuthMethod $method, EnforceMfa $mfa, EnforceMfa $keys, bool $localOnly): void
    {
        $flow = $this->createFlow($mfa, enforceKeys: $keys, localOnly: $localOnly);
        $step = $flow->start(new Authentication(1, $method));

        self::assertInstanceOf(MfaRequired::class, $step);
        self::assertSame($keys === EnforceMfa::Everyone, $step->webAuthnRequired);
    }

    public function testStartContinuesWhenMfaIsNotRequired(): void
    {
        $this->replaceMemberships(array(1));

        $step = $this->createFlow()->start(
            new Authentication(1, AuthMethod::Local),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertSame(1, $step->getTeam());
    }

    public function testAfterMfaRequiresPasswordRenewalForOldLocalPassword(): void
    {
        $req = $this->Db->prepare(
            'UPDATE users SET password_modified_at = :modified_at WHERE userid = 1',
        );
        $req->bindValue(':modified_at', '2000-01-01 00:00:00');
        $this->Db->execute($req);

        $step = $this->createFlow(maxPasswordAgeDays: 1)->afterMfa(
            new Authentication(1, AuthMethod::Local),
        );

        self::assertInstanceOf(PasswordRenewalRequired::class, $step);
    }

    public function testAfterMfaSkipsPasswordRenewalForExternalAuthentication(): void
    {
        $this->replaceMemberships(array(1));

        $step = $this->createFlow(maxPasswordAgeDays: 1)->afterMfa(
            new Authentication(1, AuthMethod::Saml),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
    }

    #[TestWith(array(AuthMethod::Saml), 'SAML')]
    #[TestWith(array(AuthMethod::Local), 'local')]
    public function testAfterMfaRequiresTosAcceptance(AuthMethod $method): void
    {
        $step = $this->createFlow(tosEnabled: true)->afterMfa(
            new Authentication(1, $method),
        );

        self::assertInstanceOf(TosAcceptanceRequired::class, $step);
    }

    public function testAfterMfaSkipsTosAcceptanceWhenDisabled(): void
    {
        $this->replaceMemberships(array(1));

        $step = $this->createFlow()->afterMfa(
            new Authentication(1, AuthMethod::Ldap),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
    }

    public function testAcceptTosRecordsAcceptanceAndContinues(): void
    {
        $this->replaceMemberships(array(1));
        $hash = hash('sha256', self::TERMS);

        $step = $this->createFlow(tosEnabled: true)->acceptTos(
            new Authentication(1, AuthMethod::External),
            $hash,
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
        $req = $this->Db->prepare('SELECT tos_accepted_hash, tos_accepted_at FROM users WHERE userid = 1');
        $this->Db->execute($req);
        $user = $req->fetch();
        self::assertSame($hash, $user['tos_accepted_hash']);
        self::assertNotNull($user['tos_accepted_at']);
        $req = $this->Db->prepare('SELECT body FROM audit_logs WHERE category = :category AND target_userid = 1 ORDER BY id DESC LIMIT 1');
        $req->bindValue(':category', AuditCategory::TosAccepted->value, PDO::PARAM_INT);
        $this->Db->execute($req);
        self::assertStringContainsString($hash, (string) $req->fetchColumn());

        // the same version is not asked again
        self::assertInstanceOf(
            UserLoginContext::class,
            $this->createFlow(tosEnabled: true)->afterMfa(new Authentication(1, AuthMethod::Saml)),
        );
        // a new version is
        self::assertInstanceOf(
            TosAcceptanceRequired::class,
            $this->createFlow(tosEnabled: true, terms: '<p>New terms</p>')->afterMfa(new Authentication(1, AuthMethod::Saml)),
        );
    }

    public function testAcceptTosRejectsTermsModifiedSinceDisplay(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->createFlow(tosEnabled: true)->acceptTos(
            new Authentication(1, AuthMethod::Saml),
            hash('sha256', '<p>Terms displayed before a modification</p>'),
        );
    }

    public function testAcceptTosContinuesWithoutRecordingWhenSettingWasDisabled(): void
    {
        $this->replaceMemberships(array(1));

        // the sysadmin turned the setting off while the user was on the acceptance page
        $step = $this->createFlow()->acceptTos(
            new Authentication(1, AuthMethod::Saml),
            hash('sha256', self::TERMS),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertNull($this->getAcceptedHash());
    }

    public function testAcceptTosContinuesWithoutRecordingWhenTermsWereRemoved(): void
    {
        $this->replaceMemberships(array(1));

        // the sysadmin emptied the terms while the user was on the acceptance page
        $step = $this->createFlow(tosEnabled: true, terms: '')->acceptTos(
            new Authentication(1, AuthMethod::Saml),
            hash('sha256', self::TERMS),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertNull($this->getAcceptedHash());
    }

    public function testAcceptTosDoesNotRecordTheSameTermsTwice(): void
    {
        $this->replaceMemberships(array(1));
        $hash = hash('sha256', self::TERMS);
        $flow = $this->createFlow(tosEnabled: true);
        $flow->acceptTos(new Authentication(1, AuthMethod::Saml), $hash);
        $count = $this->countTosAuditLogs();

        // e.g. the acceptance form is submitted again from another tab
        $step = $flow->acceptTos(new Authentication(1, AuthMethod::Saml), $hash);

        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertSame($hash, $this->getAcceptedHash());
        self::assertSame($count, $this->countTosAuditLogs());
    }

    public function testAcceptTosWithStaleHashRecordsNothing(): void
    {
        try {
            $this->createFlow(tosEnabled: true)->acceptTos(
                new Authentication(1, AuthMethod::Saml),
                hash('sha256', '<p>Old terms</p>'),
            );
            self::fail('Expected the stale terms to be refused.');
        } catch (ImproperActionException) {
            self::assertNull($this->getAcceptedHash());
        }
    }

    public function testAcceptTosLeadsToPasswordRenewalForLocalAuthentication(): void
    {
        $this->Db->execute(
            $this->Db->prepare(
                'UPDATE users SET password_modified_at = DATE_SUB(NOW(), INTERVAL 30 DAY) WHERE userid = 1',
            ),
        );

        $step = $this->createFlow(maxPasswordAgeDays: 10, tosEnabled: true)->acceptTos(
            new Authentication(1, AuthMethod::Local),
            hash('sha256', self::TERMS),
        );

        self::assertInstanceOf(PasswordRenewalRequired::class, $step);
        // the acceptance is recorded before the next step
        self::assertSame(hash('sha256', self::TERMS), $this->getAcceptedHash());
    }

    public function testAfterPasswordRenewalRequestsTeamWhenNoneIsSelectable(): void
    {
        $this->replaceMemberships(array());

        $step = $this->createFlow()->afterPasswordRenewal(
            new Authentication(1, AuthMethod::Local),
        );

        self::assertInstanceOf(TeamRequestRequired::class, $step);
    }

    public function testAfterPasswordRenewalFinalizesSingleSelectableTeam(): void
    {
        $this->replaceMemberships(array(1));

        $step = $this->createFlow()->afterPasswordRenewal(
            new Authentication(1, AuthMethod::Local),
        );

        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertSame(1, $step->getTeam());
    }

    public function testAfterPasswordRenewalRequestsSelectionForSeveralTeams(): void
    {
        $this->replaceMemberships(array(1, 2));

        $step = $this->createFlow()->afterPasswordRenewal(
            new Authentication(1, AuthMethod::Local),
        );

        self::assertInstanceOf(TeamSelectionRequired::class, $step);
        self::assertSame(2, $step->teams->count());
    }

    public function testDefaultTeamCanBeSetAndCleared(): void
    {
        $this->replaceMemberships(array(1, 2));
        $user = new Users(1, 1);
        $flow = $this->createFlow();
        $authentication = new Authentication(1, AuthMethod::Local);

        $user->patch(Action::Update, array('default_team' => '2'));
        $step = $flow->afterPasswordRenewal($authentication);
        self::assertInstanceOf(UserLoginContext::class, $step);
        self::assertSame(2, $step->getTeam());
        self::assertSame(1, $flow->selectTeam($authentication, 1)->getTeam());

        $user->patch(Action::Update, array('default_team' => '0'));
        self::assertInstanceOf(TeamSelectionRequired::class, $flow->afterPasswordRenewal($authentication));
    }

    public function testArchivedDefaultTeamFallsBackToSelection(): void
    {
        $this->replaceMemberships(array(1, 2, 3));
        new Users(1, 1)->patch(Action::Update, array('default_team' => '3'));
        $this->replaceMemberships(array(1, 2));

        $step = $this->createFlow()->afterPasswordRenewal(new Authentication(1, AuthMethod::Saml));
        self::assertInstanceOf(TeamSelectionRequired::class, $step);
        self::assertFalse($step->teams->contains(3));
    }

    public function testCannotSetUnavailableDefaultTeam(): void
    {
        $this->replaceMemberships(array(1, 2));
        $this->expectException(ForbiddenException::class);
        new Users(1, 1)->patch(Action::Update, array('default_team' => '3'));
    }

    public function testSelectTeamRejectsTeamOutsideSelectableSet(): void
    {
        $this->replaceMemberships(array(1, 2));

        $this->expectException(UnauthorizedException::class);
        $this->createFlow()->selectTeam(
            new Authentication(1, AuthMethod::Local),
            3,
        );
    }

    public function testSelectTeamFinalizesSelectableTeam(): void
    {
        $this->replaceMemberships(array(1, 2));

        $context = $this->createFlow()->selectTeam(
            new Authentication(1, AuthMethod::Local),
            2,
        );

        self::assertSame(1, $context->getUserid());
        self::assertSame(2, $context->getTeam());
    }

    public function testStartRejectsUserArchivedInAllTeams(): void
    {
        $this->replaceMemberships(array());
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('This account is archived in all teams and cannot login.');
        $this->createFlow()->start(new Authentication(1, AuthMethod::Saml));
    }

    private function createFlow(
        EnforceMfa $enforceMfa = EnforceMfa::Disabled,
        int $maxPasswordAgeDays = 0,
        bool $tosEnabled = false,
        string $terms = self::TERMS,
        EnforceMfa $enforceKeys = EnforceMfa::Disabled,
        bool $localOnly = false,
    ): LoginFlow {
        return new LoginFlow(
            new MfaPolicy($enforceMfa, $localOnly, $enforceKeys),
            new PasswordRenewalPolicy($maxPasswordAgeDays),
            new SelectableTeamsProvider(),
            new UserLoginValidator(),
            new TosAcceptancePolicy($tosEnabled, $terms),
        );
    }

    private function getAcceptedHash(): ?string
    {
        $req = $this->Db->prepare('SELECT tos_accepted_hash FROM users WHERE userid = 1');
        $this->Db->execute($req);
        $hash = $req->fetchColumn();

        return $hash === null ? null : (string) $hash;
    }

    private function countTosAuditLogs(): int
    {
        $req = $this->Db->prepare('SELECT COUNT(id) FROM audit_logs WHERE category = :category AND target_userid = 1');
        $req->bindValue(':category', AuditCategory::TosAccepted->value, PDO::PARAM_INT);
        $this->Db->execute($req);

        return (int) $req->fetchColumn();
    }

    /**
     * @param list<int> $teamIds
     */
    private function replaceMemberships(array $teamIds): void
    {
        $archive = $this->Db->prepare(
            'UPDATE users2teams SET is_archived = 1 WHERE users_id = 1',
        );
        $this->Db->execute($archive);

        foreach ($teamIds as $teamId) {
            $insert = $this->Db->prepare(
                'INSERT INTO users2teams (users_id, teams_id, is_archived)
                    VALUES (1, :team_id, 0)
                    ON DUPLICATE KEY UPDATE is_archived = 0',
            );
            $insert->bindValue(':team_id', $teamId, PDO::PARAM_INT);
            $this->Db->execute($insert);
        }
    }
}
