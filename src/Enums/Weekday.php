<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @author Moustapha / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Enums;

use function _;

// ISO weekday numbers, as returned by DateTimeInterface::format('N').
enum Weekday: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    public function toHuman(): string
    {
        return match ($this) {
            self::Monday => _('Mon'),
            self::Tuesday => _('Tue'),
            self::Wednesday => _('Wed'),
            self::Thursday => _('Thu'),
            self::Friday => _('Fri'),
            self::Saturday => _('Sat'),
            self::Sunday => _('Sun'),
        };
    }
}
