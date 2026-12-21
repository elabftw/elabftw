<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012, 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Auth\KeyChangeProof;
use Elabftw\Auth\MfaEnrollment;
use Elabftw\Enums\Action;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\DemoModeException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\TooManyMfaAttemptsException;
use Elabftw\Params\UserParams;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Exception;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function dirname;
use function _;

/**
 * Deal with requests sent from the user control panel
 */
require_once dirname(__DIR__) . '/init.inc.php';
$Response = new RedirectResponse('/ucp.php?tab=2');

try {
    if ($App->demoMode) {
        throw new DemoModeException();
    }
    $params = $App->Request->request;
    if ($params->has('confirm_key_change') || $params->has('webauthn_response') || $params->has('webauthn_delete')) {
        $proof = new KeyChangeProof($App->Session);
        $helper = new WebAuthnHelper($App->Session);
        $userid = $App->Users->getUserid();
        try {
            if ($params->has('confirm_key_change')) {
                $response = match (true) {
                    $params->has('current_password') => $params->getString('current_password'),
                    $params->has('mfa_code') => $params->getString('mfa_code'),
                    default => $params->getString('webauthn_response'),
                };
                $proof->confirm($App->Users, $helper, $response);
            } elseif ($params->has('webauthn_delete')) {
                new MfaEnrollment($userid)->removeKey($params->getInt('webauthn_delete'), $proof);
                $App->Session->getFlashBag()->add('ok', _('The security key has been deleted.'));
            } else {
                $key = $helper->verifyRegistration($userid, $params->getString('webauthn_response'), WebAuthnHelper::CONTEXT_SETTINGS);
                new MfaEnrollment($userid)->addKey($key, $params->getString('webauthn_name'), $proof);
                $App->Session->getFlashBag()->add('ok', _('The security key has been registered.'));
            }
        } catch (ImproperActionException | InvalidMfaCodeException | InvalidWebAuthnResponseException | TooManyMfaAttemptsException $e) {
            $App->Session->getFlashBag()->add('ko', $e->getMessage());
        }
        return;
    }
    $postData = $App->Request->request->all();
    // TAB 2 : ACCOUNT
    // CHANGE PASSWORD (only for local accounts)
    if (!empty($App->Request->request->getString('current_password'))
        && $App->Users->userData['auth_service'] === AuthMethod::Local->value
    ) {
        // for locally auth users, verify local password was provided
        $App->Users->checkCurrentPasswordOrExplode($App->Request->request->getString('current_password'));
        // update the email if necessary
        if (isset($postData['email']) && ($postData['email'] !== $App->Users->userData['email'])) {
            $App->Users->patch(Action::Update, array('email' => $postData['email']));
        }

        if (!empty($App->Request->request->getString('password'))) {
            $App->Users->patch(Action::UpdatePassword, $postData);
            $App->Session->getFlashBag()->add('ok', _('Password successfully changed.'));
        }
    }

    // ENABLE MFA
    if ($App->Request->request->has('mfa_secret') && !$App->Users->userData['mfa_secret']) {
        $MfaHelper = new MfaHelper($App->Request->request->getString('mfa_secret'));
        if ($MfaHelper->verifyCode($App->Request->request->getString('mfa_code'))) {
            $App->Users->update(new UserParams('mfa_secret', $App->Request->request->getString('mfa_secret')));
            $App->Session->getFlashBag()->add('ok', _('Two-factor authentication has been successfully enabled for your account.'));
        } else {
            $App->Session->getFlashBag()->add('ko', _('Invalid authentication code.'));
        }
    }
} catch (Exception $e) {
    $Response = $App->getResponseFromException($e);
} finally {
    $Response->send();
}
