<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\DatabaseErrorException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\ResourceNotFoundException;
use PDO;

use function _;
use function array_map;
use function base64_decode;
use function base64_encode;
use function is_string;
use function mb_substr;
use function random_bytes;
use function rtrim;
use function strtr;
use function trim;

/**
 * WebAuthn/FIDO2 credentials (security keys, passkeys) registered by a user as second factor
 */
final class WebAuthnCredentials
{
    private const int NAME_MAX_LENGTH = 255;

    // in bytes: the spec allows up to 64
    private const int USER_HANDLE_LENGTH = 32;

    private Db $Db;

    public function __construct(private readonly int $userid)
    {
        $this->Db = Db::getConnection();
    }

    /**
     * List the credentials, without the key material
     */
    public function readAll(): array
    {
        $sql = 'SELECT id, name, created_at, last_used_at
            FROM webauthn_credentials
            WHERE users_id = :userid
            ORDER BY created_at ASC';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);

        return $req->fetchAll();
    }

    /**
     * Credential ids are binary everywhere in this class, they are only encoded for storage
     *
     * @return array<string>
     */
    public function getCredentialIds(): array
    {
        $sql = 'SELECT credential_id FROM webauthn_credentials WHERE users_id = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);

        return array_map(
            fn(array $row): string => self::decodeId($row['credential_id']),
            $req->fetchAll(),
        );
    }

    public function hasAny(): bool
    {
        $sql = 'SELECT EXISTS(SELECT 1 FROM webauthn_credentials WHERE users_id = :userid)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);

        return (int) $req->fetchColumn() === 1;
    }

    /**
     * Look up a credential of this user only: a valid credential of someone else must not be accepted
     */
    public function readOneByCredentialId(string $credentialId): array
    {
        $sql = 'SELECT id, public_key, sign_count
            FROM webauthn_credentials
            WHERE users_id = :userid AND credential_id = :credential_id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':credential_id', self::encodeId($credentialId));
        $this->Db->execute($req);

        return $this->Db->fetch($req);
    }

    public function create(string $credentialId, string $publicKey, ?int $signCount, string $name): int
    {
        $sql = 'INSERT INTO webauthn_credentials (users_id, credential_id, public_key, sign_count, name)
            VALUES (:userid, :credential_id, :public_key, :sign_count, :name)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':credential_id', self::encodeId($credentialId));
        $req->bindValue(':public_key', $publicKey);
        $this->Db->bindNullableInt($req, ':sign_count', $signCount);
        $req->bindValue(':name', $this->normalizeName($name));
        try {
            $this->Db->execute($req);
        } catch (DatabaseErrorException $e) {
            // browsers exclude the keys already registered, so only a crafted response gets here:
            // refuse it like any other invalid response, which also counts as a failed attempt during login
            if ($e->getErrorCode() === Db::DUPLICATE_CONSTRAINT_ERROR) {
                throw new InvalidWebAuthnResponseException(_('This security key is already registered.'), previous: $e);
            }
            throw $e;
        }

        return $this->Db->lastInsertId();
    }

    /**
     * The user handle given to authenticators (user.id), as binary.
     * It is random rather than the userid: the spec asks for an opaque value that says nothing about the account.
     * It is created on first use and stays the same afterwards, so all the keys of a user share it.
     */
    public function getOrCreateUserHandle(): string
    {
        $handle = $this->readUserHandle();
        if ($handle !== null) {
            return $handle;
        }
        // if another request created one in the meantime, keep it
        $sql = 'INSERT INTO webauthn_user_handles (users_id, user_handle) VALUES (:userid, :user_handle)
            ON DUPLICATE KEY UPDATE users_id = users_id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':user_handle', self::encodeId(random_bytes(self::USER_HANDLE_LENGTH)));
        $this->Db->execute($req);

        return $this->readUserHandle() ?? throw new ResourceNotFoundException();
    }

    /**
     * @return ?string binary user handle, null if the user never started a registration
     */
    public function readUserHandle(): ?string
    {
        $sql = 'SELECT user_handle FROM webauthn_user_handles WHERE users_id = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        $handle = $req->fetchColumn();

        return is_string($handle) ? self::decodeId($handle) : null;
    }

    public function recordUse(int $id, ?int $signCount): void
    {
        $this->Db->transaction(function () use ($id, $signCount): void {
            // Recheck the latest counter and ownership after signature verification.
            // A zero affected-row count alone is ambiguous for counterless keys used twice in one second.
            $req = $this->Db->prepare('SELECT sign_count FROM webauthn_credentials
                WHERE id = :id AND users_id = :userid FOR UPDATE');
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
            $this->Db->execute($req);
            $previous = $req->fetchColumn();
            if ($previous === false || ((int) $previous > 0 && (int) $signCount <= (int) $previous)) {
                throw new InvalidWebAuthnResponseException();
            }
            $this->updateUsage($id, $signCount);
        });
    }

    public function destroy(int $id): void
    {
        $sql = 'DELETE FROM webauthn_credentials WHERE id = :id AND users_id = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        if ($req->rowCount() === 0) {
            throw new ResourceNotFoundException();
        }
    }

    public function destroyAll(): void
    {
        $sql = 'DELETE FROM webauthn_credentials WHERE users_id = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
    }

    private function updateUsage(int $id, ?int $signCount): void
    {
        $sql = 'UPDATE webauthn_credentials
            SET sign_count = COALESCE(:sign_count, sign_count), last_used_at = NOW()
            WHERE id = :id AND users_id = :userid';
        $req = $this->Db->prepare($sql);
        $this->Db->bindNullableInt($req, ':sign_count', $signCount);
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
    }

    private static function encodeId(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private static function decodeId(string $encoded): string
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }

    private function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return _('Security key');
        }
        return mb_substr($name, 0, self::NAME_MAX_LENGTH);
    }
}
