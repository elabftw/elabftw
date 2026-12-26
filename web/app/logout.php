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
use Elabftw\Auth\SamlSession;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\Messages;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Idps;
use Exception;
use OneLogin\Saml2\Auth as SamlAuthLib;
use OneLogin\Saml2\LogoutRequest as SamlLogoutRequest;
use OneLogin\Saml2\LogoutResponse as SamlLogoutResponse;
use OneLogin\Saml2\Settings as SamlSettings;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function count;
use function implode;
use function setcookie;
use function time;

/**
 * This page does one of three things, depending on the request:
 * - the user wants to log out: the local session is destroyed and, if they logged in through SAML, a logout request is sent to the IdP
 * - init.inc.php sent the user here after an auth failure (keep_redirect): only the local session is destroyed.
 *   Starting a SAML logout here could make an IdP that answers on an unsupported binding loop between it and us.
 * - an IdP sends a SAML logout message (sls): the SAML library validates it before the local session is destroyed.
 *   Any failure is final: no redirect, no new logout request.
 */
require_once 'init.inc.php';

$redirectUrl = '/login.php';

// when impersonating, the user really logging out is the impersonator, not the impersonated user
$loggedInUser = $App->Users;
$impersonatedId = null;
if ($App->Users instanceof AuthenticatedUser && $App->Users->impersonatorId !== null) {
    $impersonatedId = $App->Users->userData['userid'];
    $loggedInUser = new AuthenticatedUser($App->Users->impersonatorId);
}

$persistLogout = static function () use ($loggedInUser, $impersonatedId): void {
    if ($loggedInUser instanceof AuthenticatedUser) {
        if ($impersonatedId !== null) {
            AuditLogs::create(new ImpersonationStopped($loggedInUser->userData['userid'], $impersonatedId));
        }
        $loggedInUser->invalidateToken();
        // create an event in the audit log (only for authenticated users)
        AuditLogs::create(new UserLogout($loggedInUser->userData['userid'], $loggedInUser->userData['userid']));
    }
};
$clearLocal = static function () use ($App): void {
    // kill session
    $App->Session->invalidate();
    // options to disable a cookie
    $cookieOptions = array(
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    );
    setcookie('token', '', $cookieOptions);
    setcookie('token_team', '', $cookieOptions);
    setcookie('saml_token', '', $cookieOptions);
    setcookie('icanhazcookies', '', $cookieOptions);
    // if we get redirected by init.inc.php we want to keep this cookie
    // if the user requested logout, remove it
    if (!$App->Request->query->has('keep_redirect')) {
        setcookie('elab_redirect', '', $cookieOptions);
    }
    setcookie('kickreason', '', $cookieOptions);
};
$destroySession = new LogoutCleanup($persistLogout, $clearLocal);

// now if we are logged in through external auth, hit the external auth url
if ((int) ($loggedInUser->userData['auth_service'] ?? 0) === AuthMethod::External->value) {
    $redirectUrl = $App->Config->configArr['logout_url'];
    if (empty($redirectUrl)) {
        $redirectUrl = '/login.php';
    }
}

