<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Auth;

use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Models\Users\Users;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\WebAuthnTestsTrait;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class MfaTest extends \PHPUnit\Framework\TestCase
{
    use WebAuthnTestsTrait;

    public function testTryAuthWithInvalidCode(): void
    {
        $this->expectException(InvalidMfaCodeException::class);
        new MfaVerifier($this->Session)->verify($this->userid, '12');
    }

    public function testValidCodeSavesAndClearsPendingSecret(): void
    {
        $totp = new MfaHelper();
        $this->Session->set('mfa_secret', $totp->secret);
        new MfaVerifier($this->Session)->verify($this->userid, $totp->getCode());

        self::assertSame($totp->secret, new Users($this->userid)->userData['mfa_secret']);
        self::assertFalse($this->Session->has('mfa_secret'));
    }

    public function testStalePendingEnrollmentIsRefusedOnceAKeyIsRegistered(): void
    {
        $totp = new MfaHelper();
        $pending = new Session(new MockArraySessionStorage());
        $pending->set('mfa_secret', $totp->secret);

        // A different session registers a key before the pending code arrives.
        $response = $this->makeRegistrationResponse($this->registrationOptions(), $this->newSoftwareKey(), self::ORIGIN);
        $key = $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS);
        new MfaEnrollment($this->userid)->enrollKeyAtLogin($key, false);

        try {
            new MfaVerifier($pending)->verify($this->userid, $totp->getCode());
            self::fail('The stale enrollment was accepted.');
        } catch (InvalidMfaCodeException) {
            self::assertNull(new Users($this->userid)->userData['mfa_secret']);
            self::assertFalse($pending->has('mfa_secret'));
        }
    }

    public function testEnrolledTotpStillWorksNextToAKey(): void
    {
        $totp = new MfaHelper();
        new MfaEnrollment($this->userid)->enrollTotpAtLogin($totp->secret);
        $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');

        new MfaVerifier($this->Session)->verify($this->userid, $totp->getCode());
        self::assertSame($totp->secret, new Users($this->userid)->userData['mfa_secret']);
    }

    public function testPendingEnrollmentCannotReplaceAnEnrolledTotp(): void
    {
        $enrollment = new MfaEnrollment($this->userid);
        $enrollment->enrollTotpAtLogin(new MfaHelper()->secret);
        $this->expectException(InvalidMfaCodeException::class);
        $enrollment->enrollTotpAtLogin(new MfaHelper()->secret);
    }
}
