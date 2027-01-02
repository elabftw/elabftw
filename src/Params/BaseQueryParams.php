<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Params;

use Elabftw\Enums\EntityType;
use Elabftw\Enums\Orderby;
use Elabftw\Enums\Sort;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Services\Check;
use Elabftw\Services\Filter;
use Symfony\Component\HttpFoundation\InputBag;
use Override;
use PDOStatement;

use function array_map;
use function explode;
use function implode;
use function sprintf;

/**
 * This class holds the values for limit, offset, order and sort
 */
class BaseQueryParams implements QueryParamsInterface
{
    /** @param InputBag<*>|null $query */
    public function __construct(
        protected ?InputBag $query = null,
        public Orderby $orderby = Orderby::Date,
        public Sort $sort = Sort::Desc,
        public int $limit = 0,
        public int $offset = 0,
        public array $states = array(State::Normal),
        public bool $full = false,
    ) {
        if ($query !== null) {
            if ($query->has('limit')) {
                $this->limit = Check::limit(Filter::intFromBag($query, 'limit', $this->limit));
            }
            if ($query->has('offset') && Check::id(Filter::intFromBag($query, 'offset')) !== false) {
                $this->offset = Filter::intFromBag($query, 'offset');
            }
            $this->sort = Sort::tryFrom($query->getAlpha('sort')) ?? $this->sort;
            $this->orderby = Orderby::tryFrom($query->getAlpha('order')) ?? $this->orderby;

            // STATE
            // example: ?state=1,2 to include normal and archived
            if ($query->get('state')) {
                $states = array();
                foreach (explode(',', $query->getString('state')) as $state) {
                    $states[] = State::tryFrom((int) $state) ?? throw new ImproperActionException(sprintf('Invalid state parameter. Must be one of: %s', State::toCsListVerbose()));
                }
                $this->states = $states;
            }
        }
    }

    #[Override]
    public function isFast(): bool
    {
        return false;
    }

    #[Override]
    public function getFastq(): string
    {
        return '';
    }

    #[Override]
    public function hasUserQuery(): bool
    {
        return false;
    }

    #[Override]
    public function getUserQuery(): string
    {
        return '';
    }

    #[Override]
    public function getRelatedOrigin(): ?EntityType
    {
        return null;
    }

    #[Override]
    public function getFilterSql(): string
    {
        return '';
    }

    #[Override]
    public function bindFilterValues(PDOStatement $req): void {}

    #[Override]
    public function setSkipOrderPinned(bool $value): void {}

    #[Override]
    public function getExtraFieldsColumns(): array
    {
        return array();
    }

    #[Override]
    public function getQuery(): InputBag
    {
        return $this->query ?? new InputBag();
    }

    #[Override]
    public function getLimit(): int
    {
        return $this->limit;
    }

    #[Override]
    public function getOffset(): int
    {
        return $this->offset;
    }

    #[Override]
    public function getSkipOrderPinned(): bool
    {
        return false;
    }

    #[Override]
    public function getSql(): string
    {
        $sql = sprintf(
            '%s ORDER BY %s %s',
            $this->getStatesSql('entity'),
            $this->orderby->toSql(),
            $this->sort->value,
        );
        if ($this->limit > 0) {
            $sql .= sprintf(' LIMIT %d OFFSET %d', $this->limit, $this->offset);
        }
        return $sql;
    }

    #[Override]
    public function getStates(): array
    {
        return $this->states;
    }

    #[Override]
    public function getStatesSql(string $tableName): string
    {
        return self::statesToSql($tableName, $this->states);
    }

    public static function statesToSql(string $tableName, array $states): string
    {
        if (empty($states)) {
            return '';
        }
        return sprintf(' AND %s.state IN (%s)', $tableName, implode(', ', array_map(fn($state) => $state->value, $states)));
    }

    #[Override]
    public function isFull(): bool
    {
        return $this->full;
    }
}
