<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\FileFromString;
use Elabftw\Enums\State;
use Elabftw\Enums\Storage;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Users\Users;
use Elabftw\Storage\Tmp;
use Elabftw\Traits\TestsUtilsTrait;
use RuntimeException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

use function array_column;
use function array_map;
use function count;
use function dirname;
use function file_get_contents;
use function ob_start;
use function rawurlencode;
use function sprintf;

class UploadsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Db $Db;

    private Items $Entity;

    protected function setUp(): void
    {
        // the helpers write to the database: everything a test changes is rolled back in tearDown()
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->Entity = $this->getFreshItem();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testCreate(): void
    {
        $fixturesFs = Storage::FIXTURES->getStorage();
        $fileName = 'example.png';
        $this->assertIsInt($this->Entity->Uploads->create(new CreateUploadFromLocalFile($fileName, $fixturesFs->getPath() . '/' . $fileName)));
        $this->Entity->Uploads->duplicate($this->Entity);
    }

    public function testCreateEmptyRealname(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Entity->Uploads->postAction(Action::Create, array());
    }

    public function testReadFilesizeSum(): void
    {
        $this->assertIsInt($this->Entity->Uploads->readFilesizeSum());
    }

    // same as above, but this file will fail mime type detection
    public function testCreateMimeFail(): void
    {
        $fixturesFs = Storage::FIXTURES->getStorage();
        $fileName = 'example.txt';
        $this->assertIsInt($this->Entity->Uploads->create(new CreateUploadFromLocalFile('example.pdf', $fixturesFs->getPath() . '/' . $fileName)));
    }

    public function testCreatePngFromString(): void
    {
        $dataUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAABhWlDQ1BJQ0MgcHJvZmlsZQAAKJF9kT1Iw0AcxV9TpSIVByuIKGSoThZERcRJq1CECqFWaNXB5NIPoUlDkuLiKLgWHPxYrDq4OOvq4CoIgh8gjk5Oii5S4v+SQosYD4778e7e4+4dINRKTLPaRgFNt81UIi5msiti6BUhDKIX0wjJzDJmJSkJ3/F1jwBf72I8y//cn6NLzVkMCIjEM8wwbeJ14slN2+C8TxxhRVklPiceMemCxI9cVzx+41xwWeCZETOdmiOOEIuFFlZamBVNjXiCOKpqOuULGY9VzluctVKFNe7JXxjO6ctLXKc5gAQWsAgJIhRUsIESbMRo1UmxkKL9uI+/3/VL5FLItQFGjnmUoUF2/eB/8LtbKz8+5iWF40D7i+N8DAGhXaBedZzvY8epnwDBZ+BKb/rLNWDqk/RqU4seAd3bwMV1U1P2gMsdoO/JkE3ZlYI0hXweeD+jb8oCPbdA56rXW2Mfpw9AmrpK3gAHh8BwgbLXfN7d0drbv2ca/f0AoG1yuTjmrdUAAAAGYktHRAD/AP8A/6C9p5MAAAAJcEhZcwAALiMAAC4jAXilP3YAAAAHdElNRQfmCAEBGRl6rBV0AAAAD3RFWHRDb21tZW50AGVMYWJGVFfEIDydAAAAG0lEQVQI12NkYGD4X1tby8Cwf//+/8+ePfsPAD1lCWVCgcPRAAAAAElFTkSuQmCC';
        $id = $this->Entity->Uploads->postAction(Action::CreateFromString, array(
            'file_type' => FileFromString::Png->value,
            'real_name' => 'some.png',
            'content' => $dataUrl,
        ));
        $this->assertIsInt($id);
    }

    public function testCreatePngFromInvalidString(): void
    {
        $dataUrl = 'data:';
        $this->expectException(RuntimeException::class);
        $this->Entity->Uploads->postAction(Action::CreateFromString, array(
            'file_type' => FileFromString::Png->value,
            'real_name' => 'invalid.png',
            'content' => $dataUrl,
        ));
    }

    public function testCreateFromStringNoExtension(): void
    {
        $id = $this->Entity->Uploads->postAction(Action::CreateFromString, array(
            'file_type' => FileFromString::Mol->value,
            'real_name' => 'no_extension',
            'content' => 'molfilecontent',
        ));
        $this->Entity->Uploads->setId($id);
        $this->assertEquals('no_extension.mol', $this->Entity->Uploads->uploadData['real_name']);
    }

    public function testDuplicate(): void
    {
        $source = new Experiments(new Users(1, 1));
        $source->setId($source->create());
        $source->Uploads->createFromString(FileFromString::Json, 'test.json', '{}');

        $target = new Experiments(new Users(1, 1));
        $target->setId($target->create());
        $source->Uploads->duplicate($target);

        $targetArr = $target->Uploads->readAll();
        $this->assertEquals('test.json', $targetArr[0]['real_name']);
    }

    public function testDuplicateOne(): void
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $longName = $Uploads->uploadData['long_name'];
        $duplicate = $Uploads->postAction(Action::Duplicate, $Uploads->uploadData);
        $Uploads->setId($duplicate);
        $this->assertNotEquals($id, $Uploads->uploadData['id']);
        $this->assertSame('example.png', $Uploads->uploadData['real_name']);
        $this->assertNotEquals($longName, $Uploads->uploadData['long_name']);
    }

    public function testUploadingPhpFile(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some.php', __FILE__));
    }

    public function testReadBinary(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-file.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        // readBinary() closes one output buffer: give it its own
        ob_start();
        $this->assertInstanceOf(Response::class, $this->Entity->Uploads->readBinary());
    }

    public function testReadBinaryOfDeletedUpload(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('deleted.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        $this->Entity->Uploads->destroy();
        // The download controller closes one output buffer.
        ob_start();
        $this->assertSame(Response::HTTP_NOT_FOUND, $this->Entity->Uploads->readBinary()->getStatusCode());
    }

    public function testReadOneNeverListsDeletedUploads(): void
    {
        $keptId = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('kept.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $deletedId = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('deleted.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($deletedId);
        $this->Entity->Uploads->destroy();
        // the exports build their file list from readOne(), which reads the state from the request
        foreach (array('3', '1,2,3') as $state) {
            $_GET['state'] = $state;
            try {
                $ids = array_map('intval', array_column($this->Entity->readOne()['uploads'], 'id'));
            } finally {
                unset($_GET['state']);
            }
            $this->assertNotContains($deletedId, $ids);
            if ($state === '1,2,3') {
                $this->assertContains($keptId, $ids);
            }
        }
    }

    public function testPatch(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-file.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        $this->Entity->Uploads->patch(Action::Archive, array());
        $this->assertEquals(State::Archived->value, $this->Entity->Uploads->uploadData['state']);
        // test patch Archive on already archived -> unarchives
        $this->Entity->Uploads->patch(Action::Archive, array());
        $this->assertEquals(State::Normal->value, $this->Entity->Uploads->uploadData['state']);
        $this->Entity->Uploads->patch(Action::Archive, array('state' => State::Archived->value));
        $archived = $this->Entity->Uploads->patch(Action::Archive, array('state' => State::Archived->value));
        $this->assertSame(State::Archived->value, $archived['state']);
        $newOwner = new Users(2, 1);
        $updated = $this->Entity->Uploads->patch(Action::Update, array(
            'real_name' => 'new real name',
            'comment' => 'new file comment',
            'state' => (string) State::Deleted->value,
            'userid' => $newOwner->userid,
        ));
        $this->assertEquals($newOwner->userid, $updated['userid']);
    }

    public function testClearUploadComment(): void
    {
        $id = $this->Entity->Uploads->createFromString(FileFromString::Json, 'test.json', '{}');
        $Uploads = new Uploads($this->Entity, $id);
        foreach (array('', " \t\n") as $blank) {
            $saved = $Uploads->patch(Action::Update, array('comment' => 'My note'));
            $this->assertSame('My note', $saved['comment']);
            $updated = $Uploads->patch(Action::Update, array('comment' => $blank));
            $this->assertSame('', $updated['comment']);
        }
    }

    public function testArchiveRejectsDeletedTarget(): void
    {
        $id = $this->Entity->Uploads->createFromString(FileFromString::Json, 'test.json', '{}');
        $Uploads = new Uploads($this->Entity, $id);
        $this->expectException(ImproperActionException::class);
        $Uploads->patch(Action::Archive, array('state' => State::Deleted->value));
    }

    public function testArchiveCannotRestoreDeletedUpload(): void
    {
        $id = $this->Entity->Uploads->createFromString(FileFromString::Json, 'test.json', '{}');
        $Uploads = new Uploads($this->Entity, $id);
        $Uploads->destroy();
        $Uploads->readOne();
        $this->expectException(ImproperActionException::class);
        $Uploads->patch(Action::Archive, array('state' => State::Normal->value));
    }

    public function testArchiveRejectsStaleNoOp(): void
    {
        $id = $this->Entity->Uploads->createFromString(FileFromString::Json, 'test.json', '{}');
        $Uploads = new Uploads($this->Entity, $id);
        new Uploads($this->Entity, $id)->patch(Action::Archive, array('state' => State::Archived->value));
        $this->expectException(ImproperActionException::class);
        $Uploads->patch(Action::Archive, array('state' => State::Normal->value));
    }

    public function testGetApiPath(): void
    {
        $this->assertIsString($this->Entity->Uploads->getApiPath());
    }

    public function testEditAnImmutableFile(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-immutable.zip', dirname(__DIR__, 2) . '/_data/importable.zip', immutable: 1));
        $this->Entity->Uploads->setId($id);
        $this->expectException(ForbiddenException::class);
        $this->Entity->Uploads->patch(Action::Update, array('real_name' => 'new'));
    }

    public function testGetStorageFromLongname(): void
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $this->assertEquals($Uploads->uploadData['storage'], $Uploads->getStorageFromLongname($Uploads->uploadData['long_name']));
    }

    public function testReplaceFromPost(): void
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $fs = new Tmp()->getFs();
        $fs->write('a.file', 'yes');
        $this->assertIsInt($Uploads->postAction(Action::Replace, array('real_name' => 'yep', 'filePath' => Tmp::getFolder() . '/a.file')));
    }

    public function testReplaceReferencedInBody(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $oldLongName = $Uploads->uploadData['long_name'];
        $fs = new Tmp()->getFs();
        $fs->write('replace-referenced.txt', 'replacement');

        $newId = $Uploads->postAction(Action::Replace, array('real_name' => 'replacement.txt', 'filePath' => Tmp::getFolder() . '/replace-referenced.txt'));
        $this->assertEquals(State::Archived->value, $Uploads->readOne()['state']);
        $New = new Uploads($this->Entity, $newId);
        $this->assertEquals(State::Normal->value, $New->uploadData['state']);

        // both link forms now point to the new file, with its storage
        $body = $this->Entity->readOne()['body'];
        $newLongName = $New->uploadData['long_name'];
        $this->assertStringNotContainsString($oldLongName, $body);
        $this->assertStringNotContainsString(rawurlencode($oldLongName), $body);
        $this->assertStringContainsString('src="app/download.php?f=' . $newLongName, $body);
        $this->assertStringContainsString(sprintf('f=%s&amp;storage=%d', rawurlencode($newLongName), $New->uploadData['storage']), $body);
    }

    public function testReplaceKeepsMarkdownLinkFollowedByQuote(): void
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $oldLongName = $Uploads->uploadData['long_name'];
        // a quote right after the link is not an html attribute: the closing parenthesis of the image must stay
        $this->Entity->patch(Action::Update, array(
            'content_type' => (string) BodyContentType::Markdown->value,
            'body' => sprintf('![i](app/download.php?name=example.png&f=%s&storage=%d)"', rawurlencode($oldLongName), $Uploads->uploadData['storage']),
        ));
        $fs = new Tmp()->getFs();
        $fs->write('replace-markdown.png', (string) file_get_contents(dirname(__DIR__, 2) . '/_data/example.png'));

        $newId = $Uploads->postAction(Action::Replace, array('real_name' => 'example.png', 'filePath' => Tmp::getFolder() . '/replace-markdown.png'));
        $New = new Uploads($this->Entity, $newId);
        $this->assertSame(
            sprintf('![i](app/download.php?name=example.png&f=%s&storage=%d)"', rawurlencode($New->uploadData['long_name']), $New->uploadData['storage']),
            $this->Entity->readOne()['body'],
        );
    }

    public function testReplaceRewritesLinkWithParenthesisInNameAndFragment(): void
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('sample (1).png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $oldLongName = $Uploads->uploadData['long_name'];
        // the editor encodes the name with encodeURIComponent(), which keeps the parenthesis
        $this->Entity->patch(Action::Update, array('body' => sprintf(
            '<p><img src="app/download.php?name=sample%%20(1).png&amp;f=%s&amp;storage=%d#preview" /></p>',
            rawurlencode($oldLongName),
            $Uploads->uploadData['storage'],
        )));
        $fs = new Tmp()->getFs();
        $fs->write('replace-parenthesis.png', (string) file_get_contents(dirname(__DIR__, 2) . '/_data/example.png'));

        $newId = $Uploads->postAction(Action::Replace, array('real_name' => 'sample (1).png', 'filePath' => Tmp::getFolder() . '/replace-parenthesis.png'));
        $New = new Uploads($this->Entity, $newId);
        $body = $this->Entity->readOne()['body'];
        $this->assertStringNotContainsString(rawurlencode($oldLongName), $body);
        $this->assertStringContainsString(sprintf('f=%s&amp;storage=%d#preview', rawurlencode($New->uploadData['long_name']), $New->uploadData['storage']), $body);
    }

    public function testReplaceArchivedUploadKeepsItArchived(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $Uploads->patch(Action::Archive, array());
        $fs = new Tmp()->getFs();
        $fs->write('replace-archived.txt', 'replacement');

        $Uploads->postAction(Action::Replace, array('real_name' => 'replacement.txt', 'filePath' => Tmp::getFolder() . '/replace-archived.txt'));
        $this->assertEquals(State::Archived->value, $Uploads->readOne()['state']);
    }

    public function testFailedReplaceKeepsCurrentFile(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $body = $this->Entity->entityData['body'];
        $fs = new Tmp()->getFs();
        $fs->write('replace-failed.php', 'nope');

        try {
            $Uploads->postAction(Action::Replace, array('real_name' => 'replacement.php', 'filePath' => Tmp::getFolder() . '/replace-failed.php'));
            $this->fail('Replacing with a php file should throw.');
        } catch (ImproperActionException) {
            // expected
        }
        $this->assertEquals(State::Normal->value, $Uploads->readOne()['state']);
        $this->assertEquals($body, $this->Entity->readOne()['body']);
    }

    public function testReplaceInEntityEditedByAnotherUserIsRejected(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $count = count($Uploads->readAll());
        $otherUser = $this->getRegularUserInTeam(1, array($this->Entity->Users->getUserid()));
        $req = $this->Db->prepare('INSERT INTO items_edit_mode (locked_by, entity_id) VALUES (:userid, :id)');
        $req->bindValue(':userid', $otherUser->getUserid());
        $req->bindValue(':id', $this->Entity->id);
        $this->Db->execute($req);
        $fs = new Tmp()->getFs();
        $fs->write('replace-locked.txt', 'replacement');

        try {
            $Uploads->postAction(Action::Replace, array('real_name' => 'replacement.txt', 'filePath' => Tmp::getFolder() . '/replace-locked.txt'));
            $this->fail('Replacing a file of an entry edited by another user should throw.');
        } catch (ImproperActionException) {
            // expected
        }
        // nothing was written
        $this->assertEquals(State::Normal->value, $Uploads->readOne()['state']);
        $this->assertCount($count, $Uploads->readAll());
    }

    public function testArchiveReferencedInBodyIsAllowed(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $this->assertEquals(State::Archived->value, $Uploads->patch(Action::Archive, array())['state']);
    }

    public function testDestroyReferencedInBodyIsRejected(): void
    {
        $Uploads = $this->getUploadReferencedInBody();
        $this->expectException(ImproperActionException::class);
        $Uploads->destroy();
    }

    public function testDestroyInsertedInBodyIsRejected(): void
    {
        // "insert in body" links have the name url-encoded only: the raw name is nowhere in the body
        $Uploads = $this->getUploadReferencedInBody(onlyInserted: true);
        $this->assertStringNotContainsString($Uploads->uploadData['long_name'], $this->Entity->entityData['body']);
        $this->expectException(ImproperActionException::class);
        $Uploads->destroy();
    }

    public function testReplace(): void
    {
        $comment = 'some super duper comment';
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png', $comment));
        $Uploads->setId($id);
        $upArrBefore = $Uploads->uploadData;

        $id = $Uploads->replace(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png', $comment));
        $this->assertIsInt($id);
        // make sure the old one is archived
        $this->assertEquals($Uploads->readOne()['state'], State::Archived->value);
        $Uploads->setId($id);
        // make sure the comment is the same
        $this->assertEquals($upArrBefore['comment'], $Uploads->uploadData['comment']);
    }

    public function testInvalidId(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Entity->Uploads->setId(0);
    }

    public function testReadAll(): void
    {
        // create 2 uploads
        $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-file.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-file.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        // create an archived upload
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-file.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        $this->Entity->Uploads->patch(Action::Archive, array());
        // display only archived uploads
        $q = $this->Entity->Uploads->getQueryParams(new InputBag(array('state' => '2')));
        $archivedUploads = $this->Entity->Uploads->readAll($q);
        $this->assertIsArray($archivedUploads);
        $this->assertNotEmpty($archivedUploads);
        foreach ($archivedUploads as $upload) {
            $this->assertEquals(State::Archived->value, $upload['state'], 'Upload state should be archived (2)');
        }
        $this->assertGreaterThanOrEqual(
            count($archivedUploads),
            count($this->Entity->Uploads->readAll()),
            'All uploads should be more than or equal to archived (but not fewer).'
        );
    }

    public function testDestroyAll(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some-classic.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        $uploads = $this->Entity->Uploads->readAll();
        $this->assertNotEmpty($uploads);
        $this->Entity->Uploads->destroyAll();
        $uploads = $this->Entity->Uploads->readAll();
        $this->assertEmpty($uploads);
    }

    public function testRestoreAll(): void
    {
        $id = $this->Entity->Uploads->create(new CreateUploadFromLocalFile('some.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $this->Entity->Uploads->setId($id);
        $this->assertNotEmpty($this->Entity->Uploads->readAll());
        $this->Entity->Uploads->destroyAll();
        $this->assertEmpty($this->Entity->Uploads->readAll());
        $this->Entity->Uploads->restoreAll();
        $this->assertNotEmpty($this->Entity->Uploads->readAll());
        $uploads = $this->Entity->Uploads->readAll();
        $this->assertNotEmpty($uploads);
        foreach ($uploads as $upload) {
            $this->assertEquals(State::Normal->value, $upload['state']);
        }
    }

    // an upload linked from the body in the two forms found there: "f=" first (pasted images) and url-encoded "f=" after "name=" (insert in body)
    private function getUploadReferencedInBody(bool $onlyInserted = false): Uploads
    {
        $Uploads = new Uploads($this->Entity);
        $id = $Uploads->create(new CreateUploadFromLocalFile('example.png', dirname(__DIR__, 2) . '/_data/example.png'));
        $Uploads->setId($id);
        $longName = $Uploads->uploadData['long_name'];
        $inserted = sprintf(
            '<p><img src="app/download.php?name=example.png&amp;f=%s&amp;storage=%d" /></p>',
            rawurlencode($longName),
            $Uploads->uploadData['storage'],
        );
        $pasted = sprintf('<p><img src="app/download.php?f=%s" /></p>', $longName);
        $this->Entity->patch(Action::Update, array('body' => $onlyInserted ? $inserted : $pasted . $inserted));
        return $Uploads;
    }
}
