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

use function sprintf;

class WebhookPrivateTargetsTest extends \PHPUnit\Framework\TestCase
{
    public function testEntriesAreSplitIntoHostsAndRanges(): void
    {
        $targets = WebhookPrivateTargets::fromString(' Apps.Internal.Example , 10.20.30.0/24,192.168.1.10, fd00::/8 ,[fd12::1]');
        $this->assertTrue($targets->hasHost('apps.internal.example'));
        $this->assertEquals(
            array(array('10.20.30.0', 24), array('192.168.1.10', 32), array('fd00::', 8), array('fd12::1', 128)),
            $targets->getNetworks(),
        );
    }

    /**
     * The validator judges a v4-mapped address as v4, so entries have to be stored that way.
     */
    public function testMappedEntriesAreStoredAsV4(): void
    {
        $targets = WebhookPrivateTargets::fromString('::ffff:10.20.30.5,[::ffff:a14:1e00]/120');
        $this->assertEquals(array(array('10.20.30.5', 32), array('10.20.30.0', 24)), $targets->getNetworks());
    }

    public function testHostIsMatchedExactly(): void
    {
        $targets = WebhookPrivateTargets::fromString('apps.internal.example');
        $this->assertTrue($targets->hasHost('APPS.internal.example.'));
        $this->assertFalse($targets->hasHost('evil.apps.internal.example'));
        $this->assertFalse($targets->hasHost('internal.example'));
    }

    public function testEmptyValueAllowsNothing(): void
    {
        $targets = WebhookPrivateTargets::fromString('');
        $this->assertFalse($targets->hasHost(''));
        $this->assertEquals(array(), $targets->getNetworks());
    }

    /**
     * A mistyped entry is reported, rather than silently leaving the target refused.
     */
    public function testMalformedEntriesAreRefused(): void
    {
        $invalid = array(
            '10.0.0.0/33',
            'fd00::/129',
            // the prefix of a mapped range counts from the start of the v6 address
            '::ffff:10.0.0.0/8',
            '10.0.0.0/8/1',
            '10.0.0.0/',
            '10.0.0.0/-1',
            '10.0.0/8',
            '*.internal.example',
            'apps.internal.example:8443',
            'https://apps.internal.example',
            'under_score.example',
        );
        foreach ($invalid as $entry) {
            try {
                WebhookPrivateTargets::fromString($entry);
                $this->fail(sprintf('%s should have been refused', $entry));
            } catch (ImproperActionException $e) {
                $this->assertStringContainsString(WebhookPrivateTargets::ENV_KEY, $e->getMessage());
            }
        }
    }
}
