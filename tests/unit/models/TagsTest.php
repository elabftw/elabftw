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

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_diff;
use function array_values;
use function sprintf;

class TagsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $Users;

    private Experiments $Experiments;

    private Tags $Tags;

    protected function setUp(): void
    {
        $this->Users = $this->getRandomUserInTeam(1, admin: 1);
        $this->Experiments = $this->getFreshExperimentWithGivenUser($this->Users);
        $this->Tags = new Tags($this->Experiments);
    }

    public function testGetApiPath(): void
    {
        $this->assertEquals(sprintf('api/v2/experiments/%d/tags/', $this->Experiments->id), $this->Tags->getApiPath());
    }

    public function testCreate(): void
    {
        $this->Tags->postAction(Action::Create, array('tag' => 'my tag'));
        $id = $this->Tags->postAction(Action::Create, array('tag' => 'new tag'));
        $this->assertIsInt($id);
        // multi tags
        $id = $this->Tags->postAction(Action::Create, array('tags' => array('tag A', 'tag B')));
        $this->assertIsInt($id);

        // no admin user
        $user = $this->getRandomUserInTeam(1);
        $Items = $this->getFreshItemWithGivenUser($user);
        $Tags = new Tags($Items);
        $id = $Tags->postAction(Action::Create, array('tag' => 'tag2222'));
        $this->assertIsInt($id);
        // now with no rights
        $Teams = new Teams($this->Users, $this->Users->userData['team']);
        $Teams->patch(Action::Update, array('user_create_tag' => 0));
        $this->expectException(ImproperActionException::class);
        $Tags->postAction(Action::Create, array('tag' => 'tag2i222'));
    }

    public function testReadAll(): void
    {
        $this->assertIsArray($this->Tags->readAll());
        $id = $this->Tags->postAction(Action::Create, array('tag' => 'new tag'));
        $this->Tags->setId($id);
        $this->assertIsArray($this->Tags->readOne());
        $Items = $this->getFreshItemWithGivenUser($this->Users);
        $Tags = new Tags($Items);
        $this->assertIsArray($Tags->readAll());
    }

    public function testCopyTags(): void
    {
        $id = $this->Experiments->postAction(Action::Create, array());
        $this->Tags->copyTags($id, true);
        $newExperiments = new Experiments($this->Users, $id);
        $this->assertEquals($this->Experiments->readOne()['tags'], $newExperiments->entityData['tags']);
    }

    public function testUnreference(): void
    {
        $id = $this->Tags->postAction(Action::Create, array('tag' => 'blahblahblah'));
        $Tags = new Tags($this->Experiments, $id);
        $Tags->patch(Action::Unreference, array());
        $this->expectException(ImproperActionException::class);
        $Tags->patch(Action::Timestamp, array());
    }

    #[DataProvider('entityTypes')]
    public function testUnreferenceOnlyAffectsOwnEntityType(EntityType $type): void
    {
        $Entity = $this->getFreshEntityWithGivenUser($type, $this->Users);
        $tagId = new Tags($Entity)->postAction(Action::Create, array('tag' => 'tag shared across types'));

        $Db = Db::getConnection();
        $Db->beginTransaction();
        try {
            // ids can't be chosen, so link the tag directly to the same id in every other entity type
            $allTypes = array_column(EntityType::cases(), 'value');
            $otherTypes = array_values(array_diff($allTypes, array($type->value)));
            $req = $Db->prepare('INSERT IGNORE INTO tags2entity (item_id, item_type, tag_id) VALUES (:item_id, :item_type, :tag_id)');
            foreach ($otherTypes as $otherType) {
                $req->bindValue(':item_id', $Entity->id, PDO::PARAM_INT);
                $req->bindValue(':item_type', $otherType);
                $req->bindValue(':tag_id', $tagId, PDO::PARAM_INT);
                $Db->execute($req);
            }

            new Tags($Entity, $tagId)->patch(Action::Unreference, array());

            $req = $Db->prepare('SELECT item_type FROM tags2entity WHERE item_id = :item_id AND tag_id = :tag_id');
            $req->bindValue(':item_id', $Entity->id, PDO::PARAM_INT);
            $req->bindValue(':tag_id', $tagId, PDO::PARAM_INT);
            $Db->execute($req);
            $this->assertEqualsCanonicalizing($otherTypes, array_column($req->fetchAll(), 'item_type'));
        } finally {
            $Db->rollBack();
        }
    }

    public function testDestroy(): void
    {
        $this->assertTrue($this->Tags->destroy());
    }

    public function testDestroyWithoutWriteAccess(): void
    {
        $owner = $this->getRandomUserInTeam(1, admin: 1);
        $experiment = $this->getFreshExperimentWithGivenUser($owner);
        new Tags($experiment)->postAction(Action::Create, array('tag' => 'secure-tag'));

        $otherUser = $this->getRandomUserInTeam(1);
        // instantiate the same experiment with the other user
        $experimentAsOtherUser = new Experiments($otherUser, $experiment->id);
        $this->expectException(ForbiddenException::class);
        new Tags($experimentAsOtherUser)->destroy();
    }
}
