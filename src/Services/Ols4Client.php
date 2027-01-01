<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Services;

use Elabftw\Elabftw\OntologyIdentifiers;
use Elabftw\Exceptions\ImproperActionException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\TransferException;
use JsonException;

use function _;
use function array_map;
use function array_merge;
use function array_slice;
use function implode;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function ksort;
use function mb_stripos;
use function min;
use function sprintf;
use function strtoupper;
use function trim;
use function usort;

/**
 * Client for an OLS4 (Ontology Lookup Service) instance, such as https://www.ebi.ac.uk/ols4
 * It uses the OLS JSON API and normalizes responses into the few properties eLabFTW needs:
 * the term label, its IRI and the ontology it comes from.
 * All lookups go through the instance cache, and a stale entry is served if the service is unreachable.
 */
final class Ols4Client
{
    public const int DEFAULT_LIMIT = 20;

    public const int MAX_LIMIT = 100;

    // ontologies are rarely added or updated
    private const int ONTOLOGIES_TTL = 86400;

    private const int SEARCH_TTL = 86400;

    // a term IRI is a durable identifier, its label and description change very rarely
    private const int TERM_TTL = 604800;

    private const int PAGE_SIZE = 500;

    // there are about 300 ontologies on the EBI instance, this is a safety net for misbehaving servers
    private const int MAX_PAGES = 20;

    // in seconds: a user is waiting for the suggestions while typing
    private const int REQUEST_TIMEOUT = 5;

    // the list of all ontologies is much larger, but it is cached for a day
    private const int LIST_TIMEOUT = 15;

    private const int CONNECT_TIMEOUT = 2;

    private const string TERM_FIELDS = 'iri,label,ontology_name,ontology_prefix,obo_id,short_form,description,is_obsolete,type';

    public function __construct(
        private Client $client,
        private OntologyCache $cache,
        private int $providerId,
        private string $baseUrl,
        private string $proxy = '',
        private bool $verifyTls = true,
    ) {}

    /**
     * All ontologies of the provider, optionally filtered by a case-insensitive search on id, prefix and title
     */
    public function listOntologies(string $query = '', int $limit = 0): array
    {
        $ontologies = $this->cached('ontologies', array(), self::ONTOLOGIES_TTL, fn(): array => $this->fetchOntologies());
        $query = trim($query);
        if ($query !== '') {
            $ranks = array();
            foreach ($ontologies as $ontology) {
                $rank = self::matchRank($ontology, $query);
                if ($rank !== null) {
                    $ranks[$rank][] = $ontology;
                }
            }
            ksort($ranks);
            $ontologies = array_merge(...$ranks);
        }
        if ($limit > 0) {
            $ontologies = array_slice($ontologies, 0, $limit);
        }
        return $ontologies;
    }

    public function getOntology(string $ontology): array
    {
        $ontology = OntologyIdentifiers::ontologyId($ontology);
        return $this->cached(
            'ontology',
            array('ontology' => $ontology),
            self::ONTOLOGIES_TTL,
            fn(): array => self::normalizeOntology($this->getJson(sprintf('/api/ontologies/%s', HttpGetter::encodeComponent($ontology)))),
        );
    }

    public static function searchLimit(int $limit): int
    {
        return $limit > 0 ? min($limit, self::MAX_LIMIT) : self::DEFAULT_LIMIT;
    }

