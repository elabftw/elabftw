<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\AuthMethod;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class SamlSessionTest extends TestCase
{
    use TestsUtilsTrait;

    private const string ISSUER = 'https://idp.session-test.example.org/';

    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testLoginPromotesPendingBindingAndAssociatesRememberMeToken(): void
    {
        $binding = $this->register();
        $session = new Session(new MockArraySessionStorage());
        $session->set(SamlSession::PENDING, $binding);
        $userid = $this->getRegularUserInTeam(1)->getUserid();
        new LoginHelper(new UserLoginContext($userid, 1, AuthMethod::Saml), $session, 60)->login(true);
        self::assertFalse($session->has(SamlSession::PENDING));
        self::assertSame($binding, $session->get(SamlSession::ACTIVE));
        self::assertFalse(SamlSession::invalidateIfRevoked($session));

        $req = $this->Db->prepare('SELECT s.id FROM saml_sessions s JOIN users u ON u.token_hash = s.token_hash WHERE u.userid = :id');
        $req->bindValue(':id', $userid);
        $this->Db->execute($req);
        self::assertSame($binding, $req->fetchColumn());

        SamlSession::revoke(1, self::ISSUER, 'alice', array('other', 'first'));
        self::assertTrue(SamlSession::invalidateIfRevoked($session));
        self::assertFalse($session->has('is_auth'));
    }

    public function testCookieRestoresBindingUntilRevocation(): void
    {
        $binding = $this->register();
        $userid = $this->getRegularUserInTeam(1)->getUserid();
        $token = CookieToken::fromScratch();
        SamlSession::remember($binding, $userid, $token);
        $cookie = new Cookie(60, $token);
        self::assertSame($userid, $cookie->authenticate()->userid);
        self::assertSame($binding, $cookie->getSamlSession());

        SamlSession::revoke(1, self::ISSUER, 'alice', array('first'));
        $this->expectException(UnauthorizedException::class);
        new Cookie(60, $token)->authenticate();
    }

    public function testRevocationDuringTeamSelectionStopsLogin(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set(SamlSession::PENDING, $this->register());
        SamlSession::revoke(1, self::ISSUER, 'alice', array('first'));
        $login = new LoginHelper(new UserLoginContext(1, 1, AuthMethod::Saml), $session, 60);
        $this->expectException(UnauthorizedException::class);
        $login->login();
    }

    public function testRevokedBindingCannotIssueNewToken(): void
    {
        $binding = $this->register();
        SamlSession::revoke(1, self::ISSUER, 'alice', array('first'));
        $this->expectException(UnauthorizedException::class);
        SamlSession::remember($binding, 1, CookieToken::fromScratch());
    }

    public function testActiveSessionRefreshesLastSeen(): void
    {
        $binding = $this->register();
        $req = $this->Db->prepare('UPDATE saml_sessions SET last_seen = NOW() - INTERVAL 2 DAY WHERE id = :id');
        $req->bindValue(':id', $binding);
        $this->Db->execute($req);
        self::assertTrue(SamlSession::isActive($binding));
        $req = $this->Db->prepare('SELECT last_seen > NOW() - INTERVAL 1 DAY FROM saml_sessions WHERE id = :id');
        $req->bindValue(':id', $binding);
        $this->Db->execute($req);
        self::assertSame(1, (int) $req->fetchColumn());
    }

    #[TestWith(array('', 'first'))]
    #[TestWith(array('alice', ''))]
    public function testIncompleteIdentityCannotBindOrRevoke(string $name, string $index): void
    {
        self::assertNull(SamlSession::register(1, self::ISSUER, $name, $index));
        $this->expectException(UnauthorizedException::class);
        SamlSession::revoke(1, self::ISSUER, $name, array($index));
    }

    private function register(): string
    {
        $binding = SamlSession::register(1, self::ISSUER, 'alice', 'first');
        self::assertNotNull($binding);
        return $binding;
    }
}
