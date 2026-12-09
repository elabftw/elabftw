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

use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Enums\Action;
use Elabftw\Models\UploadGroups;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\ZipStream;

use function dirname;

final class MakeUploadGroupZipTest extends TestCase
{
    use TestsUtilsTrait;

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
