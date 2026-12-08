<?php

namespace App\Support;

/**
 * Office working hours during which rooms can be reserved.
 *
 * The window is expressed in the *office* local time (08:00-18:00) and is the
 * same for every office; only the timezone in which it is evaluated differs.
 */
final class WorkingHours
{
    public const int OPEN_HOUR = 8;

    public const int CLOSE_HOUR = 18;

    public static function openMinutes(): int
    {
        return self::OPEN_HOUR * 60;
    }

    public static function closeMinutes(): int
    {
        return self::CLOSE_HOUR * 60;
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
