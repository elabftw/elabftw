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

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function is_array;
use function is_int;

/**
 * When a security key is required and the user only has TOTP, a valid TOTP code allows registering a first key.
 * This proof lives in the session for a short time only.
 */
final readonly class TotpEnrollmentProof
{
    public const string SESSION_KEY = 'mfa_totp_verified';

    // in seconds: enough to insert and touch a key, as the browser gets a fresh challenge for that
    public const int LIFETIME = 300;

    public function __construct(
        private SessionInterface $Session,
        private ClockInterface $clock = new NativeClock(),
    ) {}

    public function grant(int $userid): void
    {
        $this->Session->set(self::SESSION_KEY, array(
            'userid' => $userid,
            'expires_at' => $this->clock->now()->getTimestamp() + self::LIFETIME,
        ));
    }

    public function isValidFor(int $userid): bool
    {
        $proof = $this->Session->get(self::SESSION_KEY);
        if (!is_array($proof) || !is_int($proof['userid'] ?? null) || !is_int($proof['expires_at'] ?? null)) {
            return false;
        }
        if ($this->clock->now()->getTimestamp() > $proof['expires_at']) {
            $this->clear();
            return false;
        }
        return $proof['userid'] === $userid;
    }

    public function clear(): void
    {
        $this->Session->remove(self::SESSION_KEY);
    }
}
