<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Auth\AnonymousLoginContext;
use Elabftw\Auth\AnonymousLoginValidator;
use Elabftw\Auth\Demo;
use Elabftw\Auth\DeviceToken;
use Elabftw\Auth\DeviceTokenValidator;
use Elabftw\Auth\External;
use Elabftw\Auth\InitialTeamSelectionRequired;
use Elabftw\Auth\Ldap;
use Elabftw\Auth\Local;
use Elabftw\Auth\LoginFlow;
use Elabftw\Auth\LoginHelper;
use Elabftw\Auth\MfaRateLimiter;
use Elabftw\Auth\MfaRequired;
use Elabftw\Auth\PasswordRenewalRequired;
use Elabftw\Auth\RememberMe;
use Elabftw\Auth\Saml as SamlAuth;
use Elabftw\Auth\SamlRequestState;
use Elabftw\Auth\TeamRequestRequired;
use Elabftw\Auth\TeamSelectionRequired;
use Elabftw\Auth\TosAcceptanceRequired;
use Elabftw\Auth\TotpEnrollmentProof;
use Elabftw\Auth\UserLoginContext;
use Elabftw\Elabftw\App;
use Elabftw\Elabftw\Authentication;
use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\IdpsHelper;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\Language;
use Elabftw\Enums\LoginAction;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidCredentialsException;
use Elabftw\Exceptions\InvalidDeviceTokenException;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\TooManyMfaAttemptsException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Interfaces\AuthenticatorInterface;
use Elabftw\Interfaces\ControllerInterface;
use Elabftw\Interfaces\LoginStepInterface;
use Elabftw\Interfaces\MfaVerifierInterface;
use Elabftw\Interfaces\WebAuthnVerifierInterface;
use Elabftw\Models\Config;
use Elabftw\Models\Users\ExistingUser;
use Elabftw\Models\Idps;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamsHelper;
use Elabftw\Services\ResetPasswordKey;
use Elabftw\Services\WebAuthnHelper;
use LdapRecord\Connection;
use LdapRecord\Models\Entry;
use LogicException;
use OneLogin\Saml2\Auth as SamlAuthLib;
use Override;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

use function setcookie;
use function time;
use function htmlspecialchars;
use function is_array;
use function session_get_cookie_params;
use function sprintf;
use function explode;
use function rawurldecode;
use function str_contains;
use function str_starts_with;
use function str_replace;
use function _;

/**
 * For all your authentication/login needs
 */
final class LoginController implements ControllerInterface
{
    public function __construct(
        private readonly array $config,
        private readonly Request $Request,
        private readonly FlashBagAwareSessionInterface $Session,
        private readonly LoginFlow $loginFlow,
        private readonly MfaVerifierInterface $mfaVerifier,
        private readonly WebAuthnVerifierInterface $webAuthnVerifier,
        private readonly MfaRateLimiter $mfaRateLimiter,
        private readonly AnonymousLoginValidator $anonymousLoginValidator,
        private readonly RememberMe $rememberMe,
        private readonly SamlRequestState $samlRequestState,
        private readonly bool $demoMode = false,
    ) {}

    #[Override]
    public function getResponse(): Response
    {
        $loginAction = $this->getLoginAction();
        return match ($loginAction) {
            LoginAction::Anonymous => $this->handleAnonymousLogin(),
            LoginAction::Mfa => $this->handleMfa(),
            LoginAction::WebAuthn => $this->handleWebAuthn(),
            LoginAction::SelectTeam => $this->handleTeamSelection(),
            LoginAction::JoinTeam => $this->handleTeamRequestSelection(),
            LoginAction::InitTeam => $this->handleInitialTeamSelection(),
            LoginAction::SamlStart => $this->handleSamlStart(),
            LoginAction::PasswordRenewal => $this->handlePasswordRenewal(),
            LoginAction::AcceptTos => $this->handleTosAcceptance(),
            LoginAction::SamlResponse => $this->handleSamlResponse(),

            LoginAction::Local,
            LoginAction::Ldap,
            LoginAction::External,
            LoginAction::Demo => $this->handleAuthentication($loginAction),
        };
    }

