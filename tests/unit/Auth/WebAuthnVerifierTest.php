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

use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\TestCase;
use OpenSSLAsymmetricKey;

class WebAuthnVerifierTest extends TestCase
{
    use WebAuthnTestsTrait;

    public function testAccountWithoutFactorCanEnrollAKeyAtLogin(): void
    {
        $softwareKey = $this->enrollAtLogin();

        $this->assertSame(array($softwareKey['credentialId']), $this->credentials->getCredentialIds());

        // and use it afterwards
        $args = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        $this->getVerifier()->verify($this->userid, $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1));
    }

    public function testAccountWithTotpCannotEnrollAKeyWithoutProvingIt(): void
    {
        $this->enrollTotp();

        $this->assertRefused(fn() => $this->enrollAtLogin());
    }

    public function testAccountWithTotpCanEnrollAKeyAfterProvingIt(): void
    {
        $this->enrollTotp();
        $this->proof->grant($this->userid);

        $this->enrollAtLogin();
        $this->assertTrue($this->credentials->hasAny());
        // the proof is used
        $this->assertFalse($this->Session->has(TotpEnrollmentProof::SESSION_KEY));
    }

    public function testTotpProofExpires(): void
    {
        $this->enrollTotp();
        $this->proof->grant($this->userid);
        $this->clock->sleep(TotpEnrollmentProof::LIFETIME + 1);

        $this->assertRefused(fn() => $this->enrollAtLogin());
        $this->assertFalse($this->Session->has(TotpEnrollmentProof::SESSION_KEY));
    }

    public function testTotpProofOfAnotherUserIsIgnored(): void
    {
        $this->enrollTotp();
        $this->proof->grant($this->userid + 1);

        $this->assertRefused(fn() => $this->enrollAtLogin());
    }

    /**
     * Options were given while the account had no factor, but a key was registered in another session since
     */
    public function testSecondKeyCannotBeEnrolledAtLogin(): void
    {
        $args = $this->registrationOptions(WebAuthnHelper::CONTEXT_LOGIN);
        $this->credentials->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'other session');

        $this->assertRefused(fn() => $this->getVerifier()->verify(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
        ));
        $this->assertCount(1, $this->credentials->getCredentialIds());
    }

    public function testRegistrationOptionsOfTheSettingsAreNotAcceptedAtLogin(): void
    {
        $args = $this->registrationOptions();

        $this->assertRefused(fn() => $this->getVerifier()->verify(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
        ));
        $this->assertFalse($this->credentials->hasAny());
    }

    private function getVerifier(): WebAuthnVerifier
    {
        return new WebAuthnVerifier($this->helper, $this->proof);
    }

    private function enrollTotp(): void
    {
        new MfaEnrollment($this->userid)->enrollTotpAtLogin(new MfaHelper()->secret);
    }

    /**
     * @return array{key: OpenSSLAsymmetricKey, credentialId: string}
     */
    private function enrollAtLogin(): array
    {
        $softwareKey = $this->newSoftwareKey();
        $args = $this->registrationOptions(WebAuthnHelper::CONTEXT_LOGIN);
        $this->getVerifier()->verify($this->userid, $this->makeRegistrationResponse($args, $softwareKey, self::ORIGIN));
        return $softwareKey;
    }
}
