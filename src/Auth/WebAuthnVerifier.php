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

use Elabftw\Interfaces\WebAuthnVerifierInterface;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\WebAuthnHelper;
use Override;

/**
 * Second factor verification with a WebAuthn/FIDO2 authenticator during login
 */
final readonly class WebAuthnVerifier implements WebAuthnVerifierInterface
{
    public function __construct(
        private WebAuthnHelper $helper,
        private TotpEnrollmentProof $totpProof,
    ) {}

    #[Override]
    public function verify(int $userid, string $response): void
    {
        $credentials = new WebAuthnCredentials($userid);

        if ($this->helper->getPendingCeremony() === WebAuthnHelper::CEREMONY_CREATE) {
            $totpProven = $this->totpProof->isValidFor($userid);
            $key = $this->helper->verifyRegistration($userid, $response, WebAuthnHelper::CONTEXT_LOGIN);
            // like with TOTP, a successful first registration also counts as the second factor
            new MfaEnrollment($userid)->enrollKeyAtLogin(
                static function () use ($credentials, $key): void {
                    $credentials->create($key['credentialId'], $key['publicKey'], $key['signCount'], '');
                },
                $totpProven,
            );
            $this->totpProof->clear();
            return;
        }

        $this->helper->authenticate($userid, $credentials, $response);
    }
}