    private function getLoginAction(): LoginAction
    {
        if (
            $this->Request->query->has('acs')
            && $this->Request->request->has('SAMLResponse')
        ) {
            return LoginAction::SamlResponse;
        }

        if ($this->Request->query->has('action')) {
            if (
                $this->Request->query->getString('action')
                    !== LoginAction::PasswordRenewal->value
            ) {
                throw new UnauthorizedException();
            }

            return LoginAction::PasswordRenewal;
        }

        return LoginAction::tryFrom(
            $this->Request->request->getAlpha('auth_type'),
        ) ?? throw new UnauthorizedException();

    }

    private function handleAuthentication(LoginAction $action): Response
    {
        $this->clearPendingLoginState();

        $this->rememberMe->capture();

        $result = $this->getAuthenticator($action)->authenticate();

        if ($result instanceof InitialTeamSelectionRequired) {
            $this->storeInitialTeamSelection($result);

            return new RedirectResponse('/login.php');
        }

        return $this->handleLoginStep(
            $this->loginFlow->start($result),
        );
    }

    private function storeInitialTeamSelection(
        InitialTeamSelectionRequired $result,
    ): void {
        $this->Session->set(
            'initial_team_selection_required',
            true,
        );

        $this->Session->set(
            'teaminit_user_info',
            $result->toArray(),
        );
    }

    private function clearPendingLoginState(): void
    {
        foreach (array(
            'auth_userid',
            'auth_method',
            'mfa_auth_required',
            'mfa_secret',
            'webauthn_required',
            WebAuthnHelper::SESSION_KEY,
            TotpEnrollmentProof::SESSION_KEY,
            'renew_password_required',
            'password_renewal_completed',
            'team_selection_required',
            'team_selection',
            'team_request_selection_required',
            'initial_team_selection_required',
            'tos_acceptance_required',
            'teaminit_user_info',
        ) as $key) {
            $this->Session->remove($key);
        }
    }

    private function getAuthenticator(LoginAction $action): AuthenticatorInterface
    {
        return match ($action) {
            LoginAction::Local => $this->getLocalAuthenticator(),
            LoginAction::Ldap => $this->getLdapAuthenticator(),
            LoginAction::External => new External(
                $this->config,
                $this->Request->server->all(),
            ),
            LoginAction::Demo => $this->getDemoAuthenticator(),
            default => throw new UnauthorizedException(),
        };
    }

    private function handleLoginStep(LoginStepInterface $step): Response
    {
        return match (true) {
            $step instanceof MfaRequired => $this->requireMfa($step),
            $step instanceof TosAcceptanceRequired => $this->requireTosAcceptance($step),
            $step instanceof PasswordRenewalRequired => $this->requirePasswordRenewal($step),
            $step instanceof TeamSelectionRequired => $this->requireTeamSelection($step),
            $step instanceof TeamRequestRequired => $this->requireTeamRequest($step),
            $step instanceof UserLoginContext => $this->completeLogin($step),
            default => throw new LogicException('Unknown login step.'),
        };
    }

    private function handlePasswordRenewal(): Response
    {
        if (!$this->Session->has('password_renewal_completed')) {
            throw new UnauthorizedException();
        }

        if (
            !$this->Session->has('auth_userid')
            || !$this->Session->has('auth_method')
        ) {
            throw new UnauthorizedException();
        }

        $authentication = $this->getPendingAuthentication();

        // This continuation must only be consumable once.
        $this->Session->remove('password_renewal_completed');

        return $this->handleLoginStep(
            $this->loginFlow->afterPasswordRenewal(
                $authentication,
            ),
        );
    }

    private function requireMfa(MfaRequired $step): Response
    {
        $this->storePendingAuthentication($step->authentication);

        $this->Session->set('mfa_auth_required', true);
        if ($step->webAuthnRequired) {
            $this->Session->set('webauthn_required', true);
        }

        return new RedirectResponse('/login.php');
    }

    private function requireTosAcceptance(
        TosAcceptanceRequired $step,
    ): Response {
        $this->storePendingAuthentication($step->authentication);

        $this->Session->set('tos_acceptance_required', true);

        return new RedirectResponse('/login.php');
    }

