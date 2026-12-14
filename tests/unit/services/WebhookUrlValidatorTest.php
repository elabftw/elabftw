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

use Elabftw\Exceptions\ImproperActionException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function sprintf;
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

    #[TestWith(array('https://93.184.216.34/hook'), 'IPv4')]
    #[TestWith(array('https://[::ffff:93.184.216.34]/hook'), 'IPv4-mapped IPv6')]
    public function testPublicAddressIsAccepted(string $url): void
    {
        $this->assertEquals($url, $this->strict->validate($url));
    }

    #[DataProvider('invalidUrls')]
    public function testInvalidUrlIsRefused(string $url): void
    {
        $this->expectException(ImproperActionException::class);
        $this->strict->validate($url);
    }

    public static function invalidUrls(): iterable
    {
        yield 'HTTP' => array('http://93.184.216.34/hook');
        yield 'credentials' => array('https://user:pass@93.184.216.34/hook');
        yield 'fragment' => array('https://93.184.216.34/hook#nope');
        yield 'empty' => array('');
        yield 'too long' => array('https://93.184.216.34/' . str_repeat('a', WebhookUrlValidator::MAX_URL_LENGTH));
        yield 'malformed' => array('not a url at all');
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
                $this->strict->validate($url);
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
        $this->assertEquals($url, $this->relaxed->validate($url));
    }

    public function testAddressLiteralIsReturnedAsIs(): void
    {
        $this->assertEquals(array('93.184.216.34'), $this->strict->resolve('93.184.216.34'));
    }
}
