<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use DateTimeImmutable;
use Elabftw\Auth\CookieToken;
use Elabftw\Auth\LogoutCleanup;
use Elabftw\Auth\Saml;
use Elabftw\Auth\SamlLogout;
use Elabftw\Auth\SamlSession;
use Elabftw\Enums\Action;
use Elabftw\Enums\AuditCategory;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\SamlBinding;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Config;
use Elabftw\Models\Idps;
use Elabftw\Models\IdpsCerts;
use Elabftw\Models\IdpsEndpoints;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\SamlTestsTrait;
use Elabftw\Traits\TestsUtilsTrait;
use GuzzleHttp\Client;
use OneLogin\Saml2\Utils;
use OpenSSLAsymmetricKey;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function array_change_key_case;
use function base64_encode;
use function bin2hex;
use function count;
use function dirname;
use function explode;
use function fclose;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function fsockopen;
use function glob;
use function gmdate;
use function gzdeflate;
use function http_build_query;
use function implode;
use function mkdir;
use function openssl_sign;
use function preg_match;
use function proc_open;
use function proc_terminate;
use function random_bytes;
use function serialize;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function stream_socket_get_name;
use function stream_socket_server;
use function sys_get_temp_dir;
use function time;
use function unlink;
use function urlencode;
use function usleep;

use const OPENSSL_ALGO_SHA256;

/**
 * Send real HTTP requests to logout.php, through init.inc.php, and look at the responses and at the session files
 *
 * The pages are served by the PHP built-in web server with a session directory of their own,
 * so the number of session files a request creates can be counted.
 * See the SAML Single Logout redirect loop that filled /run/elabftw/sessions.
 */
final class LogoutEndpointTest extends TestCase
{
    use SamlTestsTrait;
    use TestsUtilsTrait;

    private const string IDP_SLO_URL = 'https://idp.logout-test.example.org/slo';

    private const string IDP_ENTITY_ID = 'https://idp.logout-test.example.org/';

    // a second IdP, without SLO endpoint
    private const string OTHER_IDP_ENTITY_ID = 'https://other-idp.logout-test.example.org/';

    private const string NAME_ID = 'toto@example.com';

    private const string NAME_ID_FORMAT = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';

    private const string NEED_AUTH_LOCATION = '/app/logout.php?keep_redirect=1';

    /** @var resource|false */
    private static $server = false;

    private static string $baseUrl;

    private static string $workDir;

    private static string $sessionDir;

    private static array $configBackup = array();

    private static array $disabledIdps = array();

    private static int $idpId;

    private static int $otherIdpId;

    private static int $userid;

    private static OpenSSLAsymmetricKey $idpKey;

    /** @var list<string> */
    private array $bindings = array();

    public static function setUpBeforeClass(): void
    {
        self::$workDir = sprintf('%s/elabftw-logout-test-%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        self::$sessionDir = self::$workDir . '/sessions';
        mkdir(self::$sessionDir, 0o700, true);

        // find a free port
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Could not find a free port');
        }
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        self::$baseUrl = 'http://' . $address;

        self::configureSaml();

        self::$server = proc_open(
            array(
                PHP_BINARY,
                '-d', 'session.save_handler=files',
                '-d', 'session.save_path=' . self::$sessionDir,
                '-d', 'session.use_strict_mode=1',
                '-d', 'session.gc_probability=0',
                '-d', 'display_errors=0',
                '-d', 'log_errors=1',
                '-d', 'error_log=' . self::$workDir . '/php-errors.log',
                '-S', $address,
                '-t', dirname(__DIR__, 3) . '/web',
            ),
            array(
                0 => array('pipe', 'r'),
                1 => array('file', self::$workDir . '/server.log', 'a'),
                2 => array('file', self::$workDir . '/server.log', 'a'),
            ),
            $pipes,
        );
        [$host, $port] = explode(':', $address);
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen($host, (int) $port);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('The PHP built-in server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== false) {
            proc_terminate(self::$server);
        }
        $Db = Db::getConnection();
        foreach (array(self::$idpId ?? 0, self::$otherIdpId ?? 0) as $idpId) {
            $req = $Db->prepare('DELETE FROM idps WHERE id = :id');
            $req->bindValue(':id', $idpId, PDO::PARAM_INT);
            $Db->execute($req);
        }
        foreach (self::$disabledIdps as $idpId) {
            $req = $Db->prepare('UPDATE idps SET enabled = 1 WHERE id = :id');
            $req->bindValue(':id', $idpId, PDO::PARAM_INT);
            $Db->execute($req);
        }
        if (self::$configBackup) {
            Config::getConfig()->patch(Action::Update, self::$configBackup);
        }
        foreach (glob(self::$sessionDir . '/*') ?: array() as $file) {
            unlink($file);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->bindings as $id) {
            $Db = Db::getConnection();
            $req = $Db->prepare('DELETE FROM saml_sessions WHERE id = :id');
            $req->bindValue(':id', $id);
            $Db->execute($req);
        }
        parent::tearDown();
    }

