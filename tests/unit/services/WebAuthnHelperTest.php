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

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Traits\TestsUtilsTrait;
use Elabftw\Traits\WebAuthnTestsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use OpenSSLAsymmetricKey;

class WebAuthnHelperTest extends TestCase
{
    use TestsUtilsTrait;
    use WebAuthnTestsTrait;

    private const string SITE_URL = 'https://elab.example.org';

    private const string ORIGIN = 'https://elab.example.org';

    private Db $Db;

    private Session $Session;

    private MockClock $clock;

    private int $userid;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->Session = new Session(new MockArraySessionStorage());
        $this->clock = new MockClock('2026-01-01 12:00:00');
        $this->userid = $this->getUserWithoutSecondFactor(1)->getUserid();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testSiteUrlIsOnlyCheckedWhenWebAuthnIsUsed(): void
    {
        $helper = new WebAuthnHelper($this->Session, 'missing-host');
        self::assertNull($helper->getPendingCeremony());
        $this->expectException(ImproperActionException::class);
        $helper->getGetArgs($this->userid, array());
    }

    public static function siteUrlProvider(): array
    {
        return array(
            'default port' => array('https://elab.example.org', 'https://elab.example.org'),
            'explicit default port' => array('https://elab.example.org:443', 'https://elab.example.org'),
            'other port' => array('https://elab.example.org:3148', 'https://elab.example.org:3148'),
            'uppercase host' => array('https://ELAB.example.org', 'https://elab.example.org'),
        );
    }

    #[DataProvider('siteUrlProvider')]
    public function testRegisterAndAuthenticateWithExpectedOrigin(string $siteUrl, string $origin): void
    {
        $helper = $this->getHelper($siteUrl);
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper, $origin);

        $getArgs = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $helper->authenticate($this->userid, $credentials, $this->makeAssertionResponse($getArgs, $softwareKey, $origin, 1, $credentials->readUserHandle()));

        $this->assertNotNull($credentials->readAll()[0]['last_used_at']);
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

    /**
     * The library alone accepts some of these (subdomains, other ports): the response must be refused by our own check,
     * not by an unrelated failure, hence no previous exception
     */
    #[DataProvider('invalidClientDataProvider')]
    public function testRegistrationRefusesUnexpectedClientData(array $overrides): void
    {
        $helper = $this->getHelper();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
        $response = $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN, $overrides);

