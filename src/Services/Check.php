<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Services;

use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\Units;
use Elabftw\Enums\Usergroup;
use Elabftw\Enums\Weekday;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Models\Config;
use Elabftw\Models\Users\Users;
use JsonException;

use function array_is_list;
use function filter_var;
use function intval;
use function mb_strlen;
use function mb_substr;
use function array_keys;
use function in_array;
use function sprintf;
use function strlen;
use function _;
use function implode;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function usort;
use function str_starts_with;
use function strtolower;

/**
 * When values need to be checked
 */
final class Check
{
    public const int DEFAULT_LIMIT = 15;

    public const int MIN_RANGE = 0;

    public const int MAX_RANGE = 9999999;

    /** how deep goes the canread/canwrite json */
    private const PERMISSIONS_JSON_MAX_DEPTH = 3;

    /**
     * Check the number of character of a password
     */
    public static function passwordLength(string $password): string
    {
        $Config = Config::getConfig();
        $min = (int) $Config->configArr['min_password_length'];
        if (mb_strlen($password) < $min) {
            throw new ImproperActionException(sprintf(_('Password must contain at least %d characters.'), $min));
        }
        return $password;
    }

    /**
     * Check ID is valid (pos int)
     */
    public static function id(int $id): int | false
    {
        $filter_options = array(
            'options' => array(
                'min_range' => 1,
            ),
        );
        return filter_var($id, FILTER_VALIDATE_INT, $filter_options);
    }

    /**
     * Get only the relevant part of the color: remove the #
     *
     * @param string $color #121212
     */
    public static function color(string $color): string
    {
        if (str_starts_with($color, '#')) {
            $color = mb_substr($color, 1, strlen($color));
        }

        if (preg_match('/^[0-9a-fA-F]{6}$/', $color) === 1) {
            return strtolower($color);
        }
        throw new ImproperActionException('The color attribute is invalid.');
    }

    /**
     * Check the limit value
     */
    public static function limit(int $limit): int
    {
        $filterOptions = array(
            'options' => array(
                'default' => self::DEFAULT_LIMIT,
                'min_range' => self::MIN_RANGE,
                'max_range' => self::MAX_RANGE,
            ),
            'flags' => FILTER_NULL_ON_FAILURE,
        );
        return filter_var($limit, FILTER_VALIDATE_INT, $filterOptions);
    }

    public static function unit(string $unit): string
    {
        $value = Units::tryFrom($unit);
        if ($value === null) {
            throw new ImproperActionException('Invalid unit');
        }
        return $value->value;
    }

    public static function basePermission(int $input): BasePermissions
    {
        // server-side check for allowed base permissions (e.g., 10, 20, 30 etc.)
        $base = BasePermissions::tryFrom($input) ?? throw new ImproperActionException('The base visibility parameter is not valid.');
        // Enforce that base is one of the active permissions
        $Config = Config::getConfig();
        // get human readable to display an indicative error
        $activeBaseAssoc = BasePermissions::getActiveBase($Config->configArr);
        $activeBases = array_keys($activeBaseAssoc);
        if (!in_array($base->value, $activeBases, true)) {
            $allowed = implode(', ', $activeBaseAssoc);
            throw new UnprocessableContentException(
                sprintf(
                    'This base permission (%d) is not currently allowed by the system configuration. Allowed values are: %s.',
                    $base->value,
                    $allowed
                )
            );
        }
        return $base;
    }

