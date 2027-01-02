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

use Elabftw\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Request;

class CsrfTest extends \PHPUnit\Framework\TestCase
{
    public function testGetToken(): void
    {
        $Csrf = new Csrf(new Request());
        $this->assertIsString($Csrf->getToken());
    }

    public function testValidateGet(): void
    {
        $Request = Request::create('/', 'GET');
        $Csrf = new Csrf($Request);
        $this->expectNotToPerformAssertions();
        $Csrf->validate();
    }

    public function testValidateAjaxFail(): void
    {
        $Request = Request::create('/', 'POST');
        $Request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $Csrf = new Csrf($Request);
        $this->expectException(UnauthorizedException::class);
        $Csrf->validate();
    }

    public function testValidateFormFail(): void
    {
        $Request = Request::create('/', 'POST');
        $Csrf = new Csrf($Request);
        $this->expectException(UnauthorizedException::class);
        $Csrf->validate();
    }

    /**
     * Symfony allows overriding POST to OPTIONS, a safe method. The POST still requires a token.
     */
    public function testValidateMethodOverrideFail(): void
    {
        $Request = Request::create('/', 'POST', server: array('HTTP_X_HTTP_METHOD_OVERRIDE' => Request::METHOD_OPTIONS));
        $this->assertSame(Request::METHOD_OPTIONS, $Request->getMethod());
        $this->assertSame(Request::METHOD_POST, $Request->getRealMethod());
        $Csrf = new Csrf($Request);
        $this->expectException(UnauthorizedException::class);
        $Csrf->validate();
    }

    public function testValidateForm(): void
    {
        $Request = Request::create('/', 'POST', array('csrf' => 'fake-token'));
        $Csrf = new Csrf($Request);
        $Csrf->setToken('fake-token');
        $this->expectNotToPerformAssertions();
        $Csrf->validate();
    }
}
