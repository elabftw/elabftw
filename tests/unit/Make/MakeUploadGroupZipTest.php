<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Make;

use Elabftw\Controllers\Apiv2Controller;
use Elabftw\Elabftw\App;
use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Enums\Action;
use Elabftw\Models\Config;
use Elabftw\Models\UploadGroups;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\ZipStream;

use function dirname;

final class MakeUploadGroupZipTest extends TestCase
{
    use TestsUtilsTrait;

    public function testZipRequiresAnExplicitGroup(): void
    {
        $Experiments = $this->getFreshExperiment();
        $groupId = new UploadGroups($Experiments)->postAction(Action::Create, array('title' => 'Raw data'));
        $path = '/api/v2/experiments/' . $Experiments->id . '/upload_groups';
        $get = fn(string $url): Response => new Apiv2Controller($Experiments->Users, Request::create($url))->getResponse();

        $this->assertSame(Response::HTTP_OK, $get($path)->getStatusCode());
        foreach (array('', '/default', '/00', '/-1', '/invalid', '/' . $groupId . 'abc', '/0/extra') as $suffix) {
            $url = $path . $suffix . '?format=zip';
            $this->assertSame(Response::HTTP_BAD_REQUEST, $get($url)->getStatusCode(), $url);
        }
        foreach (array(0, $groupId) as $id) {
            $Response = $get($path . '/' . $id . '?format=zip');
            $this->assertInstanceOf(StreamedResponse::class, $Response);
            $this->assertSame('application/zip', $Response->headers->get('Content-Type'));
        }
    }

    public function testGroupDownloadRequiresOrdinaryReadAccess(): void
    {
        $Experiments = $this->getFreshExperiment();
        $groupId = new UploadGroups($Experiments)->postAction(Action::Create, array('title' => 'Raw data'));
        $path = dirname(__DIR__, 2) . '/_data/example.png';
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('default.png', $path));
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('grouped.png', $path), groupId: $groupId);
        $Experiments->readOne();
        $App = new App(
            Request::create('/experiments.php?mode=view&id=' . $Experiments->id),
            new Session(new MockArraySessionStorage()),
            Config::getConfig(),
            App::getDefaultLogger(),
            $Experiments->Users,
        );
        $render = fn(): string => $App->render('uploads.html', array('Entity' => $Experiments, 'mode' => 'view'));

        $html = $render();
        $this->assertStringContainsString('/upload_groups/0?format=zip', $html);
        $this->assertStringContainsString('/upload_groups/' . $groupId . '?format=zip', $html);

        $Experiments->bypassReadPermission = true;
        $html = $render();
        $this->assertStringContainsString('grouped.png', $html);
        $this->assertStringNotContainsString('?format=zip', $html);
    }

    public function testZipContainsOnlyFilesOfTheGroupInAFolderNamedAfterIt(): void
    {
        $Experiments = $this->getFreshExperiment();
        $path = dirname(__DIR__, 2) . '/_data/example.png';
        $groupId = new UploadGroups($Experiments)->postAction(Action::Create, array('title' => 'Raw data'));
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('default.png', $path));
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('first.png', $path), groupId: $groupId);
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('second.png', $path), groupId: $groupId);

        $Zip = $this->createMock(ZipStream::class);
        $added = array();
        $Zip->method('addFileFromStream')->willReturnCallback(function (string $fileName) use (&$added): void {
            $added[] = $fileName;
        });
        $Zip->expects($this->once())->method('finish');

        $Make = new MakeUploadGroupZip($Zip, new UploadGroups($Experiments, $groupId));
        $this->assertSame('Raw-data.zip', $Make->getFileName());
        $Make->getStreamZip();
        $this->assertEqualsCanonicalizing(array('Raw-data/first.png', 'Raw-data/second.png'), $added);
    }

    public function testDefaultGroup(): void
    {
        $Experiments = $this->getFreshExperiment();
        $path = dirname(__DIR__, 2) . '/_data/example.png';
        $groupId = new UploadGroups($Experiments)->postAction(Action::Create, array('title' => 'Other'));
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('default.png', $path));
        $Experiments->Uploads->create(new CreateUploadFromLocalFile('grouped.png', $path), groupId: $groupId);

        $Zip = $this->createMock(ZipStream::class);
        $added = array();
        $Zip->method('addFileFromStream')->willReturnCallback(function (string $fileName) use (&$added): void {
            $added[] = $fileName;
        });

        $Make = new MakeUploadGroupZip($Zip, new UploadGroups($Experiments));
        $this->assertSame('Default-group.zip', $Make->getFileName());
        $this->assertInstanceOf(StreamedResponse::class, $Make->getResponse());
        $Make->getStreamZip();
        $this->assertSame(array('Default-group/default.png'), $added);
    }
}
