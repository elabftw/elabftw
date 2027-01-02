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

use DateTimeImmutable;
use Elabftw\Elabftw\Authentication;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Interfaces\LoginStepInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Services\TeamsHelper;

use function _;
use function hash_equals;

final class LoginFlow
{
    public function __construct(
        private readonly MfaPolicy $mfaPolicy,
        private readonly PasswordRenewalPolicy $passwordRenewalPolicy,
        private readonly SelectableTeamsProvider $selectableTeamsProvider,
        private readonly UserLoginValidator $loginValidator,
        private readonly TosAcceptancePolicy $tosAcceptancePolicy,
    ) {}

    public function start(Authentication $authentication): LoginStepInterface
    {
        if (TeamsHelper::isArchivedInAllTeams($authentication->userid)) {
            throw new ImproperActionException(_('This account is archived in all teams and cannot login.'));
        }
        $user = new Users($authentication->userid);

        if ($this->mfaPolicy->isRequired($user, $authentication->method)) {
            return new MfaRequired(
                $authentication,
                $this->mfaPolicy->isWebAuthnRequired($user),
            );
        }

        return $this->afterMfa($authentication);
    }

    public function afterMfa(Authentication $authentication): LoginStepInterface
    {
        // the identity is proven at this point, so the user can be asked to accept the terms
        $user = new Users($authentication->userid);
        if ($this->tosAcceptancePolicy->isRequired(
            $user->userData['tos_accepted_hash'] ?? null,
        )) {
            return new TosAcceptanceRequired($authentication);
        }

        return $this->afterTosAcceptance($authentication);
    }

    /**
     * Record the acceptance, then continue the login.
     * The hash comes from the page the user saw: if the terms changed since, the user must read them again.
     */
    public function acceptTos(
        Authentication $authentication,
        string $shownTosHash,
    ): LoginStepInterface {
        $user = new Users($authentication->userid);
        $currentHash = $this->tosAcceptancePolicy->getTermsHash();
        // the setting was turned off or the terms removed while the user was on the page
        if ($currentHash === null || !$this->tosAcceptancePolicy->isRequired(
            $user->userData['tos_accepted_hash'] ?? null,
        )) {
            return $this->afterTosAcceptance($authentication);
        }
        if (!hash_equals($currentHash, $shownTosHash)) {
            throw new ImproperActionException(_('The terms of service have changed. Please read them again before accepting.'));
        }

        $user->acceptTos($currentHash);

        return $this->afterTosAcceptance($authentication);
    }

    public function afterTosAcceptance(Authentication $authentication): LoginStepInterface
    {
        if (
            $authentication->method === AuthMethod::Local
            && $this->passwordRenewalPolicy->isRequired(
                $this->getPasswordModifiedAt($authentication->userid),
            )
        ) {
            return new PasswordRenewalRequired($authentication);
        }

        return $this->afterPasswordRenewal($authentication);
    }

    public function afterPasswordRenewal(
        Authentication $authentication,
    ): LoginStepInterface {
        $teams = $this->selectableTeamsProvider->getForUser(
            $authentication->userid,
        );

        return match ($teams->count()) {
            0 => new TeamRequestRequired($authentication),
            1 => $this->finalize(
                $authentication,
                $teams->first()->id,
            ),
            default => $this->resolveDefaultTeam($authentication, $teams),
        };
    }

    public function selectTeam(
        Authentication $authentication,
        int $teamId,
    ): UserLoginContext {
        $teams = $this->selectableTeamsProvider->getForUser(
            $authentication->userid,
        );

        if (!$teams->contains($teamId)) {
            throw new UnauthorizedException();
        }

        return $this->finalize(
            $authentication,
            $teamId,
        );
    }

    private function resolveDefaultTeam(Authentication $authentication, SelectableTeams $teams): LoginStepInterface
    {
        $teamId = new Users($authentication->userid)->userData['default_team'];
        // The membership may have been archived or removed since the user saved the preference.
        if ($teamId !== null && $teams->contains($teamId)) {
            return $this->finalize($authentication, $teamId);
        }

        return new TeamSelectionRequired($authentication, $teams);
    }

    private function getPasswordModifiedAt(int $userid): DateTimeImmutable
    {
        $user = new Users($userid);

        return new DateTimeImmutable(
            $user->userData['password_modified_at'],
        );
    }

    private function finalize(
        Authentication $authentication,
        int $teamId,
    ): UserLoginContext {
        return $this->loginValidator->validate(
            $authentication,
            $teamId,
        );
    }
}
