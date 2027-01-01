<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use function hash;
use function hash_equals;
use function trim;

/**
 * Decide if a user must explicitly accept the terms of service before logging in.
 * It applies to every authentication method.
 * The accepted text is identified by its hash, so editing the terms asks everyone again.
 */
final readonly class TosAcceptancePolicy
{
    public function __construct(
        private bool $enabled,
        private ?string $termsOfService,
    ) {}

    public function getTermsHash(): ?string
    {
        if ($this->termsOfService === null || trim($this->termsOfService) === '') {
            return null;
        }
        return hash('sha256', $this->termsOfService);
    }

    public function isRequired(?string $acceptedHash): bool
    {
        if (!$this->enabled) {
            return false;
        }
        $currentHash = $this->getTermsHash();
        // nothing to accept if the sysadmin has not written terms of service
        if ($currentHash === null) {
            return false;
        }
        return $acceptedHash === null || !hash_equals($currentHash, $acceptedHash);
    }
}
