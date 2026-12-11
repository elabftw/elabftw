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

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Elabftw\Traits\TestsUtilsTrait;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use OpenSSLAsymmetricKey;

class WebAuthnVerifierTest extends TestCase
{
    use TestsUtilsTrait;
    use WebAuthnTestsTrait;

    private const string ORIGIN = 'https://elab.example.org';

    private Db $Db;

    private Session $Session;

    private MockClock $clock;

    private WebAuthnHelper $helper;

    private TotpEnrollmentProof $proof;

    private int $userid;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->Session = new Session(new MockArraySessionStorage());
        $this->clock = new MockClock('2026-01-01 12:00:00');
        $this->helper = new WebAuthnHelper($this->Session, self::ORIGIN, $this->clock);
        $this->proof = new TotpEnrollmentProof($this->Session, $this->clock);
        $this->userid = $this->getUserWithoutSecondFactor(1)->getUserid();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testAccountWithoutFactorCanEnrollAKeyAtLogin(): void
    {
        $softwareKey = $this->enrollAtLogin();

        $credentials = new WebAuthnCredentials($this->userid);
        $this->assertSame(array($softwareKey['credentialId']), $credentials->getCredentialIds());

        // and use it afterwards
        $args = $this->helper->getGetArgs($this->userid, $credentials->getCredentialIds());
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
        $this->assertTrue(new WebAuthnCredentials($this->userid)->hasAny());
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
        $args = $this->helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_LOGIN);
        new WebAuthnCredentials($this->userid)->create($this->newSoftwareKey()['credentialId'], 'pem', null, 'other session');

        $this->assertRefused(fn() => $this->getVerifier()->verify(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
        ));
        $this->assertCount(1, new WebAuthnCredentials($this->userid)->getCredentialIds());
    }

    public function testRegistrationOptionsOfTheSettingsAreNotAcceptedAtLogin(): void
    {
        $args = $this->helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);

        $this->assertRefused(fn() => $this->getVerifier()->verify(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
        ));
        $this->assertFalse(new WebAuthnCredentials($this->userid)->hasAny());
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
        $args = $this->helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_LOGIN);
        $this->getVerifier()->verify($this->userid, $this->makeRegistrationResponse($args, $softwareKey, self::ORIGIN));
        return $softwareKey;
    }

    private function assertRefused(callable $fn): void
    {
        try {
            $fn();
        } catch (InvalidWebAuthnResponseException) {
            $this->assertTrue(true);
            return;
        }
        $this->fail('The response was accepted.');
    }
}
