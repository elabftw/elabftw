<?php

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Elabftw\App;
use Elabftw\Models\Config;
use Elabftw\Models\ExperimentsStatus;
use Elabftw\Models\ItemsStatus;
use Elabftw\Traits\TestsUtilsTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function array_filter;
use function count;
use function sprintf;

class StatusPagesTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    public function testDashboardRendersCurrentTeamStatuses(): void
    {
        $App = $this->getApp('/dashboard.php');
        $response = new DashboardController($App)->getResponse();
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $Crawler = new Crawler((string) $response->getContent());

        foreach (array(
            'experiments.php' => new ExperimentsStatus($App->Teams)->readAll(),
            'database.php' => new ItemsStatus($App->Teams)->readAll(),
        ) as $page => $statuses) {
            $statuses = array_filter($statuses, static fn(array $status): bool => (int) $status['is_current_team'] === 1);
            self::assertNotEmpty($statuses);
            self::assertCount(count($statuses), $Crawler->filter(sprintf('a.status-btn[href^="%s?mode=show&status="]', $page)));
            foreach ($statuses as $status) {
                self::assertCount(1, $Crawler->filter(sprintf('a.status-btn[href="%s?mode=show&status=%d"]', $page, $status['id'])));
            }
        }
    }

    public function testStatusPagesRenderCurrentTeamStatuses(): void
    {
        foreach (array('/experiments-status.php', '/resources-status.php') as $page) {
            $App = $this->getApp($page);
            $isExperiment = $page === '/experiments-status.php';
            $Controller = $isExperiment ? new ExperimentsStatusController($App) : new ItemsStatusController($App);
            $Status = $isExperiment ? new ExperimentsStatus($App->Teams) : new ItemsStatus($App->Teams);
            $response = $Controller->getResponse();
            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            $Crawler = new Crawler((string) $response->getContent());
            $statuses = array_filter($Status->readAll(), static fn(array $status): bool => (int) $status['is_current_team'] === 1);
            self::assertNotEmpty($statuses);
            self::assertCount(count($statuses), $Crawler->filter('#catStatDiv [data-catstat-row]'));
            foreach ($statuses as $status) {
                self::assertCount(1, $Crawler->filter(sprintf('#catStatDiv #expcat_%d', $status['id'])));
            }
        }
    }

    private function getApp(string $page): App
    {
        $User = $this->getRegularUserInTeam(1);
        $App = new App(
            Request::create($page),
            new Session(new MockArraySessionStorage()),
            Config::getConfig(),
            App::getDefaultLogger(),
            $User,
        );
        $App->boot();
        return $App;
    }
}
