<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Scope;
use Elabftw\Models\Users\Users;
use PDO;

use function array_keys;
use function array_values;
use function array_map;
use function count;
use function implode;
use function sprintf;

final class Tags2Entity
{
    private Db $Db;

    public function __construct(private Users $requester, private EntityType $entityType)
    {
        $this->Db = Db::getConnection();
    }

    public function getEntitiesIdFromTags(string $idOrTag, array $tags, Scope $scope): array
    {
        // look for item ids that have all the tags not only one of them
        // the HAVING COUNT is necessary to make an AND search between tags
        // Generate placeholder names from sequential indexes, independent of the request keys.
        $tags = array_values($tags);
        $inPlaceholders = implode(', ', array_map(
            fn($key): string => ":tag$key",
            array_keys($tags),
        ));
        $sql = 'SELECT tags2entity.item_id FROM `tags2entity`
            INNER JOIN (SELECT id FROM tags WHERE tags.' . $idOrTag . ' IN ( ' . $inPlaceholders . ' )) tg ON tags2entity.tag_id = tg.id
            LEFT JOIN ' . $this->entityType->value . ' AS entity ON entity.id = tags2entity.item_id
            WHERE tags2entity.item_type = :type ' . $this->getScopeFilter($scope) . ' GROUP BY item_id HAVING COUNT(DISTINCT tags2entity.tag_id) = :count';
        $req = $this->Db->prepare($sql);
        // bind the tags in IN clause
        foreach ($tags as $key => $tag) {
            $req->bindValue(":tag$key", $tag);
        }
        $req->bindValue(':type', $this->entityType->value);
        $req->bindValue(':count', count($tags), PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getScopeFilter(Scope $scope): string
    {
        return match ($scope) {
            Scope::Everything => '',
            Scope::Team => sprintf('AND entity.team = %d', $this->requester->team ?? 0),
            Scope::User => sprintf('AND entity.userid = %d', $this->requester->userid ?? 0),
        };
    }
}
