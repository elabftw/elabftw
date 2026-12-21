<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Interfaces\OntologyLookupInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Ols4Client;
use Override;

/**
 * Search terms in configured providers, or get one term from its IRI
 * GET api/v2/ontology_terms?q=nucleus&ontology=go&root=<IRI> for autocompletion, restricted to a branch with root
 * GET api/v2/ontology_terms?iri=<IRI>&ontology=go for the normalized information of a term
 */
final class OntologyTerms extends AbstractRest implements OntologyLookupInterface
{
    /**
     * @param string[] $ontologies
     */
    public function __construct(
        private Users $requester,
        private string $query = '',
        private array $ontologies = array(),
        private ?string $root = null,
        private ?string $iri = null,
        private int $limit = Ols4Client::DEFAULT_LIMIT,
        private ?int $providerId = null,
    ) {
        parent::__construct();
    }

    #[Override]
    public function getApiPath(): string
    {
        return 'api/v2/ontology_terms/';
    }

    #[Override]
    public function getProviders(): OntologyProviders
    {
        return new OntologyProviders($this->requester, $this->providerId);
    }

    #[Override]
    public function fetch(Ols4Client $client): array
    {
        if ($this->isSingle()) {
            return $client->getTerm((string) $this->iri, $this->ontologies[0] ?? null);
        }
        return $client->searchTerms($this->query, $this->ontologies, $this->root, $this->limit);
    }

    #[Override]
    public function getResultKey(): ?string
    {
        return $this->isSingle() ? null : 'iri';
    }

    #[Override]
    public function getResultLimit(): int
    {
        return Ols4Client::searchLimit($this->limit);
    }

    private function isSingle(): bool
    {
        return $this->iri !== null && $this->iri !== '';
    }
}
