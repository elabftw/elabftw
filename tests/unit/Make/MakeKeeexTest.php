<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Make;

use Elabftw\Exceptions\ImproperActionException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;

class MakeKeeexTest extends \PHPUnit\Framework\TestCase
{
    public function testFromString(): void
    {
        $this->assertIsString($this->createMaker(200)->fromString('source content'));
    }

    #[TestWith(array(400, 'trigger client error'), 'client error')]
    #[TestWith(array(500, 'trigger server error'), 'server error')]
    public function testHttpError(int $status, string $content): void
    {
        $Maker = $this->createMaker($status);
        $this->expectException(ImproperActionException::class);
        $Maker->fromString($content);
    }

    private function createMaker(int $status): MakeKeeex
    {
        $mock = new MockHandler(array(new Response($status, array(), 'fake keeexed content')));
        return new MakeKeeex(new Client(array('handler' => HandlerStack::create($mock))));
    }
}
