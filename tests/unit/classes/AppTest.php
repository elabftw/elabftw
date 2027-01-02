<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Enums\Messages;
use Elabftw\Enums\ThemeVariant;
use Elabftw\Exceptions\DatabaseErrorException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Config;
use Elabftw\Models\ExperimentsStatus;
use Elabftw\Models\ItemsStatus;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use Exception;
use PDO;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Error\RuntimeError;

class AppTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['ELABFTW_REQUEST_ID']);
    }

    public function testGetWhatsnewLink(): void
    {
        $this->assertEquals('https://www.deltablot.com/posts/release-50100', App::getWhatsnewLink(50169));
        $this->assertEquals('https://www.deltablot.com/posts/release-66600', App::getWhatsnewLink(66642));
    }

    public function testGetResponseFromAppException(): void
    {
        $_SERVER['ELABFTW_REQUEST_ID'] = 'request-id-app-exception';
        $Exception = new UnauthorizedException('Expected application error');
        $Log = $this->createMock(LoggerInterface::class);
        $Log->expects(self::once())
            ->method('log')
            ->with(
                'notice',
                'Expected application error',
                array(
                    'userid' => 123,
                    'request-id' => 'request-id-app-exception',
                    'exception' => $Exception,
                ),
            );

        $Response = $this->getApp($Log)->getResponseFromException($Exception);
        $content = (string) $Response->getContent();

        self::assertSame(401, $Response->getStatusCode());
        self::assertStringContainsString('Expected application error', $content);
        self::assertStringContainsString('request-id-app-exception', $content);
    }

    public function testGetResponseFromServerAppException(): void
    {
        $rawDatabaseError = 'Sensitive database diagnostic';
        $Exception = new DatabaseErrorException(array('HY000', 1234, $rawDatabaseError));
        $Log = $this->createMock(LoggerInterface::class);
        $Log->expects(self::once())
            ->method('log')
            ->with(
                'error',
                $rawDatabaseError,
                array(
                    'userid' => 123,
                    'request-id' => '',
                    'exception' => $Exception,
                ),
            );

        $Response = $this->getApp($Log)->getResponseFromException($Exception);
        $content = (string) $Response->getContent();

        self::assertSame(500, $Response->getStatusCode());
        self::assertStringContainsString(Messages::CriticalError->toHuman(), $content);
        self::assertStringNotContainsString($rawDatabaseError, $content);
    }

    public function testGetResponseFromUnexpectedException(): void
    {
        $_SERVER['ELABFTW_REQUEST_ID'] = 'request-id-unexpected-exception';
        $Exception = new Exception('Sensitive internal error');
        $Log = $this->createMock(LoggerInterface::class);
        $Log->expects(self::once())
            ->method('error')
            ->with('', array(
                array('userid' => 123),
                array('Exception' => $Exception),
            ));

        $Response = $this->getApp($Log)->getResponseFromException($Exception);
        $content = (string) $Response->getContent();

        self::assertSame(500, $Response->getStatusCode());
        self::assertStringContainsString(Messages::CriticalError->toHuman(), $content);
        self::assertStringContainsString('request-id-unexpected-exception', $content);
        self::assertStringNotContainsString('Sensitive internal error', $content);
    }

    public function testGetResponseFromBadRequestException(): void
    {
        $Exception = new BadRequestException('Input value "scope" cannot be converted to "int".');
        $Log = $this->createMock(LoggerInterface::class);
        $Log->expects(self::never())->method('error');
        $App = $this->getApp($Log);

        self::assertSame(400, $App->getResponseFromException($Exception)->getStatusCode());
        // Twig wraps the exceptions thrown while rendering a template
        $Wrapped = new RuntimeError('Error during rendering', previous: $Exception);
        self::assertSame(400, $App->getResponseFromException($Wrapped)->getStatusCode());
    }

    public function testInvalidThemeCookieIsIgnored(): void
    {
        $App = $this->getApp($this->createStub(LoggerInterface::class));
        $App->Request->cookies->set('theme_variant', (string) ThemeVariant::Dark->value);
        self::assertSame(ThemeVariant::Dark, $App->getThemeVariant());
        $App->Request->cookies->set('theme_variant', 'nope');
        self::assertSame(ThemeVariant::Auto, $App->getThemeVariant());
    }

    public function testBootLoadsTeamStatuses(): void
    {
        $User = $this->getRegularUserInTeam(1);
        $Session = new Session(new MockArraySessionStorage());
        $Session->set('is_auth', 1);
        $Session->set('userid', $User->getUserid());
        $Session->set('team', $User->getTeam());
        $App = new App(Request::create('/dashboard.php'), $Session, Config::getConfig(), App::getDefaultLogger(), new Users());
        $App->boot();

        self::assertNotEmpty($App->experimentsStatusArr);
        self::assertNotEmpty($App->itemsStatusArr);
        self::assertSame(new ExperimentsStatus($App->Teams)->readAll(), $App->experimentsStatusArr);
        self::assertSame(new ItemsStatus($App->Teams)->readAll(), $App->itemsStatusArr);
    }

    public function testArchivedUserSessionIsRejected(): void
    {
        $this->assertInactiveUserSessionIsRejected(
            'UPDATE users2teams SET is_archived = 1 WHERE users_id = :userid AND teams_id = 1',
        );
    }

    public function testExpiredUserSessionIsRejected(): void
    {
        $this->assertInactiveUserSessionIsRejected(
            "UPDATE users SET valid_until = '2000-01-01' WHERE userid = :userid",
        );
    }

    public function testDevalidatedUserSessionIsRejected(): void
    {
        $this->assertInactiveUserSessionIsRejected(
            'UPDATE users SET validated = 0 WHERE userid = :userid',
        );
    }

    private function assertInactiveUserSessionIsRejected(string $sql): void
    {
        $User = $this->getRandomUserInTeam(1);
        $Session = new Session(new MockArraySessionStorage());
        $Session->set('is_auth', 1);
        $Session->set('userid', $User->getUserid());
        $Session->set('team', $User->getTeam());
        $Db = Db::getConnection();
        $Db->beginTransaction();

        try {
            $req = $Db->prepare($sql);
            $req->bindValue(':userid', $User->getUserid(), PDO::PARAM_INT);
            $Db->execute($req);

            $App = new App(
                Request::create('/index.php'),
                $Session,
                Config::getConfig(),
                App::getDefaultLogger(),
                new Users(),
            );
            try {
                $App->boot();
                self::fail('Expected inactive user session to be rejected.');
            } catch (UnauthorizedException) {
                self::assertFalse($Session->has('is_auth'));
            }
        } finally {
            $Db->rollBack();
        }
    }

    private function getApp(LoggerInterface $Log): App
    {
        $Session = new Session(new MockArraySessionStorage());
        $Session->set('userid', 123);
        $App = new App(
            Request::create('/index.php'),
            $Session,
            Config::getConfig(),
            $Log,
            new Users(),
            devMode: true,
        );
        $App->boot();
        return $App;
    }
}
