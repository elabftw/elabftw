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

use Elabftw\AuditEvent\ImpersonationStopped;
use Elabftw\AuditEvent\UserLogout;
use Elabftw\Auth\LogoutCleanup;
use Elabftw\Auth\Saml as SamlAuth;
use Elabftw\Auth\SamlLogout;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\Messages;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Idps;
use Exception;
use OneLogin\Saml2\Auth as SamlAuthLib;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

require_once 'init.inc.php';

$redirectUrl = '/login.php';

// when impersonating, the user really logging out is the impersonator, not the impersonated user
$loggedInUser = $App->Users;
$impersonatedId = null;
if ($App->Users instanceof AuthenticatedUser && $App->Users->impersonatorId !== null) {
    $impersonatedId = $App->Users->userData['userid'];
    $loggedInUser = new AuthenticatedUser($App->Users->impersonatorId);
}

$auditLogout = static function () use ($loggedInUser, $impersonatedId): void {
    if ($loggedInUser instanceof AuthenticatedUser) {
        if ($impersonatedId !== null) {
            AuditLogs::create(new ImpersonationStopped($loggedInUser->userData['userid'], $impersonatedId));
        }
        // create an event in the audit log (only for authenticated users)
        AuditLogs::create(new UserLogout($loggedInUser->userData['userid'], $loggedInUser->userData['userid']));
    }
};
$clearLocal = static function () use ($App): void {
    $App->Session->invalidate();
    LogoutCleanup::clearCookies($App->Request);
};
$destroySession = new LogoutCleanup(
    $auditLogout,
    $clearLocal,
    $loggedInUser instanceof AuthenticatedUser ? $loggedInUser->invalidateToken(...) : null,
);

// now if we are logged in through external auth, hit the external auth url
if ((int) ($loggedInUser->userData['auth_service'] ?? 0) === AuthMethod::External->value) {
    /**
     * The sysadmin may configure an external logout endpoint.
     *
     * @psalm-taint-escape redirect
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    $redirectUrl = $App->Config->configArr['logout_url'];
    if (empty($redirectUrl)) {
        $redirectUrl = '/login.php';
    }
}

if (SamlSloRequestGuard::isSloRequest($App->Request)) {
    try {
        $idps = new IdpsHelper($App->Config, new Idps($App->Users));
        $redirectUrl = SamlLogout::handle($App->Request, $idps, $destroySession) ?? $redirectUrl;
    } catch (Throwable $e) {
        // the message is not processed: answer here, a redirect to the logout page or the IdP could start a loop
        $code = $e instanceof UnauthorizedException || $e instanceof ForbiddenException || $e instanceof ResourceNotFoundException
            ? Response::HTTP_FORBIDDEN
            : Response::HTTP_BAD_REQUEST;
        // never log the message itself or the session tokens, only why it was refused
        $App->Log->notice('SAML Single Logout message refused', array('exception' => $e::class, 'code' => $code));
        $message = 'Invalid SAML Single Logout message.';
        if (Env::asBool('DEV_MODE')) {
            $message .= ' ' . $e->getMessage();
        }
        SamlSloRequestGuard::getErrorResponse($message, $code)->send();
        exit;
    }
} elseif (!$App->Request->query->has('keep_redirect') && $App->Request->cookies->has('saml_token')) {
    try {
        $samlToken = $App->Request->cookies->getString('saml_token');
        [$sessionIndex, $idpId, $nameid, $nameidFormat] = SamlAuth::decodeToken($samlToken);
    } catch (Exception $e) {
        // Invalid token: finish logout locally.
        $destroySession();

        $App->Log->info('', array('Exception' => $e));
        (new RedirectResponse('/login.php'))->send();
        exit;
    }
    try {
        $IdpsHelper = new IdpsHelper($App->Config, new Idps($App->Users));
        $settings = $IdpsHelper->getSettings($idpId ?? 0);

        // manually overwrite basepath with basepath + /app, to workaround php-saml#249
        $settings['baseurl'] .= '/app';

        $samlAuthLib = new SamlAuthLib($settings);

        // destroy local session in all cases
        $destroySession();
        // do not attempt SLO if no SLO is configured/supported
        if (!empty($settings['idp']['singleLogoutService']['url'])) {
            // initiate SAML SLO: this sends the redirect to the IdP and exits
            // src: https://github.com/SAML-Toolkits/php-saml/blob/master/lib/Saml2/Auth.php#L549
            $samlAuthLib->logout($redirectUrl, array(), $nameid, $sessionIndex, false, $nameidFormat);
        }
    } catch (Exception $e) {
        // log error and show general error message
        $destroySession();  // destroy session anyway

        $App->Log->error('', array('Exception' => $e));
        $template = 'error.html';
        $renderArr = array('error' => Messages::GenericError->toHuman());
        $Response = new Response();
        $Response->prepare($Request);
        $Response->setContent($App->render($template, $renderArr));
        $Response->send();
        exit;
    }
} else {
    // Authentication failures (keep_redirect) must never start another SLO exchange.
    $destroySession();
}

// and redirect to login page or ext auth logout url
$Response = new RedirectResponse($redirectUrl);
$Response->send();
