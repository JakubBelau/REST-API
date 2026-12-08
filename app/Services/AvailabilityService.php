<?php

namespace App\Services;

use App\Models\Room;
use App\Support\RoomAvailability;
use App\Support\TimeSlot;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;

class AvailabilityService
{
    /**
     * Compute the free time slots of a room within the 08:00-18:00 working
     * window of the given office-local day.
     */
    public function forDate(Room $room, string $date, ?string $requestedTimezone = null): RoomAvailability
    {
        $officeTimezone = $room->office->timezone;

        $windowStart = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.WorkingHours::openLabel(), $officeTimezone)->utc();
        $windowEnd = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.WorkingHours::closeLabel(), $officeTimezone)->utc();

        $reservations = $room->reservations()
            ->where('starts_at', '<', $windowEnd->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $windowStart->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')
            ->get(['starts_at', 'ends_at']);

        $slots = [];
        $cursor = $windowStart;

        foreach ($reservations as $reservation) {
            $reservationStart = $this->clampLower($reservation->starts_at, $windowStart);
            $reservationEnd = $this->clampUpper($reservation->ends_at, $windowEnd);

            if ($reservationStart->greaterThan($cursor)) {
                $slots[] = new TimeSlot($cursor, $reservationStart);
            }

            if ($reservationEnd->greaterThan($cursor)) {
                $cursor = $reservationEnd;
            }
        }

        if ($cursor->lessThan($windowEnd)) {
            $slots[] = new TimeSlot($cursor, $windowEnd);
        }

        return new RoomAvailability($room, $date, $officeTimezone, $requestedTimezone, $slots);
    }

    private function clampLower(CarbonImmutable $value, CarbonImmutable $lowerBound): CarbonImmutable
    {
        return $value->lessThan($lowerBound) ? $lowerBound : $value;
    }

    private function clampUpper(CarbonImmutable $value, CarbonImmutable $upperBound): CarbonImmutable
    {
        return $value->greaterThan($upperBound) ? $upperBound : $value;
    }
}