$processSlo = static function () use ($App, $destroySession, $clearLocal): ?string {
    $IdpsHelper = new IdpsHelper($App->Config, new Idps($App->Users));
    $tmpSettings = $IdpsHelper->getSettings(); // get temporary settings to decode message
    if ($App->Request->query->has('SAMLRequest')) {
        $req = new SamlLogoutRequest(new SamlSettings($tmpSettings), $App->Request->query->getString('SAMLRequest'));
        $entId = SamlLogoutRequest::getIssuer($req->getXML());
    } else {
        $resp = new SamlLogoutResponse(new SamlSettings($tmpSettings), $App->Request->query->getString('SAMLResponse'));
        $entId = $resp->getIssuer();
    }

    if (empty($entId)) {
        throw new UnauthorizedException('Could not detect origin of logout message!');
    }

    $settings = $IdpsHelper->getSettingsByEntityId($entId);
    // Without a SessionIndex only a matching local browser can be logged out.
    $remoteLogout = isset($req) && $App->Request->query->has('Signature')
        && SamlLogoutRequest::getSessionIndexes($req->getXML()) !== array();
    $index = $nameId = $idpId = null;
    if ($remoteLogout) {
        // Only a verified IdP signature can authorize logout outside this browser.
        $settings['strict'] = true;
        $settings['security']['wantMessagesSigned'] = true;
    } else {
        $samlToken = $App->Request->cookies->getString('saml_token');
        if ($samlToken !== '') {
            [$index, $idpId, $nameId] = SamlAuth::decodeToken($samlToken);
            if ($idpId !== (int) $settings['idp_id']) {
                throw new UnauthorizedException('Wrong IdP sent Logout Message!');
            }
        }
    }

    // manually overwrite basepath with basepath + /app, to workaround php-saml#249
    $settings['baseurl'] .= '/app';

    $samlAuthLib = new SamlAuthLib($settings);

    $onValidated = $destroySession;
    if ($remoteLogout) {
        $onValidated = static function () use ($samlAuthLib, $settings, $App, $clearLocal, $destroySession): void {
            $idpId = (int) $settings['idp_id'];
            $bound = $App->Session->has(SamlSession::ACTIVE);
            SamlSession::revoke($samlAuthLib, $idpId, $settings['idp']['entityId']);
            if ($bound) {
                // Do not invalidate the user's newer remember-me token or an unrelated browser.
                if (SamlSession::isRevoked($App->Session)) {
                    $clearLocal();
                }
            } elseif ($App->Session->has('is_auth')) {
                // Sessions established before the migration only have the local SAML cookie.
                try {
                    [$index, $cookieIdp, $nameId] = SamlAuth::decodeToken($App->Request->cookies->getString('saml_token'));
                } catch (Exception) {
                    return;
                }
                if ($cookieIdp === $idpId && SamlSession::matches($samlAuthLib, $nameId, $index)) {
                    $destroySession();
                }
            }
        };
    } elseif (isset($req)) {
        // Unsigned requests can only log out the matching browser session.
        if ($idpId === null || $nameId === null || !$App->Session->has('is_auth')) {
            throw new UnauthorizedException();
        }
        $onValidated = static function () use ($samlAuthLib, $index, $nameId, $destroySession): void {
            if (!SamlSession::matches($samlAuthLib, $nameId, $index)) {
                throw new UnauthorizedException();
            }
            $destroySession();
        };
    }
    $samlRedirectUrl = SamlLogout::process($samlAuthLib, $onValidated);

    $errors = $samlAuthLib->getErrors();

    if (!empty($errors)) {
        // a valid LogoutResponse from the IdP telling us the logout failed there: still log out here
        if (count($errors) === 1 && $errors[0] === 'logout_not_success') {
            $destroySession();
        } else {
            $error = Messages::GenericError->toHuman();
            // get more verbose if debug mode is active
            if (Env::asBool('DEV_MODE')) {
                $error = implode(', ', $errors);
            }
            throw new ImproperActionException($error);
        }
    }

    // without an SLO url for the IdP, the library would send the user to the RelayState parameter: an open redirect
    if (!empty($samlRedirectUrl) && !empty($samlAuthLib->getSLOResponseUrl())) {
        return $samlRedirectUrl;
    }
    return null;
};

if (SamlSloRequestGuard::isSloRequest($App->Request)) {
    // incoming SAML LogoutRequest/LogoutResponse: init.inc.php already checked it is a GET with exactly one message
    try {
        $redirectUrl = $processSlo() ?? $redirectUrl;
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
        new SamlSloRequestGuard()->getErrorResponse($message, $code)->send();
        exit;
    }
} elseif ($App->Request->query->has('keep_redirect')) {
    // sent here by init.inc.php after an authentication or CSRF failure: local cleanup only, never a new SAML logout
    $destroySession();
} elseif ($App->Request->cookies->has('saml_token')) {
    // the user asked to log out and originally logged in using saml: try initiating SLO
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
    // no SLO, usual logout using destroySession
    $destroySession();
}

// and redirect to login page or ext auth logout url
$Response = new RedirectResponse($redirectUrl);
$Response->send();