    private function handleTosAcceptance(): Response
    {
        if (!$this->Session->has('tos_acceptance_required')) {
            throw new UnauthorizedException();
        }

        // declining the terms aborts the login
        if ($this->Request->request->get('Decline') === 'decline') {
            $this->Session->clear();
            return new RedirectResponse('/login.php');
        }

        if ($this->Request->request->getString('accept_tos') !== 'on') {
            throw new ImproperActionException(_('You must accept the terms of service to continue.'));
        }

        $authentication = $this->getPendingAuthentication();

        $step = $this->loginFlow->acceptTos(
            $authentication,
            $this->Request->request->getString('tos_hash'),
        );

        // This continuation must only be consumable once.
        $this->Session->remove('tos_acceptance_required');

        return $this->handleLoginStep($step);
    }

    private function requirePasswordRenewal(
        PasswordRenewalRequired $step,
    ): Response {
        $this->storePendingAuthentication($step->authentication);

        $this->Session->set('renew_password_required', true);

        $user = new Users($step->authentication->userid);

        $key = new ResetPasswordKey(
            time(),
            Env::asString('SECRET_KEY'),
        )->generate($user->userData['email']);

        return new RedirectResponse('/change-pass.php?renewal=1&key=' . $key);
    }

    private function requireTeamSelection(
        TeamSelectionRequired $step,
    ): Response {
        $this->storePendingAuthentication($step->authentication);

        $this->Session->set('team_selection_required', true);
        $this->Session->set(
            'team_selection',
            $step->teams->all(),
        );

        return new RedirectResponse('/login.php');
    }

    private function requireTeamRequest(
        TeamRequestRequired $step,
    ): Response {
        $this->storePendingAuthentication($step->authentication);

        $this->Session->set('team_request_selection_required', true);

        return new RedirectResponse('/login.php');
    }

    private function handleAnonymousLogin(): Response
    {
        $this->clearPendingLoginState();

        $teamId = $this->Request->request->getInt('team_id');

        $this->anonymousLoginValidator->validate($teamId);

        return $this->completeLogin(
            new AnonymousLoginContext(
                $teamId,
                Language::EnglishGB,
            ),
        );
    }

    private function handleMfa(): Response
    {
        return $this->handleSecondFactor(
            function (int $userid): void {
                $this->mfaVerifier->verify(
                    $userid,
                    $this->Request->request->getAlnum('mfa_code'),
                );
            },
            isTotp: true,
        );
    }

    private function handleWebAuthn(): Response
    {
        // the form was sent before the browser answered (e.g. before the script was loaded): not a failed attempt
        if (
            $this->Request->request->getString('webauthn_response') === ''
            && $this->Request->request->get('Cancel') !== 'cancel'
        ) {
            return new RedirectResponse('/login.php');
        }

        return $this->handleSecondFactor(
            function (int $userid): void {
                $this->webAuthnVerifier->verify(
                    $userid,
                    $this->Request->request->getString('webauthn_response'),
                );
            },
        );
    }

