<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use OpenSSLAsymmetricKey;

class WebAuthnHelperTest extends TestCase
{
    use WebAuthnTestsTrait;

    public function testSiteUrlIsOnlyCheckedWhenWebAuthnIsUsed(): void
    {
        $helper = new WebAuthnHelper($this->Session, 'missing-host');
        self::assertNull($helper->getPendingCeremony());
        $this->expectException(ImproperActionException::class);
        $helper->getGetArgs($this->userid, array());
    }

    #[TestWith(array(self::ORIGIN, self::ORIGIN), 'default port')]
    #[TestWith(array('https://elab.example.org:443', self::ORIGIN), 'explicit default port')]
    #[TestWith(array('https://elab.example.org:3148', 'https://elab.example.org:3148'), 'other port')]
    #[TestWith(array('https://ELAB.example.org', self::ORIGIN), 'uppercase host')]
    public function testRegisterAndAuthenticateWithExpectedOrigin(string $siteUrl, string $origin): void
    {
        $this->helper = new WebAuthnHelper($this->Session, $siteUrl, $this->clock);
        $response = $this->signedAssertion($origin, includeHandle: true);
        $this->authenticate($response);
        self::assertNotNull($this->credentials->readAll()[0]['last_used_at']);
    }

    public static function invalidClientDataProvider(): array
    {
        return array(
            'subdomain' => array(array('origin' => 'https://evil.elab.example.org')),
            'other port' => array(array('origin' => 'https://elab.example.org:8443')),
            'explicit default port' => array(array('origin' => 'https://elab.example.org:443')),
            'http' => array(array('origin' => 'http://elab.example.org')),
            'other domain ending the same' => array(array('origin' => 'https://notelab.example.org')),
            'trailing slash' => array(array('origin' => 'https://elab.example.org/')),
            'opaque origin' => array(array('origin' => 'null')),
            'origin is not a string' => array(array('origin' => array('https://elab.example.org'))),
            'origin is a number' => array(array('origin' => 443)),
            'origin is missing' => array(array('origin' => null)),
            'cross origin iframe' => array(array('crossOrigin' => true)),
            'cross origin is not a boolean' => array(array('crossOrigin' => 'false')),
            'unexpected top origin' => array(array('topOrigin' => 'https://evil.example.com')),
            'top origin is not a string' => array(array('topOrigin' => 1)),
        );
    }

