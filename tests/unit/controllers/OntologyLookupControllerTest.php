<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Controllers;

use Elabftw\Enums\Action;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\OntologyLookupInterface;
use Elabftw\Models\OntologyProviders;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Ols4Client;
use Override;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class OntologyLookupControllerTest extends \PHPUnit\Framework\TestCase
{
    private Users $sysadmin;

    private OntologyProviders $Providers;

    /** @var int[] */
    private array $created = array();

    protected function setUp(): void
    {
        $this->sysadmin = new Users(1, 1);
        $this->Providers = new OntologyProviders($this->sysadmin);
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $id) {
            new OntologyProviders($this->sysadmin, $id)->destroy();
        }
        $this->created = array();
    }

    public function testAddsProviderToSingleAndListResults(): void
    {
        $id = $this->createProvider('Lookup test');
        $term = array('iri' => 'https://example.org/term');
        $expected = $term + array('provider_id' => $id, 'provider_name' => 'Lookup test');
        $this->assertSame($expected, $this->getResults($this->getLookup($id, null, static fn(): array => $term)));
        $this->assertSame(array($expected), $this->getResults($this->getLookup($id, 'iri', static fn(): array => array($term))));
    }

    public function testFailedProviderFallsBackToNextOne(): void
    {
        // providers are read ordered by name: the first one fails, the second one answers
        $this->createProvider('AAA failing provider');
        $this->createProvider('AAB answering provider');
        $calls = 0;
        $fetch = static function () use (&$calls): array {
            if ($calls++ === 0) {
                throw new ImproperActionException('Service down');
            }
            return array('iri' => 'https://example.org/term');
        };
        $result = $this->getResults($this->getLookup(null, null, $fetch));
        $this->assertSame('https://example.org/term', $result['iri']);
        $this->assertSame('AAB answering provider', $result['provider_name']);
    }

    public function testErrorIsReportedWhenNoProviderAnswers(): void
    {
        $id = $this->createProvider('Always failing');
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Service down');
        $this->getResults($this->getLookup($id, 'iri', static fn(): array => throw new ImproperActionException('Service down')));
    }

    public function testSessionIsReleasedBeforeQueryingProviders(): void
    {
        $id = $this->createProvider('Slow provider');
        $Session = new Session(new MockArraySessionStorage());
        $Session->start();
        $Request = Request::create('/');
        $Request->setSession($Session);
        $startedDuringFetch = null;
        $fetch = static function () use ($Session, &$startedDuringFetch): array {
            $startedDuringFetch = $Session->isStarted();
            return array();
        };
        new OntologyLookupController($this->sysadmin, $Request, $this->getLookup($id, 'iri', $fetch))->getResults();
        $this->assertFalse($startedDuringFetch);
    }

    private function createProvider(string $name): int
    {
        $id = $this->Providers->postAction(Action::Create, array('name' => $name, 'base_url' => 'https://ols.example.org'));
        $this->created[] = $id;
        return $id;
    }

    private function getResults(OntologyLookupInterface $Lookup): array
    {
        return new OntologyLookupController($this->sysadmin, Request::create('/'), $Lookup)->getResults();
    }

    /**
     * @param callable(): array $fetch
     */
    private function getLookup(?int $providerId, ?string $key, callable $fetch): OntologyLookupInterface
    {
        return new class (new OntologyProviders($this->sysadmin, $providerId), $key, $fetch) implements OntologyLookupInterface {
            /** @var callable(): array */
            private $fetch;

            public function __construct(private OntologyProviders $Providers, private ?string $key, callable $fetch)
            {
                $this->fetch = $fetch;
            }

            #[Override]
            public function getProviders(): OntologyProviders
            {
                return $this->Providers;
            }

            #[Override]
            public function fetch(Ols4Client $client): array
            {
                return ($this->fetch)();
            }

            #[Override]
            public function getResultKey(): ?string
            {
                return $this->key;
            }

            #[Override]
            public function getResultLimit(): int
            {
                return 0;
            }
        };
    }
}
