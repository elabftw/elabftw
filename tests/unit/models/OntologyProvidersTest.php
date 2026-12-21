<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Enums\Action;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Ols4Client;

use function array_column;

class OntologyProvidersTest extends \PHPUnit\Framework\TestCase
{
    private Users $sysadmin;

    private OntologyProviders $Providers;

    protected function setUp(): void
    {
        $this->sysadmin = new Users(1, 1);
        $this->Providers = new OntologyProviders($this->sysadmin);
    }

    public function testGetApiPath(): void
    {
        $this->assertSame('api/v2/ontology_providers/', $this->Providers->getApiPath());
    }

    public function testCrud(): void
    {
        $id = $this->Providers->postAction(Action::Create, array('name' => 'On-premise OLS', 'base_url' => 'http://ols.internal:8080/'));
        $Provider = new OntologyProviders($this->sysadmin, $id);
        $provider = $Provider->readOne();
        $this->assertSame('On-premise OLS', $provider['name']);
        // trailing slash is removed
        $this->assertSame('http://ols.internal:8080', $provider['base_url']);
        $this->assertContains($id, array_column($this->Providers->readAll(), 'id'));

        $provider = $Provider->patch(Action::Update, array('name' => 'Renamed', 'base_url' => 'https://ols.example.org/ols4'));
        $this->assertSame('Renamed', $provider['name']);
        $this->assertSame('https://ols.example.org/ols4', $provider['base_url']);
        $this->assertInstanceOf(Ols4Client::class, $Provider->getClient());
        // empty the cache
        $Provider->patch(Action::Replace, array());

        $this->assertTrue($Provider->destroy());
        $this->expectException(ResourceNotFoundException::class);
        $Provider->readOne();
    }

    public function testInvalidUrl(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Providers->postAction(Action::Create, array('name' => 'Bad', 'base_url' => 'ftp://ols.example.org'));
    }

    public function testNonSysadminCannotCreate(): void
    {
        $Providers = new OntologyProviders(new Users(2, 1));
        // but they can see them
        $this->assertIsArray($Providers->readAll());
        $this->expectException(ForbiddenException::class);
        $Providers->postAction(Action::Create, array('name' => 'Mine', 'base_url' => 'https://ols.example.org'));
    }

    public function testLookupAddsProviderToSingleAndListResults(): void
    {
        $id = $this->Providers->postAction(Action::Create, array('name' => 'Lookup test', 'base_url' => 'https://ols.example.org'));
        $Provider = new OntologyProviders($this->sysadmin, $id);
        try {
            $term = array('iri' => 'https://example.org/term');
            $expected = $term + array('provider_id' => $id, 'provider_name' => 'Lookup test');
            $this->assertSame($expected, $Provider->lookup(static fn(Ols4Client $client): array => $term));
            $this->assertSame(array($expected), $Provider->lookup(static fn(Ols4Client $client): array => array($term), key: 'iri'));
        } finally {
            $Provider->destroy();
        }
    }

    public function testMergeResults(): void
    {
        $a = array('iri' => 'a', 'provider_id' => 1);
        $b = array('iri' => 'b', 'provider_id' => 2);
        $c = array('iri' => 'c', 'provider_id' => 1);
        $lists = array(array($a, $c), array(), array($b, array('iri' => 'a', 'provider_id' => 2)));
        $this->assertSame(array($a, $b), OntologyProviders::mergeResults($lists, 'iri', 2));
        $this->assertSame(array($a, $b, $c), OntologyProviders::mergeResults($lists, 'iri', 0));
        $this->assertSame(array(), OntologyProviders::mergeResults(array(), 'id', 20));
    }
}
