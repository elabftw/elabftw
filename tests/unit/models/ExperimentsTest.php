<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\FileFromString;
use Elabftw\Enums\Meaning;
use Elabftw\Enums\AccessType;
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
use Symfony\Component\HttpFoundation\InputBag;

use function bin2hex;
use function count;
use function is_array;
use function json_decode;
use function random_bytes;
use function rawurlencode;
use function sprintf;
use function str_replace;
use function json_encode;
use function array_column;
use function array_filter;
use function reset;

class ExperimentsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    private Experiments $Experiments;

    protected function setUp(): void
    {
        $this->Users = $this->getRandomUserInTeam(1);
        $this->Experiments = $this->getFreshExperimentWithGivenUser($this->Users);
    }

    public function testCreateAndDestroy(): void
    {
        $new = $this->Experiments->create();
        $this->assertTrue((bool) Check::id($new));
        $this->Experiments->setId($new);
        $this->Experiments->canOrExplode(AccessType::Write);
        // test archive too
        $exp = $this->Experiments->patch(Action::Archive, array());
        $this->assertIsArray($exp);
        $this->assertEquals(State::Archived->value, $exp['state']);
        $this->assertEquals(1, $exp['locked'], 'Entity should be locked when archived');
        // unarchive (should also unlock)
        $exp = $this->Experiments->patch(Action::Unarchive, array());
        $this->assertIsArray($exp);
        $this->assertEquals(State::Normal->value, $exp['state']);
        // lock
        $exp = $this->Experiments->lock();
        $this->assertEquals(1, $exp['locked']);
        // unlock
        $exp = $this->Experiments->unlock();
        $this->assertEquals(0, $exp['locked']);
        // toggle locks
        $exp = $this->Experiments->toggleLock();
        $this->assertEquals(1, $exp['locked']);
        $exp = $this->Experiments->toggleLock();
        $this->assertEquals(0, $exp['locked']);
        // test delete
        $exp = $this->Experiments->patch(Action::Destroy, array());
        $this->assertEquals(State::Deleted->value, $exp['state']);
        // test restore
        $exp = $this->Experiments->patch(Action::Restore, array());
        $this->assertEquals(State::Normal->value, $exp['state']);
        $this->Experiments->destroy();
        $Templates = new Templates($this->Users);
        $tpl = $Templates->create(title: 'my template');
        $new = $this->Experiments->postAction(Action::Create, array('template' => $tpl));
        $this->assertTrue((bool) Check::id($new));
        $newExp = new Experiments($this->Users, $new);
        $this->assertTrue($newExp->destroy());
    }

    public function testSetId(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->Experiments->setId(0);
    }

    public function testRead(): void
    {
        $title = 'uP75wAqLqTXxqnxSK5CDDyniHFfj';
        $query = new InputBag(array('q' => $title));
        $DisplayParams = new DisplayParams($this->Users, EntityType::Experiments, $query);
        $all = $this->Experiments->readAll($DisplayParams);
        // first search for it before creating it
        $this->assertTrue(empty($all));
        // then create it so we can find it with a search
        $new = $this->Experiments->create(title: $title);
        $all = $this->Experiments->readAll($DisplayParams);
        $this->assertEquals(1, count($all));
        $this->Experiments->setId($new);
        $this->Experiments->canOrExplode(AccessType::Read);
        $experiment = $this->Experiments->readOne();
        $this->assertTrue(is_array($experiment));
        $this->assertEquals($title, $experiment['title']);
        $this->assertEquals(State::Normal->value, $experiment['state']);
        // do a fastq read
        $DisplayParams->getQuery()->add(array('fastq' => 1));
        $fast = $this->Experiments->readAll($DisplayParams);
        $this->assertNotEmpty($fast);
    }

    public function testReadWithExtraFieldsColumns(): void
    {
        $title = 'extraFieldsColumns' . bin2hex(random_bytes(8));
        $this->Experiments->setId($this->Experiments->create(title: $title));
        $this->Experiments->patch(Action::Update, array('metadata' => json_encode(array(
            'extra_fields' => array(
                'Concentration' => array('type' => 'number', 'value' => '12.5', 'unit' => 'mM'),
                'Solvents' => array('type' => 'select', 'value' => array('water', 'ethanol'), 'allow_multi_values' => true),
                'with "quotes"' => array('type' => 'text', 'value' => 'quoted'),
            ),
        ))));
        $requested = array('Concentration', 'Solvents', 'with "quotes"', 'concentration', 'Not there');

        // search path
        $all = $this->Experiments->readAll(new DisplayParams(
            $this->Users,
            EntityType::Experiments,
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
        $all = $this->Experiments->readAll(new DisplayParams(
            requester: $this->Users,
            entityType: EntityType::Experiments,
            query: new InputBag(array('extra_fields' => array('Concentration'))),
            limit: 50,
        ));
        $found = array_filter($all, fn(array $entity): bool => $entity['id'] === $this->Experiments->id);
        $this->assertCount(1, $found);
        $this->assertSame('12.5', ((array) reset($found)['extra_fields_values'])['Concentration']['value']);

        // fast path (autocomplete)
        $all = $this->Experiments->readAll(new DisplayParams(
            $this->Users,
            EntityType::Experiments,
            new InputBag(array('fastq' => $title, 'extra_fields' => array('Concentration'))),
        ));
        $this->assertCount(1, $all);
        $this->assertSame('12.5', ((array) $all[0]['extra_fields_values'])['Concentration']['value']);

        // without the parameter, nothing is added
        $all = $this->Experiments->readAll(new DisplayParams($this->Users, EntityType::Experiments, new InputBag(array('q' => $title))));
        $this->assertArrayNotHasKey('extra_fields_values', $all[0]);
    }

    public function testDefaultReadPaginatesPinnedEntitiesFirst(): void
    {
        $pinnedId = $this->Experiments->create(title: 'Pinned fast read entity');
        $PinnedExperiment = new Experiments($this->Users, $pinnedId);
        new Pins($PinnedExperiment)->togglePin();

        $firstPage = $this->Experiments->readAll(new DisplayParams(
            requester: $this->Users,
            entityType: EntityType::Experiments,
            limit: 1,
        ));
        $secondPage = $this->Experiments->readAll(new DisplayParams(
            requester: $this->Users,
            entityType: EntityType::Experiments,
            limit: 1,
            offset: 1,
        ));

        self::assertSame($pinnedId, $firstPage[0]['id']);
        self::assertNotSame($pinnedId, $secondPage[0]['id']);
    }

    public function testUpdate(): void
    {
        $new = $this->Experiments->create();
        $this->Experiments->setId($new);
        $this->assertEquals($new, $this->Experiments->id);
        $this->assertEquals($this->Users->userid, $this->Experiments->Users->userData['userid']);
        $entityData = $this->Experiments->patch(Action::Update, array('title' => 'Untitled', 'date' => '20160729', 'body' => '<p>Body</p>'));
        $this->assertEquals('Untitled', $entityData['title']);
        $this->assertEquals('2016-07-29', $entityData['date']);
        $this->assertEquals('<p>Body</p>', $entityData['body']);
    }

    public function testMarkdownBodyPreservesDisplayMath(): void
    {
        $body = <<<'MARKDOWN'
            $$
            \begin{bmatrix}
            H & \mathbf{1} \\
            \mathbf{1}^{T} & 0
            \end{bmatrix}
            $$
            MARKDOWN;
        $new = $this->Experiments->create(body: $body, contentType: BodyContentType::Markdown);
        $this->Experiments->setId($new);
        $entityData = $this->Experiments->readOne();

        $this->assertSame($body, $entityData['body']);
        $this->assertStringContainsString('H &amp; \\mathbf{1}', $entityData['body_html']);
        $this->assertStringNotContainsString('<br', $entityData['body_html']);

        $updated = str_replace('H', 'G', $body);
        $entityData = $this->Experiments->patch(Action::Update, array('body' => $updated));
        $this->assertSame($updated, $entityData['body']);
        $this->assertStringNotContainsString('&amp;', $entityData['body']);
    }

    public function testBodyUpdateUsesFinalContentType(): void
    {
        $new = $this->Experiments->create();
        $this->Experiments->setId($new);
        $entityData = $this->Experiments->patch(Action::Update, array(
            'body' => 'H & \\mathbf{1}',
            'content_type' => BodyContentType::Markdown->value,
        ));
        $this->assertSame('H & \\mathbf{1}', $entityData['body']);

        $entityData = $this->Experiments->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
            'body' => '<p>safe</p><script>unsafe</script>',
        ));
        $this->assertSame('<p>safe</p>', $entityData['body']);
    }

    public function testMarkdownToHtmlTypeOnlyUpdateSanitizesStoredBody(): void
    {
        $body = '<p>safe</p><script>unsafe</script>';
        $new = $this->Experiments->create(body: $body, contentType: BodyContentType::Markdown);
        $this->Experiments->setId($new);

        $entityData = $this->Experiments->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
        ));

        $this->assertSame('<p>safe</p>', $entityData['body']);
        $this->assertSame($entityData['body'], $entityData['body_html']);
    }

    public function testMarkdownToHtmlBodyAppendSanitizesCompleteBody(): void
    {
        $body = '<p>stored</p><script>unsafe</script>';
        $new = $this->Experiments->create(body: $body, contentType: BodyContentType::Markdown);
        $this->Experiments->setId($new);

        $entityData = $this->Experiments->patch(Action::Update, array(
            'content_type' => BodyContentType::Html->value,
            'bodyappend' => '<p>appended</p>',
        ));

        $this->assertStringContainsString('<p>stored</p>', $entityData['body']);
        $this->assertStringContainsString('<p>appended</p>', $entityData['body']);
        $this->assertStringNotContainsString('<script', $entityData['body']);
        $this->assertSame($entityData['body'], $entityData['body_html']);
    }

    public function testUpdateIncorrectState(): void
    {
        $new = $this->Experiments->create();
        $this->Experiments->setId($new);
        $this->expectException(ImproperActionException::class);
        $this->Experiments->update(new EntityParams('state', '42'));
    }

    public function testCannotUpdateDeletedExperiment(): void
    {
        $new = $this->Experiments->create();
        $this->Experiments->setId($new);
        $this->Experiments->patch(Action::Update, array('state' => State::Deleted->value));
        $this->assertEquals(State::Deleted->value, $this->Experiments->entityData['state']);
        // Any other action than Action::Restore returns an UnprocessableContent
        $this->expectException(UnprocessableContentException::class);
        $this->Experiments->patch(Action::Update, array('title' => 'Changed title'));
    }

    public function testCannotUpdateArchivedExperiment(): void
    {
        $new = $this->Experiments->create();
        $this->Experiments->setId($new);
        $this->Experiments->patch(Action::Update, array('state' => State::Archived->value));
        $this->assertEquals(State::Archived->value, $this->Experiments->entityData['state']);
        // Any other action than Action::Unarchive returns an UnprocessableContent
        $this->expectException(UnprocessableContentException::class);
        $this->Experiments->patch(Action::Timestamp, array());
    }

    public function testUpdateVisibility(): void
    {
        $matrix = array('canread_base', 'canwrite_base');
        foreach ($matrix as $column) {
            foreach (BasePermissions::cases() as $perm) {
                $this->assertIsArray($this->Experiments->patch(Action::Update, array($column => $perm->value)));
            }
        }
    }

    public function testUpdateCategory(): void
    {
        $this->assertIsArray($this->Experiments->patch(Action::Update, array('category' => '3')));
    }

    public function testUpdateWithNegativeInt(): void
    {
        $this->assertIsArray($this->Experiments->patch(Action::Update, array('category' => '-3', 'custom_id' => '-5')));
        $this->assertNull($this->Experiments->entityData['category']);
        $this->assertNull($this->Experiments->entityData['custom_id']);
    }

    public function testCustomId(): void
    {
        // give it a category
        $this->Experiments->patch(Action::Update, array('category' => 1));
        $patched = $this->Experiments->patch(Action::SetNextCustomId, array());
        $firstCustomId = $patched['custom_id'];
        $this->assertGreaterThan(0, $firstCustomId);
        $patched = $this->Experiments->patch(Action::SetNextCustomId, array());
        $this->assertSame($firstCustomId, $patched['custom_id']);
        // now with another one of the same category
        $fresh = $this->getFreshExperiment();
        $fresh->patch(Action::Update, array('category' => 1));
        $patched = $fresh->patch(Action::SetNextCustomId, array());
        $this->assertSame($firstCustomId + 1, $patched['custom_id']);
        // now get an exception without a category set
        $this->expectException(ImproperActionException::class);
        $this->getFreshExperiment()->patch(Action::SetNextCustomId, array());
    }

    public function testSign(): void
    {
        // we need to generate a key
        $passphrase = 'correct horse battery staple';
        $SigKeys = new SigKeys($this->Experiments->Users);
        $SigKeys->postAction(Action::Create, array('passphrase' => $passphrase));
        // reload the Users object because we now have a key
        $this->Experiments->Users->readOne();
        $this->assertIsArray($this->Experiments->patch(Action::Sign, array(
            'passphrase' => $passphrase,
            'meaning' => (string) Meaning::Responsibility->value,
        )));
    }

    public function testCreateFromTemplateRewritesStepLinks(): void
    {
        $Templates = new Templates($this->Users);
        $tplId = $Templates->create(title: 'step links');
        $tpl = new Templates($this->Users, $tplId);
        $stepId = new Steps($tpl)->postAction(Action::Create, array('body' => 'first step'));
        // an embedded upload makes Uploads->duplicate() patch the body of the new entry too
        $uploadId = $tpl->Uploads->createFromString(FileFromString::Json, 'embedded.json', '{}');
        $longName = new Uploads($tpl, $uploadId)->uploadData['long_name'];
        $tpl->patch(Action::Update, array('body' => sprintf(
            "<p><a href='app/download.php?f=%s&storage=1'>embedded.json</a></p><p><a href='?mode=view&id=%d&highlightstep=%d#step_view_%d'>first step</a></p>",
            $longName,
            $tplId,
            $stepId,
            $stepId,
        )));
        $newId = $this->Experiments->postAction(Action::Create, array('template' => $tplId));
        $exp = new Experiments($this->Users, $newId);
        $newStepId = (int) new Steps($exp)->readAll()[0]['id'];
        $body = (string) $exp->entityData['body'];
        $newLink = sprintf('?mode=view&amp;id=%d&amp;highlightstep=%d#step_view_%d', $newId, $newStepId, $newStepId);
        $oldLink = sprintf('?mode=view&amp;id=%d&amp;highlightstep=%d#step_view_%d', $tplId, $stepId, $stepId);
        $this->assertStringContainsString($newLink, $body);
        // template and experiment ids can be equal, then the old link is the new one
        if ($oldLink !== $newLink) {
            $this->assertStringNotContainsString($oldLink, $body);
        }
        // the upload link was rewritten too
        $this->assertStringNotContainsString($longName, $body);
    }

    public function testDuplicateRewritesStepLinks(): void
    {
        $id = $this->Experiments->create(title: 'step links', contentType: BodyContentType::Markdown);
        $Experiment = new Experiments($this->Users, $id);
        $stepId = new Steps($Experiment)->postAction(Action::Create, array('body' => 'first step'));
        $otherLink = sprintf('[other entry](?mode=view&id=%d&highlightstep=%d#step_view_%d)', $id + 1000, $stepId, $stepId);
        // a link with a page names that page, it is not a link to this entry's own steps
        $pageLink = sprintf('[database entry](database.php?mode=view&id=%d&highlightstep=%d#step_view_%d)', $id, $stepId, $stepId);
        $Experiment->patch(Action::Update, array('body' => sprintf("[first step](?mode=view&id=%d&highlightstep=%d#step_view_%d)\n\n%s\n\n%s", $id, $stepId, $stepId, $otherLink, $pageLink)));
        $newId = $Experiment->postAction(Action::Duplicate, array());
        $new = new Experiments($this->Users, $newId);
        $newStepId = (int) new Steps($new)->readAll()[0]['id'];
        $body = (string) $new->entityData['body'];
        $this->assertStringContainsString(sprintf('[first step](?mode=view&id=%d&highlightstep=%d#step_view_%d)', $newId, $newStepId, $newStepId), $body);
        // a link to another entry and a link with a page are left alone
        $this->assertStringContainsString($otherLink, $body);
        $this->assertStringContainsString($pageLink, $body);
    }

    public function testDuplicate(): void
    {
        $linkTargetExperimentId = $this->Experiments->create();
        $this->Experiments->ExperimentsLinks->setId($linkTargetExperimentId);
        $this->Experiments->canOrExplode(AccessType::Read);
        // add specific permissions so we can check it later in the duplicated entry
        $canread = BasePermissions::Organization;
        $canwrite = BasePermissions::UserOnly;
        // also add some custom settings like hiding main text
        $this->Experiments->patch(Action::Update, array('canread_base' => $canread->value, 'canwrite_base' => $canwrite->value, 'hide_main_text' => 1));
        // add some steps and links in there, too
        new Steps($this->Experiments)->postAction(Action::Create, array('body' => 'some step'));
        $this->Experiments->ExperimentsLinks->postAction(Action::Create, array());
        // add some uploads
        $this->Experiments->Uploads->createFromString(FileFromString::Json, 'normal.json', '{}');
        $archivedId = $this->Experiments->Uploads->createFromString(FileFromString::Json, 'archived.json', '{}');
        $this->Experiments->Uploads->setId($archivedId);
        $this->Experiments->Uploads->patch(Action::Archive, array());
        $id = $this->Experiments->postAction(Action::Duplicate, array('copyFiles' => 1));
        $this->assertIsInt($id);
        $new = new Experiments($this->Users, $id);
        $this->assertEquals($canread->value, $new->entityData['canread_base']);
        $this->assertEquals($canwrite->value, $new->entityData['canwrite_base']);
        $this->assertEquals(1, $new->entityData['hide_main_text']);
        // only active files are duplicated
        $this->assertCount(1, $new->Uploads->readAll());
    }

    public function testDuplicateWithoutFilesCopiesFilesLinkedInBody(): void
    {
        $id = $this->Experiments->create(title: 'linked files');
        $Experiment = new Experiments($this->Users, $id);
        $linkedId = $Experiment->Uploads->createFromString(FileFromString::Json, 'linked.json', '{}');
        $Experiment->Uploads->createFromString(FileFromString::Json, 'not-linked.json', '{}');
        $longName = new Uploads($Experiment, $linkedId)->uploadData['long_name'];
        $Experiment->patch(Action::Update, array('body' => sprintf("<p><img src='app/download.php?f=%s&storage=1'></p>", $longName)));
        $newId = $Experiment->postAction(Action::Duplicate, array('copyFiles' => 0));
        $new = new Experiments($this->Users, $newId);
        $uploads = $new->Uploads->readAll();
        $this->assertCount(1, $uploads);
        $this->assertSame('linked.json', $uploads[0]['real_name']);
        // the body now points to the copy, not to the file of the source entry
        $body = (string) $new->entityData['body'];
        $this->assertStringNotContainsString($longName, $body);
        $this->assertStringContainsString($uploads[0]['long_name'], $body);
    }

    public function testDuplicateRewritesEncodedLinkAndStorage(): void
    {
        $id = $this->Experiments->create(title: 'encoded link');
        $Experiment = new Experiments($this->Users, $id);
        $linkedId = $Experiment->Uploads->createFromString(FileFromString::Json, 'linked.json', '{}');
        $longName = new Uploads($Experiment, $linkedId)->uploadData['long_name'];
        // link as inserted by the editor: url-encoded name, and a storage that is not the one of the copy
        $Experiment->patch(Action::Update, array('body' => sprintf('<p><img src="app/download.php?name=linked.json&amp;f=%s&amp;storage=999"></p>', rawurlencode($longName))));
        $newId = $Experiment->postAction(Action::Duplicate, array('copyFiles' => 0));
        $new = new Experiments($this->Users, $newId);
        $uploads = $new->Uploads->readAll();
        $this->assertCount(1, $uploads);
        $body = (string) $new->entityData['body'];
        $this->assertStringContainsString(sprintf('f=%s&amp;storage=%d', rawurlencode($uploads[0]['long_name']), $uploads[0]['storage']), $body);
        $this->assertStringNotContainsString('storage=999', $body);
    }

    public function testInsertTags(): void
    {
        $this->assertIsInt($this->Experiments->create(tags: array('tag-bbbtbtbt', 'tag-auristearuiset')));
    }

    public function testGetTags(): void
    {
        $res = $this->Experiments->getTags(array(array('id' => 0)));
        $this->assertEmpty($res);
        $res = $this->Experiments->getTags(array(array('id' => 1), array('id' => 2)));
        $this->assertIsArray($res);
    }

    public function testGetTimestampLastMonth(): void
    {
        $before = $this->Experiments->getTimestampLastMonth();
        $this->Experiments->timestamp();
        $this->assertSame($before + 1, $this->Experiments->getTimestampLastMonth());
    }

    public function testUpdateJsonField(): void
    {
        // set some metadata, spaces after colons and commas are important as this is how metadata gets return from MySQL
        $metadata = '{"extra_fields": {"test": {"type": "text", "value": "%s"}, "multiselect": {"type": "select", "value": ["val1", "val2", "val3"], "options": ["val1", "val2", "val3", "val4"], "allow_multi_values": true}}}';
        $res = $this->Experiments->patch(Action::Update, array('metadata' => $metadata));
        $this->assertEquals($metadata, $res['metadata']);
        // update the field
        $res = $this->Experiments->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'test' => 'some text'));
        $this->assertEquals(sprintf($metadata, 'some text'), $res['metadata']);
        // update the multi select so we go in the is_array branch for the changelog value
        $res = $this->Experiments->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'multiselect' => array('val1', 'val2')));
        $decoded = json_decode($res['metadata'], true);
        $this->assertEquals(array('val1', 'val2'), $decoded['extra_fields']['multiselect']['value']);
    }

    public function testUpdateJsonFieldWithMultipleTextValues(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["old"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        // arrays are also accepted for non-select field types
        $res = $this->Experiments->patch(Action::UpdateMetadataField, array('action' => Action::UpdateMetadataField->value, 'multitext' => array('first', 'second')));
        $decoded = json_decode($res['metadata'], true);
        $this->assertEquals(array('first', 'second'), $decoded['extra_fields']['multitext']['value']);
    }

    public function testUpdateJsonFieldWithApostropheInName(): void
    {
        $metadata = '{"extra_fields": {"l\'appartement": {"type": "text", "value": "old"}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            "l'appartement" => 'new',
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame('new', $decoded['extra_fields']["l'appartement"]['value']);
    }

    public function testUpdateJsonFieldWithValueLabels(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "value_labels": ["Old label", "Other label"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array('Other label'),
            ),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(array('other'), $decoded['extra_fields']['multitext']['value']);
        $this->assertSame(array('Other label'), $decoded['extra_fields']['multitext']['value_labels']);

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => null,
            ),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertArrayNotHasKey('value_labels', $decoded['extra_fields']['multitext']);
    }

    public function testUpdateJsonFieldAcceptsShortValueLabels(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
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

    public function testUpdateJsonFieldRejectsTooManyValueLabelsAfterNormalization(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["old", "other"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                // A scalar is normalized to one value for a multi-value field.
                'value' => 'other',
                'value_labels' => array('Other label', 'Extra label'),
            ),
        ));
    }

    public function testUpdateJsonFieldRejectsNonSequentialValueLabels(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["other"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array(1 => 'Other label'),
            ),
        ));
    }

    public function testUpdateJsonFieldRejectsNonStringValueLabels(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": ["other"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext has invalid value labels.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(
                'value' => array('other'),
                'value_labels' => array('Other label', 123),
            ),
        ));
    }

    public function testUpdateJsonFieldWithMultipleCompoundValues(): void
    {
        $metadata = '{"extra_fields": {"components": {"type": "compounds", "value": [], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'components' => array(424242, 424243),
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(array(424242, 424243), $decoded['extra_fields']['components']['value']);
    }

    public function testUpdateJsonFieldNormalizesValue(): void
    {
        $metadata = '{"extra_fields": {"quantity": {"type": "number", "value": ""}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'quantity' => '12,5',
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame('12.5', $decoded['extra_fields']['quantity']['value']);

        $res = $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'quantity' => 12.5,
        ));
        $decoded = json_decode($res['metadata'], true);
        $this->assertSame(12.5, $decoded['extra_fields']['quantity']['value']);
    }

    public function testUpdateJsonFieldRejectsMultipleValuesForSingleField(): void
    {
        $metadata = '{"extra_fields": {"test": {"type": "text", "value": "old"}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field test expects a single value.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'test' => array('first', 'second'),
        ));
    }

    public function testUpdateJsonFieldRejectsInvalidSelectOption(): void
    {
        $metadata = '{"extra_fields": {"choice": {"type": "select", "value": "A", "options": ["A", "B"]}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field choice contains an invalid option.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'choice' => 'C',
        ));
    }

    public function testUpdateJsonFieldRejectsNestedMultipleValues(): void
    {
        $metadata = '{"extra_fields": {"multitext": {"type": "text", "value": [], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('Metadata field multitext contains an invalid value.');
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            'multitext' => array(array('nested')),
        ));
    }

    public function testUpdateJsonFieldRejectsSelfLinkInMultipleValues(): void
    {
        $fieldName = "l'expérience associée";
        $metadata = json_encode(array(
            'extra_fields' => array(
                $fieldName => array(
                    'type' => 'experiments',
                    'value' => array(),
                    'allow_multi_values' => true,
                ),
            ),
        ), JSON_THROW_ON_ERROR);
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $this->Experiments->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            $fieldName => array(0, $this->Experiments->id),
        ));
    }

    public function testUpdateExtraFieldsOrdering(): void
    {
        // create some metadata first
        $metadata = '{"extra_fields": {"test": {"type": "text", "value": "%s"}, "multiselect": {"type": "select", "value": ["val1", "val2", "val3"], "options": ["val1", "val2", "val3", "val4"], "allow_multi_values": true}}}';
        $this->Experiments->patch(Action::Update, array('metadata' => $metadata));
        // now update ordering of fields
        $OrderingParams = new ExtraFieldsOrderingParams(array(
            'entity' => array('type' => EntityType::Experiments->value, 'id' => '123'),
            'ordering' => array('multiselect', 'test'),
            'table' => 'extra_fields',
        ));
        $entityData = $this->Experiments->updateExtraFieldsOrdering($OrderingParams);
        $decoded = json_decode($entityData['metadata'], true);
        $this->assertEquals(0, $decoded['extra_fields']['multiselect']['position']);
        $this->assertEquals(1, $decoded['extra_fields']['test']['position']);
    }

    public function testReuseCustomId(): void
    {
        $newExperiment = $this->Experiments->create();
        $this->Experiments->setId($newExperiment);
        $this->Experiments->patch(Action::Update, array('category' => 3, 'custom_id' => 99));
        $copy = $this->Experiments->postAction(Action::Duplicate, array());
        $this->Experiments->setId($copy);
        $this->expectException(ImproperActionException::class);
        $this->Experiments->patch(Action::Update, array('custom_id' => 99));
    }

    // focused regression test for nullable filters to ensure mixed `NULL` and `IN (...)` conditions are grouped as a single SQL predicate.
    public function testNullableCategoryFilterSqlIsGrouped(): void
    {
        $query = new InputBag(array('category' => 'null,1'));
        $DisplayParams = new DisplayParams($this->Users, EntityType::Experiments, $query);
        $expected = 'AND (entity.category IS NULL OR entity.category IN (1))';
        $this->assertStringContainsString($expected, $DisplayParams->getFilterSql());
    }

    // test anonymous user can only read Entries with 'Permission:Full' (Everyone including anonymous users)
    public function testReadAllForAnonymousUser(): void
    {
        // create experiments for each base permission
        foreach (BasePermissions::cases() as $permission) {
            $Experiments = $this->getFreshExperimentWithGivenUser($this->Users);
            $Experiments->patch(Action::Update, array('canread_base' => $permission->value));
        }

        $AnonymousUser = new AnonymousUser(1);
        $Experiments = new Experiments($AnonymousUser);
        $experiments = $Experiments->readAll();

        foreach ($experiments as $experiment) {
            $this->assertSame(BasePermissions::Full->value, $experiment['canread_base']);
        }
    }

    public function testFastqForAnonymousUserOnlyReturnsPublicEntries(): void
    {
        $titlePrefix = 'anonymous-fastq-' . bin2hex(random_bytes(8));

        foreach (BasePermissions::cases() as $permission) {
            $Experiments = $this->getFreshExperimentWithGivenUser(
                $this->Users,
            );
            $Experiments->patch(
                Action::Update,
                array(
                    'title' => sprintf(
                        '%s-%d',
                        $titlePrefix,
                        $permission->value,
                    ),
                    'canread_base' => $permission->value,
                ),
            );
        }

        $AnonymousUser = new AnonymousUser(1);
        $AnonymousExperiments = new Experiments($AnonymousUser);
        $DisplayParams = new DisplayParams(
            $AnonymousUser,
            EntityType::Experiments,
            new InputBag(array('fastq' => $titlePrefix)),
        );

        $results = $AnonymousExperiments->readAll($DisplayParams);

        self::assertCount(1, $results);
        self::assertSame(
            sprintf('%s-%d', $titlePrefix, BasePermissions::Full->value),
            $results[0]['title'],
        );
    }

    // a public entry moved to the trash must only stay visible to those who can restore it
    public function testDeletedPublicEntryIsHiddenFromReaders(): void
    {
        $this->Experiments->patch(Action::Update, array(
            'canread_base' => BasePermissions::Full->value,
            'canwrite_base' => BasePermissions::User->value,
        ));
        $id = $this->Experiments->id;
        $this->assertIsInt($id);
        $this->Experiments->destroy();
        $trash = new InputBag(array('state' => (string) State::Deleted->value));

        // the owner can still read it and list it, to restore it
        $this->assertSame(State::Deleted->value, $this->Experiments->readOne()['state']);
        $Owned = new Experiments($this->Users);
        $this->assertContains($id, array_column($Owned->readAll($Owned->getQueryParams($trash)), 'id'));

        $readers = array(
            new AnonymousUser(1),
            $this->getRegularUserInTeam(1, array($this->Users->userid)),
        );
        foreach ($readers as $reader) {
            $Experiments = new Experiments($reader);
            $this->assertNotContains($id, array_column($Experiments->readAll($Experiments->getQueryParams($trash)), 'id'));
            try {
                // setId() reads the entry
                $Experiments->setId($id);
                $this->fail('A deleted entry must not be readable without write access.');
            } catch (ResourceNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // a user who can write to a deleted entry can restore it, unless it is locked by someone else
    public function testDeletedLockedEntryIsHiddenFromTeamWriters(): void
    {
        $this->Experiments->patch(Action::Update, array(
            'canread_base' => BasePermissions::Team->value,
            'canwrite_base' => BasePermissions::Team->value,
        ));
        $id = $this->Experiments->id;
        $this->assertIsInt($id);
        $trash = new InputBag(array('state' => (string) State::Deleted->value));
        $Writer = new Experiments($this->getRegularUserInTeam(1, array($this->Users->userid)));

        // unlocked: a team writer can still list and read it, to restore it
        $this->Experiments->destroy();
        $this->assertContains($id, array_column($Writer->readAll($Writer->getQueryParams($trash)), 'id'));
        $Writer->setId($id);
        $this->Experiments->restore();

        // locked by the owner: the team writer can no longer restore it, so it is hidden
        $this->Experiments->lock();
        $this->Experiments->destroy();
        $this->assertNotContains($id, array_column($Writer->readAll($Writer->getQueryParams($trash)), 'id'));
        $this->expectException(ResourceNotFoundException::class);
        $Writer->setId($id);
    }
}
