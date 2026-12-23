<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Users\Users;
use Elabftw\Params\TagParam;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_keys;
use function bin2hex;
use function random_bytes;

final class TagFoldersTest extends TestCase
{
    use TestsUtilsTrait;

    private Users $user;

    private TagFolders $folders;

    private int $a;

    private int $b;

    private int $c;

    protected function setUp(): void
    {
        Db::getConnection()->beginTransaction();
        $this->user = $this->getRegularUserInTeam(1);
        $this->folders = new TagFolders($this->user);
        $tags = new TeamTags($this->user);
        $prefix = bin2hex(random_bytes(6));
        $this->a = $tags->create(new TagParam($prefix . 'A'));
        $this->b = $tags->create(new TagParam($prefix . 'B'));
        $this->c = $tags->create(new TagParam($prefix . 'C'));
        $this->folders->move($this->b, $this->a);
        $this->folders->move($this->c, $this->b);
    }

    protected function tearDown(): void
    {
        Db::getConnection()->rollBack();
    }

    public function testMoveSubtreeIsPersonal(): void
    {
        $colleague = new TagFolders($this->getRegularUserInTeam(1, array($this->user->getUserid())));
        self::assertSame(array($this->c), array_keys($colleague->trees($this->c)['personal']['path']));
        self::assertSame(array($this->a, $this->b, $this->c), array_keys($this->folders->trees($this->c)['personal']['path']));

        new TeamTags($this->user, $this->b)->patch(Action::MoveTag, array('parent_id' => 0));
        self::assertSame(array($this->b, $this->c), array_keys($this->folders->trees($this->c)['personal']['path']));
        self::assertSame(array($this->c), array_keys($colleague->trees($this->c)['personal']['path']));
    }

    public function testSharedUpdatesAreIndependentOfPersonalFolders(): void
    {
        $admin = $this->getFreshAdminInTeam(1, array($this->user->getUserid()));
        $adminFolders = new TagFolders($admin);
        self::assertArrayHasKey($this->c, $adminFolders->trees()['shared']['available']);
        new TeamTags($admin, $this->c)->patch(Action::MoveSharedTag, array('parent_id' => 0));
        new TeamTags($admin, $this->a)->patch(Action::MoveSharedTag, array('parent_id' => $this->c));
        $shared = $this->folders->trees($this->a, shared: true)['shared'];
        self::assertSame(array($this->c, $this->a), array_keys($shared['path']));
        self::assertArrayNotHasKey($this->c, $adminFolders->trees()['shared']['available']);
        self::assertSame(array(), $shared['available']);
        self::assertSame(array($this->a, $this->b, $this->c), array_keys($this->folders->trees($this->c)['personal']['path']));

        $this->folders->move($this->b, 0);
        self::assertSame($shared, $this->folders->trees($this->a, shared: true)['shared']);
        new TeamTags($admin, $this->c)->patch(Action::RemoveSharedTag, array());
        self::assertSame(array($this->a), array_keys($this->folders->trees($this->a, shared: true)['shared']['path']));
        self::assertSame(array($this->b, $this->c), array_keys($this->folders->trees($this->c)['personal']['path']));
        self::assertArrayHasKey($this->c, $adminFolders->trees()['shared']['available']);
    }

    #[TestWith(array(Action::MoveSharedTag))]
    #[TestWith(array(Action::RemoveSharedTag))]
    public function testMemberCannotChangeSharedTree(Action $action): void
    {
        $this->expectException(ForbiddenException::class);
        new TeamTags($this->user, $this->a)->patch($action, array('parent_id' => 0));
    }

    public function testDemotedAdminCannotChangeSharedTree(): void
    {
        $admin = $this->getFreshAdminInTeam(1, array($this->user->getUserid()));
        $this->setTeamMembership($admin->getUserid(), 1, isAdmin: 0);
        $this->expectException(ForbiddenException::class);
        new TagFolders($admin)->move($this->a, 0, shared: true);
    }

    public function testUnsharedFolderIsNotBrowsableInSharedTree(): void
    {
        $this->expectException(ResourceNotFoundException::class);
        $this->folders->trees($this->c, shared: true);
    }

