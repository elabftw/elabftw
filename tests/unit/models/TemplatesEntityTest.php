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

use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\State;
use Elabftw\Exceptions\AppException;
use Elabftw\Models\Users\Users;
use Elabftw\Params\DisplayParams;
use Elabftw\Params\EntityParams;
use Elabftw\Params\OrderingParams;
use Elabftw\Params\TeamParam;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function bin2hex;
use function json_decode;
use function random_bytes;

/**
 * Behaviour of experiments templates and resources templates
 */
class TemplatesEntityTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    protected function setUp(): void
    {
        $this->Users = $this->getRegularUserInTeam(1);
    }

    #[DataProvider('templateEntityTypes')]
    public function testReadAllSimpleReturnsActiveOnly(EntityType $type): void
    {
        // have at least one template that must not be listed
        $this->getFreshEntityWithGivenUser($type, $this->Users)->patch(Action::Destroy, array());
        $Template = $type->toInstance($this->Users);
        $templates = $Template->readAllSimple(new DisplayParams($this->Users, $type));
        $this->assertNotEmpty($templates);
        foreach ($templates as $template) {
            $this->assertSame(State::Normal->value, $template['state']);
        }
    }

    #[DataProvider('templateEntityTypes')]
    public function testCanUpdatePermissionsOnImmutableTemplate(EntityType $type): void
    {
        $Template = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $Template->patch(Action::Update, array('canread_is_immutable' => 1));
        $this->assertSame(1, $Template->readOne()['canread_is_immutable']);
        // the immutability applies to the entries created from it, not to the template itself
        $canread = AbstractEntity::EMPTY_CAN_JSON;
        $Template->patch(Action::Update, array('canread' => $canread));
        $this->assertEquals(json_decode($canread), json_decode($Template->readOne()['canread']));
    }

    #[DataProvider('templateEntityTypes')]
    public function testGetIdempotentIdFromTitle(EntityType $type): void
    {
        $Template = $type->toInstance($this->Users);
        $this->assertInstanceOf(AbstractTemplateEntity::class, $Template);
        $title = 'Idempotent template ' . bin2hex(random_bytes(8));
        $id = $Template->getIdempotentIdFromTitle($title);
        $Template->setId($id);
        $this->assertSame($title, $Template->entityData['title']);
        // the same title gives the same template
        $this->assertSame($id, $Template->getIdempotentIdFromTitle($title));
        // a new title gives a new one
        $this->assertGreaterThan($id, $Template->getIdempotentIdFromTitle('Géo Trouvetou ' . bin2hex(random_bytes(8))));
    }

    public function testCannotReorderTemplateFromAnotherTeam(): void
    {
        $id = new Templates($this->Users)->create(title: 'victim');
        $Attacker = new Templates($this->getRandomUserInTeam(2));
        $this->expectException(AppException::class);
        $Attacker->updateOrdering(new OrderingParams(array(
            'table' => 'experiments_templates',
            'ordering' => array('tpl_' . $id),
        )));
    }

    #[DataProvider('templateEntityTypes')]
    public function testCreateFromEntity(EntityType $type): void
    {
        $Teams = new Teams($this->Users, 1);
        $Teams->update(new TeamParam('user_create_tag', 1));
        $Teams->update(new TeamParam(
            $type === EntityType::Templates ? 'users_canwrite_experiments_templates' : 'users_canwrite_resources_templates',
            1,
        ));

        $Entity = $type->toConcreteEntity($this->Users);
        $Entity->setId($Entity->create());
        $Entity->update(new EntityParams('title', 'An entry'));
        $tags = array('tag1', 'tag2');
        foreach ($tags as $tag) {
            new Tags($Entity)->postAction(Action::Create, array('tag' => $tag));
        }

        $Template = $type->toInstance($this->Users);
        $new = $Template->postAction(
            Action::Create,
            array('entity' => $Entity->id, 'title' => 'Template created from entity'),
        );
        $Template->setId($new);

        $this->assertSame('Template created from entity', $Template->entityData['title']);
        $this->assertEqualsCanonicalizing($tags, array_column(new Tags($Template)->readAll(), 'tag'));
        $this->assertSame($Entity->entityType->toInt(), $Template->entityData['created_from_type']);
        $this->assertSame($Entity->id, $Template->entityData['created_from_id']);
    }
}
