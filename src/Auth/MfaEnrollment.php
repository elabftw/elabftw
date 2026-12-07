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
use PDO;
use Throwable;

/**
 * Save a new second factor of a user.
 * Eligibility is checked and the factor saved while the factors of the user are locked,
 * so a factor registered concurrently (in another session) cannot be missed by the check.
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
     * @param callable(): void $save
     */
    public function enrollKeyAtLogin(callable $save, bool $totpProven): void
    {
        $this->withLockedFactors(function (bool $hasTotp, bool $hasKey) use ($save, $totpProven): void {
            if (!self::isKeyEnrollmentAllowed($hasTotp, $hasKey, $totpProven)) {
                throw new InvalidWebAuthnResponseException();
            }
            $save();
        });
    }

    /**
     * Fully logged in users can add keys freely: only serialize with the login enrollments
     *
     * @param callable(): void $save
     */
    public function addKey(callable $save): void
    {
        $this->withLockedFactors(static function () use ($save): void {
            $save();
        });
    }

    /**
     * Non locking check, to decide what to show: the enrollment itself checks again
     */
    public function canEnrollKeyAtLogin(bool $totpProven): bool
    {
        $req = $this->Db->prepare(
            'SELECT mfa_secret IS NOT NULL AS has_totp,
                EXISTS (SELECT 1 FROM webauthn_credentials WHERE users_id = :userid_creds) AS has_key
            FROM users WHERE userid = :userid',
        );
        $req->bindValue(':userid_creds', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        $row = $this->Db->fetch($req);

        return self::isKeyEnrollmentAllowed((int) $row['has_totp'] === 1, (int) $row['has_key'] === 1, $totpProven);
    }

    private static function isKeyEnrollmentAllowed(bool $hasTotp, bool $hasKey, bool $totpProven): bool
    {
        return !$hasKey && (!$hasTotp || $totpProven);
    }

    /**
     * @param callable(bool, bool): void $fn receives whether the user has TOTP and a security key
     */
    private function withLockedFactors(callable $fn): void
    {
        // when called from a test, the transaction belongs to the test
        $ownTransaction = !$this->Db->inTransaction();
        if ($ownTransaction) {
            $this->Db->beginTransaction();
        }
        try {
            // every enrollment locks the user row first, so they run one after the other
            $req = $this->Db->prepare('SELECT mfa_secret FROM users WHERE userid = :userid FOR UPDATE');
            $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
            $this->Db->execute($req);
            $user = $this->Db->fetch($req);

            // a locking read sees the latest committed keys, a plain read could use an older snapshot
            $req = $this->Db->prepare('SELECT COUNT(id) FROM webauthn_credentials WHERE users_id = :userid FOR UPDATE');
            $req->bindValue(':userid', $this->userid, PDO::PARAM_INT);
            $this->Db->execute($req);
            $hasKey = (int) $req->fetchColumn() > 0;

            $fn(!empty($user['mfa_secret']), $hasKey);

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