    public function testSharedCycleRejected(): void
    {
        $admin = new TagFolders($this->getFreshAdminInTeam(1, array($this->user->getUserid())));
        $admin->move($this->a, 0, shared: true);
        $admin->move($this->b, $this->a, shared: true);
        $this->expectException(ImproperActionException::class);
        $admin->move($this->a, $this->b, shared: true);
    }

    public function testUnsharedTagCannotBeASharedParent(): void
    {
        $admin = new TagFolders($this->getFreshAdminInTeam(1, array($this->user->getUserid())));
        $this->expectException(ResourceNotFoundException::class);
        $admin->move($this->b, $this->a, shared: true);
    }

    public function testCannotShareAnotherTeamsTag(): void
    {
        $admin = new TagFolders($this->getFreshAdminInTeam(1, array($this->user->getUserid())));
        $foreign = new TeamTags($this->getUserInTeam(2, 1))->create(new TagParam('Other team'));
        $this->expectException(ResourceNotFoundException::class);
        $admin->move($foreign, 0, shared: true);
    }

    #[DataProvider('entityTypes')]
    public function testDeepestTagPerBranch(EntityType $type): void
    {
        $tree = $this->folders->trees($this->c)['personal'];
        $entity = $this->getFreshEntityWithGivenUser($type, $this->user, BasePermissions::UserOnly);
        $tags = new Tags($entity);
        $tags->create(new TagParam($tree['path'][$this->a]), false);
        $tags->create(new TagParam($tree['path'][$this->c]), false);
        // B is not attached, but A is still an ancestor of C.
        self::assertSame(array(), $this->folders->entries($this->a, 10));
        $tags->create(new TagParam($tree['path'][$this->b]), false);
        self::assertSame(array(), $this->folders->entries($this->b, 10));
        $entries = $this->folders->entries($this->c, 10);
        self::assertSame(array($entity->id), array_column($entries, 'id'));
        self::assertSame($type->value, $entries[0]['type']);

        $other = new TagFolders($this->getRegularUserInTeam(1, array($this->user->getUserid())));
        self::assertSame(array(), $other->entries($this->c, 10));

        // The shared tree has C > A, the opposite of the personal tree. B is personal only.
        $admin = new TagFolders($this->getFreshAdminInTeam(1, array($this->user->getUserid())));
        $admin->move($this->c, 0, shared: true);
        $admin->move($this->a, $this->c, shared: true);
        self::assertSame(array(), $this->folders->entries($this->c, 10, shared: true));
        self::assertSame(array(), $this->folders->entries($this->b, 10, shared: true));
        self::assertSame($entries, $this->folders->entries($this->a, 10, shared: true));
        self::assertSame(array(), $admin->entries($this->a, 10, shared: true));

        $this->folders->move($this->c, 0);
        self::assertSame(array(), $this->folders->entries($this->a, 10));
        self::assertCount(1, $this->folders->entries($this->b, 10));
        self::assertCount(1, $this->folders->entries($this->c, 10));
        self::assertCount(3, $tags->readAll());
    }

    public function testDeletingAParentKeepsItsChildren(): void
    {
        $admin = $this->getFreshAdminInTeam(1, array($this->user->getUserid()));
        new TeamTags($admin, $this->b)->destroy();
        self::assertSame(array($this->c), array_keys($this->folders->trees($this->c)['personal']['path']));
    }

    #[TestWith(array(true))]
    #[TestWith(array(false))]
    public function testRejectsCycles(bool $self): void
    {
        $this->expectException(ImproperActionException::class);
        $this->folders->move($this->a, $self ? $this->a : $this->c);
    }

    #[TestWith(array(true))]
    #[TestWith(array(false))]
    public function testRejectsOtherTeam(bool $source): void
    {
        $foreign = new TeamTags($this->getUserInTeam(2, 1))->create(new TagParam('Other team'));
        $this->expectException(ResourceNotFoundException::class);
        $this->folders->move($source ? $foreign : $this->a, $source ? 0 : $foreign);
    }

    #[TestWith(array(array()))]
    #[TestWith(array(array('parent_id' => 'invalid')))]
    #[TestWith(array(array('parent_id' => -1)))]
    public function testMalformedMoveCannotDetachTag(array $params): void
    {
        $this->expectException(ImproperActionException::class);
        new TeamTags($this->user, $this->b)->patch(Action::MoveTag, $params);
    }
}
