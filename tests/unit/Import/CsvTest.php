<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Import;

use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Items;
use Elabftw\Models\Users\Users;
use Elabftw\Params\DisplayParams;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\InputBag;

use function dirname;

use const UPLOAD_ERR_OK;

class CsvTest extends \PHPUnit\Framework\TestCase
{
    private LoggerInterface $logger;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    #[TestWith(array('importable.csv', EntityType::Items, 1), 'items with template')]
    #[TestWith(array('importable.csv', EntityType::Experiments, null), 'experiments')]
    #[TestWith(array('importable-tab.csv', EntityType::Items, null), 'tab delimiter')]
    #[TestWith(array('importable-trimmed-header.csv', EntityType::Items, 1), 'trimmed header')]
    public function testImport(string $filename, EntityType $type, ?int $template): void
    {
        $Import = $this->createImport($filename, $type, $template);
        $Import->import();
        $this->assertEquals(3, $Import->getInserted());
    }

    public function testImportNoTitle(): void
    {
        $Import = $this->createImport('no-title.csv', EntityType::Items);
        $this->expectException(ImproperActionException::class);
        $Import->import();
    }

    public function testImportRejectsInvalidExplicitMetadata(): void
    {
        $Import = $this->createImport('invalid-metadata.csv', EntityType::Items);
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Invalid metadata JSON provided.');
        $Import->import();
    }

    // import a file not produced by elabftw
    public function testImportCustom(): void
    {
        $uploadedFile = new UploadedFile(
            dirname(__DIR__, 2) . '/_data/importable-chem.csv',
            'importable-chem.csv',
            null,
            UPLOAD_ERR_OK,
            true,
        );

        // use titi
        $requester = new Users(2, 1);
        $category = 1;
        $Import = new Csv(
            $requester,
            $requester,
            $uploadedFile,
            $this->logger,
            EntityType::Items,
            category: $category,
            canreadBase: BasePermissions::Full,
            canwriteBase: BasePermissions::Full,
        );
        $Import->import();
        $this->assertEquals(13, $Import->getInserted());
        $Items = new Items($requester);
        // filter on our user
        $query = new InputBag(array('owner' => $requester->userid));
        $last = $Items->readAll(new DisplayParams($requester, EntityType::Items, $query))[0];
        // now verify values are correct
        $this->assertEquals($requester->userid, $last['userid']);
        $this->assertEquals('Nitric Acid', $last['title']);
        $this->assertEquals(BasePermissions::Full->value, $last['canread_base']);
        $this->assertEquals(BasePermissions::Full->value, $last['canwrite_base']);
        $this->assertEquals($category, $last['category']);
    }

    private function createImport(string $filename, EntityType $type, ?int $template = null): Csv
    {
        $uploadedFile = new UploadedFile(dirname(__DIR__, 2) . '/_data/' . $filename, $filename, null, UPLOAD_ERR_OK, true);
        return new Csv(
            new Users(1, 1),
            new Users(1, 1),
            $uploadedFile,
            $this->logger,
            $type,
            category: 1,
            template: $template,
        );
    }
}