        $this->assertRefusedByOwnCheck(fn() => $helper->verifyRegistration($this->userid, $response, WebAuthnHelper::CONTEXT_SETTINGS));
    }

    #[DataProvider('invalidClientDataProvider')]
    public function testAuthenticationRefusesUnexpectedClientData(array $overrides): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $response = $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1, null, $overrides);

        $this->assertRefusedByOwnCheck(fn() => $helper->authenticate($this->userid, $credentials, $response));
        $this->assertNull($credentials->readAll()[0]['last_used_at']);
    }

    public function testChallengeIsValidUntilTheEndOfTheWindow(): void
    {
        $helper = $this->getHelper();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
        $this->clock->sleep(WebAuthnHelper::TIMEOUT);

        $key = $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        );
        $this->assertNotSame('', $key['credentialId']);
    }

    public function testExpiredChallengeIsRefusedAndCleared(): void
    {
        $helper = $this->getHelper();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
        $this->clock->sleep(WebAuthnHelper::TIMEOUT + 1);

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        ));
        $this->assertNull($helper->getPendingCeremony());
        $this->assertFalse($this->Session->has(WebAuthnHelper::SESSION_KEY));
    }

    public function testExpiredAuthenticationChallengeIsRefused(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $this->clock->sleep(WebAuthnHelper::TIMEOUT + 1);

        $this->assertRefused(fn() => $helper->authenticate($this->userid, $credentials, $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1)));
    }

    public function testMissingChallengeIsRefused(): void
    {
        $helper = $this->getHelper();
        // options from another session: this one never started a ceremony
        $args = $this->getHelper(session: new Session(new MockArraySessionStorage()))
            ->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        ));
    }

    public function testChallengeOfAnotherCeremonyIsRefused(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $this->register($helper);
        // a registration response to authentication options
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $args->publicKey->rp = (object) array('id' => 'elab.example.org');

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_LOGIN,
        ));
        $this->assertCount(1, $credentials->getCredentialIds());
    }

    public function testChallengeOfAnotherUserIsRefused(): void
    {
        $helper = $this->getHelper();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_LOGIN);
        $otherUserid = $this->getUserWithoutSecondFactor(1, array($this->userid))->getUserid();

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $otherUserid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_LOGIN,
        ));
    }

    public function testChallengeOfAnotherContextIsRefused(): void
    {
        $helper = $this->getHelper();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($args, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_LOGIN,
        ));
    }

    public function testChallengeCannotBeReusedAfterSuccess(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $response = $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1);
        $helper->authenticate($this->userid, $credentials, $response);

        $this->assertRefused(fn() => $helper->authenticate($this->userid, $credentials, $response));
    }

    public function testChallengeCannotBeReusedAfterFailure(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());
        $this->assertRefused(fn() => $helper->authenticate(
            $this->userid,
            $credentials,
            $this->makeAssertionResponse($args, $softwareKey, 'https://evil.elab.example.org', 1),
        ));

        // the right answer comes too late: the challenge was used by the failed attempt
        $this->assertRefused(fn() => $helper->authenticate($this->userid, $credentials, $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1)));
    }

    public function testNewOptionsReplaceTheActiveCeremony(): void
    {
        $helper = $this->getHelper();
        $firstArgs = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
        // e.g. the user clicked the button twice: the first options are now stale
        $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);

        $this->assertRefused(fn() => $helper->verifyRegistration(
            $this->userid,
            $this->makeRegistrationResponse($firstArgs, $this->newSoftwareKey(), self::ORIGIN),
            WebAuthnHelper::CONTEXT_SETTINGS,
        ));
        // each set of options has its own challenge, and retrying with fresh options works
        $this->assertNotSame($firstArgs->publicKey->challenge, $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS)->publicKey->challenge);
        $this->register($helper);
        $this->assertCount(1, new WebAuthnCredentials($this->userid)->getCredentialIds());
    }

    public function testWrongUserHandleIsRefused(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());

        $this->assertRefused(fn() => $helper->authenticate(
            $this->userid,
            $credentials,
            $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1, (string) ($this->userid + 1)),
        ));
    }

    public function testUserHandleIsNotTheUserid(): void
    {
        $helper = $this->getHelper();
        $credentials = new WebAuthnCredentials($this->userid);
        $softwareKey = $this->register($helper);
        $args = $helper->getGetArgs($this->userid, $credentials->getCredentialIds());

        // a handle derived from the userid would be predictable, it must be refused
        $this->assertRefused(fn() => $helper->authenticate(
            $this->userid,
            $credentials,
            $this->makeAssertionResponse($args, $softwareKey, self::ORIGIN, 1, (string) $this->userid),
        ));
    }

    private function getHelper(string $siteUrl = self::SITE_URL, ?Session $session = null): WebAuthnHelper
    {
        return new WebAuthnHelper($session ?? $this->Session, $siteUrl, $this->clock);
    }

    /**
     * Register a key for the user in the settings and return it
     *
     * @return array{key: OpenSSLAsymmetricKey, credentialId: string}
     */
    private function register(WebAuthnHelper $helper, string $origin = self::ORIGIN): array
    {
        $softwareKey = $this->newSoftwareKey();
        $args = $helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), WebAuthnHelper::CONTEXT_SETTINGS);
        $key = $helper->verifyRegistration($this->userid, $this->makeRegistrationResponse($args, $softwareKey, $origin), WebAuthnHelper::CONTEXT_SETTINGS);
        new WebAuthnCredentials($this->userid)->create($key['credentialId'], $key['publicKey'], $key['signCount'], 'key');
        return $softwareKey;
    }

    private function assertRefused(callable $fn): InvalidWebAuthnResponseException
    {
        try {
            $fn();
        } catch (InvalidWebAuthnResponseException $e) {
            $this->assertNotSame('', $e->getMessage());
            return $e;
        }
        $this->fail('The response was accepted.');
    }

    private function assertRefusedByOwnCheck(callable $fn): void
    {
        $this->assertNull($this->assertRefused($fn)->getPrevious());
    }
}
