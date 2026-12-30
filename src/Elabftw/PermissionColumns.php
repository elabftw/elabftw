<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Enums\AccessType;

use function sprintf;

/**
 * The SQL expressions CanSqlBuilder reads the permissions from. They are usually the columns of the table with the
 * permissions, but can be any expression of the right type, so permissions can come from another table.
 */
final readonly class PermissionColumns
{
    /**
     * @param string $base the base permission of the access type checked, e.g. entity.canwrite_base
     * @param string $can the JSON with the teams, teamgroups and users of the access type checked, e.g. entity.canwrite
     * @param string $readBase the read base permission, the only one an anonymous user can be granted
     * @param string $team the team of the entry
     * @param string $userid the owner of the entry
     */
    public function __construct(
        public string $base,
        public string $can,
        public string $readBase,
        public string $team,
        public string $userid,
    ) {}

    /**
     * The permission columns of a table, with this alias in the query
     */
    public static function fromAlias(AccessType $accessType, string $alias = 'entity'): self
    {
        return new self(
            base: sprintf('%s.%s_base', $alias, $accessType->value),
            can: sprintf('%s.%s', $alias, $accessType->value),
            readBase: sprintf('%s.%s_base', $alias, AccessType::Read->value),
            team: sprintf('%s.team', $alias),
            userid: sprintf('%s.userid', $alias),
        );
    }
}