    public function testUnsupportedSloPostIsRefusedWithoutCreatingSessions(): void
    {
        $before = $this->countSessions();
        // what a browser auto-submitting the HTTP-POST binding form of the IdP sends, over and over, without cookies
        for ($i = 0; $i < 3; $i++) {
            $response = $this->request('POST', '/app/logout.php?sls', array(), array(
                'SAMLRequest' => base64_encode('<samlp:LogoutRequest/>'),
                'RelayState' => 'https://elab.example.org/',
            ), array('Referer' => self::IDP_ENTITY_ID));
            $this->assertRejected($response, 405);
            $this->assertSame(array('GET'), $response['headers']['allow'] ?? null);
            $this->assertStringContainsString('HTTP-Redirect', $response['body']);
        }
        $this->assertSame($before, $this->countSessions());
    }

    public function testUnsupportedSloPostKeepsAnExistingSession(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $sessionFile = $this->getSessionFile($sessionId);
        $content = file_get_contents($sessionFile);
        $cookies = $this->getAuthCookies($sessionId, self::$idpId);

        $response = $this->request('POST', '/app/logout.php?sls', $cookies, array('SAMLRequest' => 'abc'));
        $this->assertRejected($response, 405);
        $this->assertSame($content, file_get_contents($sessionFile));
        $this->assertSessionIsValid($sessionId);
    }

    #[DataProvider('malformedQueries')]
    public function testMalformedSloRequestIsRefusedWithoutCreatingSessions(string $query): void
    {
        $before = $this->countSessions();
        $response = $this->request('GET', '/app/logout.php?' . $query);
        $this->assertRejected($response, 400);
        $this->assertSame($before, $this->countSessions());

        // and it doesn't log out a user either
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request('GET', '/app/logout.php?' . $query, $this->getAuthCookies($sessionId, self::$idpId));
        $this->assertRejected($response, 400);
        $this->assertSessionIsValid($sessionId);
    }

    public static function invalidSamlMessages(): array
    {
        return array(
            'not base64' => array('SAMLRequest', '%%%not-base64%%%', 400),
            'not deflated xml' => array('SAMLRequest', base64_encode('garbage'), 400),
            'not a logout request' => array('SAMLRequest', base64_encode((string) gzdeflate('<foo/>')), 403),
            'logout response garbage' => array('SAMLResponse', base64_encode('garbage'), 400),
            'unknown issuer' => array('SAMLRequest', self::getLogoutRequest('https://unknown-idp.example.org/'), 400),
        );
    }