    /**
     * Search terms by label or synonym (autocomplete)
     * @param string[] $ontologies restrict to these ontologies, empty for all of them
     * @param ?string $rootIri restrict to descendants of this term
     */
    public function searchTerms(string $query, array $ontologies = array(), ?string $rootIri = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $query = trim($query);
        if ($query === '') {
            return array();
        }
        $ontologies = array_map(OntologyIdentifiers::ontologyId(...), $ontologies);
        $params = array(
            'q' => $query,
            'rows' => self::searchLimit($limit),
            'start' => 0,
            'fieldList' => self::TERM_FIELDS,
            'type' => 'class',
            'obsoletes' => 'false',
        );
        if ($ontologies !== array()) {
            $params['ontology'] = implode(',', $ontologies);
        }
        if ($rootIri !== null && $rootIri !== '') {
            $params['childrenOf'] = OntologyIdentifiers::iri($rootIri);
        }
        return $this->cached('search', $params, self::SEARCH_TTL, function () use ($params): array {
            $json = $this->getJson('/api/select', $params);
            $docs = $json['response']['docs'] ?? array();
            return self::normalizeTerms(is_array($docs) ? $docs : array());
        });
    }

    /**
     * Normalized information about one term, identified by its IRI
     */
    public function getTerm(string $iri, ?string $ontology = null): array
    {
        $iri = OntologyIdentifiers::iri($iri);
        $ontology = $ontology !== null && $ontology !== '' ? OntologyIdentifiers::ontologyId($ontology) : null;
        return $this->cached(
            'term',
            array('iri' => $iri, 'ontology' => $ontology),
            self::TERM_TTL,
            function () use ($iri, $ontology): array {
                if ($ontology !== null) {
                    // OLS expects the IRI to be url-encoded twice in the path
                    $path = sprintf('/api/ontologies/%s/terms/%s', HttpGetter::encodeComponent($ontology), HttpGetter::encodeComponent(HttpGetter::encodeComponent($iri)));
                    $term = self::normalizeTerm($this->getJson($path));
                } else {
                    $json = $this->getJson('/api/terms', array('iri' => $iri));
                    $terms = $json['_embedded']['terms'] ?? array();
                    $term = self::normalizeTerm(self::pickDefiningTerm(is_array($terms) ? $terms : array()));
                }
                if ($term === null) {
                    throw new ImproperActionException(sprintf(_('Ontology term not found: %s'), $iri));
                }
                return $term;
            },
        );
    }

    public static function normalizeOntology(array $ontology): array
    {
        $config = is_array($ontology['config'] ?? null) ? $ontology['config'] : array();
        $id = self::stringOrEmpty($ontology['ontologyId'] ?? $config['id'] ?? '');
        return array(
            'id' => $id,
            'title' => self::stringOrEmpty($config['title'] ?? '') ?: $id,
            'prefix' => self::stringOrEmpty($config['preferredPrefix'] ?? '') ?: strtoupper($id),
            'description' => self::stringOrEmpty($config['description'] ?? ''),
            'version' => self::stringOrEmpty($config['version'] ?? ''),
            'iri' => self::stringOrEmpty($config['versionIri'] ?? $config['fileLocation'] ?? ''),
            'number_of_terms' => (int) ($ontology['numberOfTerms'] ?? 0),
        );
    }

    /**
     * @return ?array null if the term has no IRI or label, as it could not be stored
     */
    public static function normalizeTerm(array $term): ?array
    {
        $iri = self::stringOrEmpty($term['iri'] ?? '');
        $label = self::stringOrEmpty($term['label'] ?? '');
        if ($label === '' || !OntologyIdentifiers::isValidIri($iri)) {
            return null;
        }
        return array(
            'iri' => $iri,
            'label' => $label,
            'ontology' => self::stringOrEmpty($term['ontology_name'] ?? ''),
            'ontology_prefix' => self::stringOrEmpty($term['ontology_prefix'] ?? ''),
            'obo_id' => self::stringOrEmpty($term['obo_id'] ?? ''),
            'short_form' => self::stringOrEmpty($term['short_form'] ?? ''),
            'description' => self::stringOrEmpty($term['description'] ?? ''),
            'is_obsolete' => ($term['is_obsolete'] ?? false) === true,
        );
    }

    public static function normalizeTerms(array $terms): array
    {
        $normalized = array();
        foreach ($terms as $term) {
            if (!is_array($term)) {
                continue;
            }
            $term = self::normalizeTerm($term);
            if ($term !== null) {
                $normalized[] = $term;
            }
        }
        return $normalized;
    }

