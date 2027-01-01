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

use function array_intersect_key;
use function basename;
use function count;
use function is_string;
use function reset;

/** Reject unsupported SLO messages before starting a PHP session. */
final class SamlSloRequestGuard
{
    public static function isSloRequest(Request $Request): bool
    {
        return basename($Request->getScriptName()) === 'logout.php' && $Request->query->has('sls');
    }

    public static function getRejection(Request $Request): ?Response
    {
        if (!self::isSloRequest($Request)) {
            return null;
        }

        // The HTTP-Redirect binding requires a real GET, regardless of method overrides.
        if ($Request->getRealMethod() !== Request::METHOD_GET) {
            $Response = self::getErrorResponse(
                'SAML Single Logout requires the HTTP-Redirect binding (GET request).',
                Response::HTTP_METHOD_NOT_ALLOWED,
            );
            $Response->headers->set('Allow', Request::METHOD_GET);
            return $Response;
        }

        $messages = array_intersect_key($Request->query->all(), array('SAMLRequest' => true, 'SAMLResponse' => true));
        $message = reset($messages);
        if (count($messages) !== 1 || !is_string($message) || $message === '') {
            return self::getErrorResponse(
                'Invalid SAML Single Logout request: exactly one non-empty SAMLRequest or SAMLResponse parameter is required.',
                Response::HTTP_BAD_REQUEST,
            );
        }

        return null;
    }

    public static function getErrorResponse(string $message, int $code): Response
    {
        /** @psalm-suppress TaintedHtml This response is served as plain text. */
        return new Response($message . "\n", $code, array('Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store'));
    }
}
