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

use function sprintf;

/**
 * Read-only access to the ontologies of the ontology provider of the team
 * GET api/v2/ontologies?q=gene lists them, GET api/v2/ontologies/go gets one
 */
final class Ontologies extends AbstractRest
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
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $Client = self::getClientFor($this->requester, $this->providerId);
        if ($this->ontology !== null && $this->ontology !== '') {
            return $Client->getOntology($this->ontology);
        }
        return $Client->listOntologies($this->query, $this->limit);
    }

    /**
     * Users query the provider of their team. A Sysadmin can also query any provider, for instance to test it.
     */
    public static function getClientFor(Users $requester, ?int $providerId): Ols4Client
    {
        if ($providerId !== null && $requester->isSysadmin()) {
            return new OntologyProviders($requester, $providerId)->getClient();
        }
        return OntologyProviders::forTeam($requester)->getClient();
    }
}
