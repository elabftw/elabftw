<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use ArrayAccess;
use Elabftw\Exceptions\ImproperActionException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

use function json_encode;
use function urldecode;

class Ols4ClientTest extends \PHPUnit\Framework\TestCase
{
    private const string NUCLEUS = 'http://purl.obolibrary.org/obo/GO_0005634';

    // Middleware::history() takes it by reference and types it as array|ArrayAccess
    /** @var array<int, array>|ArrayAccess<int, array> */
    private array|ArrayAccess $history = array();

    public function testListOntologies(): void
    {
        $client = $this->getClient(array(new Response(200, array(), $this->ontologiesJson())));
        $ontologies = $client->listOntologies();
        $this->assertCount(2, $ontologies);
        $this->assertSame('efo', $ontologies[0]['id']);
        $this->assertSame('Gene Ontology', $ontologies[1]['title']);
        $this->assertSame('GO', $ontologies[1]['prefix']);
        $this->assertStringEndsWith('/api/ontologies', $this->history[0]['request']->getUri()->getPath());
    }

    public function testSearchOntologies(): void
    {
        $client = $this->getClient(array(new Response(200, array(), $this->ontologiesJson())));
        $ontologies = $client->listOntologies('gene');
        $this->assertCount(1, $ontologies);
        $this->assertSame('go', $ontologies[0]['id']);
    }

    public function testSearchTermsRestrictedToBranch(): void
    {
        $json = json_encode(array('response' => array('numFound' => 2, 'docs' => array(
            array(
                'iri' => self::NUCLEUS,
                'label' => 'nucleus',
                'ontology_name' => 'go',
                'ontology_prefix' => 'GO',
                'obo_id' => 'GO:0005634',
                'short_form' => 'GO_0005634',
                'description' => array('A membrane-bounded organelle.'),
            ),
            // no IRI: it cannot be stored, so it is skipped
            array('label' => 'broken'),
        ))));
        $client = $this->getClient(array(new Response(200, array(), (string) $json)));
        $terms = $client->searchTerms('nucl', array('GO'), 'http://purl.obolibrary.org/obo/GO_0005575', 5);
        $this->assertCount(1, $terms);
        $this->assertSame(self::NUCLEUS, $terms[0]['iri']);
        $this->assertSame('nucleus', $terms[0]['label']);
        $this->assertSame('go', $terms[0]['ontology']);
        $this->assertSame('A membrane-bounded organelle.', $terms[0]['description']);
        $query = urldecode($this->history[0]['request']->getUri()->getQuery());
        $this->assertStringContainsString('ontology=go', $query);
        $this->assertStringContainsString('childrenOf=http://purl.obolibrary.org/obo/GO_0005575', $query);
        $this->assertStringContainsString('rows=5', $query);
    }

    public function testTimeouts(): void
    {
        // a search must fail quickly, the full list can take longer
        $this->getClient(array(new Response(200, array(), '{}')))->searchTerms('nucleus');
        $this->assertSame(5, $this->history[0]['options']['timeout']);
        $this->assertSame(2, $this->history[0]['options']['connect_timeout']);
        $this->getClient(array(new Response(200, array(), $this->ontologiesJson())))->listOntologies();
        $this->assertSame(15, $this->history[0]['options']['timeout']);
        $this->assertSame(2, $this->history[0]['options']['connect_timeout']);
    }

    public function testSearchEmptyQuery(): void
    {
        $this->assertSame(array(), $this->getClient(array())->searchTerms('  '));
    }

    public function testSearchInvalidOntology(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->getClient(array())->searchTerms('nucleus', array('go;drop'));
    }

    public function testGetTerm(): void
    {
        $json = json_encode(array('iri' => self::NUCLEUS, 'label' => 'nucleus', 'ontology_name' => 'go', 'is_obsolete' => false));
        $client = $this->getClient(array(new Response(200, array(), (string) $json)));
        $term = $client->getTerm(self::NUCLEUS, 'go');
        $this->assertSame('nucleus', $term['label']);
        // the IRI is url-encoded twice in the path, as OLS expects
        $this->assertStringContainsString('/api/ontologies/go/terms/http%253A%252F%252F', (string) $this->history[0]['request']->getUri());
    }

    public function testGetTermWithoutOntologyPrefersDefiningOntology(): void
    {
        $json = json_encode(array('_embedded' => array('terms' => array(
            array('iri' => self::NUCLEUS, 'label' => 'imported nucleus', 'ontology_name' => 'other', 'is_defining_ontology' => false),
            array('iri' => self::NUCLEUS, 'label' => 'nucleus', 'ontology_name' => 'go', 'is_defining_ontology' => true),
        ))));
        $client = $this->getClient(array(new Response(200, array(), (string) $json)));
        $term = $client->getTerm(self::NUCLEUS);
        $this->assertSame('go', $term['ontology']);
    }

    public function testGetTermNotFound(): void
    {
        $client = $this->getClient(array(new Response(404, array(), '{}')));
        $this->expectException(ImproperActionException::class);
        $client->getTerm(self::NUCLEUS, 'go');
    }

    public function testServedFromCache(): void
    {
        $cache = $this->createMock(OntologyCache::class);
        $cache->method('get')->willReturn(array(array('id' => 'go', 'title' => 'Gene Ontology', 'prefix' => 'GO')));
        $cache->expects($this->never())->method('set');
        // no response queued: a request would fail
        $client = $this->getClient(array(), $cache);
        $this->assertSame('go', $client->listOntologies()[0]['id']);
    }

    public function testStaleCacheWhenServiceIsDown(): void
    {
        $stale = array(array('iri' => self::NUCLEUS, 'label' => 'nucleus'));
        $cache = $this->createMock(OntologyCache::class);
        // fresh lookup misses, stale lookup hits
        $cache->method('get')->willReturnCallback(static fn(string $key, bool $allowExpired = false): ?array => $allowExpired ? $stale : null);
        $client = $this->getClient(array(new ConnectException('down', new Request('GET', 'https://ols.example.org'))), $cache);
        $this->assertSame($stale, $client->searchTerms('nucl', array('go')));
    }

    public function testServiceDownWithoutCache(): void
    {
        $client = $this->getClient(array(new ConnectException('down', new Request('GET', 'https://ols.example.org'))));
        $this->expectException(ImproperActionException::class);
        $client->searchTerms('nucl', array('go'));
    }

    public function testNormalizeTermWithInvalidIri(): void
    {
        $this->assertNull(Ols4Client::normalizeTerm(array('iri' => 'not an iri', 'label' => 'x')));
    }

    private function getClient(array $responses, ?OntologyCache $cache = null): Ols4Client
    {
        $this->history = array();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        if ($cache === null) {
            $cache = $this->createMock(OntologyCache::class);
            $cache->method('get')->willReturn(null);
        }
        return new Ols4Client(new Client(array('handler' => $stack)), $cache, 1, 'https://ols.example.org/ols4');
    }

    private function ontologiesJson(): string
    {
        return (string) json_encode(array(
            '_embedded' => array('ontologies' => array(
                array('ontologyId' => 'go', 'config' => array('id' => 'go', 'title' => 'Gene Ontology', 'preferredPrefix' => 'GO')),
                array('ontologyId' => 'efo', 'config' => array('id' => 'efo', 'title' => 'Experimental Factor Ontology', 'preferredPrefix' => 'EFO')),
            )),
            'page' => array('size' => 500, 'totalElements' => 2, 'totalPages' => 1, 'number' => 0),
        ));
    }
}