    #[DataProvider('invalidSamlMessages')]
    public function testInvalidSamlMessageIsTerminal(string $param, string $message, int $expectedStatus): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&' . http_build_query(array($param => $message, 'RelayState' => 'https://evil.example.org/')),
            $this->getAuthCookies($sessionId, self::$idpId),
        );
        $this->assertRejected($response, $expectedStatus);
        $this->assertSessionIsValid($sessionId);
    }

    public function testLogoutRequestFromAnotherIdpIsRefused(): void
    {
        // the user logged in with the first IdP, the second one cannot log them out
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&SAMLRequest=' . urlencode(self::getLogoutRequest(self::OTHER_IDP_ENTITY_ID)),
            $this->getAuthCookies($sessionId, self::$idpId),
        );
        $this->assertSame(403, $response['status']);
        $this->assertArrayNotHasKey('location', $response['headers']);
        $this->assertSessionIsValid($sessionId);
    }

    // Exercise php-saml in this process so we can also assert which cleanup callbacks ran.
    #[TestWith(array(true))]
    #[TestWith(array(false))]
    public function testSignedLogoutOnlyCleansUpTheMatchingBrowser(bool $matches): void
    {
        $target = $this->registerSession();
        $browser = $matches ? $target : $this->registerSession(index: '_other');
        $session = new Session(new MockArraySessionStorage());
        $session->set(SamlSession::ACTIVE, $browser);
        $url = $this->handleLogout(self::signedLogout(), $session, $matches ? array('audit', 'clear') : array());
        $this->assertStringStartsWith(self::IDP_SLO_URL . '?SAMLResponse=', $url ?? '');
        $this->assertFalse(SamlSession::isActive($target));
        $this->assertSame(!$matches, $session->has(SamlSession::ACTIVE));
    }

    #[TestWith(array(true))]
    #[TestWith(array(false))]
    public function testSignedLogoutOfLegacyBrowser(bool $sameIdp): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('is_auth', 1);
        $cookies = $this->getAuthCookies($session->getId(), $sameIdp ? self::$idpId : self::$otherIdpId);
        $this->handleLogout(self::signedLogout(), $session, $sameIdp ? array('token', 'audit', 'clear') : array(), $cookies);
        $this->assertSame(!$sameIdp, $session->has('is_auth'));
    }

    #[DataProvider('logoutResponseStatuses')]
    public function testLogoutResponseCleansUpExactlyOnce(string $status): void
    {
        $uri = '/app/logout.php?sls&SAMLResponse=' . urlencode(self::getLogoutResponse(self::IDP_ENTITY_ID, $status));
        $session = new Session(new MockArraySessionStorage());
        $this->assertNull($this->handleLogout($uri, $session, array('token', 'audit', 'clear')));
    }

    public function testTamperedLogoutDoesNotRunCleanup(): void
    {
        $uri = str_replace('RelayState=state', 'RelayState=changed', self::signedLogout());
        $this->expectException(ImproperActionException::class);
        $this->handleLogout($uri, new Session(new MockArraySessionStorage()), array());
    }

    public function testUnsignedLogoutCannotEndAnotherSessionAtTheSameIdp(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('is_auth', 1);
        $cookies = $this->getAuthCookies($session->getId(), self::$idpId, '_other');
        $uri = '/app/logout.php?sls&SAMLRequest=' . urlencode(self::getLogoutRequest(self::IDP_ENTITY_ID));
        $this->expectException(UnauthorizedException::class);
        $this->handleLogout($uri, $session, array(), $cookies);
    }

    public function testUnindexedLogoutRequiresBrowserIdentity(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->handleLogout(self::signedLogout(false), new Session(new MockArraySessionStorage()), array());
    }

    public function testSignedLogoutWithoutCookiesRevokesOnlyMatchingSessions(): void
    {
        $session = $this->createAuthenticatedSession($this->registerSession());
        $others = array(
            $this->registerSession(self::$otherIdpId, self::OTHER_IDP_ENTITY_ID),
            $this->registerSession(nameId: 'other@example.com'),
            $this->registerSession(index: '_another-index'),
        );

        $response = $this->request('GET', self::signedLogout());
        $this->assertIdpResponse($response);

        $denied = $this->request('GET', '/experiments.php', array('PHPSESSID' => $session));
        $this->assertSame(array('1'), $denied['headers']['x-elab-need-auth'] ?? null);
        $this->assertFileDoesNotExist($this->getSessionFile($session));
        foreach ($others as $binding) {
            $this->assertSessionIsValid($this->createAuthenticatedSession($binding));
        }
    }

    public function testSignedLogoutIgnoresUnrelatedBrowserCookies(): void
    {
        $target = $this->registerSession();
        $other = $this->registerSession(self::$otherIdpId, self::OTHER_IDP_ENTITY_ID);
        $session = $this->createAuthenticatedSession($target);
        $browser = $this->createAuthenticatedSession($other);
        $response = $this->request('GET', self::signedLogout(), $this->getAuthCookies($browser, self::$otherIdpId));
        $this->assertSame(302, $response['status']);
        $this->assertCookieIsNotDeleted('saml_token', $response);
        $this->assertSessionIsValid($browser);
        $this->assertSame(401, $this->request('GET', '/app/controllers/HeartBeat.php', array('PHPSESSID' => $session))['status']);
    }

    public function testUnsignedOrTamperedRequestCannotRevokeAnotherSession(): void
    {
        $session = $this->createAuthenticatedSession($this->registerSession());
        $unsigned = '/app/logout.php?sls&SAMLRequest=' . urlencode(self::getLogoutRequest(self::IDP_ENTITY_ID));
        $this->assertSame(403, $this->request('GET', $unsigned)['status']);
        $tampered = str_replace('RelayState=state', 'RelayState=changed', self::signedLogout());
        $this->assertSame(400, $this->request('GET', $tampered)['status']);
        $this->assertSessionIsValid($session);
    }

    #[TestWith(array(AuthMethod::Saml))]
    #[TestWith(array(AuthMethod::Local))] // A later password login in another browser.
    public function testSignedLogoutWithoutCookiesAfterTeamSwitch(AuthMethod $lastLogin): void
    {
        $Db = Db::getConnection();
        $userid = $this->getUserid();
        $before = $Db->fetch($Db->q(sprintf('SELECT u.auth_service, u.last_login, u.last_seen_version, ut.is_admin, ut.is_archived
            FROM users u LEFT JOIN users2teams ut ON ut.users_id = u.userid AND ut.teams_id = 2
            WHERE u.userid = %d', $userid)));
        try {
            $this->setTeamMembership($userid, 2);
            $Db->q(sprintf('UPDATE users SET auth_service = %d WHERE userid = %d', $lastLogin->value, $userid));
            $csrf = bin2hex(random_bytes(16));
            $session = $this->createAuthenticatedSession($this->registerSession(), $csrf);
            $cookies = array('PHPSESSID' => $session);
            $headers = array('X-Forwarded-Proto' => 'https');
            $switch = $this->request('GET', '/login.php?switch_team=1', $cookies, null, $headers);
            $this->assertSame(200, $switch['status'], $switch['body']);

            $login = $this->request('POST', '/app/controllers/LoginController.php', $cookies, array(
                'auth_type' => 'team',
                'selected_team' => '2',
                'csrf' => $csrf,
            ), $headers);
            $this->assertSame(array('/index.php'), $login['headers']['location'] ?? null, $login['body']);
            $rotated = $this->getSessionId($login);
            $this->assertNotSame($session, $rotated);
            $this->assertSessionIsValid($rotated);
            $this->assertStringContainsString('s:4:"team";i:2;', (string) file_get_contents($this->getSessionFile($rotated)));

            $this->assertIdpResponse($this->request('GET', self::signedLogout()));
            $heartbeat = $this->request('GET', '/app/controllers/HeartBeat.php', array('PHPSESSID' => $rotated));
            $this->assertSame(401, $heartbeat['status']);
        } finally {
            if ($before['is_admin'] === null) {
                $Db->q(sprintf('DELETE FROM users2teams WHERE users_id = %d AND teams_id = 2', $userid));
            } else {
                $this->setTeamMembership($userid, 2, (int) $before['is_admin'], (int) $before['is_archived']);
            }
            $req = $Db->prepare('UPDATE users SET auth_service = :auth, last_login = :last, last_seen_version = :version WHERE userid = :id');
            $req->bindValue(':auth', $before['auth_service']);
            $req->bindValue(':last', $before['last_login']);
            $req->bindValue(':version', $before['last_seen_version']);
            $req->bindValue(':id', $userid, PDO::PARAM_INT);
            $Db->execute($req);
        }
    }

    public function testCookieRestoredSessionAndRememberMeTokenAreRevoked(): void
    {
        $userid = $this->getUserid();
        $target = $this->registerSession();
        $token = CookieToken::fromScratch();
        $Db = Db::getConnection();
        $req = $Db->prepare('SELECT token_hash, token_created_at FROM users WHERE userid = :id');
        $req->bindValue(':id', $userid, PDO::PARAM_INT);
        $Db->execute($req);
        $before = $Db->fetch($req);
        try {
            SamlSession::remember($target, $userid, $token);
            $cookies = array('token' => $token->getToken(), 'token_team' => '1');
            $login = $this->request('GET', '/experiments.php', $cookies);
            $this->assertSame(200, $login['status']);
            $sessionId = $this->getSessionId($login);
            $this->assertSessionIsValid($sessionId);
            $this->assertSame(302, $this->request('GET', self::signedLogout())['status']);
            $heartbeat = $this->request('GET', '/app/controllers/HeartBeat.php', array('PHPSESSID' => $sessionId));
            $this->assertSame(401, $heartbeat['status']);
            $retry = $this->request('GET', '/experiments.php', $cookies);
            $this->assertSame(array('1'), $retry['headers']['x-elab-need-auth'] ?? null);
        } finally {
            $this->restoreToken($userid, $before);
        }
    }

    public function testSignedRequestWithoutIndexIsLimitedToMatchingBrowser(): void
    {
        $binding = $this->registerSession();
        $other = $this->createAuthenticatedSession($binding);
        $this->assertSame(403, $this->request('GET', self::signedLogout(false))['status']);
        $browser = $this->createAuthenticatedSession();
        $response = $this->request('GET', self::signedLogout(false), $this->getAuthCookies($browser, self::$idpId));
        $this->assertSame(302, $response['status']);
        $this->assertSessionIsDestroyed($browser, $response);
        $this->assertSessionIsValid($other);
    }

    public function testMalformedCookieDoesNotPreventLocalLogout(): void
    {
        foreach (array('/app/logout.php', '/app/logout.php?keep_redirect=1') as $url) {
            $id = $this->createAuthenticatedSession();
            $response = $this->request('GET', $url, array('PHPSESSID' => $id, 'saml_token[x]' => 'bad'));
            $this->assertLocalLogout($id, $response);
            $this->assertCookieIsDeleted('saml_token', $response);
        }
    }

    public function testMalformedCookieOnUnsignedRequestDoesNotDestroySession(): void
    {
        $id = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&SAMLRequest=' . urlencode(self::getLogoutRequest(self::IDP_ENTITY_ID)),
            array('PHPSESSID' => $id, 'saml_token[x]' => 'bad'),
        );
        $this->assertSame(400, $response['status']);
        $this->assertArrayNotHasKey('location', $response['headers']);
        $this->assertSessionIsValid($id);
    }

    public function testLoginPageIssuesUsableCsrfTokenAfterRemoteLogout(): void
    {
        $old = bin2hex(random_bytes(16));
        $session = $this->createAuthenticatedSession($this->registerSession(), $old);
        $this->assertIdpResponse($this->request('GET', self::signedLogout()));

        $login = $this->request('GET', '/login.php', array('PHPSESSID' => $session), null, array('X-Forwarded-Proto' => 'https'));
        $this->assertSame(200, $login['status'], $login['body']);
        if (preg_match("/name='csrf-token' content='([^']+)'/", $login['body'], $matches) !== 1) {
            $this->fail('Missing CSRF token on the login page.');
        }
        $this->assertNotSame($old, $matches[1]);
        $fresh = $this->getSessionId($login);
        $this->assertNotSame($session, $fresh);
        $response = $this->request('POST', '/app/logout.php', array('PHPSESSID' => $fresh), array('csrf' => $matches[1]));
        $this->assertLocalLogout($fresh, $response);
    }

    #[TestWith(array(false))]
    #[TestWith(array(true))]
    public function testSignedLogoutAuditsActorAndPreservesNewerToken(bool $impersonating): void
    {
        $Db = Db::getConnection();
        $actor = $impersonating ? 1 : $this->getUserid();
        $binding = $this->registerSession();
        $browser = $this->createAuthenticatedSession($binding, impersonator: $impersonating ? $actor : null);
        $before = $Db->fetch($Db->q(sprintf('SELECT token_hash, token_created_at FROM users WHERE userid = %d', $actor)));
        try {
            SamlSession::remember($binding, $actor, CookieToken::fromScratch());
            $newer = CookieToken::fromScratch();
            SamlSession::remember($this->registerSession(index: '_newer'), $actor, $newer);
            $last = (int) $Db->q('SELECT MAX(id) FROM audit_logs')->fetchColumn();

            $response = $this->request('GET', self::signedLogout(), array('PHPSESSID' => $browser));
            $this->assertIdpResponse($response);
            $this->assertSessionIsDestroyed($browser, $response);
            $this->assertSame($newer->getTokenHash(), $Db->q(sprintf('SELECT token_hash FROM users WHERE userid = %d', $actor))->fetchColumn());

            $events = $Db->q(sprintf(
                'SELECT category, requester_userid, target_userid FROM audit_logs
                WHERE id > %d AND requester_userid = %d AND category IN (%d, %d) ORDER BY id',
                $last,
                $actor,
                AuditCategory::Logout->value,
                AuditCategory::ImpersonationStopped->value
            ))->fetchAll(PDO::FETCH_NUM);
            $expected = array();
            if ($impersonating) {
                $expected[] = array(AuditCategory::ImpersonationStopped->value, $actor, $this->getUserid());
            }
            $expected[] = array(AuditCategory::Logout->value, $actor, $actor);
            $this->assertSame($expected, $events);
        } finally {
            $this->restoreToken($actor, $before);
        }
    }

    public function testSignedLogoutClearsMatchingBrowserAndOtherCopies(): void
    {
        $browser = $this->createAuthenticatedSession($this->registerSession());
        $other = $this->createAuthenticatedSession($this->registerSession());
        $response = $this->request('GET', self::signedLogout(), $this->getAuthCookies($browser, self::$idpId));
        $this->assertSame(302, $response['status']);
        $this->assertSessionIsDestroyed($browser, $response);
        $this->assertCookieIsDeleted('saml_token', $response);
        $this->assertSame(401, $this->request('GET', '/app/controllers/HeartBeat.php', array('PHPSESSID' => $other))['status']);
    }

    public function testValidLogoutRequestLogsOutAndAnswersTheIdp(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&' . http_build_query(array('SAMLRequest' => self::getLogoutRequest(self::IDP_ENTITY_ID), 'RelayState' => 'state')),
            $this->getAuthCookies($sessionId, self::$idpId),
        );
        $this->assertIdpResponse($response);
        $this->assertSessionIsDestroyed($sessionId, $response);
    }

    public function testValidLogoutRequestFromIdpWithoutSloUrlDoesNotFollowRelayState(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&' . http_build_query(array(
                'SAMLRequest' => self::getLogoutRequest(self::OTHER_IDP_ENTITY_ID),
                'RelayState' => 'https://evil.example.org/',
            )),
            $this->getAuthCookies($sessionId, self::$otherIdpId),
        );
        $this->assertLocalLogout($sessionId, $response);
    }

    public static function logoutResponseStatuses(): array
    {
        return array(
            'success' => array('urn:oasis:names:tc:SAML:2.0:status:Success'),
            // the IdP could not log the user out, the local session is destroyed anyway
            'not success' => array('urn:oasis:names:tc:SAML:2.0:status:Responder'),
        );
    }

    #[DataProvider('logoutResponseStatuses')]
    public function testValidLogoutResponseLogsOut(string $status): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request(
            'GET',
            '/app/logout.php?sls&SAMLResponse=' . urlencode(self::getLogoutResponse(self::IDP_ENTITY_ID, $status)),
            $this->getAuthCookies($sessionId, self::$idpId),
        );
        $this->assertLocalLogout($sessionId, $response);
    }

    public function testLogoutAfterAuthFailureDoesNotStartSamlLogout(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $cookies = $this->getAuthCookies($sessionId, self::$idpId);
        $cookies['elab_redirect'] = '/experiments.php';
        $response = $this->request('GET', self::NEED_AUTH_LOCATION, $cookies);
        $this->assertLocalLogout($sessionId, $response);
        $this->assertCookieIsDeleted('saml_token', $response);
        // the user is sent back where they were once logged in again
        $this->assertCookieIsNotDeleted('elab_redirect', $response);
    }

    public function testUserLogoutStartsSamlLogout(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request('GET', '/app/logout.php', $this->getAuthCookies($sessionId, self::$idpId));
        $this->assertSame(302, $response['status']);
        $this->assertStringStartsWith(self::IDP_SLO_URL . '?SAMLRequest=', $response['headers']['location'][0] ?? '');
        $this->assertSessionIsDestroyed($sessionId, $response);
        $this->assertCookieIsDeleted('saml_token', $response);
    }

    public function testUserLogoutWithIdpWithoutSloIsLocal(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request('GET', '/app/logout.php', $this->getAuthCookies($sessionId, self::$otherIdpId));
        $this->assertLocalLogout($sessionId, $response);
    }

    public function testRegularLogout(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request('GET', '/app/logout.php', array('PHPSESSID' => $sessionId, 'elab_redirect' => '/experiments.php'));
        $this->assertLocalLogout($sessionId, $response);
        $this->assertCookieIsDeleted('elab_redirect', $response);
    }

    public function testExternalAuthLogout(): void
    {
        $Db = Db::getConnection();
        $userid = $this->getUserid();
        $original = $Db->prepare('SELECT auth_service FROM users WHERE userid = :userid');
        $original->bindValue(':userid', $userid, PDO::PARAM_INT);
        $Db->execute($original);
        $authService = $original->fetchColumn();
        $req = $Db->prepare('UPDATE users SET auth_service = :auth WHERE userid = :userid');
        $req->bindValue(':auth', AuthMethod::External->value, PDO::PARAM_INT);
        $req->bindValue(':userid', $userid, PDO::PARAM_INT);
        $Db->execute($req);
        Config::getConfig()->patch(Action::Update, array('logout_url' => 'https://sso.example.org/logout'));
        try {
            $sessionId = $this->createAuthenticatedSession();
            $response = $this->request('GET', '/app/logout.php', array('PHPSESSID' => $sessionId));
            $this->assertSame(302, $response['status']);
            $this->assertSame(array('https://sso.example.org/logout'), $response['headers']['location']);
            $this->assertSessionIsDestroyed($sessionId, $response);
        } finally {
            $req->bindValue(':auth', $authService, PDO::PARAM_INT);
            $Db->execute($req);
        }
    }

    public function testExpiredSessionIsSentToLoginThroughLocalLogout(): void
    {
        $before = $this->countSessions();
        $response = $this->request('GET', '/experiments.php?mode=view&id=1', array('PHPSESSID' => 'expiredsession1234567890abcdef'));
        $this->assertSame(302, $response['status']);
        $this->assertSame(array(self::NEED_AUTH_LOCATION), $response['headers']['location']);
        $this->assertSame(array('1'), $response['headers']['x-elab-need-auth'] ?? null);
        $this->assertStringContainsString(
            'elab_redirect=' . urlencode('/experiments.php?mode=view&id=1'),
            implode("\n", $response['headers']['set-cookie'] ?? array()),
        );
        // this one is not refused early: it creates a session, as before
        $this->assertGreaterThan($before, $this->countSessions());

        // the logout page that follows keeps the redirect cookie and sends to the login page
        $response = $this->request('GET', self::NEED_AUTH_LOCATION, array('elab_redirect' => '/experiments.php?mode=view&id=1'));
        $this->assertSame(302, $response['status']);
        $this->assertSame(array('/login.php'), $response['headers']['location']);
        $this->assertCookieIsNotDeleted('elab_redirect', $response);
    }

    public function testSamlAcsIsNotSubjectToCsrf(): void
    {
        // no csrf token in the request: the SAML library deals with the (invalid) message, instead of a kick to the logout page
        $response = $this->request('POST', '/app/controllers/LoginController.php?acs', array(), array('SAMLResponse' => base64_encode('garbage')));
        $this->assertNotSame(array(self::NEED_AUTH_LOCATION), $response['headers']['location'] ?? null);
        $this->assertArrayNotHasKey('x-elab-need-auth', $response['headers']);
    }

    public function testPostWithoutCsrfTokenIsStillRefused(): void
    {
        $sessionId = $this->createAuthenticatedSession();
        $response = $this->request('POST', '/app/logout.php', array('PHPSESSID' => $sessionId), array('foo' => 'bar'));
        $this->assertSame(302, $response['status']);
        $this->assertSame(array(self::NEED_AUTH_LOCATION), $response['headers']['location']);
    }

    /**
     * @param list<string> $expected
     * @param array<string, string> $cookies
     */
    private function handleLogout(string $uri, Session $session, array $expected, array $cookies = array()): ?string
    {
        $request = Request::create(self::$baseUrl . $uri, 'GET', array(), $cookies);
        $request->setSession($session);
        $calls = array();
        $cleanup = new LogoutCleanup(
            static function () use (&$calls): void {
                $calls[] = 'audit';
            },
            static function () use (&$calls, $request, $session): void {
                $calls[] = 'clear';
                $session->invalidate();
                LogoutCleanup::clearCookies($request);
            },
            static function () use (&$calls): void {
                $calls[] = 'token';
            },
        );

        // php-saml validates the original query bytes, including their percent encoding.
        $get = $_GET;
        $server = $_SERVER;
        try {
            $_GET = $request->query->all();
            $_SERVER = $request->server->all() + $_SERVER;
            $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/app/logout.php';
            return SamlLogout::handle($request, new IdpsHelper(Config::getConfig(), new Idps(new Users(1, 1))), $cleanup);
        } finally {
            $_GET = $get;
            $_SERVER = $server;
            Utils::setBaseURL('');
            $this->assertSame($expected, $calls);
        }
    }

    private function restoreToken(int $userid, array $before): void
    {
        $Db = Db::getConnection();
        $req = $Db->prepare('UPDATE users SET token_hash = :hash, token_created_at = :created WHERE userid = :id');
        $req->bindValue(':hash', $before['token_hash'], PDO::PARAM_LOB);
        $req->bindValue(':created', $before['token_created_at']);
        $req->bindValue(':id', $userid, PDO::PARAM_INT);
        $Db->execute($req);
    }

    private function registerSession(
        ?int $idpId = null,
        string $issuer = self::IDP_ENTITY_ID,
        string $nameId = self::NAME_ID,
        string $index = '_session-index',
    ): string {
        $id = SamlSession::register($idpId ?? self::$idpId, $issuer, $nameId, $index);
        self::assertNotNull($id);
        $this->bindings[] = $id;
        return $id;
    }

    private static function signedLogout(bool $withIndex = true): string
    {
        $query = http_build_query(array(
            'SAMLRequest' => self::getLogoutRequest(self::IDP_ENTITY_ID, $withIndex),
            'RelayState' => 'state',
            'SigAlg' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
        ));
        self::assertTrue(openssl_sign($query, $signature, self::$idpKey, OPENSSL_ALGO_SHA256));
        return '/app/logout.php?sls&' . $query . '&Signature=' . urlencode(base64_encode($signature));
    }

    private static function configureSaml(): void
    {
        $Config = Config::getConfig();
        $samlConfig = array(
            'saml_baseurl' => self::$baseUrl,
            'saml_entityid' => self::$baseUrl . '/metadata.php',
            'saml_strict' => '1',
            'saml_wantmessagessigned' => '0',
            'saml_logoutrequestsigned' => '0',
            'saml_logoutresponsesigned' => '0',
            'logout_url' => '',
        );
        foreach ($samlConfig as $key => $value) {
            self::$configBackup[$key] = $Config->configArr[$key] ?? '';
        }
        $Config->patch(Action::Update, $samlConfig);

        // the settings of the first enabled IdP are used to decode logout messages: make sure it is one with a certificate
        $Db = Db::getConnection();
        $req = $Db->prepare('SELECT id FROM idps WHERE enabled = 1');
        $Db->execute($req);
        self::$disabledIdps = $req->fetchAll(PDO::FETCH_COLUMN);
        $Db->q('UPDATE idps SET enabled = 0');

        $requester = new Users(1, 1);
        [self::$idpKey, $cert] = self::idpCredentials();
        self::$idpId = self::createIdp($requester, self::IDP_ENTITY_ID, $cert, self::IDP_SLO_URL);
        self::$otherIdpId = self::createIdp($requester, self::OTHER_IDP_ENTITY_ID, $cert, null);
    }

    private static function createIdp(Users $requester, string $entityId, string $cert, ?string $sloUrl): int
    {
        $Idps = new Idps($requester);
        $id = $Idps->postAction(Action::Create, array(
            'name' => 'logout test ' . $entityId,
            'entityid' => $entityId,
            'email_attr' => 'User.email',
            'team_attr' => 'User.team',
            'fname_attr' => 'User.FirstName',
            'lname_attr' => 'User.LastName',
        ));
        $Endpoints = new IdpsEndpoints($requester, $id);
        $Endpoints->create(SamlBinding::HttpRedirect, $entityId . 'sso');
        if ($sloUrl !== null) {
            $Endpoints->create(SamlBinding::HttpRedirect, $sloUrl, BinaryValue::True);
        }
        new IdpsCerts($requester, $id)->postAction(Action::Create, array('x509' => $cert));
        return $id;
    }

    private function getUserid(): int
    {
        return self::$userid ??= $this->getUserInTeam(1)->userData['userid'];
    }

    private static function getLogoutRequest(string $issuer, bool $withIndex = true): string
    {
        $xml = sprintf(
            '<samlp:LogoutRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_%s" Version="2.0" IssueInstant="%s"><saml:Issuer>%s</saml:Issuer><saml:NameID Format="%s">%s</saml:NameID><samlp:SessionIndex>_session-index</samlp:SessionIndex></samlp:LogoutRequest>',
            bin2hex(random_bytes(16)),
            gmdate('Y-m-d\TH:i:s\Z'),
            $issuer,
            self::NAME_ID_FORMAT,
            self::NAME_ID,
        );
        if (!$withIndex) {
            $xml = str_replace('<samlp:SessionIndex>_session-index</samlp:SessionIndex>', '', $xml);
        }
        return base64_encode((string) gzdeflate($xml));
    }

    private static function getLogoutResponse(string $issuer, string $status): string
    {
        $xml = sprintf(
            '<samlp:LogoutResponse xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_%s" Version="2.0" IssueInstant="%s" InResponseTo="_request"><saml:Issuer>%s</saml:Issuer><samlp:Status><samlp:StatusCode Value="%s"/></samlp:Status></samlp:LogoutResponse>',
            bin2hex(random_bytes(16)),
            gmdate('Y-m-d\TH:i:s\Z'),
            $issuer,
            $status,
        );
        return base64_encode((string) gzdeflate($xml));
    }

    /**
     * The cookies of a user logged in through SAML
     */
    private function getAuthCookies(string $sessionId, int $idpId, string $index = '_session-index'): array
    {
        $config = Saml::getJWTConfig();
        $now = new DateTimeImmutable();
        /** @var non-empty-string $audience */
        $audience = new ReflectionClassConstant(Saml::class, 'TOKEN_AUDIENCE')->getValue();
        $token = $config->builder()
            ->permittedFor($audience)
            ->issuedAt($now)
            ->expiresAt($now->modify('+1 hour'))
            ->withClaim('sid', $index)
            ->withClaim('idp_id', $idpId)
            ->withClaim('nameid', self::NAME_ID)
            ->withClaim('nameid_format', self::NAME_ID_FORMAT)
            ->getToken($config->signer(), $config->signingKey());
        return array('PHPSESSID' => $sessionId, 'saml_token' => $token->toString());
    }

    /**
     * Write the session file of a logged in user, like LoginHelper would populate it
     */
    private function createAuthenticatedSession(?string $binding = null, ?string $csrf = null, ?int $impersonator = null): string
    {
        $sessionId = bin2hex(random_bytes(16));
        $attributes = array('csrf' => $csrf ?? bin2hex(random_bytes(16)), 'is_auth' => 1, 'team' => 1, 'userid' => $this->getUserid());
        if ($binding !== null) {
            $attributes[SamlSession::ACTIVE] = $binding;
        }
        if ($impersonator !== null) {
            $attributes['impersonator_userid'] = $impersonator;
            $attributes['impersonator_team'] = 1;
        }
        $meta = array('u' => time(), 'c' => time(), 'l' => 0);
        file_put_contents(
            $this->getSessionFile($sessionId),
            '_sf2_attributes|' . serialize($attributes) . '_sf2_meta|' . serialize($meta),
        );
        return $sessionId;
    }

    private function getSessionId(array $response): string
    {
        if (preg_match('/PHPSESSID=([^;]+)/', implode(';', $response['headers']['set-cookie'] ?? array()), $matches) !== 1) {
            $this->fail('Missing PHPSESSID cookie after login.');
        }
        return $matches[1];
    }

    private function getSessionFile(string $sessionId): string
    {
        return self::$sessionDir . '/sess_' . $sessionId;
    }

    private function countSessions(): int
    {
        return count(glob(self::$sessionDir . '/sess_*') ?: array());
    }

    private function assertSessionIsValid(string $sessionId): void
    {
        $this->assertFileExists($this->getSessionFile($sessionId));
        $this->assertStringContainsString('s:7:"is_auth";i:1;', (string) file_get_contents($this->getSessionFile($sessionId)));
        // a page that needs a logged in user is served
        $response = $this->request('GET', '/experiments.php', array('PHPSESSID' => $sessionId));
        $this->assertArrayNotHasKey('x-elab-need-auth', $response['headers']);
        $this->assertSame(200, $response['status']);
    }

    private function assertIdpResponse(array $response): void
    {
        $this->assertSame(302, $response['status'], $response['body']);
        $location = $response['headers']['location'][0] ?? '';
        $this->assertStringStartsWith(self::IDP_SLO_URL . '?SAMLResponse=', $location);
        $this->assertStringContainsString('RelayState=state', $location);
    }

    private function assertRejected(array $response, int $status): void
    {
        $this->assertSame($status, $response['status'], $response['body']);
        $this->assertArrayNotHasKey('location', $response['headers']);
        $this->assertArrayNotHasKey('set-cookie', $response['headers']);
    }

    private function assertLocalLogout(string $sessionId, array $response): void
    {
        $this->assertSame(302, $response['status']);
        $this->assertSame(array('/login.php'), $response['headers']['location']);
        $this->assertSessionIsDestroyed($sessionId, $response);
    }

    private function assertSessionIsDestroyed(string $sessionId, array $response): void
    {
        $this->assertFalse(file_exists($this->getSessionFile($sessionId)));
        $this->assertCookieIsDeleted('token', $response);
    }

    private function assertCookieIsDeleted(string $name, array $response): void
    {
        $this->assertTrue($this->isCookieDeleted($name, $response), sprintf('cookie %s should be deleted', $name));
    }

    private function assertCookieIsNotDeleted(string $name, array $response): void
    {
        $this->assertFalse($this->isCookieDeleted($name, $response), sprintf('cookie %s should not be deleted', $name));
    }

    private function isCookieDeleted(string $name, array $response): bool
    {
        foreach ($response['headers']['set-cookie'] ?? array() as $cookie) {
            if (str_starts_with($cookie, $name . '=deleted;') || str_starts_with($cookie, $name . '=;')) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string[]>, body: string}
     */
    private function request(string $method, string $uri, array $cookies = array(), ?array $body = null, array $headers = array()): array
    {
        $pairs = array();
        foreach ($cookies as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        if ($pairs) {
            $headers['Cookie'] = implode('; ', $pairs);
        }
        $response = new Client()->request($method, self::$baseUrl . $uri, array(
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => 30,
            'headers' => $headers,
            'form_params' => $body,
        ));
        return array(
            'status' => $response->getStatusCode(),
            'headers' => array_change_key_case($response->getHeaders()),
            'body' => (string) $response->getBody(),
        );
    }
}
