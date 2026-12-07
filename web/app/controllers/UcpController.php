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

use Elabftw\Auth\MfaEnrollment;
use Elabftw\Enums\Action;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\DemoModeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Params\UserParams;
use Elabftw\Models\WebAuthnCredentials;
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

    // REGISTER A SECURITY KEY
    // empty if the form was sent before the browser answered (e.g. before the script was loaded)
    if ($App->Request->request->getString('webauthn_response') !== '') {
        try {
            $userid = $App->Users->getUserid();
            $key = new WebAuthnHelper($App->Session)->verifyRegistration(
                $userid,
                $App->Request->request->getString('webauthn_response'),
                WebAuthnHelper::CONTEXT_SETTINGS,
            );
            $name = $App->Request->request->getString('webauthn_name');
            new MfaEnrollment($userid)->addKey(static function () use ($userid, $key, $name): void {
                new WebAuthnCredentials($userid)->create($key['credentialId'], $key['publicKey'], $key['signCount'], $name);
            });
            $App->Session->getFlashBag()->add('ok', _('The security key has been registered.'));
        } catch (InvalidWebAuthnResponseException $e) {
            $App->Session->getFlashBag()->add('ko', $e->getMessage());
        }
    }

    // DELETE A SECURITY KEY
    if ($App->Request->request->has('webauthn_delete')) {
        new WebAuthnCredentials($App->Users->getUserid())->destroy(
            $App->Request->request->getInt('webauthn_delete'),
        );
        $App->Session->getFlashBag()->add('ok', _('The security key has been deleted.'));
    }
} catch (Exception $e) {
    $Response = $App->getResponseFromException($e);
} finally {
    $Response->send();
}
