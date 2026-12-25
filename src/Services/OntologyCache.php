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

use Elabftw\Elabftw\Db;
use JsonException;
use PDO;

use function hash;
use function is_array;
use function json_decode;
use function json_encode;
use function random_int;

/**
 * Instance-level cache for ontology lookups, shared by all users and teams
 * It is an optimization only: the label and IRI stored in the metadata remain the authoritative information
 * Expired entries are kept for a while so they can be served when the ontology service is unavailable
 * @final mocked in tests
 */
class OntologyCache
{
    // expired entries older than this are removed for good
    private const int STALE_RETENTION_DAYS = 30;

    // one write out of this number triggers the removal of old entries
    private const int PRUNE_PROBABILITY = 100;

    private Db $Db;

    public function __construct()
    {
        $this->Db = Db::getConnection();
    }

    /**
     * The key differentiates the provider, its URL, the kind of lookup and all its parameters (ontology, query, branch restriction...)
     * With the URL, an answer of the previous service that arrives after the URL was changed is never served for the new one
     */
    public static function getKey(int $providerId, string $baseUrl, string $kind, array $params): string
    {
        return hash('sha256', json_encode(array($providerId, $baseUrl, $kind, $params), JSON_THROW_ON_ERROR));
    }

    /**
     * Get a cached payload, or null if there is none. With $allowExpired, a stale entry is also returned.
     */
    public function get(string $key, bool $allowExpired = false): ?array
    {
        $sql = 'SELECT payload FROM ontology_cache WHERE cache_key = :key';
        if (!$allowExpired) {
            $sql .= ' AND expires_at > NOW()';
        }
        $req = $this->Db->prepare($sql);
        $req->bindValue(':key', $key);
        $this->Db->execute($req);
        $payload = $req->fetchColumn();
        if ($payload === false) {
            return null;
        }
        try {
            $decoded = json_decode((string) $payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        return is_array($decoded) ? $decoded : null;
    }

    public function set(string $key, int $providerId, array $payload, int $ttlSeconds): void
    {
        // nothing can be written while impersonating a user: the lookup must still work, without being cached
        if ($this->Db->isReadOnly()) {
            return;
        }
        $sql = 'INSERT INTO ontology_cache (cache_key, provider_id, payload, expires_at)
            VALUES (:key, :provider_id, :payload, DATE_ADD(NOW(), INTERVAL :ttl SECOND))
            ON DUPLICATE KEY UPDATE provider_id = VALUES(provider_id), payload = VALUES(payload),
            created_at = NOW(), expires_at = VALUES(expires_at)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':key', $key);
        $req->bindValue(':provider_id', $providerId, PDO::PARAM_INT);
        $req->bindValue(':payload', json_encode($payload, JSON_THROW_ON_ERROR));
        $req->bindValue(':ttl', $ttlSeconds, PDO::PARAM_INT);
        $this->Db->execute($req);

        if (random_int(1, self::PRUNE_PROBABILITY) === 1) {
            $this->prune();
        }
    }

    public function clearProvider(int $providerId): bool
    {
        $req = $this->Db->prepare('DELETE FROM ontology_cache WHERE provider_id = :provider_id');
        $req->bindValue(':provider_id', $providerId, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    public function prune(): bool
    {
        $req = $this->Db->prepare('DELETE FROM ontology_cache WHERE expires_at < DATE_SUB(NOW(), INTERVAL :days DAY)');
        $req->bindValue(':days', self::STALE_RETENTION_DAYS, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }
}
