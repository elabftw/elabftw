<?php

/**
 * @author Tornado-Truxton
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\IdpsHelper;
use Elabftw\Enums\Messages;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Exception;
use OneLogin\Saml2\Auth;
use OneLogin\Saml2\LogoutRequest;
use OneLogin\Saml2\LogoutResponse;
use OneLogin\Saml2\Settings;
use Symfony\Component\HttpFoundation\Request;

use function implode;
use function in_array;

/** Process redirect-binding logout messages without changing their signed encoding. */
final class SamlLogout
{
    public static function handle(Request $request, IdpsHelper $idps, LogoutCleanup $logout): ?string
    {
        $query = $request->query;
        $temporary = new Settings($idps->getSettings());
        $isRequest = $query->has('SAMLRequest');
        $remote = false;
        if ($isRequest) {
            $xml = new LogoutRequest($temporary, $query->getString('SAMLRequest'))->getXML();
            $issuer = LogoutRequest::getIssuer($xml);
            $remote = $query->has('Signature') && LogoutRequest::getSessionIndexes($xml) !== array();
        } else {
            $issuer = new LogoutResponse($temporary, $query->getString('SAMLResponse'))->getIssuer();
        }
        if (empty($issuer)) {
            throw new UnauthorizedException('Could not detect origin of logout message!');
        }

        $settings = $idps->getSettingsByEntityId($issuer);
        $idpId = (int) $settings['idp_id'];
        // Only a signed, indexed request can target sessions outside this browser.
        if ($remote) {
            $settings['strict'] = true;
            $settings['security']['wantMessagesSigned'] = true;
        }
        $settings['baseurl'] .= '/app'; // php-saml#249
        $auth = new Auth($settings);
        $cookie = $remote ? null : self::browserIdentity($request, $idpId);
        if ($isRequest && !$remote && $cookie === null) {
            throw new UnauthorizedException();
        }

        // php-saml invokes the callback only after validating the message.
        $onValidated = $isRequest
            ? static fn() => self::onRequest($auth, $request, $logout, $idpId, $remote, $cookie)
            : $logout;
        $url = self::process($auth, $onValidated);
        $errors = $auth->getErrors();
        if ($errors === array('logout_not_success')) {
            $logout();
        } elseif ($errors) {
            throw new ImproperActionException(Env::asBool('DEV_MODE') ? implode(', ', $errors) : Messages::GenericError->toHuman());
        }

        // Never follow RelayState as a fallback for an absent IdP endpoint.
        return $url !== '' && $auth->getSLOResponseUrl() ? $url : null;
    }

    // An empty string means no LogoutResponse redirect is required.
    public static function process(Auth $auth, callable $destroySession): string
    {
        // Redirect signatures cover the original query bytes. Re-encoding decoded
        // parameters can change percent-escape casing and invalidate a valid signature.
        // Normalize php-saml's null fall-through for incoming LogoutResponse messages.
        return (string) $auth->processSLO(
            keepLocalSession: false,
            requestId: null,
            retrieveParametersFromServer: true,
            cbDeleteSession: $destroySession,
            stay: true,
        );
    }

    /** @return array{string, ?string}|null */
    private static function browserIdentity(Request $request, int $idpId): ?array
    {
        $token = $request->cookies->getString('saml_token');
        if ($token === '') {
            return null;
        }
        [$index, $cookieIdp, $name] = Saml::decodeToken($token);
        if ($cookieIdp !== $idpId) {
            throw new UnauthorizedException('Wrong IdP sent Logout Message!');
        }
        return $request->getSession()->has('is_auth') && $name !== null ? array($name, $index) : null;
    }

    /** @param array{string, ?string}|null $cookie */
    private static function onRequest(
        Auth $auth,
        Request $request,
        LogoutCleanup $logout,
        int $idpId,
        bool $remote,
        ?array $cookie,
    ): void {
        $xml = $auth->getLastRequestXML() ?? throw new UnauthorizedException();
        $settings = $auth->getSettings();
        $security = $settings->getSecurityData();
        $name = LogoutRequest::getNameId($xml, $settings->getSPkey(), $security['allowRSA15KeyTransport'], $security['allowCBCEncryption']);
        $indexes = LogoutRequest::getSessionIndexes($xml);
        if ($remote) {
            SamlSession::revoke($idpId, $settings->getIdPData()['entityId'], $name, $indexes);
            $binding = $request->getSession()->get(SamlSession::ACTIVE);
            if ($binding !== null) {
                if (!SamlSession::isActive($binding)) {
                    // revoke() already cleared the matching token. A newer login may own the current one.
                    $logout(tokenAlreadyRevoked: true);
                }
                return;
            }
            // Pre-migration sessions may still have a matching local cookie.
            try {
                $cookie = self::browserIdentity($request, $idpId);
            } catch (Exception) {
                return;
            }
        }

        if ($cookie !== null && $cookie[0] === $name && (!$indexes || in_array($cookie[1], $indexes, true))) {
            $logout();
        } elseif (!$remote) {
            throw new UnauthorizedException();
        }
    }
}
