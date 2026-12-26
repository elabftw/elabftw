<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Auth\LogoutCleanup;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class LogoutCleanupTest extends TestCase
{
    public function testDatabaseFailureStillInvalidatesSessionExactlyOnce(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('is_auth', 1);
        $failure = new RuntimeException('Audit insert failed');
        $cleanup = new LogoutCleanup(
            static fn() => throw $failure,
            static function () use ($session): void {
                $session->invalidate();
            },
        );

        try {
            $cleanup();
            self::fail('The database exception should propagate.');
        } catch (RuntimeException $e) {
            self::assertSame($failure, $e);
        }
        self::assertFalse($session->has('is_auth'));
        $id = $session->getId();
        $cleanup();
        self::assertSame($id, $session->getId());
    }

    public function testFailedLocalCleanupCanBeRetried(): void
    {
        $calls = 0;
        $cleanup = new LogoutCleanup(
            static function (): void {},
            static function () use (&$calls): void {
                if (++$calls === 1) {
                    throw new RuntimeException('Session storage failed');
                }
            },
        );
        try {
            $cleanup();
            self::fail('Expected the first attempt to fail.');
        } catch (RuntimeException $e) {
            self::assertSame('Session storage failed', $e->getMessage());
        }
        $cleanup();
        $cleanup();
        self::assertSame(2, $calls);
    }
}
