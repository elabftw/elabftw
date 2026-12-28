<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\EnforceMfa;
use Elabftw\Models\Users\Users;

/**
 * Determine if the user must perform multi-factor authentication
 */
final readonly class MfaPolicy
{
    public function __construct(
        private EnforceMfa $enforceMfa,
        // when the identity provider already handles MFA (SAML, external auth), enforcing it here again is redundant
        private bool $enforceOnlyForLocalAuth = false,
        // require a security key (WebAuthn) as second factor, whatever the authentication method
        private EnforceMfa $enforceWebAuthn = EnforceMfa::Disabled,
    ) {}

    public function isRequired(Users $user, AuthMethod $authMethod): bool
    {
        if ((int) $user->userData['has_mfa_enabled'] === 1 || $this->isWebAuthnRequired($user)) {
            return true;
        }

        if ($this->enforceOnlyForLocalAuth && $authMethod !== AuthMethod::Local) {
            return false;
        }

        return self::appliesTo($this->enforceMfa, $user);
    }

    /**
     * When true, TOTP is not enough: the second factor must be a security key
     */
    public function isWebAuthnRequired(Users $user): bool
    {
        return self::appliesTo($this->enforceWebAuthn, $user);
    }

    private static function appliesTo(EnforceMfa $enforce, Users $user): bool
    {
        return match ($enforce) {
            EnforceMfa::Everyone => true,
            EnforceMfa::SysAdmins => $user->userData['is_sysadmin'] === 1,
            EnforceMfa::Admins => $user->isAdminSomewhere(),
            EnforceMfa::Disabled => false,
        };
    }
}
