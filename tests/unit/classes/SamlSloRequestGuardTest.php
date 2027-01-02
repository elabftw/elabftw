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

use Elabftw\Traits\SamlTestsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function parse_str;

final class SamlSloRequestGuardTest extends TestCase
{
    use SamlTestsTrait;

    public static function unsupportedMethods(): array
    {
        return array(
            array(Request::METHOD_POST),
            array(Request::METHOD_PUT),
            array(Request::METHOD_PATCH),
            array(Request::METHOD_DELETE),
            array(Request::METHOD_HEAD),
            array(Request::METHOD_OPTIONS),
        );
    }

    #[DataProvider('unsupportedMethods')]
    public function testUnsupportedMethodIsRefused(string $method): void
    {
        // a POST binding message: the SAMLRequest is in the body
        $Request = self::getRequest('sls', $method, array('SAMLRequest' => 'abc'));
        $Response = SamlSloRequestGuard::getRejection($Request);
        $this->assertInstanceOf(Response::class, $Response);
        $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $Response->getStatusCode());
        $this->assertSame('GET', $Response->headers->get('Allow'));
        $this->assertStringContainsString('HTTP-Redirect', (string) $Response->getContent());
        $this->assertFalse($Response->headers->has('Location'));
        $this->assertEmpty($Response->headers->getCookies());
    }

    public function testMethodOverrideCannotMakeAPostLookLikeAGet(): void
    {
        $request = self::getRequest('sls&SAMLRequest=abc', Request::METHOD_POST, array('_method' => 'GET'));
        $request->headers->set('X-HTTP-Method-Override', 'GET');
        $this->assertSame(Request::METHOD_POST, $request->getMethod());
        $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, SamlSloRequestGuard::getRejection($request)?->getStatusCode());
    }

    #[DataProvider('malformedQueries')]
    public function testMalformedMessageIsRefused(string $query): void
    {
        $Response = SamlSloRequestGuard::getRejection(self::getRequest($query));
        $this->assertInstanceOf(Response::class, $Response);
        $this->assertSame(Response::HTTP_BAD_REQUEST, $Response->getStatusCode());
        $this->assertFalse($Response->headers->has('Location'));
        $this->assertEmpty($Response->headers->getCookies());
    }

    public static function acceptedQueries(): array
    {
        return array(
            'request' => array('sls&SAMLRequest=abc'),
            'response' => array('sls&SAMLResponse=abc&RelayState=x'),
            'signed request' => array('sls&SAMLRequest=abc&SigAlg=x&Signature=y'),
            'sls with a value' => array('sls=1&SAMLRequest=abc'),
        );
    }

    #[DataProvider('acceptedQueries')]
    public function testWellFormedMessageGoesThrough(string $query): void
    {
        $this->assertNull(SamlSloRequestGuard::getRejection(self::getRequest($query)));
    }

    public static function otherRequests(): array
    {
        return array(
            'logout' => array('/app/logout.php', '', Request::METHOD_GET),
            'logout after auth failure' => array('/app/logout.php', 'keep_redirect=1', Request::METHOD_GET),
            'logout with a post' => array('/app/logout.php', '', Request::METHOD_POST),
            'saml acs' => array('/app/controllers/LoginController.php', 'acs', Request::METHOD_POST),
            'sls on another page' => array('/login.php', 'sls', Request::METHOD_POST),
        );
    }

    #[DataProvider('otherRequests')]
    public function testOtherRequestsAreLeftAlone(string $script, string $query, string $method): void
    {
        $Request = self::getRequest($query, $method, array(), $script);
        $this->assertFalse(SamlSloRequestGuard::isSloRequest($Request));
        $this->assertNull(SamlSloRequestGuard::getRejection($Request));
    }

    private static function getRequest(
        string $query,
        string $method = Request::METHOD_GET,
        array $body = array(),
        string $script = '/app/logout.php',
    ): Request {
        parse_str($query, $queryParams);
        return new Request($queryParams, $body, server: array('REQUEST_METHOD' => $method, 'SCRIPT_NAME' => $script));
    }
}
