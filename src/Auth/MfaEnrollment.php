<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\AuditEvent\UserAttributeChanged;
use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Notifications\SecurityKeyChanged;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use PDO;

use function array_map;

/**
 * Save a new second factor of a user.
 * Eligibility is checked and the factor saved while the factors of the user are locked,
 * so a factor registered concurrently (in another session) cannot be missed by the check.
 *
 * @psalm-type VerifiedKey = array{credentialId: string, publicKey: string, signCount: ?int}
 */
final class MfaEnrollment
{
    private Db $Db;

    public function __construct(private readonly int $userid)
    {
        $this->Db = Db::getConnection();
    }

    /**
     * A TOTP secret generated during login can only be saved while the account has no second factor at all:
     * otherwise, someone who only knows the password could add their own factor
     */
    public function enrollTotpAtLogin(string $secret): void
    {
        $this->withLockedFactors(function (bool $hasTotp, bool $hasKey) use ($secret): void {
            if ($hasTotp || $hasKey) {
                throw new InvalidMfaCodeException();
            }
            $req = $this->Db->prepare('UPDATE users SET mfa_secret = :secret WHERE userid = :userid');
            $req->bindValue(':secret', $secret);
            $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
            $this->Db->execute($req);
        });
    }

    /**
     * Same rule for a security key registered during login, except that users with only TOTP can add a key once they proved their TOTP
     *
     * @param VerifiedKey $key
     */
    public function enrollKeyAtLogin(array $key, bool $totpProven): void
    {
        $this->withLockedFactors(function (bool $hasTotp, bool $hasKey) use ($key, $totpProven): void {
            if ($hasKey || ($hasTotp && !$totpProven)) {
                throw new InvalidWebAuthnResponseException();
            }
            $this->saveKey($key, '');
        });
    }

    /**
     * @param VerifiedKey $key
     */
    public function addKey(array $key, string $name, KeyChangeProof $proof): void
    {
        $this->withLockedFactors(function () use ($key, $name): void {
            $this->saveKey($key, $name);
        }, $proof);
    }

    public function removeKey(int $id, KeyChangeProof $proof): void
    {
        $this->withLockedFactors(function () use ($id): void {
            new WebAuthnCredentials($this->userid)->destroy($id);
            $this->keyChanged(false, $this->userid);
        }, $proof);
    }

    public function resetAll(int $actor): void
    {
        $this->withLockedFactors(function (bool $hasTotp, bool $hasKey) use ($actor): void {
            new Users($this->userid)->invalidateToken();
            if ($hasTotp) {
                $req = $this->Db->prepare('UPDATE users SET mfa_secret = NULL WHERE userid = :userid');
                $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
                $this->Db->execute($req);
            }
            if ($hasKey) {
                new WebAuthnCredentials($this->userid)->destroyAll();
                $this->keyChanged(false, $actor);
            }
        });
    }

    /**
     * @param VerifiedKey $key
     */
    private function saveKey(array $key, string $name): void
    {
        new WebAuthnCredentials($this->userid)->create($key['credentialId'], $key['publicKey'], $key['signCount'], $name);
        $this->keyChanged(true, $this->userid);
    }

    private function keyChanged(bool $added, int $actor): void
    {
        AuditLogs::create(new UserAttributeChanged(
            $actor,
            $this->userid,
            'WebAuthn credential',
            $added ? 'absent' : 'registered',
            $added ? 'registered' : 'removed',
        ));
        new SecurityKeyChanged(new Users($this->userid), $added)->create();
    }

    /**
     * @return array{bool, bool} whether the user has TOTP, and a security key
     */
    private function lockFactors(?KeyChangeProof $proof): array
    {
        // The user row comes first so that every enrollment runs one after the other
        $req = $this->Db->prepare('SELECT mfa_secret, auth_service FROM users WHERE userid = :userid FOR UPDATE');
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        $user = $this->Db->fetch($req);
        // a locking read sees the latest committed keys, a plain read could use an older snapshot
        $req = $this->Db->prepare('SELECT id FROM webauthn_credentials WHERE users_id = :userid FOR UPDATE');
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        $ids = array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
        $proof?->consume($this->userid, $user['mfa_secret'], $user['auth_service'], $ids);
        return array(!empty($user['mfa_secret']), $ids !== array());
    }

    /**
     * @param callable(bool, bool): mixed $fn receives whether the user has TOTP and a security key
     */
    private function withLockedFactors(callable $fn, ?KeyChangeProof $proof = null): void
    {
        $this->Db->transaction(fn() => $fn(...$this->lockFactors($proof)));
    }
}
