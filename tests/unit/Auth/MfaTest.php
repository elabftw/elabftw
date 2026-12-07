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

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\TestsUtilsTrait;
use Elabftw\Traits\WebAuthnTestsTrait;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class MfaTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;
    use WebAuthnTestsTrait;

    public function testTryAuthWithInvalidCode(): void
    {
        $verifier = new MfaVerifier(new Session());
        $this->expectException(InvalidMfaCodeException::class);
        $verifier->verify(1, '12');
    }

    public function testTryAuthWithValidCode(): void
    {
        $MfaHelper = new MfaHelper();
        $code = $MfaHelper->getCode();
        $session = new Session();
        $session->set('mfa_secret', $MfaHelper->secret);
        $verifier = new MfaVerifier($session);
        $verifier->verify(1, $code);
        $this->assertFalse($session->has('mfa_secret'));
    }

    public function testPendingEnrollmentIsSavedForAccountWithoutFactor(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $userid = $this->getUserWithoutSecondFactor(1)->getUserid();
            $MfaHelper = new MfaHelper();
            $session = new Session(new MockArraySessionStorage());
            $session->set('mfa_secret', $MfaHelper->secret);

            new MfaVerifier($session)->verify($userid, $MfaHelper->getCode());

            $this->assertSame($MfaHelper->secret, new Users($userid)->userData['mfa_secret']);
        } finally {
            $Db->rollBack();
        }
    }

    /**
     * Session A shows the TOTP enrollment page, then a key gets registered in session B:
     * the secret of session A must not become a second way in
     */
    public function testStalePendingEnrollmentIsRefusedOnceAKeyIsRegistered(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $userid = $this->getUserWithoutSecondFactor(1)->getUserid();

            // session A: the login page generated an enrollment secret
            $MfaHelper = new MfaHelper();
            $sessionA = new Session(new MockArraySessionStorage());
            $sessionA->set('mfa_secret', $MfaHelper->secret);

            // session B: a key is registered for the same account
            $sessionB = new Session(new MockArraySessionStorage());
            $helper = new WebAuthnHelper($sessionB, 'https://elab.example.org');
            $args = $helper->getCreateArgs($userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
            $key = $helper->verifyRegistration(
                $userid,
                $this->makeRegistrationResponse($args, $this->newSoftwareKey(), 'https://elab.example.org'),
                WebAuthnHelper::CONTEXT_SETTINGS,
            );
            new MfaEnrollment($userid)->addKey(static function () use ($userid, $key): void {
                new WebAuthnCredentials($userid)->create($key['credentialId'], $key['publicKey'], $key['signCount'], 'key');
            });

            // session A submits a valid code of its stale secret
            try {
                new MfaVerifier($sessionA)->verify($userid, $MfaHelper->getCode());
                $this->fail('The stale enrollment was accepted.');
            } catch (InvalidMfaCodeException) {
                $this->assertNull(new Users($userid)->userData['mfa_secret']);
                // and it cannot be tried again
                $this->assertFalse($sessionA->has('mfa_secret'));
            }
        } finally {
            $Db->rollBack();
        }
    }

    public function testEnrolledTotpStillWorksNextToAKey(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $userid = $this->getUserWithoutSecondFactor(1)->getUserid();
            $MfaHelper = new MfaHelper();
            new MfaEnrollment($userid)->enrollTotpAtLogin($MfaHelper->secret);
            new WebAuthnCredentials($userid)->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'key');

            new MfaVerifier(new Session(new MockArraySessionStorage()))->verify($userid, $MfaHelper->getCode());

            $this->assertSame($MfaHelper->secret, new Users($userid)->userData['mfa_secret']);
        } finally {
            $Db->rollBack();
        }
    }

    public function testPendingEnrollmentCannotReplaceAnEnrolledTotp(): void
    {
        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            $userid = $this->getUserWithoutSecondFactor(1)->getUserid();
            $enrolled = new MfaHelper();
            new MfaEnrollment($userid)->enrollTotpAtLogin($enrolled->secret);

            $this->expectException(InvalidMfaCodeException::class);
            new MfaEnrollment($userid)->enrollTotpAtLogin(new MfaHelper()->secret);
        } finally {
            $Db->rollBack();
        }
    }
}
