<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Auth\AnonymousLoginValidator;
use Elabftw\Auth\LoginFlow;
use Elabftw\Auth\MfaPolicy;
use Elabftw\Auth\MfaRateLimiter;
use Elabftw\Auth\MfaVerifier;
use Elabftw\Auth\PasswordRenewalPolicy;
use Elabftw\Auth\RememberMe;
use Elabftw\Auth\SamlRequestState;
use Elabftw\Auth\SelectableTeamsProvider;
use Elabftw\Auth\TosAcceptancePolicy;
use Elabftw\Auth\TotpEnrollmentProof;
use Elabftw\Auth\UserLoginValidator;
use Elabftw\Auth\WebAuthnVerifier;
use Elabftw\Controllers\LoginController;
use Elabftw\Controllers\WebAuthnOptionsController;
use Elabftw\Enums\EnforceMfa;
use Elabftw\Enums\Messages;
use Elabftw\Exceptions\AppException;
use Elabftw\Exceptions\DatabaseErrorException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidCredentialsException;
use Elabftw\Exceptions\InvalidDeviceTokenException;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\AuthFail;
use Elabftw\Services\WebAuthnHelper;
use Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

use function dirname;

// This page is all about getting authenticated and then logged in
require_once dirname(__DIR__) . '/init.inc.php';

// options for navigator.credentials, fetched on demand by the browser (login and settings):
// served here because this script is reachable during login, the controller checks the session itself
if ($App->Request->request->has('webauthn_options')) {
    try {
        $Response = new WebAuthnOptionsController(
            $App->Request,
            $App->Session,
            new WebAuthnHelper($App->Session),
            new TotpEnrollmentProof($App->Session),
            $App->demoMode,
        )->getResponse();
    } catch (AppException $e) {
        $Response = new JsonResponse(array('description' => $e->getMessage()), $e->getHttpCode());
    } catch (Exception $e) {
        $App->Log->error('', array(array('Exception' => $e)));
        $Response = new JsonResponse(array('description' => Messages::GenericError->toHuman()), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
    $Response->send();
    exit;
}

// default location for redirect
$location = '/login.php';
$Response = new RedirectResponse($location);

try {
    $enforceMfa = EnforceMfa::from((int) $App->Config->configArr['enforce_mfa']);
    $loginFlow = new LoginFlow(
        new MfaPolicy(
            $enforceMfa,
            $App->Config->configArr['enforce_mfa_local_only'] === '1',
            EnforceMfa::from((int) ($App->Config->configArr['enforce_webauthn'] ?? 0)),
        ),
        new PasswordRenewalPolicy((int) $App->Config->configArr['max_password_age_days']),
        new SelectableTeamsProvider(),
        new UserLoginValidator(),
        new TosAcceptancePolicy(
            $App->Config->configArr['tos_acceptance_required'] === '1',
            $App->Config->configArr['terms_of_service'],
        ),
    );
    $Response = new LoginController(
        $App->Config->configArr,
        $App->Request,
        $App->Session,
        $loginFlow,
        new MfaVerifier($App->Session),
        new WebAuthnVerifier(new WebAuthnHelper($App->Session), new TotpEnrollmentProof($App->Session)),
        new MfaRateLimiter(),
        new AnonymousLoginValidator((bool) $App->Config->configArr['anon_users']),
        new RememberMe(
            $App->Request,
            $App->Config->configArr['remember_me_allowed'] === '1',
        ),
        new SamlRequestState($App->Request),
        $App->demoMode,
    )->getResponse();

} catch (InvalidCredentialsException $e) {
    $loginTries = (int) $App->Config->configArr['login_tries'];
    $deviceToken = $App->Request->cookies->getString('devicetoken');
    new AuthFail(
        $loginTries,
        $e->getCode(),
        $deviceToken !== '' ? $deviceToken : null,
    )->register();
    $App->Session->getFlashBag()->add('ko', $e->getMessage());
} catch (InvalidMfaCodeException | InvalidWebAuthnResponseException $e) {
    $App->Session->getFlashBag()->add('ko', $e->getMessage());
} catch (ForbiddenException $e) {
    $App->Log->notice('', array(array('ip' => $App->Request->server->get('REMOTE_ADDR')), array('IllegalAction' => $e)));
    $App->Session->getFlashBag()->add('ko', Messages::InsufficientPermissions->toHuman());
} catch (ImproperActionException | InvalidDeviceTokenException | UnauthorizedException $e) {
    // show message to user
    $App->Session->getFlashBag()->add('ko', $e->getMessage());
} catch (DatabaseErrorException $e) {
    $App->Log->error('', array(array('ip' => $App->Request->server->get('REMOTE_ADDR')), array('Error' => $e)));
    $App->Session->getFlashBag()->add('ko', $e->getMessage());
} catch (Exception $e) {
    $App->Log->error('', array(array('ip' => $App->Request->server->get('REMOTE_ADDR')), array('Exception' => $e)));
    $App->Session->getFlashBag()->add('ko', Messages::GenericError->toHuman());
} finally {
    $Response->send();
}
