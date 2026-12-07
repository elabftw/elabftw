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

use PHPUnit\Framework\TestCase;

use function hash;

final class TosAcceptancePolicyTest extends TestCase
{
    private const string TERMS = '<p>Be nice.</p>';

    public function testNeverAcceptedRequiresAcceptance(): void
    {
        self::assertTrue(new TosAcceptancePolicy(true, self::TERMS)->isRequired(null));
    }

    public function testDisabledSettingRequiresNothing(): void
    {
        self::assertFalse(new TosAcceptancePolicy(false, self::TERMS)->isRequired(null));
    }

    public function testEmptyTermsRequireNothing(): void
    {
        $policy = new TosAcceptancePolicy(true, " \n ");
        self::assertNull($policy->getTermsHash());
        self::assertFalse($policy->isRequired(null));
        self::assertFalse(new TosAcceptancePolicy(true, null)->isRequired(null));
    }

    public function testCurrentTermsAlreadyAccepted(): void
    {
        $policy = new TosAcceptancePolicy(true, self::TERMS);
        self::assertSame(hash('sha256', self::TERMS), $policy->getTermsHash());
        self::assertFalse($policy->isRequired(hash('sha256', self::TERMS)));
    }

    public function testModifiedTermsRequireAcceptanceAgain(): void
    {
        self::assertTrue(
            new TosAcceptancePolicy(true, '<p>Be very nice.</p>')->isRequired(
                hash('sha256', self::TERMS),
            ),
        );
    }
}