    /**
     * @param callable(int): void $verify throws if the second factor is not valid
     */
    private function handleSecondFactor(callable $verify, bool $isTotp = false): Response
    {
        if (!$this->Session->has('mfa_auth_required')) {
            throw new UnauthorizedException();
        }

        // clicking Cancel button on mfa page
        if ($this->Request->request->get('Cancel') === 'cancel') {
            $this->Session->clear();
            return new RedirectResponse('/login.php');
        }

        $authentication = $this->getPendingAuthentication();

        // when a security key is required, TOTP is only accepted to prove the identity before enrolling the first key
        $enrollKeyAfterTotp = false;
        if ($isTotp && $this->Session->has('webauthn_required')) {
            $user = new Users($authentication->userid);
            if (
                empty($user->userData['mfa_secret'])
                || new WebAuthnCredentials($authentication->userid)->hasAny()
            ) {
                throw new ImproperActionException(_('A security key is required to log in.'));
            }
            $enrollKeyAfterTotp = true;
        }

        if (
            $this->mfaRateLimiter->isBlocked(
                $authentication->userid,
            )
        ) {
            $this->clearPendingLoginState();

            throw new TooManyMfaAttemptsException();
        }

        try {
            $verify($authentication->userid);
        } catch (InvalidMfaCodeException | InvalidWebAuthnResponseException $e) {
            if (
                $this->mfaRateLimiter->registerFailure(
                    $authentication->userid,
                )
            ) {
                $this->clearPendingLoginState();

                throw new TooManyMfaAttemptsException(
                    previous: $e,
                );
            }

            throw $e;
        }

        // A successful second factor resets the failure history.
        $this->mfaRateLimiter->clear(
            $authentication->userid,
        );

        if ($enrollKeyAfterTotp) {
            new TotpEnrollmentProof($this->Session)->grant($authentication->userid);
            return new RedirectResponse('/login.php');
        }

        $this->Session->remove('mfa_auth_required');
        $this->Session->remove('webauthn_required');
        $this->Session->remove(TotpEnrollmentProof::SESSION_KEY);
        // a ceremony started on the page but not used (e.g. the user typed a TOTP code instead)
        $this->Session->remove(WebAuthnHelper::SESSION_KEY);

        return $this->handleLoginStep(
            $this->loginFlow->afterMfa($authentication),
        );
    }

    private function handleTeamSelection(): Response
    {
        if (!$this->Session->has('team_selection_required')) {
            throw new UnauthorizedException();
        }

        $authentication = $this->getPendingAuthentication();

        $context = $this->loginFlow->selectTeam(
            $authentication,
            $this->Request->request->getInt('selected_team'),
        );

        $this->Session->remove('team_selection_required');
        $this->Session->remove('team_selection');

        return $this->completeLogin($context);
    }

    private function completeLogin(
        UserLoginContext|AnonymousLoginContext $context,
    ): Response {
        $rememberMe = $this->rememberMe->isRequested();

        new LoginHelper(
            $context,
            $this->Session,
            (int) $this->config['cookie_validity_time'],
        )->login($rememberMe);

        $this->clearPendingLoginState();
        $this->rememberMe->clear();
        $this->clearRedirectCookie();

        return new RedirectResponse(
            $this->getPostLoginRedirect($context),
        );
    }

    private function getPostLoginRedirect(
        UserLoginContext|AnonymousLoginContext $context,
    ): string {
        $default = '/index.php';

        // Preserve existing SAML behavior: elab_redirect is ignored.
        if (
            $context instanceof UserLoginContext
            && $context->authMethod === AuthMethod::Saml
        ) {
            return $default;
        }

        if (!$this->Request->cookies->has('elab_redirect')) {
            return $default;
        }

        $candidate = rawurldecode(
            $this->Request->cookies->getString(
                'elab_redirect',
                $default,
            ),
        );

        // Browsers strip TAB, CR and LF before parsing a URL, so a value such
        // as "/\t/evil.com" would become scheme-relative after these checks.
        $candidate = str_replace(array("\t", "\r", "\n"), '', $candidate);

        // Only allow local absolute paths.
        if (
            !str_starts_with($candidate, '/')
            || str_starts_with($candidate, '//')
            || str_contains($candidate, '\\')
        ) {
            return $default;
        }

        return $candidate;
    }

    private function clearRedirectCookie(): void
    {
        setcookie(
            'elab_redirect',
            '',
            array(
                'expires' => time() - 3600,
                'path' => '/',
                'domain' => '',
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax',
            ),
        );
    }

    private function handleTeamRequestSelection(): Response
    {
        if (!$this->Session->has('team_request_selection_required')) {
            throw new UnauthorizedException();
        }
        $authentication = $this->getPendingAuthentication();
        $teamId = $this->Request->request->getInt('team_id');

        $requiresValidation = new Users($authentication->userid)
            ->requestTeamAccess($teamId);

        // Never leave an authenticated continuation behind after submitting a
        // request. A validated request can continue with the local value below.
        $this->clearPendingLoginState();
        if ($requiresValidation) {
            $this->Session->getFlashBag()->add(
                'ok',
                _('Your team access request has been submitted. An admin must approve it before you can log in.'),
            );
            return new RedirectResponse('/login.php');
        }
        return $this->handleLoginStep(
            $this->loginFlow->afterMfa($authentication),
        );
    }

