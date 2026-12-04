<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\AuditEvent;

use Elabftw\Enums\AuditCategory;
use PHPUnit\Framework\TestCase;

use function hash;
use function json_decode;

final class TosAcceptedTest extends TestCase
{
    private string $hash;

    private TosAccepted $event;

    protected function setUp(): void
    {
        $this->hash = hash('sha256', '<p>Be nice.</p>');
        $this->event = new TosAccepted(3, $this->hash);
    }

    public function testCategory(): void
    {
        self::assertSame(AuditCategory::TosAccepted, $this->event->getCategory());
    }

    public function testBodyContainsHash(): void
    {
        self::assertSame(
            'Terms of service accepted (sha256: ' . $this->hash . ')',
            $this->event->getBody(),
        );
    }

    public function testUserIsBothRequesterAndTarget(): void
    {
        self::assertSame(3, $this->event->getRequesterUserid());
        self::assertSame(3, $this->event->getTargetUserid());
    }

    public function testJsonBody(): void
    {
        $json = json_decode($this->event->getJsonBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(AuditCategory::TosAccepted->value, $json['category_value']);
        self::assertSame(AuditCategory::TosAccepted->name, $json['category_name']);
        self::assertSame($this->event->getBody(), $json['message']);
        self::assertSame(3, $json['requester_userid']);
        self::assertSame(3, $json['target_userid']);
        self::assertSame($this->hash, $json['tos_sha256']);
    }
}
