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

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidMfaCodeException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Models\WebAuthnCredentials;
use PDO;
use Throwable;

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
            if (!self::isKeyEnrollmentAllowed($hasTotp, $hasKey, $totpProven)) {
                throw new InvalidWebAuthnResponseException();
            }
            $this->saveKey($key, '');
        });
    }

    /**
     * Fully logged in users can add keys freely: only serialize with the login enrollments
     *
     * @param VerifiedKey $key
     */
    public function addKey(array $key, string $name): void
    {
        $this->withLockedFactors(fn() => $this->saveKey($key, $name));
    }

    /**
     * Non locking check, to decide what to show: the enrollment itself checks again
     */
    public function canEnrollKeyAtLogin(bool $totpProven): bool
    {
        [$hasTotp, $hasKey] = $this->readFactors(lock: false);
        return self::isKeyEnrollmentAllowed($hasTotp, $hasKey, $totpProven);
    }

    /**
     * @param VerifiedKey $key
     */
    private function saveKey(array $key, string $name): int
    {
        return new WebAuthnCredentials($this->userid)->create($key['credentialId'], $key['publicKey'], $key['signCount'], $name);
    }

    private static function isKeyEnrollmentAllowed(bool $hasTotp, bool $hasKey, bool $totpProven): bool
    {
        return !$hasKey && (!$hasTotp || $totpProven);
    }

    /**
     * @return array{bool, bool} whether the user has TOTP, and a security key
     */
    private function readFactors(bool $lock): array
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        // when locking, the user row comes first so that every enrollment runs one after the other
        $req = $this->Db->prepare('SELECT mfa_secret FROM users WHERE userid = :userid' . $forUpdate);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        $hasTotp = !empty($req->fetchColumn());
        // a locking read sees the latest committed keys, a plain read could use an older snapshot
        $req = $this->Db->prepare('SELECT COUNT(id) FROM webauthn_credentials WHERE users_id = :userid' . $forUpdate);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        return array($hasTotp, (int) $req->fetchColumn() > 0);
    }

    /**
     * @param callable(bool, bool): mixed $fn receives whether the user has TOTP and a security key
     */
    private function withLockedFactors(callable $fn): void
    {
        // when called from a test, the transaction belongs to the test
        $ownTransaction = !$this->Db->inTransaction();
        if ($ownTransaction) {
            $this->Db->beginTransaction();
        }
        try {
            $fn(...$this->readFactors(lock: true));
            if ($ownTransaction) {
                $this->Db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction) {
                $this->Db->rollBack();
            }
            throw $e;
        }
    }
}
