<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * A free time slot (half-open interval) expressed as absolute moments in UTC.
 */
final readonly class TimeSlot
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}
}
