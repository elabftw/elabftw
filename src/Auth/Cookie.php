<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Elabftw\Authentication;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Interfaces\AuthenticatorInterface;
use Override;
use PDO;

use function sprintf;

/**
 * Authenticate with the cookie
 */
final class Cookie implements AuthenticatorInterface
{
    private ?string $samlSession = null;

    public function __construct(private int $validityMinutes, private CookieToken $Token) {}

    public function getSamlSession(): ?string
    {
        return $this->samlSession;
    }

    #[Override]
    public function authenticate(): Authentication
    {
        $Db = Db::getConnection();
        // compare the hash of the provided token with the hash saved in SQL database
        $sql = sprintf(
            'SELECT users.userid, s.id AS saml_session
            FROM users LEFT JOIN saml_sessions AS s ON s.token_hash = users.token_hash
            WHERE users.token_hash = :token_hash AND (s.id IS NULL OR s.revoked = 0)
                AND users.token_created_at > NOW() - INTERVAL %d MINUTE LIMIT 1',
            $this->validityMinutes
        );
        $req = $Db->prepare($sql);
        $req->bindValue(':token_hash', $this->Token->getTokenHash(), PDO::PARAM_LOB);
        $Db->execute($req);
        $row = $req->fetch();
        if ($row === false) {
            throw new UnauthorizedException();
        }
        $this->samlSession = $row['saml_session'];
        return new Authentication((int) $row['userid'], AuthMethod::Cookie);
    }
}
