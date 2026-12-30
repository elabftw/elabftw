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
 * Direction of a link, relative to the entity it is read from
 */
enum LinkDirectionality: string
{
    // the entity links to the target
    case Outgoing = 'outgoing';

    // the target links to the entity
    case Incoming = 'incoming';

    // the entity and the target link to each other
    case Bidirectional = 'bidirectional';
}
