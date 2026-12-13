<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012, 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Enums\Action;
use Elabftw\Enums\Orderby;
use Elabftw\Enums\Sort;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Params\BaseQueryParams;
use Elabftw\Params\OrderingParams;
use Elabftw\Params\StatusParams;
use Elabftw\Services\Check;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamsHelper;
use Elabftw\Traits\RandomColorTrait;
use Elabftw\Traits\SetIdTrait;
use PDO;
use Symfony\Component\HttpFoundation\InputBag;
use Override;

use function _;
use function sprintf;
use function array_key_exists;

/**
 * Status for experiments or items
 */
abstract class AbstractStatus extends AbstractCategory
{
    use SetIdTrait;
    use RandomColorTrait;

    protected string $table;

    #[Override]
    public function updateOrdering(OrderingParams $params): void
    {
        $this->canWriteOrExplode();
        parent::updateOrdering($params);
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('api/v2/teams/%d/%s/', $this->Teams->id ?? 0, $this->table);
    }

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        $this->canWriteOrExplode();
        return $this->create(
            $reqBody['name'] ?? _('Untitled'),
            $reqBody['color'] ?? null,
            $reqBody['color_fg'] ?? null,
        );
    }

    /**
     * Create a default set of status for a new team
     */
    public function createDefault(): bool
    {
        return $this->create(_('Running'), '#' . self::DEFAULT_BLUE)
        && $this->create(_('Success'), '#' . self::DEFAULT_GREEN)
        && $this->create(_('Need to be redone'), '#' . self::DEFAULT_GRAY)
        && $this->create(_('Fail'), '#' . self::DEFAULT_RED);
    }

    #[Override]
    public function readOne(): array
    {
        $colorFgSql = $this->supportsForegroundColor() ? ', color_fg' : '';
        $sql = sprintf('SELECT id, title, color%s, ordering, state, team, is_private
            FROM %s WHERE id = :id AND team = :team', $colorFgSql, $this->table);
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':team', $this->Teams->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $this->Db->fetch($req);
    }

    #[Override]
    public function getQueryParams(?InputBag $query = null): QueryParamsInterface
    {
        return new BaseQueryParams(query: $query, orderby: Orderby::Ordering, sort: Sort::Asc);
    }

    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $colorFgSql = $this->supportsForegroundColor() ? ', entity.color_fg' : '';
        $sql = sprintf(
            'SELECT
                entity.id,
                entity.title,
                entity.color%s,
                entity.ordering,
                entity.state,
                entity.team,
                entity.is_private,
                teams.name AS team_name,
                CASE WHEN entity.team = :team THEN 1 ELSE 0 END AS is_current_team
             FROM %s AS entity
             INNER JOIN teams ON teams.id = entity.team
             WHERE (entity.is_private = 0 OR entity.team = :team)',
            $colorFgSql,
            $this->table
        );

        $queryParams ??= $this->getQueryParams();
        $sql .= $queryParams->getStatesSql('entity');
        $sql .= $queryParams->getSql();

        $req = $this->Db->prepare($sql);
        $req->bindParam(':team', $this->Teams->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    // Select all visible categories or statuses without pagination.
    public function selectAll(): array
    {
        return $this->readAll();
    }

    /**
     * Get all status from team independent of state
     */
    public function readAllIgnoreState(): array
    {
        $colorFgSql = $this->supportsForegroundColor() ? ', color_fg' : '';
        $sql = sprintf('SELECT id, title, color%s
            FROM %s WHERE team = :team ORDER BY ordering ASC', $colorFgSql, $this->table);
        $req = $this->Db->prepare($sql);
        $req->bindParam(':team', $this->Teams->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $this->canWriteOrExplode();
        // special case for is_private: must be team Admin (see #6519)
        if (array_key_exists('is_private', $params)) {
            $helper = new TeamsHelper($this->Teams->id ?? 0);
            if ($helper->isAdminInTeam($this->Teams->Users->getUserid()) === false) {
                throw new ForbiddenException(description: _('Only a team Admin can modify the visibility.'));
            }
        }
        if (array_key_exists('color_fg', $params) && !$this->supportsForegroundColor()) {
            throw new ImproperActionException('Foreground color is only available for categories.');
        }
        foreach ($params as $key => $value) {
            $this->update(new StatusParams($key, (string) $value));
        }
        return $this->readOne();
    }

    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->canWriteOrExplode();
        // set state to deleted
        return $this->update(new StatusParams('state', (string) State::Deleted->value));
    }

    #[Override]
    public function create(string $title = '', ?string $color = null, ?string $colorFg = null): int
    {
        $title = Filter::title($title);
        $color ??= $this->getRandomDarkColor();
        $color = Check::color($color);
        if ($this->supportsForegroundColor()) {
            $colorFg ??= '#ffffff';
            $colorFg = Check::color($colorFg);
            $sql = sprintf('INSERT INTO %s (title, color, color_fg, team)
            VALUES(:title, :color, :color_fg, :team)', $this->table);
        } else {
            $sql = sprintf('INSERT INTO %s (title, color, team)
            VALUES(:title, :color, :team)', $this->table);
        }
        $req = $this->Db->prepare($sql);
        $req->bindParam(':title', $title);
        $req->bindParam(':color', $color);
        if ($this->supportsForegroundColor()) {
            $req->bindParam(':color_fg', $colorFg);
        }
        $req->bindParam(':team', $this->Teams->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        return $this->Db->lastInsertId();
    }

    protected function supportsForegroundColor(): bool
    {
        return false;
    }

    private function update(StatusParams $params): bool
    {
        $sql = sprintf('UPDATE %s SET ' . $params->getColumn() . ' = :content WHERE id = :id AND team = :team', $this->table);
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $params->getContent());
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindValue(':team', $this->Teams->Users->getTeam(), PDO::PARAM_INT);
        return $this->Db->execute($req);
    }
}
