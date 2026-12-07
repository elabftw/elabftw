<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Auth\SelectableTeamsProvider;
use Elabftw\Auth\TosAcceptancePolicy;
use Elabftw\Auth\WebAuthnVerifier;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Idps;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Exception;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

use function _;
use function setcookie;
use function time;

/**
 * Login page
 */
require_once 'app/init.inc.php';

$Response = new Response();
$Response->prepare($App->Request);

try {
    // if we are not in https, die saying we work only in https
    if (!$App->Request->isSecure() && !$App->Request->server->has('HTTP_X_FORWARDED_PROTO')) {
        // get the url to display a link to click
        $url = Env::asString('SITE_URL');
        $message = "eLabFTW works only in HTTPS. Please enable HTTPS on your server or ensure X-Forwarded-Proto header is correctly sent by the load balancer. Or follow this link : <a href='" .
            $url . "'>$url</a>";
        throw new ImproperActionException($message);
    }

    if ($App->Request->query->has('rm_teaminit')) {
        $App->Session->remove('teaminit_done');
    }

    // second factor: TOTP code and/or security key (WebAuthn), and enrollment of one of them if the user has none yet
    if ($App->Session->has('mfa_auth_required')) {

        $halfLoggedInUser = new Users($App->Session->get('auth_userid'));
        $userid = $halfLoggedInUser->getUserid();
        $hasTotp = !empty($halfLoggedInUser->userData['mfa_secret']);
        $webAuthnRequired = $App->Session->has('webauthn_required');
        $WebAuthnCredentials = new WebAuthnCredentials($userid);
        $WebAuthnHelper = new WebAuthnHelper($App->Session);
        $credentialIds = $WebAuthnCredentials->getCredentialIds();

        $mfaQRCodeImageDataUri = '';
        $mfaNewSecret = '';
        $webAuthnGetArgs = '';
        $webAuthnCreateArgs = '';
        $showTotp = true;
        $App->Session->remove('mfa_secret');

        if (!empty($credentialIds)) {
            $webAuthnGetArgs = $WebAuthnHelper->getGetArgs($credentialIds);
            // users with a key can still use their TOTP, unless a key is required
            $showTotp = $hasTotp && !$webAuthnRequired;
        } elseif (WebAuthnVerifier::canEnrollDuringLogin(
            $userid,
            $WebAuthnCredentials,
            $App->Session->has(WebAuthnVerifier::TOTP_VERIFIED_KEY),
        )) {
            $webAuthnCreateArgs = $WebAuthnHelper->getCreateArgs(
                $userid,
                $halfLoggedInUser->userData['email'],
                $halfLoggedInUser->userData['fullname'],
                array(),
            );
            // without any second factor yet, users can choose between a key and TOTP, unless a key is required
            $showTotp = !$webAuthnRequired;
        }
        // else: a key is required but the user has TOTP only: they must enter their code before enrolling a key

        if ($showTotp) {
            $App->Session->set('mfa_secret', $halfLoggedInUser->userData['mfa_secret']);
            // if no secret exists already, we will need to display a qrcode
            if (!$hasTotp) {
                $MfaHelper = new MfaHelper();
                $mfaQRCodeImageDataUri = $MfaHelper->getQRCodeImageAsDataUri($halfLoggedInUser->userData['email']);
                $mfaNewSecret = $MfaHelper->secret;
                $App->Session->set('mfa_secret', $mfaNewSecret);
            }
        }

        $Response->setContent($App->render('mfa.html', array(
            'hideTitle' => true,
            // the title is hidden in the page, but give it nonetheless for the document.title
            'pageTitle' => _('Two Factor Authentication'),
            'mfaQRCodeImageDataUri' => $mfaQRCodeImageDataUri,
            'mfaNewSecret' => $mfaNewSecret,
            'showTotp' => $showTotp,
            'webAuthnRequired' => $webAuthnRequired,
            'webAuthnGetArgs' => $webAuthnGetArgs,
            'webAuthnCreateArgs' => $webAuthnCreateArgs,
        )));
        $Response->send();
        exit;
    }

    // the user is authenticated but must accept the terms of service before being logged in
    if ($App->Session->has('tos_acceptance_required')) {
        $tosPolicy = new TosAcceptancePolicy(
            $App->Config->configArr['tos_acceptance_required'] === '1',
            $App->Config->configArr['terms_of_service'],
        );
        $Response->setContent($App->render('tos-acceptance.html', array(
            'hideTitle' => true,
            'pageTitle' => $App->Config->configArr['terms_of_service_name'],
            'tosHash' => $tosPolicy->getTermsHash(),
        )));
        $Response->send();
        exit;
    }

    if ($App->Request->query->get('switch_team') === '1') {
        if (
            !$App->Session->has('is_auth')
            || $App->Session->has('is_anon')
        ) {
            throw new UnauthorizedException();
        }

        $cookieOptions = array(
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        );
        setcookie('token_team', '', $cookieOptions);

        $loggedInUser = new Users($App->Session->get('userid'));

        $authService = $loggedInUser->userData['auth_service'] ?? throw new UnauthorizedException();
        $authMethod = AuthMethod::tryFrom($authService) ?? throw new UnauthorizedException();

        $teams = new SelectableTeamsProvider()->getForUser($loggedInUser->getUserid());

        $App->Session->set('team_selection_required', true);
        $App->Session->set('team_selection', $teams->all());
        $App->Session->set('auth_userid', $loggedInUser->getUserid());
        $App->Session->set('auth_method', $authMethod->value);
        $App->Session->remove('is_auth');
    }

    // Check if already logged in
    if ($App->Session->has('is_auth')) {
        $Response = new RedirectResponse('experiments.php');
        $Response->send();
        exit;
    }

    // don't show the local login form if it's disabled
    $showLocal = true;
    // if there is a ?letmein in the url, we still show it.
    if (($App->Config->configArr['local_login'] === '0' && !$App->Request->query->has('letmein')) || $App->Config->configArr['local_auth_enabled'] === '0') {
        $showLocal = false;
    }

    $idpsArr = array();
    // only make the query to fetch idp list if we actually have enabled saml
    if ($App->Config->configArr['saml_toggle'] === '1') {
        $Idps = new Idps($App->Users);
        $idpsArr = $Idps->readAllSimpleEnabled();
    }

    if ($App->Request->cookies->has('kickreason')) {
        // at the moment there is only one reason
        $App->Session->getFlashBag()->add('ko', _('Your session expired.'));
    }

    $template = 'login-base.html';
    $renderArr = array(
        'idpsArr' => $idpsArr,
        'pageTitle' => _('Login'),
        'teamsArr' => $App->Teams->readAllVisible(),
        'showLocal' => $showLocal,
        'hideTitle' => true,
    );
    $Response->setContent($App->render($template, $renderArr));
} catch (Exception $e) {
    $Response = $App->getResponseFromException($e);
} finally {
    $Response->send();
}
