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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function basename;
use function count;
use function is_string;

/**
 * Structural checks on requests to the SAML Single Logout endpoint (/app/logout.php?sls)
 *
 * This runs before the session is started, the database is reached or the CSRF token is checked, so a request
 * that can never be processed is refused without leaving a session file behind, and without being redirected
 * to the logout page: an IdP sending an unsupported binding would otherwise end up in a redirect loop.
 * The SAML message itself is validated later on by the SAML library.
 */
final class SamlSloRequestGuard
{
    private const string ENTRYPOINT = 'logout.php';

    private const array MESSAGE_PARAMS = array('SAMLRequest', 'SAMLResponse');

    public static function isSloRequest(Request $Request): bool
    {
        // the advertised endpoint is logout.php?sls, so the parameter has no value: look for its presence
        return basename($Request->getScriptName()) === self::ENTRYPOINT && $Request->query->has('sls');
    }

    /**
     * Get the response to send instead of processing the request, or null if it can go through
     */
    public function getRejection(Request $Request): ?Response
    {
        if (!self::isSloRequest($Request)) {
            return null;
        }

        // the SAML library only implements the HTTP-Redirect binding for SLO, so GET is the only valid method
        // the real method is used: X-HTTP-Method-Override would make a POST look like a GET
        if ($Request->getRealMethod() !== Request::METHOD_GET || $Request->getMethod() !== Request::METHOD_GET) {
            $Response = $this->getErrorResponse(
                'SAML Single Logout requires the HTTP-Redirect binding (GET request).',
                Response::HTTP_METHOD_NOT_ALLOWED,
            );
            $Response->headers->set('Allow', Request::METHOD_GET);
            return $Response;
        }

        $query = $Request->query->all();
        $messages = array();
        foreach (self::MESSAGE_PARAMS as $param) {
            if ($Request->query->has($param)) {
                $messages[] = $query[$param];
            }
        }
        if (count($messages) !== 1 || !is_string($messages[0]) || $messages[0] === '') {
            return $this->getErrorResponse(
                'Invalid SAML Single Logout request: exactly one non-empty SAMLRequest or SAMLResponse parameter is required.',
                Response::HTTP_BAD_REQUEST,
            );
        }

        return null;
    }

    public function getErrorResponse(string $message, int $code): Response
    {
        $Response = new Response($message . "\n", $code);
        $Response->headers->set('Content-Type', 'text/plain; charset=UTF-8');
        $Response->headers->set('Cache-Control', 'no-store');
        return $Response;
    }
}