    /**
     * Check if we have a correct value for canread, canwrite or canbook JSON
     * Each of teams, teamgroups and users must be a list of ids (positive integers)
     */
    public static function visibility(string $visibility): string
    {
        try {
            $decoded = json_decode($visibility, true, self::PERMISSIONS_JSON_MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ImproperActionException('The visibility parameter could not be decoded as JSON.');
        }

        $arrayParams = array('teams', 'teamgroups', 'users');
        foreach ($arrayParams as $param) {
            if (!isset($decoded[$param]) || !is_array($decoded[$param]) || !array_is_list($decoded[$param])) {
                throw new ImproperActionException(sprintf('The visibility parameter %s is wrong.', $param));
            }
            foreach ($decoded[$param] as $id) {
                if (!is_int($id) || $id < 1) {
                    throw new ImproperActionException(sprintf('The visibility parameter %s must only contain ids (positive integers).', $param));
                }
            }
        }
        return $visibility;
    }

    /**
     * Time slots during which a resource can be booked, e.g.
     * [{"day": 1, "start": "08:00", "end": "12:00"}, {"day": 1, "start": "14:00", "end": "18:00"}]
     * Day 1 is Monday, 7 is Sunday. An empty list removes the restriction.
     * Returns the slots sorted by day and start time, as stored in items_booking_hours
     *
     * @return list<array{day: int, start: string, end: string}>
     */
    public static function bookingHours(mixed $slots): array
    {
        if (!is_array($slots) || !array_is_list($slots)) {
            throw new ImproperActionException(_('Booking hours must be a list of time slots.'));
        }
        $isTime = static fn(mixed $time): bool => is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d\z/', $time) === 1;
        $normalized = array();
        foreach ($slots as $slot) {
            $day = is_array($slot) && is_int($slot['day'] ?? null) ? Weekday::tryFrom($slot['day']) : null;
            if ($day === null) {
                throw new ImproperActionException(_('Booking days must be integers from 1 (Monday) to 7 (Sunday).'));
            }
            if (!$isTime($slot['start'] ?? null) || !$isTime($slot['end'] ?? null)) {
                throw new ImproperActionException(_('Enter a valid start and end time (HH:MM).'));
            }
            // zero-padded HH:MM strings compare like the times they represent
            if ($slot['start'] >= $slot['end']) {
                throw new ImproperActionException(_('The start time must be before the end time.'));
            }
            $normalized[] = array('day' => $day->value, 'start' => $slot['start'], 'end' => $slot['end']);
        }
        usort($normalized, static fn(array $a, array $b): int => array($a['day'], $a['start']) <=> array($b['day'], $b['start']));
        // once sorted, a slot overlaps another one of the same day if it starts before the previous one ends
        foreach ($normalized as $index => $slot) {
            $previous = $normalized[$index - 1] ?? null;
            if ($previous !== null && $previous['day'] === $slot['day'] && $slot['start'] < $previous['end']) {
                throw new ImproperActionException(sprintf(_('The time slots of %s overlap.'), Weekday::from($slot['day'])->toHuman()));
            }
        }
        return $normalized;
    }

    public static function accessKey(string $ak): string
    {
        if (preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-(?:1[0-9A-F]{3}-[89AB][0-9A-F]{3}|4[0-9A-F]{3}-[89AB][0-9A-F]{3})-[0-9A-F]{12}$/i', $ak) === 1) {
            return $ak;
        }
        throw new ImproperActionException('Incorrect value for access key!');
    }

    public static function ror(string $ror): string
    {
        if (preg_match('/^0[a-hj-km-np-tv-z0-9]{6}[0-9]{2}$/i', $ror) === 1) {
            return $ror;
        }
        throw new ImproperActionException('Incorrect value for ROR!');
    }

    /**
     * Check digit according to ISO/IEC 7064:2003, MOD 11-2
     */
    public static function digit(string $base, int $checksum): bool
    {
        $sum = 0;
        for ($c = 0; $c < strlen($base); $c++) {
            $sum = ($sum + intval($base[$c])) * 2;
        }
        $remainder = $sum % 11;
        return $checksum === ((12 - $remainder) % 11);
    }

    public static function usergroup(Users $requester, Usergroup $group): Usergroup
    {
        if ($group === Usergroup::Sysadmin && !$requester->isSysadmin()) {
            throw new ImproperActionException('Only a sysadmin can promote another user to sysadmin.');
        }
        // if requester is not Admin (and not Sysadmin either), the only valid usergroup is User
        if (!$requester->isAdmin && !$requester->isSysadmin()) {
            return Usergroup::User;
        }
        return $group;
    }
}
