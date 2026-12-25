<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi ~ Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Enums\AccessType;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\FileFromString;
use Elabftw\Enums\Meaning;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Params\DisplayParams;
use Elabftw\Params\EntityParams;
use Elabftw\Params\ExtraFieldsOrderingParams;
use Elabftw\Services\Check;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\InputBag;

use function array_column;
use function array_filter;
use function bin2hex;
use function count;
use function is_array;
use function json_decode;
use function json_encode;
use function random_bytes;
use function rawurlencode;
use function reset;
use function sprintf;
use function str_replace;

/**
 * Behaviour shared by experiments, resources and their templates
 */
class EntityTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    protected function setUp(): void
    {
        $this->Users = $this->getRegularUserInTeam(1);
    }

    #[DataProvider('entityTypes')]
    public function testCreateAndDestroy(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $new = $Entity->create();
        $this->assertTrue((bool) Check::id($new));
        $Entity->setId($new);
        $Entity->canOrExplode(AccessType::Write);
        // archive
        $entityData = $Entity->patch(Action::Archive, array());
        $this->assertEquals(State::Archived->value, $entityData['state']);
        $this->assertEquals(1, $entityData['locked'], 'Entity should be locked when archived');
        // unarchive
        $entityData = $Entity->patch(Action::Unarchive, array());
        $this->assertEquals(State::Normal->value, $entityData['state']);
        // lock
        $entityData = $Entity->lock();
        $this->assertEquals(1, $entityData['locked']);
        // unlock
        $entityData = $Entity->unlock();
        $this->assertEquals(0, $entityData['locked']);
        // toggle locks
        $entityData = $Entity->toggleLock();
        $this->assertEquals(1, $entityData['locked']);
        $entityData = $Entity->toggleLock();
        $this->assertEquals(0, $entityData['locked']);
        // delete
        $entityData = $Entity->patch(Action::Destroy, array());
        $this->assertEquals(State::Deleted->value, $entityData['state']);
        // restore
        $entityData = $Entity->patch(Action::Restore, array());
        $this->assertEquals(State::Normal->value, $entityData['state']);
        $this->assertTrue($Entity->destroy());
    }

    #[DataProvider('entityTypes')]
    public function testPostActionCreate(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $id = $Entity->postAction(Action::Create, array('title' => 'Created with postAction'));
        $Entity->setId($id);
        $this->assertSame('Created with postAction', $Entity->entityData['title']);
        $this->assertSame($this->Users->userid, $Entity->entityData['userid']);
    }

    #[DataProvider('entityTypes')]
    public function testCreatedFrom(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->assertNull($Entity->entityData['created_from_type']);
        $this->assertNull($Entity->entityData['created_from_id']);
        // entities are created from templates, and templates from entities
        $sourceType = $type->asTemplateTypeOrNull() ?? $type->asEntityTypeOrNull();
        $sourceId = 12;
        $Entity->setId($Entity->create(createdFromType: $sourceType, createdFromId: $sourceId));
        $this->assertSame($sourceType?->toInt(), $Entity->entityData['created_from_type']);
        $this->assertSame($sourceId, $Entity->entityData['created_from_id']);
    }

    #[DataProvider('entityTypes')]
    public function testSetId(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $this->expectException(ImproperActionException::class);
        $Entity->setId(0);
    }

    #[DataProvider('entityTypes')]
    public function testCannotReadOneWithoutId(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->setId(null);
        $this->expectException(ImproperActionException::class);
        $Entity->readOne();
    }

    #[DataProvider('entityTypes')]
    public function testCannotCheckPermissionsWithoutId(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->setId(null);
        $this->expectException(ImproperActionException::class);
        $Entity->canOrExplode(AccessType::Read);
    }

    #[DataProvider('entityTypes')]
    public function testGetApiPath(EntityType $type): void
    {
        $this->assertSame(sprintf('api/v2/%s/', $type->value), $type->toInstance($this->Users)->getApiPath());
    }

    #[DataProvider('entityTypes')]
    public function testRead(EntityType $type): void
    {
        $title = 'searchable' . bin2hex(random_bytes(8));
        $Entity = $type->toInstance($this->Users);
        $DisplayParams = new DisplayParams($this->Users, $type, new InputBag(array('q' => $title)));
        // first search for it before creating it
        $this->assertEmpty($Entity->readAll($DisplayParams));
        // then create it so we can find it with a search
        $new = $Entity->create(title: $title);
        $this->assertSame(1, count($Entity->readAll($DisplayParams)));
        $Entity->setId($new);
        $Entity->canOrExplode(AccessType::Read);
        $entityData = $Entity->readOne();
        $this->assertTrue(is_array($entityData));
        $this->assertSame($title, $entityData['title']);
        $this->assertSame(State::Normal->value, $entityData['state']);
        // do a fastq read
        $DisplayParams->getQuery()->add(array('fastq' => 1));
        $this->assertNotEmpty($Entity->readAll($DisplayParams));
    }

    #[DataProvider('entityTypes')]
    public function testReadWithExtraFieldsColumns(EntityType $type): void
    {
        $title = 'extraFieldsColumns' . bin2hex(random_bytes(8));
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->create(title: $title));
        $Entity->patch(Action::Update, array('metadata' => json_encode(array(
            'extra_fields' => array(
                'Concentration' => array('type' => 'number', 'value' => '12.5', 'unit' => 'mM'),
                'Solvents' => array('type' => 'select', 'value' => array('water', 'ethanol'), 'allow_multi_values' => true),
                'with "quotes"' => array('type' => 'text', 'value' => 'quoted'),
            ),
        ))));
        $requested = array('Concentration', 'Solvents', 'with "quotes"', 'concentration', 'Not there');

        // search path
        $all = $Entity->readAll(new DisplayParams(
            $this->Users,
            $type,
            new InputBag(array('q' => $title, 'extra_fields' => $requested)),
        ));
        $this->assertCount(1, $all);
        $values = (array) $all[0]['extra_fields_values'];
        $this->assertSame(array('value' => '12.5', 'values' => array('12.5'), 'unit' => 'mM', 'type' => 'number'), $values['Concentration']);
        $this->assertSame('water, ethanol', $values['Solvents']['value']);
        $this->assertSame(array('water', 'ethanol'), $values['Solvents']['values']);
        $this->assertSame('quoted', $values['with "quotes"']['value']);
        // keys are matched exactly, and missing fields are absent
        $this->assertArrayNotHasKey('concentration', $values);
        $this->assertArrayNotHasKey('Not there', $values);

        // default page path
        $all = $Entity->readAll(new DisplayParams(
            requester: $this->Users,
            entityType: $type,
            query: new InputBag(array('extra_fields' => array('Concentration'))),
            limit: 50,
        ));
        $found = array_filter($all, fn(array $entity): bool => $entity['id'] === $Entity->id);
        $this->assertCount(1, $found);
        $this->assertSame('12.5', ((array) reset($found)['extra_fields_values'])['Concentration']['value']);

        // fast path (autocomplete)
        $all = $Entity->readAll(new DisplayParams(
            $this->Users,
            $type,
            new InputBag(array('fastq' => $title, 'extra_fields' => array('Concentration'))),
        ));
        $this->assertCount(1, $all);
        $this->assertSame('12.5', ((array) $all[0]['extra_fields_values'])['Concentration']['value']);

        // without the parameter, nothing is added
        $all = $Entity->readAll(new DisplayParams($this->Users, $type, new InputBag(array('q' => $title))));
        $this->assertArrayNotHasKey('extra_fields_values', $all[0]);
    }

    #[DataProvider('entityTypes')]
    public function testDefaultReadPaginatesPinnedEntitiesFirst(EntityType $type): void
    {
        // make sure there is a second page
        $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Pinned = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Pins = new Pins($Pinned);
        $Pins->togglePin();

        try {
            $firstPage = $Pinned->readAll(new DisplayParams(
                requester: $this->Users,
                entityType: $type,
                limit: 1,
            ));
            $secondPage = $Pinned->readAll(new DisplayParams(
                requester: $this->Users,
                entityType: $type,
                limit: 1,
                offset: 1,
            ));

            $this->assertSame($Pinned->id, $firstPage[0]['id']);
            $this->assertNotSame($Pinned->id, $secondPage[0]['id']);
        } finally {
            $Pins->cleanup();
        }
    }

    #[DataProvider('entityTypes')]
    public function testNullableCategoryFilterSqlIsGrouped(EntityType $type): void
    {
        // mixed `NULL` and `IN (...)` conditions must be grouped as a single SQL predicate
        $DisplayParams = new DisplayParams($this->Users, $type, new InputBag(array('category' => 'null,1')));
        $expected = 'AND (entity.category IS NULL OR entity.category IN (1))';
        $this->assertStringContainsString($expected, $DisplayParams->getFilterSql());
    }

    #[DataProvider('entityTypes')]
    public function testUpdate(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->assertEquals($this->Users->userid, $Entity->Users->userData['userid']);
        $entityData = $Entity->patch(Action::Update, array('title' => 'Untitled', 'date' => '20160729', 'body' => '<p>Body</p>'));
        $this->assertEquals('Untitled', $entityData['title']);
        $this->assertEquals('2016-07-29', $entityData['date']);
        $this->assertEquals('<p>Body</p>', $entityData['body']);
    }

    #[DataProvider('entityTypes')]
    public function testWrongActionOnUpdate(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->expectException(ImproperActionException::class);
        $Entity->patch(Action::NotifDestroy, array('unavailable' => 'action'));
    }

    #[DataProvider('entityTypes')]
    public function testMarkdownBodyPreservesDisplayMath(EntityType $type): void
    {
        $body = <<<'MARKDOWN'
            $$
            \begin{bmatrix}
            H & \mathbf{1} \\
            \mathbf{1}^{T} & 0
            \end{bmatrix}
            $$
            MARKDOWN;
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->create(body: $body, contentType: BodyContentType::Markdown));
        $entityData = $Entity->readOne();

        $this->assertSame($body, $entityData['body']);
        $this->assertStringContainsString('H &amp; \\mathbf{1}', $entityData['body_html']);
        $this->assertStringNotContainsString('<br', $entityData['body_html']);

        $updated = str_replace('H', 'G', $body);
        $entityData = $Entity->patch(Action::Update, array('body' => $updated));
        $this->assertSame($updated, $entityData['body']);
        $this->assertStringNotContainsString('&amp;', $entityData['body']);
    }

    #[DataProvider('entityTypes')]
    public function testBodyUpdateUsesFinalContentType(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $entityData = $Entity->patch(Action::Update, array(
            'body' => 'H & \\mathbf{1}',
            'content_type' => BodyContentType::Markdown->value,
        ));
        $this->assertSame('H & \\mathbf{1}', $entityData['body']);

        $entityData = $Entity->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
            'body' => '<p>safe</p><script>unsafe</script>',
        ));
        $this->assertSame('<p>safe</p>', $entityData['body']);
    }

    #[DataProvider('entityTypes')]
    public function testMarkdownToHtmlTypeOnlyUpdateSanitizesStoredBody(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->create(body: '<p>safe</p><script>unsafe</script>', contentType: BodyContentType::Markdown));

        $entityData = $Entity->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
        ));

        $this->assertSame('<p>safe</p>', $entityData['body']);
        $this->assertSame($entityData['body'], $entityData['body_html']);
    }

    #[DataProvider('entityTypes')]
    public function testMarkdownToHtmlBodyAppendSanitizesCompleteBody(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->create(body: '<p>stored</p><script>unsafe</script>', contentType: BodyContentType::Markdown));

        $entityData = $Entity->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
            'bodyappend' => '<p>appended</p>',
        ));

        $this->assertStringContainsString('<p>stored</p>', $entityData['body']);
        $this->assertStringContainsString('<p>appended</p>', $entityData['body']);
        $this->assertStringNotContainsString('<script', $entityData['body']);
        $this->assertSame($entityData['body'], $entityData['body_html']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateIncorrectState(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->expectException(ImproperActionException::class);
        $Entity->update(new EntityParams('state', '42'));
    }

    #[DataProvider('entityTypes')]
    public function testCannotUpdateDeletedEntity(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('state' => State::Deleted->value));
        $this->assertEquals(State::Deleted->value, $Entity->entityData['state']);
        // any other action than Restore is refused
        $this->expectException(UnprocessableContentException::class);
        $Entity->patch(Action::Update, array('title' => 'Changed title'));
    }

    #[DataProvider('entityTypes')]
    public function testCannotUpdateArchivedEntity(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('state' => State::Archived->value));
        $this->assertEquals(State::Archived->value, $Entity->entityData['state']);
        // any other action than Unarchive is refused
        $this->expectException(UnprocessableContentException::class);
        $Entity->patch(Action::Timestamp, array());
    }

    #[DataProvider('entityTypes')]
    public function testUpdateVisibility(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        foreach (array('canread_base', 'canwrite_base') as $column) {
            foreach (BasePermissions::cases() as $perm) {
                $entityData = $Entity->patch(Action::Update, array($column => $perm->value));
                $this->assertSame($perm->value, $entityData[$column]);
            }
        }
    }

    #[DataProvider('entityTypes')]
    public function testUpdateCategory(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $category = $this->getCategoryIdFor($type, $this->Users);
        $entityData = $Entity->patch(Action::Update, array('category' => (string) $category));
        $this->assertSame($category, $entityData['category']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateWithNegativeInt(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('category' => '-3', 'custom_id' => '-5'));
        $this->assertNull($Entity->entityData['category']);
        $this->assertNull($Entity->entityData['custom_id']);
    }

    #[DataProvider('entityTypes')]
    public function testMetadataMerge(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array(
            'metadata' => '{"extra_fields":{"Coffee":{"type":"number","value":"1"}}}',
        ));
        $Entity->patch(Action::Update, array(
            'metadatamerge' => '{"extra_fields":{"Coffee":{"value":"2"}}}',
        ));
        $metadata = json_decode($Entity->readOne()['metadata'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2', $metadata['extra_fields']['Coffee']['value']);
    }

    #[DataProvider('entityTypes')]
    public function testSign(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        // we need to generate a key
        $passphrase = 'correct horse battery staple';
        new SigKeys($Entity->Users)->postAction(Action::Create, array('passphrase' => $passphrase));
        // reload the Users object because we now have a key
        $Entity->Users->readOne();
        $entityData = $Entity->patch(Action::Sign, array(
            'passphrase' => $passphrase,
            'meaning' => (string) Meaning::Responsibility->value,
        ));
        $this->assertSame(1, $entityData['signature_count']);
    }

    #[DataProvider('entityTypes')]
    public function testDuplicate(EntityType $type): void
    {
        $title = 'Serge Gainsbourg';
        $body = 'Quand Gainsbarre se bourre, Gainsbourg se barre.';
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->create(title: $title, body: $body));
        $category = $this->getCategoryIdFor($type, $this->Users);
        $Entity->patch(Action::Update, array('category' => $category, 'hide_main_text' => 1));
        // add some uploads: only the active ones are duplicated
        $Entity->Uploads->createFromString(FileFromString::Json, 'normal.json', '{}');
        $archivedId = $Entity->Uploads->createFromString(FileFromString::Json, 'archived.json', '{}');
        $Entity->Uploads->setId($archivedId);
        $Entity->Uploads->patch(Action::Archive, array());
        // add a step too
        new Steps($Entity)->postAction(Action::Create, array('body' => 'some step'));

        $newId = $Entity->postAction(Action::Duplicate, array('copyFiles' => 1));
        $this->assertIsInt($newId);
        $New = $type->toInstance($this->Users, $newId);
        $this->assertSame($title . ' I', $New->entityData['title']);
        $this->assertSame($body, $New->entityData['body']);
        $this->assertSame($category, $New->entityData['category']);
        $this->assertEquals(1, $New->entityData['hide_main_text']);
        $this->assertCount(1, $New->Uploads->readAll());
        $this->assertCount(1, new Steps($New)->readAll());
    }

    #[DataProvider('entityTypes')]
    public function testDuplicateRewritesStepLinks(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $id = $Entity->create(title: 'step links', contentType: BodyContentType::Markdown);
        $Entity->setId($id);
        $stepId = new Steps($Entity)->postAction(Action::Create, array('body' => 'first step'));
        $otherLink = sprintf('[other entry](?mode=view&id=%d&highlightstep=%d#step_view_%d)', $id + 1000, $stepId, $stepId);
        // a link with a page names that page, it is not a link to this entry's own steps
        $pageLink = sprintf('[database entry](database.php?mode=view&id=%d&highlightstep=%d#step_view_%d)', $id, $stepId, $stepId);
        $Entity->patch(Action::Update, array('body' => sprintf("[first step](?mode=view&id=%d&highlightstep=%d#step_view_%d)\n\n%s\n\n%s", $id, $stepId, $stepId, $otherLink, $pageLink)));
        $newId = $Entity->postAction(Action::Duplicate, array());
        $New = $type->toInstance($this->Users, $newId);
        $newStepId = (int) new Steps($New)->readAll()[0]['id'];
        $body = (string) $New->entityData['body'];
        $this->assertStringContainsString(sprintf('[first step](?mode=view&id=%d&highlightstep=%d#step_view_%d)', $newId, $newStepId, $newStepId), $body);
        // a link to another entry and a link with a page are left alone
        $this->assertStringContainsString($otherLink, $body);
        $this->assertStringContainsString($pageLink, $body);
    }

    #[DataProvider('entityTypes')]
    public function testDuplicateWithoutFilesCopiesFilesLinkedInBody(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $linkedId = $Entity->Uploads->createFromString(FileFromString::Json, 'linked.json', '{}');
        $Entity->Uploads->createFromString(FileFromString::Json, 'not-linked.json', '{}');
        $longName = new Uploads($Entity, $linkedId)->uploadData['long_name'];
        $Entity->patch(Action::Update, array('body' => sprintf("<p><img src='app/download.php?f=%s&storage=1'></p>", $longName)));
        $newId = $Entity->postAction(Action::Duplicate, array('copyFiles' => 0));
        $New = $type->toInstance($this->Users, $newId);
        $uploads = $New->Uploads->readAll();
        $this->assertCount(1, $uploads);
        $this->assertSame('linked.json', $uploads[0]['real_name']);
        // the body now points to the copy, not to the file of the source entry
        $body = (string) $New->entityData['body'];
        $this->assertStringNotContainsString($longName, $body);
        $this->assertStringContainsString($uploads[0]['long_name'], $body);
    }

    #[DataProvider('entityTypes')]
    public function testDuplicateRewritesEncodedLinkAndStorage(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $linkedId = $Entity->Uploads->createFromString(FileFromString::Json, 'linked.json', '{}');
        $longName = new Uploads($Entity, $linkedId)->uploadData['long_name'];
        // link as inserted by the editor: url-encoded name, and a storage that is not the one of the copy
        $Entity->patch(Action::Update, array('body' => sprintf('<p><img src="app/download.php?name=linked.json&amp;f=%s&amp;storage=999"></p>', rawurlencode($longName))));
        $newId = $Entity->postAction(Action::Duplicate, array('copyFiles' => 0));
        $New = $type->toInstance($this->Users, $newId);
        $uploads = $New->Uploads->readAll();
        $this->assertCount(1, $uploads);
        $body = (string) $New->entityData['body'];
        $this->assertStringContainsString(sprintf('f=%s&amp;storage=%d', rawurlencode($uploads[0]['long_name']), $uploads[0]['storage']), $body);
        $this->assertStringNotContainsString('storage=999', $body);
    }

    #[DataProvider('entityTypes')]
    public function testInsertTags(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $this->assertIsInt($Entity->create(tags: array('tag-bbbtbtbt', 'tag-auristearuiset')));
    }

    #[DataProvider('entityTypes')]
    public function testGetTags(EntityType $type): void
    {
        $Entity = $type->toInstance($this->Users);
        $this->assertEmpty($Entity->getTags(array(array('id' => 0))));
        $this->assertIsArray($Entity->getTags(array(array('id' => 1), array('id' => 2))));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonField(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        // set some metadata, spaces after colons and commas are important as this is how metadata gets return from MySQL
        $metadata = '{"extra_fields": {"test": {"type": "text", "value": "%s"}, "multiselect": {"type": "select", "value": ["val1", "val2", "val3"], "options": ["val1", "val2", "val3", "val4"], "allow_multi_values": true}}}';
        $res = $Entity->patch(Action::Update, array('metadata' => $metadata));
        $this->assertEquals($metadata, $res['metadata']);
        // update the field
        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'test' => 'some text'));
        $this->assertEquals(sprintf($metadata, 'some text'), $res['metadata']);
        // update the multi select so we go in the is_array branch for the changelog value
        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'multiselect' => array('val1', 'val2')));
        $decoded = json_decode($res['metadata'], true);
        $this->assertEquals(array('val1', 'val2'), $decoded['extra_fields']['multiselect']['value']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldWithMultipleTextValues(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["old"], "allow_multi_values": true}}}'));

        // arrays are also accepted for non-select field types
        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'multitext' => array('first', 'second')));
        $decoded = json_decode($res['metadata'], true);
        $this->assertEquals(array('first', 'second'), $decoded['extra_fields']['multitext']['value']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldWithApostropheInName(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"l\'appartement": {"type": "text", "value": "old"}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            "l'appartement" => 'new',
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame('new', $decoded['extra_fields']["l'appartement"]['value']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldWithOntologyTerm(EntityType $type): void
    {
        $nucleus = 'http://purl.obolibrary.org/obo/GO_0005634';
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"Location": {"type": "text", "value": "", "field_name_ontology": {"ontology": "go", "iri": "http://purl.obolibrary.org/obo/GO_0005575", "label": "cellular_component"}, "value_ontology": {"ontology": "go"}}}}'));

        // the label is the value, the IRI is stored next to it
        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'Location' => array('value' => 'nucleus', 'value_iri' => $nucleus),
        ));
        $field = json_decode($res['metadata'], true)['extra_fields']['Location'];
        $this->assertSame('nucleus', $field['value']);
        $this->assertSame($nucleus, $field['value_iri']);
        // the annotation of the field is untouched
        $this->assertSame('cellular_component', $field['field_name_ontology']['label']);

        // emptying the value removes the IRI
        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'Location' => ''));
        $this->assertArrayNotHasKey('value_iri', json_decode($res['metadata'], true)['extra_fields']['Location']);

        // free text is refused in an ontology-controlled field
        $this->expectException(ImproperActionException::class);
        $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'Location' => 'somewhere'));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldDerivesIriOfOntologyOption(EntityType $type): void
    {
        $mito = 'http://purl.obolibrary.org/obo/GO_0005739';
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"Organelle": {"type": "radio", "value": "", "options": ["nucleus", "mitochondrion", "other"], "option_iris": ["http://purl.obolibrary.org/obo/GO_0005634", "' . $mito . '", ""]}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'Organelle' => 'mitochondrion'));
        $this->assertSame($mito, json_decode($res['metadata'], true)['extra_fields']['Organelle']['value_iri']);
        // a plain option has no IRI
        $res = $Entity->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'Organelle' => 'other'));
        $this->assertArrayNotHasKey('value_iri', json_decode($res['metadata'], true)['extra_fields']['Organelle']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldWithValueLabels(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "value_labels": ["Old label", "Other label"], "allow_multi_values": true}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array('Other label'),
            ),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(array('other'), $decoded['extra_fields']['multitext']['value']);
        $this->assertSame(array('Other label'), $decoded['extra_fields']['multitext']['value_labels']);

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => null,
            ),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertArrayNotHasKey('value_labels', $decoded['extra_fields']['multitext']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldAcceptsShortValueLabels(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "allow_multi_values": true}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('old', 'other'),
                'value_labels' => array('Old label'),
            ),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(array('old', 'other'), $decoded['extra_fields']['multitext']['value']);
        $this->assertSame(array('Old label'), $decoded['extra_fields']['multitext']['value_labels']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsTooManyValueLabelsAfterNormalization(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "allow_multi_values": true}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                // A scalar is normalized to one value for a multi-value field.
                'value' => 'other',
                'value_labels' => array('Other label', 'Extra label'),
            ),
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsNonSequentialValueLabels(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["other"], "allow_multi_values": true}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array(1 => 'Other label'),
            ),
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsNonStringValueLabels(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": ["other"], "allow_multi_values": true}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array('Other label', 123),
            ),
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldWithMultipleCompoundValues(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"components": {"type": "compounds", "value": [], "allow_multi_values": true}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'components' => array(424242, 424243),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(array(424242, 424243), $decoded['extra_fields']['components']['value']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldNormalizesValue(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"quantity": {"type": "number", "value": ""}}}'));

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'quantity' => '12,5',
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame('12.5', $decoded['extra_fields']['quantity']['value']);

        $res = $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'quantity' => 12.5,
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(12.5, $decoded['extra_fields']['quantity']['value']);
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsMultipleValuesForSingleField(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"test": {"type": "text", "value": "old"}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field test expects a single value.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'test' => array('first', 'second'),
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsInvalidSelectOption(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"choice": {"type": "select", "value": "A", "options": ["A", "B"]}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field choice contains an invalid option.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'choice' => 'C',
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateJsonFieldRejectsNestedMultipleValues(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('metadata' => '{"extra_fields": {"multitext": {"type": "text", "value": [], "allow_multi_values": true}}}'));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext contains an invalid value.');
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(array('nested')),
        ));
    }

    #[DataProvider('entityTypes')]
    public function testUpdateExtraFieldsOrdering(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $metadata = '{"extra_fields": {"test": {"type": "text", "value": "%s"}, "multiselect": {"type": "select", "value": ["val1", "val2", "val3"], "options": ["val1", "val2", "val3", "val4"], "allow_multi_values": true}}}';
        $Entity->patch(Action::Update, array('metadata' => $metadata));
        $OrderingParams = new ExtraFieldsOrderingParams(array(
            'entity' => array('type' => $type->value, 'id' => (string) $Entity->id),
            'ordering' => array('multiselect', 'test'),
            'table' => 'extra_fields',
        ));
        $entityData = $Entity->updateExtraFieldsOrdering($OrderingParams);
        $decoded = json_decode($entityData['metadata'], true);
        $this->assertEquals(0, $decoded['extra_fields']['multiselect']['position']);
        $this->assertEquals(1, $decoded['extra_fields']['test']['position']);
    }

    // a public entry moved to the trash must only stay visible to those who can restore it
    #[DataProvider('entityTypes')]
    public function testDeletedPublicEntryIsHiddenFromReaders(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array(
            'canread_base' => BasePermissions::Full->value,
            'canwrite_base' => BasePermissions::User->value,
        ));
        $id = $Entity->id;
        $this->assertIsInt($id);
        $Entity->destroy();
        $trash = new InputBag(array('state' => (string) State::Deleted->value));

        // the owner can still read it and list it, to restore it
        $this->assertSame(State::Deleted->value, $Entity->readOne()['state']);
        $Owned = $type->toInstance($this->Users);
        $this->assertContains($id, array_column($Owned->readAll($Owned->getQueryParams($trash)), 'id'));

        $readers = array(
            new AnonymousUser(1),
            $this->getRegularUserInTeam(1, array($this->Users->userid)),
        );
        foreach ($readers as $reader) {
            $Reader = $type->toInstance($reader);
            $this->assertNotContains($id, array_column($Reader->readAll($Reader->getQueryParams($trash)), 'id'));
            try {
                // setId() reads the entry
                $Reader->setId($id);
                $this->fail('A deleted entry must not be readable without write access.');
            } catch (ResourceNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
