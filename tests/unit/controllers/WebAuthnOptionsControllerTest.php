<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Controllers;

use Elabftw\Auth\MfaEnrollment;
use Elabftw\Auth\TotpEnrollmentProof;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Exceptions\DemoModeException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\TestsUtilsTrait;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function base64_decode;
use function json_decode;
use function strtr;

class WebAuthnOptionsControllerTest extends TestCase
{
    use TestsUtilsTrait;
    use WebAuthnTestsTrait;

    private const string ORIGIN = 'https://elab.example.org';

    private Db $Db;

    private Session $Session;

    private int $userid;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->Session = new Session(new MockArraySessionStorage());
        $this->userid = $this->getUserWithoutSecondFactor(1)->getUserid();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testLoginOptionsUseThePendingUserNotTheRequest(): void
    {
        $this->setPendingLogin($this->userid);
        $otherUserid = $this->getUserWithoutSecondFactor(1, array($this->userid))->getUserid();

        $json = $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN, array('userid' => $otherUserid));

        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $json->ceremony);
        // the user handle is the random one of the pending user, not something derived from the userid
        $userHandle = $this->decodeB64u($json->options->publicKey->user->id);
        $this->assertSame(new WebAuthnCredentials($this->userid)->readUserHandle(), $userHandle);
        $this->assertNotSame((string) $this->userid, $userHandle);
        $this->assertSame($this->userid, $this->Session->get(WebAuthnHelper::SESSION_KEY)['userid']);
    }

    public function testLoginOptionsAskForTheKeyOnceOneIsRegistered(): void
    {
        $this->setPendingLogin($this->userid);
        new WebAuthnCredentials($this->userid)->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');

        $json = $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN);

        $this->assertSame(WebAuthnHelper::CEREMONY_GET, $json->ceremony);
        $this->assertCount(1, $json->options->publicKey->allowCredentials);
    }

    public function testLoginOptionsRefuseEnrollmentForAccountWithTotpOnly(): void
    {
        $this->setPendingLogin($this->userid);
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);

        $this->expectException(ImproperActionException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN);
    }

    public function testLoginOptionsAllowEnrollmentAfterTotpProof(): void
    {
        $this->setPendingLogin($this->userid);
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        new TotpEnrollmentProof($this->Session)->grant($this->userid);

        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN)->ceremony);
    }

    public function testLoginOptionsNeedAPendingLogin(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN);
    }

    public function testSettingsOptionsNeedALoggedInUser(): void
    {
        // a pending login is not enough
        $this->setPendingLogin($this->userid);
        $this->expectException(UnauthorizedException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
    }

    public function testSettingsOptionsRefuseAnonymousUsers(): void
    {
        $this->setLoggedIn($this->userid);
        $this->Session->set('is_anon', 1);
        $this->expectException(UnauthorizedException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
    }

    public function testSettingsOptionsRefusedInDemoMode(): void
    {
        $this->setLoggedIn($this->userid);
        $this->expectException(DemoModeException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS, demoMode: true);
    }

    public function testDemoCannotEnrollAtLogin(): void
    {
        $this->setPendingLogin($this->userid);
        $this->expectException(DemoModeException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN, demoMode: true);
    }

    public function testSysadminResetClearsBothFactorsWithinTheCallerTransaction(): void
    {
        $admin = $this->getFreshSysadminInTeam(1, array($this->userid));
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        $credentials = new WebAuthnCredentials($this->userid);
        $credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');
        $this->Db->execute($this->Db->prepare('SAVEPOINT before_reset'));
        new Users($this->userid, 1, $admin)->patch(Action::Disable2fa, array());
        self::assertNull(new Users($this->userid)->userData['mfa_secret']);
        self::assertFalse($credentials->hasAny());
        $this->Db->execute($this->Db->prepare('ROLLBACK TO SAVEPOINT before_reset'));
        self::assertNotNull(new Users($this->userid)->userData['mfa_secret']);
        self::assertTrue($credentials->hasAny());
    }

    public function testInvalidContext(): void
    {
        $this->setLoggedIn($this->userid);
        $this->expectException(ImproperActionException::class);
        $this->getOptions('other');
    }

    /**
     * Only this endpoint starts a ceremony, and each attempt gets fresh options: a retry works after an abandoned attempt
     */
    public function testRegistrationFromSettingsWithFreshOptions(): void
    {
        $this->setLoggedIn($this->userid);
        $helper = $this->getHelper();

        // a first attempt is abandoned (e.g. the key was not touched in time), the next click gets fresh options
        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->ceremony);
        $fresh = $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
        self::assertSame('none', $fresh->options->publicKey->attestation);

        $key = $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($this->toArgs($fresh), $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        );
        new MfaEnrollment($this->userid)->addKey($key, 'key');
        $this->assertTrue(new WebAuthnCredentials($this->userid)->hasAny());

        // The same session can manage keys immediately after registration.
        $this->assertCount(1, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->options->publicKey->excludeCredentials);
        $credentials = new WebAuthnCredentials($this->userid);
        new MfaEnrollment($this->userid)->removeKey((int) $credentials->readAll()[0]['id']);
        self::assertFalse($credentials->hasAny());
    }

    private function getOptions(string $context, array $extra = array(), bool $demoMode = false): stdClass
    {
        $request = Request::create('/app/controllers/LoginController.php', 'POST', array('webauthn_options' => '1', 'context' => $context) + $extra);
        $response = new WebAuthnOptionsController(
            $request,
            $this->Session,
            $this->getHelper(),
            new TotpEnrollmentProof($this->Session),
            $demoMode,
        )->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        return json_decode((string) $response->getContent(), false);
    }

    private function getHelper(): WebAuthnHelper
    {
        return new WebAuthnHelper($this->Session, self::ORIGIN);
    }

    private function toArgs(stdClass $json): stdClass
    {
        return $json->options;
    }

    private function decodeB64u(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }

    private function setPendingLogin(int $userid): void
    {
        $this->Session->set('mfa_auth_required', true);
        $this->Session->set('auth_userid', $userid);
    }

    private function setLoggedIn(int $userid): void
    {
        $this->Session->set('is_auth', 1);
        $this->Session->set('userid', $userid);
    }
}
