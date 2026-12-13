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
        $user = new Users($userid);
        $storedSecret = $user->userData['mfa_secret'] ?? null;

        if (is_string($storedSecret) && $storedSecret !== '') {
            if (!new MfaHelper($storedSecret)->verifyCode($response)) {
                throw new InvalidMfaCodeException();
            }
            $this->Session->remove('mfa_secret');
            return;
        }

        // no TOTP yet: the code must come from the secret shown on the enrollment page
        $pendingSecret = $this->Session->get('mfa_secret');
        if (!is_string($pendingSecret) || $pendingSecret === '' || !new MfaHelper($pendingSecret)->verifyCode($response)) {
            throw new InvalidMfaCodeException();
        }

        // First MFA verification also confirms enrollment, but only if no factor was enrolled in the meantime (e.g. a key from another session)
        try {
            new MfaEnrollment($userid)->enrollTotpAtLogin($pendingSecret);
        } finally {
            $this->Session->remove('mfa_secret');
        }
    }
}
