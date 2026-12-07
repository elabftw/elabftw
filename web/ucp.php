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

use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\Classification;
use Elabftw\Enums\PasswordComplexity;
use Elabftw\Models\ApiKeys;
use Elabftw\Models\ExperimentsCategories;
use Elabftw\Models\ExperimentsStatus;
use Elabftw\Models\ItemsTypes;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\TeamTags;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\MfaHelper;
use Elabftw\Services\WebAuthnHelper;
use Exception;
use Symfony\Component\HttpFoundation\Response;

use function _;

/**
 * Settings for user
 */
require_once 'app/init.inc.php';

$Response = new Response();
try {
    $Response->prepare($App->Request);

    $ApiKeys = new ApiKeys($App->Users);
    $apiKeysArr = $ApiKeys->readAll();

    $TeamGroups = new TeamGroups($App->Users);
    $TeamTags = new TeamTags($App->Users);

    $Category = new ExperimentsCategories($App->Teams);
    $Status = new ExperimentsStatus($App->Teams);
    $entityData = array();
    $changelogData = array();
    $metadataGroups = array();

    // TEAM GROUPS
    $PermissionsHelper = new PermissionsHelper();

    // the items categoryArr for add link input
    $ItemsTypes = new ItemsTypes($App->Users);
    $itemsCategoryArr = $ItemsTypes->readAll();

    // Notifications
    $notificationsSettings = array(
        array(
            'designation' => _('New comment notification'),
            'setting' => 'notif_comment_created',
        ),
        array(
            'designation' => _('Step deadline'),
            'setting' => 'notif_step_deadline',
        ),
        array(
            'designation' => _('Booking request requiring your approval'),
            'setting' => 'notif_booking_approval_requested',
        ),
        array(
            'designation' => _('Booking request status updates'),
            'setting' => 'notif_booking_approval_updated',
        ),
    );

    if ($App->Users->isAdmin) {
        $notificationsSettings[] =
            array(
                'designation' => _('New user created'),
                'setting' => 'notif_user_created',
            );
        $notificationsSettings[] =
            array(
                'designation' => _('New user need validation'),
                'setting' => 'notif_user_need_validation',
            );
        $notificationsSettings[] =
            array(
                'designation' => _('Booking event cancelled'),
                'setting' => 'notif_event_deleted',
            );
    }

    $passwordComplexity = PasswordComplexity::from((int) $App->Config->configArr['password_complexity_requirement']);

    // MFA
    $mfaNewSecret = '';
    $mfaQRCodeImageDataUri = '';
    // if mfa is not set yet, we generate a secret, otherwise, there is no need to, and we don't want to, to avoid leak of existing valid secret
    if ($App->Users->userData['mfa_secret'] === null) {
        $MfaHelper = new MfaHelper();
        $mfaNewSecret = $MfaHelper->secret;
        $mfaQRCodeImageDataUri = $MfaHelper->getQRCodeImageAsDataUri($App->Users->userData['email']);
    }

    // WebAuthn: security keys can be added next to TOTP
    $WebAuthnCredentials = new WebAuthnCredentials($App->Users->getUserid());
    $webAuthnCreateArgs = new WebAuthnHelper($App->Session)->getCreateArgs(
        $App->Users->getUserid(),
        $App->Users->userData['email'],
        $App->Users->userData['fullname'],
        $WebAuthnCredentials->getCredentialIds(),
    );

    $template = 'ucp.html';
    $renderArr = array(
        'apiKeysArr' => $apiKeysArr,
        'categoryArr' => $Category->readAll(),
        'changes' => $changelogData,
        'classificationArr' => Classification::getAssociativeArray(),
        'entityData' => $entityData,
        'itemsCategoryArr' => $itemsCategoryArr,
        'isLocalAuth' => $App->Users->userData['auth_service'] === AuthMethod::Local->value,
        'teamsArr' => $App->Teams->readAllVisible(),
        'allTeamgroupsArr' => $TeamGroups->readAllEverything(),
        'metadataGroups' => $metadataGroups,
        'mfaQRCodeImageDataUri' => $mfaQRCodeImageDataUri,
        'mfaNewSecret' => $mfaNewSecret,
        'webAuthnCreateArgs' => $webAuthnCreateArgs,
        'webAuthnCredentialsArr' => $WebAuthnCredentials->readAll(),
        'notificationsSettings' => $notificationsSettings,
        'pageTitle' => _('Settings'),
        'passwordInputHelp' => $passwordComplexity->toHuman(),
        'passwordInputPattern' => $passwordComplexity->toPattern(),
        'statusArr' => $Status->readAll(),
        'teamTagsArr' => $TeamTags->readAll(),
        'visibilityArr' => $PermissionsHelper->getAssociativeArray(),
        'usersArr' => $App->Users->readAllActiveFromTeam(),
    );
    $Response->setContent($App->render($template, $renderArr));
} catch (Exception $e) {
    $Response = $App->getResponseFromException($e);
} finally {
    $Response->send();
}
