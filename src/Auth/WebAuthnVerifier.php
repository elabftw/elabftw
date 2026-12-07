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

use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Interfaces\WebAuthnVerifierInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\WebAuthnHelper;
use Override;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Second factor verification with a WebAuthn/FIDO2 authenticator during login
 */
final readonly class WebAuthnVerifier implements WebAuthnVerifierInterface
{
    // set once the user proved their existing TOTP, which allows them to enroll a security key
    public const string TOTP_VERIFIED_KEY = 'mfa_totp_verified';

    public function __construct(
        private SessionInterface $Session,
        private WebAuthnHelper $helper,
    ) {}

    #[Override]
    public function verify(int $userid, string $response): void
    {
        $credentials = new WebAuthnCredentials($userid);

        if ($this->helper->getPendingCeremony() === WebAuthnHelper::CEREMONY_CREATE) {
            if (!self::canEnrollDuringLogin($userid, $credentials, $this->Session->has(self::TOTP_VERIFIED_KEY))) {
                $this->helper->clear();
                throw new InvalidWebAuthnResponseException();
            }
            // like with TOTP, a successful first registration also counts as the second factor
            $this->helper->register($credentials, $response, '');
            $this->Session->remove(self::TOTP_VERIFIED_KEY);
            return;
        }

        $this->helper->authenticate($userid, $credentials, $response);
    }

    /**
     * Someone who only knows the password must not be able to add their own key to an account already protected by a second factor.
     * So enrolling a key while logging in is only possible for accounts without any second factor yet,
     * or after the existing TOTP was verified.
     */
    public static function canEnrollDuringLogin(int $userid, WebAuthnCredentials $credentials, bool $totpVerified): bool
    {
        if ($credentials->hasAny()) {
            return false;
        }
        $user = new Users($userid);
        return empty($user->userData['mfa_secret']) || $totpVerified;
    }
}
