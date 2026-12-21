<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\CanSqlBuilder;
use Elabftw\Elabftw\Db;
use Elabftw\Enums\AccessType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use PDO;

use function _;
use function array_column;
use function array_reverse;
use function implode;
use function sprintf;

/**
 * A user's tree of team tags. Zero denotes the root, never a tag id.
 */
final readonly class TagFolders
{
    private Db $Db;

    public function __construct(private Users $requester)
    {
        if ($requester instanceof AnonymousUser) {
            throw new ForbiddenException();
        }
        $this->Db = Db::getConnection();
    }

    public function tree(int $folderId = 0): array
    {
        $tags = $this->getTags();
        $children = array();
        foreach ($tags as $id => $tag) {
            $children[$tag['parent_id']][$id] = $tag['tag'];
        }
        return array('children' => $children, 'path' => self::getPath($tags, $folderId));
    }

    public function move(int $id, int $parentId): void
    {
        $ownTransaction = !$this->Db->inTransaction();
        if ($ownTransaction) {
            $this->Db->beginTransaction();
        }
        try {
            // Serialize moves by this user before reading the path. Two tabs must
            // not both pass the cycle check when moving A into B and B into A.
            $req = $this->Db->prepare('SELECT users_id FROM users2teams
                WHERE users_id = :userid AND teams_id = :team AND is_archived = 0 FOR UPDATE');
            $req->bindValue(':userid', $this->requester->getUserid(), PDO::PARAM_INT);
            $req->bindValue(':team', $this->requester->getTeam(), PDO::PARAM_INT);
            $this->Db->execute($req);
            if ($req->fetchColumn() === false) {
                throw new ForbiddenException();
            }
            $tags = $this->getTags();
            if (!isset($tags[$id])) {
                throw new ResourceNotFoundException();
            }
            if (isset(self::getPath($tags, $parentId)[$id])) {
                throw new ImproperActionException(_('A folder cannot be moved into itself or one of its subfolders.'));
            }

            $sql = $parentId === 0
                ? 'DELETE FROM tag_folders WHERE users_id = :userid AND tag_id = :id'
                : 'INSERT INTO tag_folders (users_id, tag_id, parent_id) VALUES (:userid, :id, :parent)
                    ON DUPLICATE KEY UPDATE parent_id = :parent';
            $req = $this->Db->prepare($sql);
            $req->bindValue(':userid', $this->requester->getUserid(), PDO::PARAM_INT);
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            if ($parentId !== 0) {
                $req->bindValue(':parent', $parentId, PDO::PARAM_INT);
            }
            $this->Db->execute($req);
            if ($ownTransaction) {
                $this->Db->commit();
            }
        } finally {
            if ($ownTransaction && $this->Db->inTransaction()) {
                $this->Db->rollBack();
            }
        }
    }

    public function entries(int $folderId, int $limit, int $offset = 0): array
    {
        // Suppress an entry here only if it also carries a descendant tag.
        // The intermediate tags need not be attached. Other branches are independent.
        $sql = 'WITH RECURSIVE descendants AS (
                SELECT tag_id FROM tag_folders WHERE parent_id = :folder AND users_id = :userid
                UNION DISTINCT
                SELECT f.tag_id FROM tag_folders AS f
                INNER JOIN descendants AS d ON f.parent_id = d.tag_id WHERE f.users_id = :userid
            ), direct_entries AS (
                SELECT link.item_type, link.item_id FROM tags2entity AS link
                INNER JOIN tags AS t ON t.id = link.tag_id AND t.team = :team
                WHERE link.tag_id = :folder AND NOT EXISTS (
                    SELECT 1 FROM tags2entity AS other
                    INNER JOIN descendants AS d ON d.tag_id = other.tag_id
                    WHERE other.item_type = link.item_type AND other.item_id = link.item_id
                )
            ) ';
        $canRead = new CanSqlBuilder($this->requester, AccessType::Read)->getCanFilter();
        $queries = array();
        foreach (EntityType::cases() as $type) {
            $queries[] = sprintf(
                'SELECT entity.id, entity.title, entity.modified_at, e.item_type AS type
                FROM direct_entries AS e
                INNER JOIN %1$s AS entity ON e.item_id = entity.id
                WHERE e.item_type = \'%1$s\' AND entity.state = %2$d %3$s',
                $type->value,
                State::Normal->value,
                $canRead,
            );
        }
        $sql .= implode(' UNION ALL ', $queries) . ' ORDER BY title, type, id LIMIT :limit OFFSET :offset';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $this->requester->getUserid(), PDO::PARAM_INT);
        $req->bindValue(':team', $this->requester->getTeam(), PDO::PARAM_INT);
        $req->bindValue(':folder', $folderId, PDO::PARAM_INT);
        $req->bindValue(':limit', $limit, PDO::PARAM_INT);
        $req->bindValue(':offset', $offset, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    private function getTags(): array
    {
        $req = $this->Db->prepare('SELECT t.id, t.tag, COALESCE(f.parent_id, 0) AS parent_id
            FROM tags AS t
            LEFT JOIN tag_folders AS f ON f.tag_id = t.id AND f.users_id = :userid
            WHERE t.team = :team ORDER BY t.tag');
        $req->bindValue(':team', $this->requester->getTeam(), PDO::PARAM_INT);
        $req->bindValue(':userid', $this->requester->getUserid(), PDO::PARAM_INT);
        $this->Db->execute($req);
        return array_column($req->fetchAll(), null, 'id');
    }

    private static function getPath(array $tags, int $folderId): array
    {
        $path = array();
        while ($folderId !== 0) {
            $tag = $tags[$folderId] ?? throw new ResourceNotFoundException();
            if (isset($path[$folderId])) {
                throw new ImproperActionException(_('Invalid folder hierarchy.'));
            }
            $path[$folderId] = $tag['tag'];
            $folderId = (int) $tag['parent_id'];
        }
        return array_reverse($path, true);
    }
}
