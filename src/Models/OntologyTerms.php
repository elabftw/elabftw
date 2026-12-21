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

use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Ols4Client;
use Override;

use function min;

/**
 * Search terms in configured providers, or get one term from its IRI
 * GET api/v2/ontology_terms?q=nucleus&ontology=go&root=<IRI> for autocompletion, restricted to a branch with root
 * GET api/v2/ontology_terms?iri=<IRI>&ontology=go for the normalized information of a term
 */
final class OntologyTerms extends AbstractRest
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
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $single = $this->iri !== null && $this->iri !== '';
        return Ontologies::lookup(
            $this->requester,
            $this->providerId,
            fn(Ols4Client $client): array => $single
                ? $client->getTerm((string) $this->iri, $this->ontologies[0] ?? null)
                : $client->searchTerms($this->query, $this->ontologies, $this->root, $this->limit),
            $single,
            'iri',
            $this->limit > 0 ? min($this->limit, Ols4Client::MAX_LIMIT) : Ols4Client::DEFAULT_LIMIT,
        );
    }
}
