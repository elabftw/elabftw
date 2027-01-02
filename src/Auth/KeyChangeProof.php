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

use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\TooManyMfaAttemptsException;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function _;
use function array_column;
use function hash;
use function hash_equals;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function serialize;
use function sort;

/**
 * One confirmation authorizes one settings change against the same set of factors.
 * Login challenges and TOTP enrollment proofs are never accepted here.
 */
final readonly class KeyChangeProof
{
    public const string SESSION_KEY = 'webauthn_key_change';

    public function __construct(
        private SessionInterface $session,
        private ClockInterface $clock = new NativeClock(),
    ) {}

    public function confirm(Users $user, WebAuthnHelper $helper, string $response): void
    {
        $this->session->remove(self::SESSION_KEY);
        $userid = $user->getUserid();
        if (!$this->isCurrentUser($userid)) {
            throw new ImproperActionException(_('Confirm your identity before changing security keys.'));
        }
        $limiter = new MfaRateLimiter();
        if ($limiter->isBlocked($userid)) {
            throw new TooManyMfaAttemptsException();
        }
        $credentials = new WebAuthnCredentials($userid);
        $ids = array_column($credentials->readAll(), 'id');
        $secret = $user->userData['mfa_secret'];
        $method = $user->userData['auth_service'];
        try {
            if ($ids !== array()) {
                $helper->authenticate($userid, $credentials, $response, WebAuthnHelper::CONTEXT_CONFIRM);
            } elseif (!empty($secret)) {
                if ($response === '' || !new MfaHelper($secret)->verifyCode($response)) {
                    throw new InvalidMfaCodeException();
                }
            } elseif ($method === AuthMethod::Local->value) {
                $user->checkCurrentPasswordOrExplode($response);
            } else {
                throw new ImproperActionException(_('No second factor is registered.'));
            }
        } catch (ImproperActionException | InvalidMfaCodeException | InvalidWebAuthnResponseException $e) {
            if ($limiter->registerFailure($userid)) {
                throw new TooManyMfaAttemptsException(previous: $e);
            }
            throw $e;
        }
        $limiter->clear($userid);
        $this->session->set(self::SESSION_KEY, array(
            'state' => self::state($userid, $secret, $method, $ids),
            'expires' => $this->clock->now()->getTimestamp() + 300,
        ));
    }

    public function allows(Users $user): bool
    {
        $userid = $user->getUserid();
        return $this->valid(
            $userid,
            $user->userData['mfa_secret'],
            $user->userData['auth_service'],
            array_column(new WebAuthnCredentials($userid)->readAll(), 'id'),
        );
    }

    /**
     * Called with the user and credential rows locked.
     * @param array<int> $ids
     */
    public function consume(int $userid, ?string $secret, ?int $method, array $ids): void
    {
        $valid = $this->valid($userid, $secret, $method, $ids);
        $this->session->remove(self::SESSION_KEY);
        if (!$valid) {
            throw new ImproperActionException(_('Confirm your identity before changing security keys.'));
        }
    }

    private function isCurrentUser(int $userid): bool
    {
        return $this->session->has('is_auth') && !$this->session->has('is_anon') && $this->session->get('userid') === $userid;
    }

    /** @param array<int> $ids */
    private function valid(int $userid, ?string $secret, ?int $method, array $ids): bool
    {
        if (!$this->isCurrentUser($userid)) {
            return false;
        }
        // A federated account with no enrolled factor has no local credential to confirm.
        if ($ids === array() && empty($secret) && in_array($method, array(AuthMethod::Saml->value, AuthMethod::Ldap->value, AuthMethod::External->value), true)) {
            return true;
        }
        $proof = $this->session->get(self::SESSION_KEY);
        return is_array($proof) && is_int($proof['expires'] ?? null)
            && $proof['expires'] > $this->clock->now()->getTimestamp()
            && is_string($proof['state'] ?? null)
            && hash_equals(self::state($userid, $secret, $method, $ids), $proof['state']);
    }

    /** @param array<int> $ids */
    private static function state(int $userid, ?string $secret, ?int $method, array $ids): string
    {
        sort($ids);
        return hash('sha256', serialize(array($userid, $secret, $method, $ids)));
    }
}
