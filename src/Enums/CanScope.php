<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Enums;

/**
 * Which rules CanSqlBuilder uses for the base permissions that depend on a team (Team, User, UserOnly)
 */
enum CanScope
{
    // what the requester can open. These are the rules of Permissions::getCan(), so Team is the team they are logged in, with
    // one difference: User also matches for an Admin of the team of the entry who is currently logged in another team
    case Access;

    // what is listed in the team the requester is logged in: these bases only match entries of that team, whose owner
    // is still a member of it. The query must join users2teams on the entity owner and the current team of the requester.
    case Listing;
}
