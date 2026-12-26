<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Elabftw\Db;
use Elabftw\Elabftw\Env;
use Elabftw\Exceptions\UnauthorizedException;
use PDO;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function bin2hex;
use function hash_hmac;
use function in_array;
use function random_bytes;
use function serialize;

/**
 * An opaque handle survives PHP session rotation and remember-me login. No PHP
 * session IDs, NameIDs or SessionIndexes need to be persisted in the database.
 */
final class SamlSession
{
    public const string ACTIVE = 'saml_session';

    public const string PENDING = 'pending_saml_session';

    public static function register(int $idpId, string $issuer, ?string $nameId, ?string $index): ?string
    {
        if ($nameId === null || $nameId === '' || $index === null || $index === '') {
            return null;
        }

        $Db = Db::getConnection();
        // Bound cleanup work per login. Never drop a binding while its token can restore it.
        $Db->q('DELETE FROM saml_sessions WHERE last_seen < NOW() - INTERVAL 90 DAY
            AND (token_hash IS NULL OR NOT EXISTS (SELECT 1 FROM users WHERE users.token_hash = saml_sessions.token_hash))
            LIMIT 100');

        $id = bin2hex(random_bytes(16));
        $req = $Db->prepare('INSERT INTO saml_sessions (id, binding_hash) VALUES (:id, :binding)');
        $req->bindValue(':id', $id);
        $req->bindValue(':binding', self::binding($idpId, $issuer, $nameId, $index), PDO::PARAM_LOB);
        $Db->execute($req);
        return $id;
    }

    // Do not issue a persistent token if the IdP logged out during login.
    public static function remember(string $id, int $userid, CookieToken $token): void
    {
        $Db = Db::getConnection();
        $req = $Db->prepare('UPDATE users AS u JOIN saml_sessions AS s ON s.id = :id
            SET u.token_hash = :user_token, u.token_created_at = NOW(), s.token_hash = :session_token
            WHERE u.userid = :userid AND s.revoked = 0');
        $req->bindValue(':id', $id);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $req->bindValue(':user_token', $token->getTokenHash(), PDO::PARAM_LOB);
        $req->bindValue(':session_token', $token->getTokenHash(), PDO::PARAM_LOB);
        $Db->execute($req);
        if ($req->rowCount() === 0) {
            throw new UnauthorizedException();
        }
    }

    // Both session entry points check the shared record before trusting is_auth.
    public static function invalidateIfRevoked(SessionInterface $session): bool
    {
        foreach (array(self::ACTIVE, self::PENDING) as $key) {
            $id = $session->get($key);
            if ($id !== null && !self::isActive($id)) {
                $session->invalidate();
                return true;
            }
        }
        return false;
    }

    /** @param string[] $indexes */
    public static function revoke(int $idpId, string $issuer, string $nameId, array $indexes): void
    {
        if ($nameId === '' || !$indexes || in_array('', $indexes, true)) {
            throw new UnauthorizedException('SAML logout requires NameID and SessionIndex.');
        }

        // Match the exact persistent token. A newer login may have replaced it.
        $Db = Db::getConnection();
        $req = $Db->prepare('UPDATE saml_sessions AS s LEFT JOIN users AS u ON u.token_hash = s.token_hash
            SET s.revoked = 1, u.token_hash = NULL, u.token_created_at = NULL
            WHERE s.binding_hash = :binding AND s.revoked = 0');
        foreach ($indexes as $index) {
            $req->bindValue(':binding', self::binding($idpId, $issuer, $nameId, $index), PDO::PARAM_LOB);
            $Db->execute($req);
        }
    }

    private static function isActive(string $id): bool
    {
        $Db = Db::getConnection();
        $req = $Db->prepare('SELECT last_seen < NOW() - INTERVAL 1 DAY FROM saml_sessions WHERE id = :id AND revoked = 0');
        $req->bindValue(':id', $id);
        $Db->execute($req);
        $stale = $req->fetchColumn();
        if ($stale === false) {
            return false;
        }
        if ($stale) {
            $req = $Db->prepare('UPDATE saml_sessions SET last_seen = NOW() WHERE id = :id');
            $req->bindValue(':id', $id);
            $Db->execute($req);
        }
        return true;
    }

    private static function binding(int $idpId, string $issuer, string $nameId, string $index): string
    {
        return hash_hmac('sha256', serialize(array($idpId, $issuer, $nameId, $index)), Env::asString('SECRET_KEY'), true);
    }
}