    private function getDemoAuthenticator(): AuthenticatorInterface
    {
        if (!$this->demoMode) {
            throw new ImproperActionException(
                'This instance is not in demo mode. Set DEMO_MODE=true to allow demo mode login.',
            );
        }

        return new Demo(
            $this->Request->request->getString('email'),
        );
    }

    private function getLocalAuthenticator(): AuthenticatorInterface
    {
        if (($this->config['local_auth_enabled'] ?? '0') !== '1') {
            throw new ImproperActionException(
                'Local authentication is disabled on this instance.',
            );
        }

        $this->validateDeviceToken();

        return new Local(
            $this->Request->request->getString('email'),
            $this->Request->request->getString('password'),
            (bool) $this->config['local_login'],
            (bool) $this->config['local_login_hidden_only_sysadmin'],
            (bool) $this->config['local_login_only_sysadmin'],
            (int) $this->config['login_tries'],
        );
    }

    private function handleInitialTeamSelection(): Response
    {
        if (!$this->Session->has('initial_team_selection_required')) {
            throw new UnauthorizedException();
        }
        $teamId = $this->Request->request->getInt('team_id');
        new TeamsHelper($teamId)->teamIsVisibleOrExplode();

        $info = $this->Session->get('teaminit_user_info');
        if (!is_array($info)) {
            throw new UnauthorizedException();
        }

        $firstname = $info['firstname'];
        $lastname = $info['lastname'];
        if ($this->config['allow_users_change_identity'] === '1') {
            $firstname = $this->Request->request->getString('teaminit_firstname');
            $lastname = $this->Request->request->getString('teaminit_lastname');
        }

        $user = ExistingUser::fromScratch(
            $info['email'],
            array($teamId),
            $firstname,
            $lastname,
            orgid: $info['orgid'] ?? null,
            orcid: $info['orcid'] ?? null,
        );

        $this->Session->set('teaminit_done', true);
        $this->Session->set(
            'teaminit_done_need_validation',
            (string) $user->needValidation,
        );

        $this->Session->remove('initial_team_selection_required');
        $this->Session->remove('teaminit_user_info');

        return new RedirectResponse('/login.php');
    }

    private function handleSamlResponse(): Response
    {
        if ($this->config['saml_toggle'] !== '1') {
            throw new UnauthorizedException();
        }
        $IdpsHelper = new IdpsHelper(
            Config::getConfig(),
            new Idps(new Users()),
        );

        // The IdP is the one the login was started with, not one guessed from the response:
        // the response is then only parsed (and its assertion decrypted) with that IdP's settings,
        // and strict mode rejects it if it was issued by another IdP.
        $expectedRequestId = $this->samlRequestState->getRequestId();
        $idpId = $this->samlRequestState->getIdpId();
        $settings = $IdpsHelper->getSettings($idpId);

        $authenticator = new SamlAuth(
            new SamlAuthLib($settings),
            $this->config,
            $settings,
            App::getDefaultLogger(),
        );

        $result = $authenticator->assertIdpResponse($expectedRequestId);

        $this->samlRequestState->clear();
        $this->clearPendingLoginState();

        if ($result instanceof InitialTeamSelectionRequired) {
            $this->storeInitialTeamSelection($result);
            return $this->samlRedirect('/login.php');
        }

        $this->setSamlToken(
            $authenticator->encodeToken($idpId),
            $this->rememberMe->isRequested(),
        );

        $response = $this->handleLoginStep(
            $this->loginFlow->start($result),
        );

        // Keep the existing SAML behavior: use a first-party meta refresh
        // rather than redirecting directly from the ACS POST.
        if ($response instanceof RedirectResponse) {
            return $this->samlRedirect(
                $response->getTargetUrl(),
            );
        }

        return $response;
    }

    private function storePendingAuthentication(Authentication $authentication): void
    {
        $this->Session->set('auth_userid', $authentication->userid);
        $this->Session->set('auth_method', $authentication->method->value);
    }

