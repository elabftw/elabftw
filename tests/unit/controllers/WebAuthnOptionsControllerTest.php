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

use Elabftw\Auth\CookieToken;
use Elabftw\Auth\KeyChangeProof;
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
        $token = CookieToken::fromScratch();
        $token->saveToken($this->userid);
        $readToken = $this->Db->prepare('SELECT token_hash, token_created_at FROM users WHERE userid = :userid');
        $readToken->bindValue(':userid', $this->userid);
        $this->Db->execute($this->Db->prepare('SAVEPOINT before_reset'));
        new Users($this->userid, 1, $admin)->patch(Action::Disable2fa, array());
        self::assertNull(new Users($this->userid)->userData['mfa_secret']);
        self::assertFalse($this->credentials->hasAny());
        $this->Db->execute($readToken);
        $row = $this->Db->fetch($readToken);
        self::assertNull($row['token_hash']);
        self::assertNull($row['token_created_at']);
        $this->Db->execute($this->Db->prepare('ROLLBACK TO SAVEPOINT before_reset'));
        $this->Db->execute($readToken);
        $row = $this->Db->fetch($readToken);
        self::assertSame($token->getTokenHash(), $row['token_hash']);
        self::assertNotNull($row['token_created_at']);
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

        $totp = new MfaHelper();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin($totp->secret);
        $proof = new KeyChangeProof($this->Session);
        $proof->confirm(new Users($this->userid), $this->helper, $totp->getCode());
        $softwareKey = $this->newSoftwareKey();

        // a first attempt is abandoned (e.g. the key was not touched in time), the next click gets fresh options
        $this->assertSame(WebAuthnHelper::CEREMONY_CREATE, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->ceremony);
        $fresh = $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
        self::assertSame('none', $fresh->options->publicKey->attestation);

        $key = $this->helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($fresh->options, $softwareKey, self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        );
        new MfaEnrollment($this->userid)->addKey($key, 'key', $proof);
        $this->assertTrue($this->credentials->hasAny());

        self::assertFalse($this->Session->has(KeyChangeProof::SESSION_KEY));
        $options = $this->getOptions(WebAuthnHelper::CONTEXT_CONFIRM);
        self::assertSame(WebAuthnHelper::CEREMONY_GET, $options->ceremony);
        $response = $this->makeAssertionResponse($options->options, $softwareKey, self::ORIGIN, 1);
        $proof->confirm(new Users($this->userid), $this->helper, $response);
        $this->assertCount(1, $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS)->options->publicKey->excludeCredentials);
        new MfaEnrollment($this->userid)->removeKey((int) $this->credentials->readAll()[0]['id'], $proof);
        self::assertFalse($this->credentials->hasAny());
    }

    public function testSettingsCannotReuseLoginProof(): void
    {
        $this->setLoggedIn();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        $this->proof->grant($this->userid);
        $this->expectException(ImproperActionException::class);
        $this->getOptions(WebAuthnHelper::CONTEXT_SETTINGS);
    }

    public function testConfirmationExpiresAndCanOnlyBeUsedOnce(): void
    {
        $this->setLoggedIn();
        $totp = new MfaHelper();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin($totp->secret);
        $user = new Users($this->userid);
        $proof = new KeyChangeProof($this->Session, $this->clock);
        $proof->confirm($user, $this->helper, $totp->getCode());
        self::assertTrue($proof->allows($user));
        $proof->consume($this->userid, $totp->secret, $user->userData['auth_service'], array());
        self::assertFalse($proof->allows($user));
        $proof->confirm($user, $this->helper, $totp->getCode());
        $this->clock->sleep(300);
        self::assertFalse($proof->allows($user));
    }

    public function testNewKeyInvalidatesPendingTotpConfirmationAtWriteTime(): void
    {
        $this->setLoggedIn();
        $totp = new MfaHelper();
        $enrollment = new MfaEnrollment($this->userid);
        $enrollment->enrollTotpAtLogin($totp->secret);
        $proof = new KeyChangeProof($this->Session);
        $proof->confirm(new Users($this->userid), $this->helper, $totp->getCode());
        $id = $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'other session');
        $this->expectException(ImproperActionException::class);
        $enrollment->removeKey($id, $proof);
    }

    public function testLoginAssertionCannotConfirmKeyChange(): void
    {
        $this->setLoggedIn();
        $softwareKey = $this->newSoftwareKey();
        $key = $this->helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($this->registrationOptions(), $softwareKey, self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        );
        $this->credentials->create($key['credentialId'], $key['publicKey'], $key['signCount'], 'key');
        $options = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        $response = $this->makeAssertionResponse($options, $softwareKey, self::ORIGIN, 1);
        $proof = new KeyChangeProof($this->Session);
        $user = new Users($this->userid);
        $this->assertRefused(fn() => $proof->confirm($user, $this->helper, $response));
        self::assertFalse($proof->allows($user));
    }

    public function testDirectDeletionRequiresConfirmation(): void
    {
        $this->setLoggedIn();
        $id = $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');
        $this->expectException(ImproperActionException::class);
        new MfaEnrollment($this->userid)->removeKey($id, new KeyChangeProof($this->Session));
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
