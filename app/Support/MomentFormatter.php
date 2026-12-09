<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Renders a single absolute moment in time in multiple representations so a
 * client can show "its own" time while the backend keeps working in UTC.
 */
final class MomentFormatter
{
    /**
     * @return array{utc: string, local: string, requested?: string}
     */
    public static function format(CarbonInterface $moment, string $officeTimezone, ?string $requestedTimezone = null): array
    {
        $result = [
            'utc' => $moment->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'local' => $moment->copy()->setTimezone($officeTimezone)->toIso8601String(),
        ];

        if ($requestedTimezone !== null && $requestedTimezone !== '') {
            $result['requested'] = $moment->copy()->setTimezone($requestedTimezone)->toIso8601String();
        }

        return $result;
    }
}
