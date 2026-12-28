<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Enums\AccessType;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\CanScope;
use Elabftw\Models\Items;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_intersect;
use function array_keys;
use function implode;
use function sprintf;

/**
 * The rules are all tested here, so the tests of the queries using them only need to check that the filter is applied.
 *
 * The teams are created for the test, inside a rolled-back transaction: their only members are the ones added in setUp().
 */
class CanSqlBuilderTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Db $Db;

    // the team of the entries
    private int $team;

    private int $otherTeam;

    private int $teamgroup;

    private int $owner;

    private int $member;

    private int $admin;

    // restricted in the team of the entries, regular member of the other team
    private int $guest;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();

        $sysadmin = new Users(1, 1);
        $this->team = new Teams($sysadmin)->postAction(Action::Create, array('name' => 'Team of the entries'));
        $this->otherTeam = new Teams($sysadmin)->postAction(Action::Create, array('name' => 'Other team'));

        $this->owner = $this->getRegularUserInTeam(1)->getUserid();
        $this->member = $this->getRegularUserInTeam(1, array($this->owner))->getUserid();
        $this->admin = $this->getRegularUserInTeam(1, array($this->owner, $this->member))->getUserid();
        $this->guest = $this->getRegularUserInTeam(1, array($this->owner, $this->member, $this->admin))->getUserid();
        $this->setTeamMembership($this->owner, $this->team);
        $this->setTeamMembership($this->owner, $this->otherTeam);
        $this->setTeamMembership($this->member, $this->team);
        $this->setTeamMembership($this->admin, $this->team, isAdmin: 1);
        $this->setTeamMembership($this->guest, $this->team, isRestricted: 1);
        $this->setTeamMembership($this->guest, $this->otherTeam);

        $TeamGroups = new TeamGroups(new Users(1, $this->team));
        $this->teamgroup = $TeamGroups->create('Teamgroup of the guest');
        $TeamGroups->setId($this->teamgroup);
        $TeamGroups->updateMember(array('how' => Action::Add->value, 'userid' => $this->guest));
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public static function scopesAndAccessTypes(): array
    {
        $cases = array();
        foreach (AccessType::cases() as $accessType) {
            $cases['access ' . $accessType->value] = array($accessType, CanScope::Access, true);
            $cases['listing ' . $accessType->value] = array($accessType, CanScope::Listing, false);
            $cases['listing with owner ' . $accessType->value] = array($accessType, CanScope::Listing, true);
        }
        return $cases;
    }

    #[DataProvider('scopesAndAccessTypes')]
    public function testRules(AccessType $accessType, CanScope $scope, bool $withOwner): void
    {
        $entries = $this->createEntries($accessType);
        $all = array_keys($entries);
        $expectations = array(
            'owner' => array(new AuthenticatedUser($this->owner, $this->team), $all),
            'owner logged in the other team' => array(
                new AuthenticatedUser($this->owner, $this->otherTeam),
                $withOwner ? $all : array('public', 'organization', 'shared with the other team'),
            ),
            'team member' => array(new AuthenticatedUser($this->member, $this->team), array('public', 'organization', 'team')),
            'team admin' => array(new AuthenticatedUser($this->admin, $this->team), array('public', 'organization', 'team', 'owner and admins')),
            'restricted team member' => array(
                new AuthenticatedUser($this->guest, $this->team),
                array('shared with a teamgroup', 'shared with a user'),
            ),
            'member of the other team' => array(
                new AuthenticatedUser($this->guest, $this->otherTeam),
                array('public', 'organization', 'shared with the other team', 'shared with a teamgroup', 'shared with a user'),
            ),
            // needs a public read base whatever the access type, and here only the tested access type is public
            'anonymous' => array(new AnonymousUser($this->team), $accessType === AccessType::Read ? array('public') : array()),
        );

        $columns = PermissionColumns::fromAlias($accessType, 'entry');
        $sources = array(
            'columns' => $columns,
            // the permissions can be read from any SQL expression, e.g. to take them from another table
            'expressions' => new PermissionColumns(
                base: sprintf('COALESCE(NULL, %s)', $columns->base),
                can: sprintf('COALESCE(NULL, %s)', $columns->can),
                readBase: sprintf('COALESCE(NULL, %s)', $columns->readBase),
                team: sprintf('COALESCE(NULL, %s)', $columns->team),
                userid: sprintf('COALESCE(NULL, %s)', $columns->userid),
            ),
        );
        foreach ($expectations as $viewerName => [$viewer, $expected]) {
            foreach ($sources as $sourceName => $source) {
                $this->assertSame(
                    $expected,
                    $this->getGranted($entries, $viewer, new CanSqlBuilder($viewer, $source, $scope, $withOwner)),
                    sprintf('entries of the %s, from %s', $viewerName, $sourceName),
                );
            }
        }
    }

    /**
     * Once their owner has left the team, the entries can still be opened by the team, but they are not listed anymore
     */
    public function testEntriesOfFormerMemberAreNotListed(): void
    {
        $entries = $this->createEntries(AccessType::Read);
        $req = $this->Db->prepare('DELETE FROM users2teams WHERE users_id = :userid AND teams_id = :team');
        $req->bindValue(':userid', $this->owner, PDO::PARAM_INT);
        $req->bindValue(':team', $this->team, PDO::PARAM_INT);
        $this->Db->execute($req);

        $admin = new AuthenticatedUser($this->admin, $this->team);
        $columns = PermissionColumns::fromAlias(AccessType::Read, 'entry');
        $this->assertSame(
            array('public', 'organization', 'team', 'owner and admins'),
            $this->getGranted($entries, $admin, new CanSqlBuilder($admin, $columns, CanScope::Access)),
        );
        $this->assertSame(
            array('public', 'organization'),
            $this->getGranted($entries, $admin, new CanSqlBuilder($admin, $columns, CanScope::Listing)),
        );
    }

    /**
     * An entry for each rule. They only grant the given access type, so reading the columns of another one gives other results.
     *
     * @return array<string, int>
     */
    private function createEntries(AccessType $accessType): array
    {
        // resources, because they are the only entries with the three access types
        $Items = new Items(new AuthenticatedUser($this->owner, $this->team));
        $create = static function (BasePermissions $base, array $can = array()) use ($Items, $accessType): int {
            $canJson = self::getCanJson($can);
            $none = BasePermissions::UserOnly;
            return match ($accessType) {
                AccessType::Read => $Items->create(canreadBase: $base, canread: $canJson, canwriteBase: $none, canbookBase: $none),
                AccessType::Write => $Items->create(canwriteBase: $base, canwrite: $canJson, canreadBase: $none, canbookBase: $none),
                AccessType::Book => $Items->create(canbookBase: $base, canbook: $canJson, canreadBase: $none, canwriteBase: $none),
            };
        };
        return array(
            'public' => $create(BasePermissions::Full),
            'organization' => $create(BasePermissions::Organization),
            'team' => $create(BasePermissions::Team),
            'owner and admins' => $create(BasePermissions::User),
            'owner only' => $create(BasePermissions::UserOnly),
            'shared with the other team' => $create(BasePermissions::UserOnly, array('teams' => array($this->otherTeam))),
            'shared with a teamgroup' => $create(BasePermissions::UserOnly, array('teamgroups' => array($this->teamgroup))),
            'shared with a user' => $create(BasePermissions::UserOnly, array('users' => array($this->guest))),
        );
    }

    /**
     * @param array<string, int> $entries
     * @return list<string> the names of the entries the viewer gets
     */
    private function getGranted(array $entries, Users $viewer, CanSqlBuilder $builder): array
    {
        // the users2teams join is the one of EntitySqlBuilder, needed by CanScope::Listing
        $sql = sprintf(
            'SELECT entry.id FROM items AS entry
            LEFT JOIN users2teams ON (users2teams.users_id = entry.userid AND users2teams.teams_id = %d)
            WHERE entry.id IN (%s) %s',
            $viewer->team ?? 0,
            implode(', ', $entries),
            $builder->getCanFilter(),
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $viewer->userid, PDO::PARAM_INT);
        $this->Db->execute($req);
        return array_keys(array_intersect($entries, array_column($req->fetchAll(), 'id')));
    }
}