    #[DataProvider('invalidClientDataProvider')]
    public function testRegistrationRefusesUnexpectedClientData(array $overrides): void
    {
        $response = $this->makeRegistrationResponse($this->registrationOptions(), $this->newSoftwareKey(), self::ORIGIN, $overrides);
        $error = $this->assertRefused(fn() => $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS));
        // Our origin check must reject the response before the library runs.
        self::assertNull($error->getPrevious());
    }

    #[DataProvider('invalidClientDataProvider')]
    public function testAuthenticationRefusesUnexpectedClientData(array $overrides): void
    {
        $response = $this->signedAssertion(overrides: $overrides);
        $error = $this->assertRefused(fn() => $this->authenticate($response));
        self::assertNull($error->getPrevious());
        self::assertNull($this->credentials->readAll()[0]['last_used_at']);
    }

    public function testChallengeIsValidUntilTheEndOfTheWindow(): void
    {
        $response = $this->registrationResponse();
        $this->clock->sleep(WebAuthnHelper::TIMEOUT);
        $key = $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS);
        self::assertNotSame('', $key['credentialId']);
    }

    public function testExpiredChallengeIsRefusedAndCleared(): void
    {
        $response = $this->registrationResponse();
        $this->clock->sleep(WebAuthnHelper::TIMEOUT + 1);
        $this->assertRefused(fn() => $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS));
        self::assertNull($this->helper->getPendingCeremony());
        self::assertFalse($this->Session->has(WebAuthnHelper::SESSION_KEY));
    }

    public function testExpiredAuthenticationChallengeIsRefused(): void
    {
        $response = $this->signedAssertion();
        $this->clock->sleep(WebAuthnHelper::TIMEOUT + 1);
        $this->assertRefused(fn() => $this->authenticate($response));
    }

    public function testMissingChallengeIsRefused(): void
    {
        $response = $this->registrationResponse();
        $otherSession = new Session(new MockArraySessionStorage());
        $other = new WebAuthnHelper($otherSession, self::ORIGIN, $this->clock);
        $this->assertRefused(fn() => $other->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS));
    }

    public function testChallengeOfAnotherCeremonyIsRefused(): void
    {
        $this->register();
        $args = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        // Build a registration response using the authentication challenge.
        $args->publicKey->rp = (object) array('id' => 'elab.example.org');
        $response = $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN);
        $this->assertRefused(fn() => $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_LOGIN));
        self::assertCount(1, $this->credentials->getCredentialIds());
    }

    public function testChallengeOfAnotherUserIsRefused(): void
    {
        $response = $this->registrationResponse(WebAuthnHelper::CONTEXT_LOGIN);
        $other = $this->getUserWithoutSecondFactor(1, array($this->userid))->getUserid();
        $this->assertRefused(fn() => $this->helper->verifyRegistration($other, $response, WebAuthnHelper::CONTEXT_LOGIN));
    }

    public function testChallengeOfAnotherContextIsRefused(): void
    {
        $response = $this->registrationResponse(WebAuthnHelper::CONTEXT_SETTINGS);
        $this->assertRefused(fn() => $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_LOGIN));
    }

    public function testChallengeCannotBeReusedAfterSuccess(): void
    {
        $response = $this->signedAssertion();
        $this->authenticate($response);
        $this->assertRefused(fn() => $this->authenticate($response));
    }

    public function testChallengeCannotBeReusedAfterFailure(): void
    {
        $key = $this->register();
        $args = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        $wrong = $this->makeAssertionResponse($args, $key, 'https://evil.elab.example.org', 1);
        $valid = $this->makeAssertionResponse($args, $key, self::ORIGIN, 1);
        $this->assertRefused(fn() => $this->authenticate($wrong));
        $this->assertRefused(fn() => $this->authenticate($valid));
    }

    public function testNewOptionsReplaceTheActiveCeremony(): void
    {
        $first = $this->registrationOptions();
        $response = $this->makeRegistrationResponse($first, $this->newSoftwareKey(), self::ORIGIN);
        $second = $this->registrationOptions();
        self::assertNotSame($first->publicKey->challenge, $second->publicKey->challenge);
        $this->assertRefused(fn() => $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS));
        $this->register();
        self::assertCount(1, $this->credentials->getCredentialIds());
    }

    #[TestWith(array(0), 'the user id itself')]
    #[TestWith(array(1), 'another user id')]
    public function testNumericUserHandleIsRefused(int $offset): void
    {
        $key = $this->register();
        $args = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        $response = $this->makeAssertionResponse($args, $key, self::ORIGIN, 1, (string) ($this->userid + $offset));
        $this->assertRefused(fn() => $this->authenticate($response));
    }

    private function registrationResponse(string $context = WebAuthnHelper::CONTEXT_SETTINGS): string
    {
        return $this->makeRegistrationResponse($this->registrationOptions($context), $this->newSoftwareKey(), self::ORIGIN);
    }

    /** @return array{key: OpenSSLAsymmetricKey, credentialId: string} */
    private function register(string $origin = self::ORIGIN): array
    {
        $softwareKey = $this->newSoftwareKey();
        $response = $this->makeRegistrationResponse($this->registrationOptions(), $softwareKey, $origin);
        $key = $this->helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS);
        $this->credentials->create($key['credentialId'], $key['publicKey'], $key['signCount'], 'key');
        return $softwareKey;
    }

    private function signedAssertion(string $origin = self::ORIGIN, bool $includeHandle = false, array $overrides = array()): string
    {
        $key = $this->register($origin);
        $args = $this->helper->getGetArgs($this->userid, $this->credentials->getCredentialIds());
        $handle = $includeHandle ? $this->credentials->readUserHandle() : null;
        return $this->makeAssertionResponse($args, $key, $origin, 1, $handle, $overrides);
    }

    private function authenticate(string $response): void
    {
        $this->helper->authenticate($this->userid, $this->credentials, $response);
    }
}
