<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Auth\KeyChangeProof;
use Elabftw\Auth\TotpEnrollmentProof;
use Elabftw\Exceptions\DemoModeException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Interfaces\ControllerInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\WebAuthnHelper;
use Override;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function _;
use function is_int;

/**
 * Give the browser fresh options for navigator.credentials when the user starts a ceremony, so rendering a page never replaces an active ceremony.
 * The account always comes from the session: the logged in user, or the user in the middle of the login.
 */
final readonly class WebAuthnOptionsController implements ControllerInterface
{
    public function __construct(
        private Request $Request,
        private SessionInterface $Session,
        private WebAuthnHelper $helper,
        private TotpEnrollmentProof $totpProof,
        private bool $demoMode = false,
    ) {}

    #[Override]
    public function getResponse(): JsonResponse
    {
        return match ($this->Request->request->getString('context')) {
            WebAuthnHelper::CONTEXT_LOGIN => $this->getLoginOptions(),
            WebAuthnHelper::CONTEXT_SETTINGS => $this->getSettingsOptions(),
            WebAuthnHelper::CONTEXT_CONFIRM => $this->getSettingsOptions(true),
            default => throw new ImproperActionException('Invalid context.'),
        };
    }

    private function getLoginOptions(): JsonResponse
    {
        $userid = $this->Session->get('auth_userid');
        if (!$this->Session->has('mfa_auth_required') || !is_int($userid)) {
            throw new UnauthorizedException();
        }
        $credentialIds = new WebAuthnCredentials($userid)->getCredentialIds();
        if (!empty($credentialIds)) {
            return self::respond(WebAuthnHelper::CEREMONY_GET, $this->helper->getGetArgs($userid, $credentialIds));
        }
        if ($this->demoMode) {
            throw new DemoModeException();
        }
        $user = new Users($userid);
        if (!empty($user->userData['mfa_secret']) && !$this->totpProof->isValidFor($userid)) {
            throw new ImproperActionException(_('A security key cannot be registered at this step. Please log in again.'));
        }
        return $this->createOptions($user, array(), WebAuthnHelper::CONTEXT_LOGIN);
    }

    private function getSettingsOptions(bool $confirm = false): JsonResponse
    {
        $userid = $this->Session->get('userid');
        if (!$this->Session->has('is_auth') || $this->Session->has('is_anon') || !is_int($userid)) {
            throw new UnauthorizedException();
        }
        if ($this->demoMode) {
            throw new DemoModeException();
        }
        $ids = new WebAuthnCredentials($userid)->getCredentialIds();
        if ($confirm) {
            if ($ids === array()) {
                throw new ImproperActionException(_('No security key is registered.'));
            }
            return self::respond(WebAuthnHelper::CEREMONY_GET, $this->helper->getGetArgs($userid, $ids, WebAuthnHelper::CONTEXT_CONFIRM));
        }
        $user = new Users($userid);
        if (!new KeyChangeProof($this->Session)->allows($user)) {
            throw new ImproperActionException(_('Confirm your identity before changing security keys.'));
        }
        return $this->createOptions($user, $ids, WebAuthnHelper::CONTEXT_SETTINGS);
    }

    /**
     * @param array<string> $excludeCredentialIds
     */
    private function createOptions(Users $user, array $excludeCredentialIds, string $context): JsonResponse
    {
        return self::respond(
            WebAuthnHelper::CEREMONY_CREATE,
            $this->helper->getCreateArgs($user->getUserid(), $user->userData['email'], $user->userData['fullname'], $excludeCredentialIds, $context),
        );
    }

    private static function respond(string $ceremony, object $options): JsonResponse
    {
        return new JsonResponse(array('ceremony' => $ceremony, 'options' => $options));
    }
}
