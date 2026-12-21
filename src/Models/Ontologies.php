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

use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Ols4Client;
use Override;

use function array_map;
use function array_values;
use function count;
use function sprintf;

/**
 * Read-only access to the ontologies of all configured providers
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
        $single = $this->ontology !== null && $this->ontology !== '';
        return self::lookup(
            $this->requester,
            $this->providerId,
            fn(Ols4Client $client): array => $single
                ? $client->getOntology((string) $this->ontology)
                : $client->listOntologies($this->query, $this->limit),
            $single,
            'id',
            $this->limit,
        );
    }

    /**
     * Only configured providers may be queried. For a single record, return the first match.
     * @param callable(Ols4Client): array $fetch
     */
    public static function lookup(Users $user, ?int $providerId, callable $fetch, bool $single, string $key, int $limit): array
    {
        $providers = new OntologyProviders($user, $providerId);
        $sources = $providerId === null ? $providers->readAll() : array($providers->readOne());
        $lists = array();
        $error = null;
        foreach ($sources as $source) {
            $id = (int) $source['id'];
            try {
                $rows = $fetch(OntologyProviders::clientFromRow($source));
            } catch (ImproperActionException $e) {
                $error = $e;
                continue;
            }
            $origin = array('provider_id' => $id, 'provider_name' => $source['name']);
            if ($single) {
                return $rows + $origin;
            }
            $lists[] = array_map(static fn(array $row): array => $row + $origin, $rows);
        }
        if ($lists === array() && $error !== null) {
            throw $error;
        }
        if ($single) {
            throw new ResourceNotFoundException();
        }
        return self::mergeResults($lists, $key, $limit);
    }

    /**
     * Interleave providers by rank so a single provider cannot fill the whole result page.
     */
    public static function mergeResults(array $lists, string $key, int $limit): array
    {
        $results = array();
        for ($rank = 0; $lists !== array(); ++$rank) {
            foreach ($lists as $index => $list) {
                if (!isset($list[$rank])) {
                    unset($lists[$index]);
                    continue;
                }
                $row = $list[$rank];
                $results[$row[$key]] ??= $row;
                if ($limit > 0 && count($results) >= $limit) {
                    break 2;
                }
            }
        }
        return array_values($results);
    }
}
