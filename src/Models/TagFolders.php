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
 * Team tags can have independent parents in the shared and personal trees.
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

    public function trees(int $folderId = 0, bool $shared = false): array
    {
        $tags = $this->getTags();
        $personal = array();
        $team = array();
        $available = array();
        foreach ($tags as $id => $tag) {
            $personal[$tag['personal_parent']][$id] = $tag['tag'];
            if ($tag['shared_parent'] !== null) {
                $team[$tag['shared_parent']][$id] = $tag['tag'];
            } elseif ($this->requester->isAdmin) {
                $available[$id] = $tag['tag'];
            }
        }
        $path = self::getPath($tags, $folderId, $shared);
        return array(
            'shared' => array('children' => $team, 'path' => $shared ? $path : array(), 'available' => $available),
            'personal' => array('children' => $personal, 'path' => $shared ? array() : $path),
        );
    }

    // Zero is the root in either tree. A null parent removes a tag from the shared tree.
    public function move(int $id, ?int $parentId, bool $shared = false): void
    {
        if ($this->requester->impersonatorId !== null || ($shared && !$this->requester->isAdmin)) {
            throw new ForbiddenException();
        }
        $ownTransaction = !$this->Db->inTransaction();
        if ($ownTransaction) {
            $this->Db->beginTransaction();
        }
        try {
            // Lock one common row for all admins before checking for cycles, even on an empty tree.
            $sql = $shared
                ? 'SELECT t.id FROM teams AS t
                    INNER JOIN users2teams AS u ON u.teams_id = t.id
                    WHERE t.id = :team AND u.users_id = :userid AND u.is_archived = 0 AND u.is_admin = 1 FOR UPDATE'
                : 'SELECT users_id FROM users2teams
                    WHERE users_id = :userid AND teams_id = :team AND is_archived = 0 FOR UPDATE';
            $req = $this->Db->prepare($sql);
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
            if ($parentId !== null && isset(self::getPath($tags, $parentId, $shared)[$id])) {
                throw new ImproperActionException(_('A folder cannot be moved into itself or one of its subfolders.'));
            }

            if ($shared) {
                $this->saveSharedFolder($id, $parentId);
            } else {
                $this->savePersonalFolder($id, $parentId ?? throw new ImproperActionException('Missing parent id.'));
            }
            if ($ownTransaction) {
                $this->Db->commit();
            }
        } finally {
            if ($ownTransaction && $this->Db->inTransaction()) {
                $this->Db->rollBack();
            }
        }
    }

    public function entries(int $folderId, int $limit, int $offset = 0, bool $shared = false): array
    {
        // Suppress an entry here only if it also carries a descendant tag.
        // The intermediate tags need not be attached. Other branches are independent.
        $join = $shared
            ? 'INNER JOIN team_tag_folders AS f ON f.tag_id = t.id'
            : 'LEFT JOIN tag_folders AS f ON f.tag_id = t.id AND f.users_id = :userid';
        $sql = 'WITH RECURSIVE layout AS (
                SELECT t.id AS tag_id, f.parent_id FROM tags AS t ' . $join . ' WHERE t.team = :team
            ), descendants AS (
                SELECT tag_id FROM layout WHERE parent_id = :folder
                UNION DISTINCT
                SELECT f.tag_id FROM layout AS f
                INNER JOIN descendants AS d ON f.parent_id = d.tag_id
            ), direct_entries AS (
                SELECT link.item_type, link.item_id FROM tags2entity AS link
                INNER JOIN layout AS folder ON folder.tag_id = link.tag_id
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

    private function saveSharedFolder(int $id, ?int $parentId): void
    {
        $sql = $parentId === null
            ? 'DELETE FROM team_tag_folders WHERE tag_id = :id'
            : 'INSERT INTO team_tag_folders (tag_id, parent_id) VALUES (:id, NULLIF(:parent, 0))
                ON DUPLICATE KEY UPDATE parent_id = NULLIF(:parent, 0)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        if ($parentId !== null) {
            $req->bindValue(':parent', $parentId, PDO::PARAM_INT);
        }
        $this->Db->execute($req);
    }

    private function savePersonalFolder(int $id, int $parentId): void
    {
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
    }

    private function getTags(): array
    {
        $req = $this->Db->prepare('SELECT t.id, t.tag, COALESCE(f.parent_id, 0) AS personal_parent,
                CASE WHEN s.tag_id IS NOT NULL THEN COALESCE(s.parent_id, 0) END AS shared_parent
            FROM tags AS t
            LEFT JOIN tag_folders AS f ON f.tag_id = t.id AND f.users_id = :userid
            LEFT JOIN team_tag_folders AS s ON s.tag_id = t.id
            WHERE t.team = :team ORDER BY t.tag');
        $req->bindValue(':team', $this->requester->getTeam(), PDO::PARAM_INT);
        $req->bindValue(':userid', $this->requester->getUserid(), PDO::PARAM_INT);
        $this->Db->execute($req);
        return array_column($req->fetchAll(), null, 'id');
    }

    private static function getPath(array $tags, int $folderId, bool $shared): array
    {
        $parentKey = $shared ? 'shared_parent' : 'personal_parent';
        $path = array();
        while ($folderId !== 0) {
            $tag = $tags[$folderId] ?? throw new ResourceNotFoundException();
            if (isset($path[$folderId])) {
                throw new ImproperActionException(_('Invalid folder hierarchy.'));
            }
            $path[$folderId] = $tag['tag'];
            $folderId = (int) ($tag[$parentKey] ?? throw new ResourceNotFoundException());
        }
        return array_reverse($path, true);
    }
}
