<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Office working hours during which rooms can be reserved.
 *
 * The window is expressed in the *office* local time (08:00:00-18:00:00
 * inclusive) and is the same for every office; only the timezone in which it
 * is evaluated differs. Seconds count: 18:00:00 is inside, 18:00:01 is not.
 */
final class WorkingHours
{
    public const int OPEN_HOUR = 8;

    public const int CLOSE_HOUR = 18;

    /**
     * Whether the moment falls inside the office-local working window,
     * including both endpoints down to the second.
     */
    public static function contains(CarbonImmutable $moment, string $timezone): bool
    {
        $local = $moment->setTimezone($timezone);
        $open = $local->setTime(self::OPEN_HOUR, 0, 0);
        $close = $local->setTime(self::CLOSE_HOUR, 0, 0);

        return $local->greaterThanOrEqualTo($open) && $local->lessThanOrEqualTo($close);
    }

    public static function isClosedOvernight(CarbonImmutable $start, CarbonImmutable $end, string $timezone): bool
    {
        $localStart = $start->setTimezone($timezone);
        $close = $localStart->setTime(self::CLOSE_HOUR, 0, 0);
        $nextOpen = $close->addDay()->setTime(self::OPEN_HOUR, 0, 0);

        return $localStart->equalTo($close) && $end->equalTo($nextOpen);
    }

    public static function openLabel(): string
    {
        return sprintf('%02d:00', self::OPEN_HOUR);
    }

    public static function closeLabel(): string
    {
        return sprintf('%02d:00', self::CLOSE_HOUR);
    }
}
