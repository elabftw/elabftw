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

use function sprintf;

/**
 * Read-only access to the ontologies of all configured providers
 * GET api/v2/ontologies?q=gene lists them, GET api/v2/ontologies/go gets one
 */
final class Ontologies extends AbstractRest implements OntologyLookupInterface
{
    public function __construct(
        private Users $requester,
        private ?string $ontology = null,
        private string $query = '',
        private int $limit = 0,
        private ?int $providerId = null,
    ) {
        parent::__construct();
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('api/v2/ontologies/%s', $this->ontology ?? '');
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
            return $client->getOntology((string) $this->ontology);
        }
        return $client->listOntologies($this->query, $this->limit);
    }

    #[Override]
    public function getResultKey(): ?string
    {
        return $this->isSingle() ? null : 'id';
    }

    #[Override]
    public function getResultLimit(): int
    {
        return $this->limit;
    }

    private function isSingle(): bool
    {
        return $this->ontology !== null && $this->ontology !== '';
    }
}
