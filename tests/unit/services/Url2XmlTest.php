<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use DOMDocument;
use Elabftw\Exceptions\ImproperActionException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;

use function dirname;
use function file_get_contents;

class Url2XmlTest extends \PHPUnit\Framework\TestCase
{
    #[TestWith(array(''), 'empty response')]
    #[TestWith(array('<?php echo $wtf;'), 'not XML')]
    public function testInvalidResponseIsRejected(string $content): void
    {
        $Url2Xml = $this->createUrl2Xml($content);
        $this->expectException(ImproperActionException::class);
        $Url2Xml->getXmlDocument();
    }

    public function testGetXmlDocument(): void
    {
        $content = (string) file_get_contents(dirname(__DIR__, 2) . '/_data/idp-metadata.xml');
        $dom = $this->createUrl2Xml($content)->getXmlDocument();
        $this->assertInstanceOf(DOMDocument::class, $dom);
    }

    private function createUrl2Xml(string $content): Url2Xml
    {
        $mock = new MockHandler(array(new Response(200, array(), $content)));
        $client = new Client(array('handler' => HandlerStack::create($mock)));
        return new Url2Xml(new HttpGetter($client), 'https://test.example.com/metadata.xml', new DOMDocument());
    }
}