    private function getPendingAuthentication(): Authentication
    {
        if (
            !$this->Session->has('auth_userid')
            || !$this->Session->has('auth_method')
        ) {
            throw new UnauthorizedException();
        }

        $authMethod = AuthMethod::tryFrom(
            $this->Session->get('auth_method'),
        );

        if ($authMethod === null) {
            throw new UnauthorizedException();
        }

        return new Authentication(
            $this->Session->get('auth_userid'),
            $authMethod,
        );
    }

    private function getLdapAuthenticator(): AuthenticatorInterface
    {
        if ($this->config['ldap_toggle'] !== '1') {
            throw new UnauthorizedException();
        }
        $ldapPassword = empty($this->config['ldap_password'])
            ? null
            : $this->config['ldap_password'];

        $ldapConfig = array(
            'protocol' => $this->config['ldap_scheme'] . '://',
            'hosts' => explode(',', $this->config['ldap_host']),
            'port' => (int) $this->config['ldap_port'],
            'base_dn' => $this->config['ldap_base_dn'],
            'username' => $this->config['ldap_username'],
            'password' => $ldapPassword,
            'use_tls' => (bool) $this->config['ldap_use_tls'],
        );

        return new Ldap(
            new Connection($ldapConfig),
            new Entry(),
            $this->config,
            $this->Request->request->getString('email'),
            $this->Request->request->getString('password'),
        );
    }

    /**
     * See https://owasp.org/www-community/Slow_Down_Online_Guessing_Attacks_with_Device_Cookies
     */
    private function validateDeviceToken(): void
    {
        // need the targeted user before validating the device token
        $email = Filter::sanitizeEmail($this->Request->request->getString('email'));
        try {
            $Users = ExistingUser::fromEmail($email);
        } catch (ResourceNotFoundException) {
            throw new InvalidCredentialsException();
        }
        // a devicetoken cookie might or might not exist, so this can be null
        $token = $this->Request->cookies->getString('devicetoken');
        // if a token is sent, we need to validate it
        $DeviceTokenValidator = new DeviceTokenValidator(DeviceToken::getConfig(), $token, $Users->getUserid());
        // if the token is not valid, verify we can login from untrusted devices for that user
        if ($DeviceTokenValidator->validate() == false && $Users->allowUntrustedLogin() === false) {
            // reject any attempt whatsoever if this account is locked for untrusted devices
            throw new InvalidDeviceTokenException();
        }
    }

    private function setSamlToken(
        string $token,
        bool $rememberMe,
    ): void {
        $cookieOptions = array(
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'None',
        );

        $sessionOptions = session_get_cookie_params();

        if ($rememberMe) {
            $cookieOptions['expires'] = time()
                + 60 * (int) $this->config['cookie_validity_time'];
        } elseif ($sessionOptions['lifetime'] > 0) {
            $cookieOptions['expires'] = time()
                + $sessionOptions['lifetime'];
        }

        setcookie('saml_token', $token, $cookieOptions);
    }

    private function samlRedirect(string $location): Response
    {
        return new Response(
            sprintf(
                "<html><head><meta http-equiv='refresh' content='1;url=%s' />"
                . '<title>You are being redirected...</title></head>'
                . '<body>You are being redirected...</body></html>',
                htmlspecialchars($location, ENT_QUOTES),
            ),
        );
    }

    private function handleSamlStart(): Response
    {
        if ($this->config['saml_toggle'] !== '1') {
            throw new UnauthorizedException();
        }

        $this->clearPendingLoginState();

        $this->rememberMe->capture();

        $idpsHelper = new IdpsHelper(
            Config::getConfig(),
            new Idps(new Users()),
        );

        $idpId = $this->Request->request->getInt('idpId');

        $settings = $idpsHelper->getSettings($idpId);

        $returnUrl = $settings['baseurl']
            . '/index.php?acs';

        $saml = new SamlAuthLib($settings);

        $redirectUrl = $saml->login(
            $returnUrl,
            stay: true,
        );

        $this->samlRequestState->store(
            $saml->getLastRequestID(),
            $idpId,
        );

        return new RedirectResponse($redirectUrl);
    }
}
