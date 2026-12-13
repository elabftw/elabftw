<?php

declare(strict_types=1);

/**
 * @author Moritz IHLER
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Enums\WebhookScope;
use Elabftw\Exceptions\ImproperActionException;

use function gethostbynamel;
use function gethostname;
use function is_array;
use function sprintf;
use function str_contains;
use function str_repeat;

class WebhookUrlValidatorTest extends \PHPUnit\Framework\TestCase
{
    private WebhookUrlValidator $strict;

    private WebhookUrlValidator $relaxed;

    protected function setUp(): void
    {
        $this->strict = new WebhookUrlValidator(true);
        $this->relaxed = new WebhookUrlValidator(false);
    }

    public function testPublicAddressIsAccepted(): void
    {
        // an address literal so the test does not depend on dns
        $url = 'https://93.184.216.34/hook';
        $this->assertEquals($url, $this->strict->validate($url, WebhookScope::Instance));
    }

    public function testHttpIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('http://93.184.216.34/hook', WebhookScope::Instance);
    }

    public function testCredentialsAreRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('https://user:pass@93.184.216.34/hook', WebhookScope::Instance);
    }

    public function testFragmentIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('https://93.184.216.34/hook#nope', WebhookScope::Instance);
    }

    public function testEmptyIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('', WebhookScope::Instance);
    }

    public function testTooLongIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('https://93.184.216.34/' . str_repeat('a', WebhookUrlValidator::MAX_URL_LENGTH), WebhookScope::Instance);
    }

    public function testGarbageIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate('not a url at all', WebhookScope::Instance);
    }

    /**
     * These are the addresses that make an admin supplied url an ssrf primitive.
     */
    public function testReservedAddressesAreRefused(): void
    {
        $blocked = array(
            'https://127.0.0.1/hook',
            'https://10.1.2.3/hook',
            'https://172.16.0.1/hook',
            'https://192.168.1.1/hook',
            'https://169.254.169.254/hook',
            'https://100.64.0.1/hook',
            'https://0.0.0.0/hook',
            'https://[::1]/hook',
            'https://[fe80::1]/hook',
            'https://[fc00::1]/hook',
            // these are v6 addresses whose last 32 bits happen to be written with dots.
            // Treating them as v4 because of the dots walks them past every v6 rule.
            'https://[fc00::1.2.3.4]/hook',
            'https://[fe80::1.2.3.4]/hook',
            // a real v4-mapped address has to be judged by the v4 rules
            'https://[::ffff:10.0.0.1]/hook',
            'https://[::ffff:127.0.0.1]/hook',
        );
        foreach ($blocked as $url) {
            try {
                $this->strict->validate($url, WebhookScope::Instance);
                $this->fail(sprintf('%s should have been refused', $url));
            } catch (ImproperActionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * A development instance talks to a receiver on a private address by definition, exactly
     * like it skips tls verification.
     */
    public function testDevModeAllowsPrivateTargets(): void
    {
        $url = 'http://127.0.0.1:9099/hook';
        $this->assertEquals($url, $this->relaxed->validate($url, WebhookScope::Instance));
    }

    public function testMappedPublicAddressIsAccepted(): void
    {
        $url = 'https://[::ffff:93.184.216.34]/hook';
        $this->assertEquals($url, $this->strict->validate($url, WebhookScope::Instance));
    }

    public function testAddressLiteralIsReturnedAsIs(): void
    {
        $this->assertEquals(array('93.184.216.34'), $this->strict->resolve('93.184.216.34', WebhookScope::Instance));
    }

    public function testListedRangeOpensPrivateAddressForInstanceAndTeam(): void
    {
        $validator = $this->withAllowlist('10.20.30.0/24');
        $url = 'https://10.20.30.5/hook';
        $this->assertEquals($url, $validator->validate($url, WebhookScope::Instance));
        $this->assertEquals($url, $validator->validate($url, WebhookScope::Team));
    }

    /**
     * Anyone with an account can set up a user webhook, so the allowlist must not become a way
     * for a regular user to reach the internal network.
     */
    public function testListedRangeStaysClosedForUserWebhooks(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('only allowed for instance and team webhooks');
        $this->withAllowlist('10.20.30.0/24')->validate('https://10.20.30.5/hook', WebhookScope::User);
    }

    /**
     * Pointing a user at the allowlist would be misleading, it can never apply to their webhook.
     */
    public function testUserWebhookGetsTheScopeErrorWithoutAllowlistToo(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('only allowed for instance and team webhooks');
        $this->strict->validate('https://10.20.30.5/hook', WebhookScope::User);
    }

    public function testAddressOutsideTheListedRangeIsRefused(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage(WebhookPrivateTargets::ENV_KEY);
        $this->withAllowlist('10.20.30.0/24')->validate('https://10.20.31.5/hook', WebhookScope::Instance);
    }

    public function testSingleAddressIsARangeOfOne(): void
    {
        $validator = $this->withAllowlist('192.168.1.10');
        $this->assertEquals(array('192.168.1.10'), $validator->resolve('192.168.1.10', WebhookScope::Team));
        $this->expectException(ImproperActionException::class);
        $validator->resolve('192.168.1.11', WebhookScope::Team);
    }

    public function testMappedPrivateAddressFollowsTheListedRange(): void
    {
        $url = 'https://[::ffff:10.20.30.5]/hook';
        $this->assertEquals($url, $this->withAllowlist('10.20.30.0/24')->validate($url, WebhookScope::Instance));
    }

    public function testMappedEntryOpensTheAddressItCarries(): void
    {
        $validator = $this->withAllowlist('::ffff:10.20.30.5,::ffff:192.168.7.0/120');
        foreach (array('10.20.30.5', '::ffff:10.20.30.5', '192.168.7.9', '::ffff:192.168.7.9') as $address) {
            $this->assertEquals(array($address), $validator->resolve($address, WebhookScope::Instance));
        }
        // a mapped entry does not open reserved ranges either
        $this->expectException(ImproperActionException::class);
        $this->withAllowlist('::ffff:127.0.0.1')->resolve('127.0.0.1', WebhookScope::Instance);
    }

    public function testListedV6RangeOpensUniqueLocalAddress(): void
    {
        $url = 'https://[fd12:3456::1]/hook';
        $this->assertEquals($url, $this->withAllowlist('fd12:3456::/32')->validate($url, WebhookScope::Team));
    }

    /**
     * Loopback is the server itself and link-local holds the cloud metadata endpoint: no
     * allowlist entry opens them, not even one that names them explicitly.
     */
    public function testLoopbackAndLinkLocalStayBlockedEvenIfListed(): void
    {
        $validator = $this->withAllowlist('127.0.0.0/8,169.254.0.0/16,::1,fe80::/10,0.0.0.0/0,localhost');
        $blocked = array(
            '127.0.0.1',
            '169.254.169.254',
            '::1',
            'fe80::1',
            '::ffff:127.0.0.1',
            // a listed name does not open what it resolves to either
            'localhost',
        );
        foreach ($blocked as $host) {
            try {
                $validator->resolve($host, WebhookScope::Instance);
                $this->fail(sprintf('%s should have been refused', $host));
            } catch (ImproperActionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Needs a name that resolves to a private address: inside a container, its own hostname does.
     */
    public function testListedHostnameOpensWhatItResolvesTo(): void
    {
        $host = (string) gethostname();
        $addresses = @gethostbynamel($host);
        if (!is_array($addresses) || !$this->isPrivate($addresses[0])) {
            $this->markTestSkipped('the hostname of this machine does not resolve to a private address');
        }
        try {
            $this->strict->resolve($host, WebhookScope::Instance);
            $this->fail('an unlisted private host should have been refused');
        } catch (ImproperActionException) {
            $this->addToAssertionCount(1);
        }
        $this->assertNotEmpty($this->withAllowlist($host . '.')->resolve($host, WebhookScope::Instance));
    }

    public function testEmptyAllowlistChangesNothing(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->withAllowlist(' , ')->validate('https://10.20.30.5/hook', WebhookScope::Instance);
    }

    private function withAllowlist(string $value): WebhookUrlValidator
    {
        return new WebhookUrlValidator(true, WebhookPrivateTargets::fromString($value));
    }

    private function isPrivate(string $address): bool
    {
        try {
            new WebhookUrlValidator(true)->resolve($address, WebhookScope::Instance);
            return false;
        } catch (ImproperActionException $e) {
            return str_contains($e->getMessage(), 'private address');
        }
    }
}