    /**
     * How well an ontology matches a search, or null if it does not match at all
     * An id or prefix starting with the query comes first, so "go" finds the Gene Ontology before the others
     */
    private static function matchRank(array $ontology, string $query): ?int
    {
        if (mb_stripos($ontology['id'], $query) === 0 || mb_stripos($ontology['prefix'], $query) === 0) {
            return 0;
        }
        if (mb_stripos($ontology['id'], $query) !== false
            || mb_stripos($ontology['prefix'], $query) !== false
            || mb_stripos($ontology['title'], $query) !== false
        ) {
            return 1;
        }
        return null;
    }

    /**
     * The defining ontology is the authoritative source of a term imported in several ontologies
     */
    private static function pickDefiningTerm(array $terms): array
    {
        $first = null;
        foreach ($terms as $term) {
            if (!is_array($term)) {
                continue;
            }
            if (($term['is_defining_ontology'] ?? false) === true) {
                return $term;
            }
            $first ??= $term;
        }
        return $first ?? array();
    }

    private function fetchOntologies(): array
    {
        $ontologies = array();
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $json = $this->getJson('/api/ontologies', array('page' => $page, 'size' => self::PAGE_SIZE), self::LIST_TIMEOUT);
            $list = $json['_embedded']['ontologies'] ?? array();
            foreach (is_array($list) ? $list : array() as $ontology) {
                if (!is_array($ontology)) {
                    continue;
                }
                $normalized = self::normalizeOntology($ontology);
                if ($normalized['id'] !== '') {
                    $ontologies[] = $normalized;
                }
            }
            $totalPages = (int) ($json['page']['totalPages'] ?? 1);
            if ($page + 1 >= $totalPages) {
                break;
            }
        }
        usort($ontologies, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
        return $ontologies;
    }

    /**
     * Serve from cache, or fetch and store, or fall back to an expired entry if the service cannot answer
     * @param callable(): array $fetcher
     */
    private function cached(string $kind, array $params, int $ttl, callable $fetcher): array
    {
        $key = OntologyCache::getKey($this->providerId, $this->baseUrl, $kind, $params);
        $fresh = $this->cache->get($key);
        if ($fresh !== null) {
            return $fresh;
        }
        try {
            $payload = $fetcher();
        } catch (ImproperActionException $e) {
            $stale = $this->cache->get($key, allowExpired: true);
            if ($stale !== null) {
                return $stale;
            }
            throw $e;
        }
        $this->cache->set($key, $this->providerId, $payload, $ttl);
        return $payload;
    }

    private function getJson(string $path, array $query = array(), int $timeout = self::REQUEST_TIMEOUT): array
    {
        // The sysadmin selects the provider. Paths start with /api/.
        /** @psalm-taint-escape ssrf */
        $url = $this->baseUrl . $path;
        try {
            $res = $this->client->get($url, array(
                'proxy' => $this->proxy,
                'timeout' => $timeout,
                'connect_timeout' => self::CONNECT_TIMEOUT,
                'verify' => $this->verifyTls,
                'headers' => array('Accept' => 'application/json'),
                'query' => $query,
            ));
        } catch (TransferException $e) {
            $code = $e->getCode();
            if ($code === 404) {
                throw new ImproperActionException(_('Not found on the ontology service.'), null, $e);
            }
            throw new ImproperActionException(sprintf(_('Error querying the ontology service: %s'), $this->baseUrl), null, $e);
        }
        try {
            $json = json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ImproperActionException(_('Invalid response from the ontology service.'), null, $e);
        }
        return is_array($json) ? $json : array();
    }

    // OLS returns some properties as a list of strings (description, labels...)
    private static function stringOrEmpty(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }
        if (!is_scalar($value) || $value === false) {
            return '';
        }
        return is_string($value) ? trim($value) : (string) $value;
    }
}
