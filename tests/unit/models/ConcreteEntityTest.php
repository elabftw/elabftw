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
use Elabftw\Enums\EntityType;
use Elabftw\Enums\FileFromString;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Params\DisplayParams;
use Elabftw\Params\TeamParam;
use Elabftw\Services\Check;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\InputBag;

use function array_column;
use function bin2hex;
use function date;
use function json_encode;
use function random_bytes;
use function sprintf;

/**
 * Behaviour of experiments and resources, the entities created from templates
 */
class ConcreteEntityTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    protected function setUp(): void
    {
        $this->Users = $this->getRegularUserInTeam(1);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testReadFreshEntity(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->canOrExplode(AccessType::Read);
        $this->assertSame('Untitled', $Entity->entityData['title']);
        $this->assertSame(date('Y-m-d'), $Entity->entityData['date']);
        $this->assertSame(State::Normal->value, $Entity->entityData['state']);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testEntityParameterOnlyValidForTemplateCreation(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->expectException(ImproperActionException::class);
        $Entity->postAction(Action::Create, array('entity' => 123));
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCreateFromTemplate(EntityType $type): void
    {
        $Teams = new Teams($this->Users, 1);
        $Teams->update(new TeamParam('user_create_tag', 1));

        $title = 'A template';
        $body = 'A template body';
        $tags = array('tag1', 'tag2');
        $categoryId = $this->getCategoryIdFor($type, $this->Users);
        $statusId = $this->getStatusIdFor($type, $this->Users);
        $Template = $type->toTemplateEntity($this->Users);
        $templateId = $Template->create(title: $title, body: $body, tags: $tags, category: $categoryId, status: $statusId);
        $Template->setId($templateId);
        // add a file too
        $uploadTitle = 'osef.json';
        $Template->Uploads->createFromString(FileFromString::Json, $uploadTitle, '[1, 2]');

        $Entity = $type->toInstance($this->Users);
        $new = $Entity->postAction(Action::Create, array('template' => $templateId));
        $this->assertTrue((bool) Check::id($new));
        $Entity->setId($new);
        $this->assertSame($title, $Entity->entityData['title']);
        $this->assertSame($body, $Entity->entityData['body']);
        $this->assertEqualsCanonicalizing($tags, array_column(new Tags($Entity)->readAll(), 'tag'));
        $this->assertSame($categoryId, $Entity->entityData['category']);
        $this->assertSame($statusId, $Entity->entityData['status']);
        $this->assertSame($Template->entityType->toInt(), $Entity->entityData['created_from_type']);
        $this->assertSame($templateId, $Entity->entityData['created_from_id']);
        $this->assertCount(1, $Entity->entityData['uploads']);
        $this->assertSame($uploadTitle, $Entity->entityData['uploads'][0]['real_name']);
        $this->assertTrue($Entity->destroy());
    }

    // make sure the entity inherits the permissions from the template target permissions
    #[DataProvider('concreteEntityTypes')]
    public function testTemplatePermissionsReported(EntityType $type): void
    {
        $Template = $type->toTemplateEntity($this->Users);
        $Template->setId($Template->create(title: 'Used in tests'));
        $canreadTarget = BasePermissions::Organization;
        $canwriteTarget = BasePermissions::UserOnly;
        $Template->patch(Action::Update, array(
            'canread_target_base' => $canreadTarget->value,
            'canwrite_target_base' => $canwriteTarget->value,
        ));
        $Entity = $type->toInstance($this->Users);
        $Entity->setId($Entity->postAction(Action::Create, array('template' => $Template->id)));
        $this->assertSame($canreadTarget->value, $Entity->entityData['canread_base']);
        $this->assertSame($canwriteTarget->value, $Entity->entityData['canwrite_base']);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCreateFromTemplateWithImmutablePermissions(EntityType $type): void
    {
        $Entity = $this->makeEntityFromImmutableTemplateFor($type, $this->Users);
        $this->expectException(UnprocessableContentException::class);
        $Entity->patch(Action::Update, array('canread_base' => BasePermissions::UserOnly->value));
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAdminCanBypassImmutablePermissions(EntityType $type): void
    {
        $Entity = $this->makeEntityFromImmutableTemplateFor($type, $this->getRandomUserInTeam(1, admin: 1));
        $canread = BasePermissions::UserOnly;
        $Entity->patch(Action::Update, array('canread_base' => $canread->value));
        $this->assertSame(1, $Entity->readOne()['canread_is_immutable']);
        $this->assertSame($canread->value, $Entity->entityData['canread_base']);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCannotChangeImmutabilitySettings(EntityType $type): void
    {
        $Entity = $this->makeEntityFromImmutableTemplateFor($type, $this->Users);
        $this->expectException(UnprocessableContentException::class);
        $Entity->patch(Action::Update, array('canread_is_immutable' => 0));
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCreateFromTemplateRewritesStepLinks(EntityType $type): void
    {
        $Template = $type->toTemplateEntity($this->Users);
        $tplId = $Template->create(title: 'step links');
        $Template->setId($tplId);
        $stepId = new Steps($Template)->postAction(Action::Create, array('body' => 'first step'));
        // an embedded upload makes Uploads->duplicate() patch the body of the new entry too
        $uploadId = $Template->Uploads->createFromString(FileFromString::Json, 'embedded.json', '{}');
        $longName = new Uploads($Template, $uploadId)->uploadData['long_name'];
        $Template->patch(Action::Update, array('body' => sprintf(
            "<p><a href='app/download.php?f=%s&storage=1'>embedded.json</a></p><p><a href='?mode=view&id=%d&highlightstep=%d#step_view_%d'>first step</a></p>",
            $longName,
            $tplId,
            $stepId,
            $stepId,
        )));
        $Entity = $type->toInstance($this->Users);
        $newId = $Entity->postAction(Action::Create, array('template' => $tplId));
        $Entity->setId($newId);
        $newStepId = (int) new Steps($Entity)->readAll()[0]['id'];
        $body = (string) $Entity->entityData['body'];
        $newLink = sprintf('?mode=view&amp;id=%d&amp;highlightstep=%d#step_view_%d', $newId, $newStepId, $newStepId);
        $oldLink = sprintf('?mode=view&amp;id=%d&amp;highlightstep=%d#step_view_%d', $tplId, $stepId, $stepId);
        $this->assertStringContainsString($newLink, $body);
        // template and entry ids can be equal, then the old link is the new one
        if ($oldLink !== $newLink) {
            $this->assertStringNotContainsString($oldLink, $body);
        }
        // the upload link was rewritten too
        $this->assertStringNotContainsString($longName, $body);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testDuplicateKeepsPermissions(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $canread = BasePermissions::Organization;
        $canwrite = BasePermissions::UserOnly;
        $Entity->patch(Action::Update, array('canread_base' => $canread->value, 'canwrite_base' => $canwrite->value));
        $New = $type->toInstance($this->Users, $Entity->postAction(Action::Duplicate, array()));
        $this->assertSame($canread->value, $New->entityData['canread_base']);
        $this->assertSame($canwrite->value, $New->entityData['canwrite_base']);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCustomId(EntityType $type): void
    {
        $category = $this->getCategoryIdFor($type, $this->Users);
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Entity->patch(Action::Update, array('category' => $category));
        $patched = $Entity->patch(Action::SetNextCustomId, array());
        $firstCustomId = $patched['custom_id'];
        $this->assertGreaterThan(0, $firstCustomId);
        // it is idempotent
        $patched = $Entity->patch(Action::SetNextCustomId, array());
        $this->assertSame($firstCustomId, $patched['custom_id']);
        // now with another one of the same category
        $Fresh = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Fresh->patch(Action::Update, array('category' => $category));
        $patched = $Fresh->patch(Action::SetNextCustomId, array());
        $this->assertSame($firstCustomId + 1, $patched['custom_id']);
        // now get an exception without a category set
        $this->expectException(ImproperActionException::class);
        $this->getFreshEntityWithGivenUser($type, $this->Users)->patch(Action::SetNextCustomId, array());
    }

    #[DataProvider('concreteEntityTypes')]
    public function testReuseCustomId(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $category = $this->getCategoryIdFor($type, $this->Users);
        $Entity->patch(Action::Update, array('category' => $category));
        // take a custom id nobody uses in this category
        $customId = $Entity->patch(Action::SetNextCustomId, array())['custom_id'];
        $Entity->setId($Entity->postAction(Action::Duplicate, array()));
        $this->expectException(ImproperActionException::class);
        $Entity->patch(Action::Update, array('custom_id' => $customId));
    }

    #[DataProvider('concreteEntityTypes')]
    public function testGetTimestampLastMonth(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $this->assertInstanceOf(AbstractConcreteEntity::class, $Entity);
        $before = $Entity->getTimestampLastMonth();
        $Entity->timestamp();
        $this->assertSame($before + 1, $Entity->getTimestampLastMonth());
    }

    #[DataProvider('concreteEntityTypes')]
    public function testUpdateJsonFieldRejectsSelfLinkInMultipleValues(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $fieldName = "l'entrée associée";
        $metadata = json_encode(array(
            'extra_fields' => array(
                $fieldName => array(
                    'type' => $type->value,
                    'value' => array(),
                    'allow_multi_values' => true,
                ),
            ),
        ), JSON_THROW_ON_ERROR);
        $Entity->patch(Action::Update, array('metadata' => $metadata));

        $this->expectException(ImproperActionException::class);
        $Entity->patch(Action::UpdateMetadataField, array(
            'action' => Action::UpdateMetadataField->value,
            $fieldName => array(0, $Entity->id),
        ));
    }

    // anonymous users can only read entries with 'Permission:Full' (Everyone including anonymous users)
    #[DataProvider('concreteEntityTypes')]
    public function testReadAllForAnonymousUser(EntityType $type): void
    {
        foreach (BasePermissions::cases() as $permission) {
            $this->getFreshEntityWithGivenUser($type, $this->Users, $permission);
        }

        $entities = $type->toInstance(new AnonymousUser(1))->readAll();

        foreach ($entities as $entity) {
            $this->assertSame(BasePermissions::Full->value, $entity['canread_base']);
        }
    }

    #[DataProvider('concreteEntityTypes')]
    public function testFastqForAnonymousUserOnlyReturnsPublicEntries(EntityType $type): void
    {
        $titlePrefix = 'anonymous-fastq-' . bin2hex(random_bytes(8));

        foreach (BasePermissions::cases() as $permission) {
            $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
            $Entity->patch(Action::Update, array(
                'title' => sprintf('%s-%d', $titlePrefix, $permission->value),
                'canread_base' => $permission->value,
            ));
        }

        $AnonymousUser = new AnonymousUser(1);
        $results = $type->toInstance($AnonymousUser)->readAll(new DisplayParams(
            $AnonymousUser,
            $type,
            new InputBag(array('fastq' => $titlePrefix)),
        ));

        $this->assertCount(1, $results);
        $this->assertSame(sprintf('%s-%d', $titlePrefix, BasePermissions::Full->value), $results[0]['title']);
    }

    private function makeEntityFromImmutableTemplateFor(EntityType $type, Users $user): AbstractEntity
    {
        $Template = $type->toTemplateEntity($user);
        $Template->setId($Template->create(title: 'A template with immutable permissions'));
        $Template->patch(Action::Update, array('canread_is_immutable' => 1));
        $Entity = $type->toInstance($user);
        $Entity->setId($Entity->postAction(Action::Create, array('template' => $Template->id)));
        return $Entity;
    }
}
