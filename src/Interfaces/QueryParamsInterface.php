<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Interfaces;

use Elabftw\Enums\EntityType;
use PDOStatement;
use Symfony\Component\HttpFoundation\InputBag;

interface QueryParamsInterface
{
    public function getSql(): string;

    /** @return InputBag<*> */
    public function getQuery(): InputBag;

    public function getLimit(): int;

    public function getOffset(): int;

    public function getStatesSql(string $tableName): string;

    public function getStates(): array;

    public function isFast(): bool;

    public function getFastq(): string;

    public function hasUserQuery(): bool;

    public function getUserQuery(): string;

    public function getRelatedOrigin(): ?EntityType;

    public function getFilterSql(): string;

    /** Bind the values of getFilterSql() on the statement that contains it */
    public function bindFilterValues(PDOStatement $req): void;

    public function getSkipOrderPinned(): bool;

    public function setSkipOrderPinned(bool $value): void;

    public function isFull(): bool;

    /** Names of the custom fields (metadata.extra_fields keys) to add to each entry, as extra_fields_values */
    public function getExtraFieldsColumns(): array;
}
