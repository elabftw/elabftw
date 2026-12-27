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

use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Interfaces\MfaVerifierInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Services\MfaHelper;
use Override;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

use function is_string;

final readonly class MfaVerifier implements MfaVerifierInterface
{
    public function __construct(
        private FlashBagAwareSessionInterface $Session,
    ) {}

    #[Override]
    public function verify(int $userid, string $response): void
    {
        $stored = new Users($userid)->userData['mfa_secret'] ?? null;
        $enrolling = !is_string($stored) || $stored === '';
        $secret = $enrolling ? $this->Session->get('mfa_secret') : $stored;
        if (!is_string($secret) || $secret === '' || !new MfaHelper($secret)->verifyCode($response)) {
            throw new InvalidMfaCodeException();
        }

        // Consume a valid pending secret even if another session enrolled a factor first.
        try {
            if ($enrolling) {
                new MfaEnrollment($userid)->enrollTotpAtLogin($secret);
            }
        } finally {
            $this->Session->remove('mfa_secret');
        }
    }
}
