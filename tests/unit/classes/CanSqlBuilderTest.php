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
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\CanScope;
use Elabftw\Enums\EntityType;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_map;
use function sprintf;

class CanSqlBuilderTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    public function testColumnsFromAlias(): void
    {
        $columns = PermissionColumns::fromAlias(AccessType::Write, 'cmp');
        $this->assertSame('cmp.canwrite_base', $columns->base);
        $this->assertSame('cmp.canwrite', $columns->can);
        $this->assertSame('cmp.canread_base', $columns->readBase);
        $this->assertSame('cmp.team', $columns->team);
        $this->assertSame('cmp.userid', $columns->userid);
    }

    public static function scopesAndAccessTypes(): array
    {
        return array(
            'access read' => array(CanScope::Access, AccessType::Read),
            'access write' => array(CanScope::Access, AccessType::Write),
            'listing read' => array(CanScope::Listing, AccessType::Read),
            'listing write' => array(CanScope::Listing, AccessType::Write),
        );
    }

    /**
     * The permissions can be read from any SQL expression and not only from a column, e.g. to take them from another table:
     * the same values through an expression give the same entries
     */
    #[DataProvider('scopesAndAccessTypes')]
    public function testExpressionsGiveTheSameEntriesAsColumns(CanScope $scope, AccessType $accessType): void
    {
        $owner = new AuthenticatedUser(2, 1);
        $Entity = EntityType::Experiments->toInstance($owner);
        $ids = array_map(
            static fn(BasePermissions $base): int => $Entity->create(canreadBase: $base, canwriteBase: $base),
            BasePermissions::cases(),
        );
        $columns = PermissionColumns::fromAlias($accessType);
        $expressions = new PermissionColumns(
            base: sprintf('COALESCE(NULL, %s)', $columns->base),
            can: sprintf('COALESCE(NULL, %s)', $columns->can),
            readBase: sprintf('COALESCE(NULL, %s)', $columns->readBase),
            team: sprintf('COALESCE(NULL, %s)', $columns->team),
            userid: sprintf('COALESCE(NULL, %s)', $columns->userid),
        );
        $viewers = array(
            'owner' => $owner,
            'team member' => new AuthenticatedUser(3, 1),
            'team admin' => $this->getUserInTeam(team: 1, admin: 1),
            'user of another team' => $this->getUserInTeam(team: 2),
            'anonymous' => new AnonymousUser(1),
        );
        try {
            foreach ($viewers as $viewerName => $viewer) {
                $fromColumns = $this->getIds($viewer, new CanSqlBuilder($viewer, $columns, $scope));
                $this->assertContains($ids[0], $fromColumns, sprintf('%s sees the public entry', $viewerName));
                $this->assertSame(
                    $fromColumns,
                    $this->getIds($viewer, new CanSqlBuilder($viewer, $expressions, $scope)),
                    sprintf('entries of %s', $viewerName),
                );
            }
        } finally {
            foreach ($ids as $id) {
                $Entity->setId($id);
                $Entity->destroy();
            }
        }
    }

    /**
     * @return list<int>
     */
    private function getIds(Users $viewer, CanSqlBuilder $builder): array
    {
        // the users2teams join is the one of EntitySqlBuilder, needed by CanScope::Listing
        $sql = sprintf(
            'SELECT entity.id FROM experiments AS entity
            LEFT JOIN users2teams ON (users2teams.users_id = entity.userid AND users2teams.teams_id = :team)
            WHERE entity.userid = :owner %s ORDER BY entity.id',
            $builder->getCanFilter(),
        );
        $Db = Db::getConnection();
        $req = $Db->prepare($sql);
        $req->bindValue(':team', $viewer->team ?? 0, PDO::PARAM_INT);
        $req->bindValue(':owner', 2, PDO::PARAM_INT);
        $req->bindValue(':userid', $viewer->userid, PDO::PARAM_INT);
        $Db->execute($req);
        return array_column($req->fetchAll(), 'id');
    }
}
