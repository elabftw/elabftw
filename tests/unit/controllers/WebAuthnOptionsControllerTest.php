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
use Elabftw\Enums\Action;
use Elabftw\Exceptions\DemoModeException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Users\Users;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

use function base64_decode;
use function json_decode;
use function strtr;

class WebAuthnOptionsControllerTest extends TestCase
{
    use WebAuthnTestsTrait;

    public function testLoginOptionsUseThePendingUserNotTheRequest(): void
    {
        $this->setPendingLogin();
        $otherUserid = $this->getUserWithoutSecondFactor(1, array($this->userid))->getUserid();

        $json = $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN, array('userid' => $otherUserid));

        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $json->ceremony);
        // the user handle is the random one of the pending user, not something derived from the userid
        $userHandle = $this->decodeB64u($json->options->publicKey->user->id);
        $this->assertSame($this->credentials->readUserHandle(), $userHandle);
        $this->assertNotSame((string) $this->userid, $userHandle);
        $this->assertSame($this->userid, $this->Session->get(WebAuthnHelper::SESSION_KEY)['userid']);
    }

    public function testLoginOptionsAskForTheKeyOnceOneIsRegistered(): void
    {
        $this->setPendingLogin();
        $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');

        $json = $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN);

        $this->assertSame(WebAuthnHelper::CEREMONY_GET, $json->ceremony);
        $this->assertCount(1, $json->options->publicKey->allowCredentials);
    }

    public function testLoginOptionsRefuseEnrollmentForAccountWithTotpOnly(): void
    {
        $this->setPendingLogin();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);

        $this->expectException(ImproperActionException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_LOGIN);
    }

    public function testLoginOptionsAllowEnrollmentAfterTotpProof(): void
    {
        $this->setPendingLogin();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        $this->proof->grant($this->userid);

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
        $this->setPendingLogin();
        $this->expectException(UnauthorizedException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
    }

    public function testSettingsOptionsRefuseAnonymousUsers(): void
    {
        $this->setLoggedIn();
        $this->Session->set('is_anon', 1);
        $this->expectException(UnauthorizedException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
    }

    #[TestWith(array(WebAuthnHelper::CONTEXT_LOGIN))]
    #[TestWith(array(WebAuthnHelper::CONTEXT_SETTINGS))]
    public function testDemoCannotEnroll(string $context): void
    {
        if ($context === WebAuthnHelper::CONTEXT_LOGIN) {
            $this->setPendingLogin();
        } else {
            $this->setLoggedIn();
        }
        $this->expectException(DemoModeException::class);
        $this->getOptions($context, demoMode: true);
    }

    public function testSysadminResetClearsBothFactorsWithinTheCallerTransaction(): void
    {
        $admin = $this->getFreshSysadminInTeam(1, array($this->userid));
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');
        $this->Db->execute($this->Db->prepare('SAVEPOINT before_reset'));
        new Users($this->userid, 1, $admin)->patch(Action::Disable2fa, array());
        self::assertNull(new Users($this->userid)->userData['mfa_secret']);
        self::assertFalse($this->credentials->hasAny());
        $this->Db->execute($this->Db->prepare('ROLLBACK TO SAVEPOINT before_reset'));
        self::assertNotNull(new Users($this->userid)->userData['mfa_secret']);
        self::assertTrue($this->credentials->hasAny());
    }

    public function testInvalidContext(): void
    {
        $this->setLoggedIn();
        $this->expectException(ImproperActionException::class);
        $this->getOptions('other');
    }

    /**
     * Only this endpoint starts a ceremony, and each attempt gets fresh options: a retry works after an abandoned attempt
     */
    public function testRegistrationFromSettingsWithFreshOptions(): void
    {
        $this->setLoggedIn();

        // a first attempt is abandoned (e.g. the key was not touched in time), the next click gets fresh options
        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->ceremony);
        $fresh = $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
        self::assertSame('none', $fresh->options->publicKey->attestation);

        $key = $this->helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($fresh->options, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        );
        new MfaEnrollment($this->userid)->addKey($key, 'key');
        $this->assertTrue($this->credentials->hasAny());

        // The same session can manage keys immediately after registration.
        $this->assertCount(1, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->options->publicKey->excludeCredentials);
        new MfaEnrollment($this->userid)->removeKey((int) $this->credentials->readAll()[0]['id']);
        self::assertFalse($this->credentials->hasAny());
    }

    private function getOptions(string $context, array $extra = array(), bool $demoMode = false): stdClass
    {
        $request = Request::create('/app/controllers/LoginController.php', 'POST', array('webauthn_options' => '1', 'context' => $context) + $extra);
        $response = new WebAuthnOptionsController(
            $request,
            $this->Session,
            $this->helper,
            $this->proof,
            $demoMode,
        )->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        return json_decode((string) $response->getContent(), false);
    }

    private function decodeB64u(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }

    private function setPendingLogin(): void
    {
        $this->Session->set('mfa_auth_required', true);
        $this->Session->set('auth_userid', $this->userid);
    }

    private function setLoggedIn(): void
    {
        $this->Session->set('is_auth', 1);
        $this->Session->set('userid', $this->userid);
    }
}
