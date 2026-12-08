<?php

namespace App\Services;

use App\Models\Room;
use App\Support\MomentFormatter;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;

class AvailabilityService
{
    /**
     * Return the free time slots of a room within the 08:00-18:00 working
     * window of the given office-local day.
     *
     * @return array<string, mixed>
     */
    public function forDate(Room $room, string $date, ?string $requestedTimezone = null): array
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
                $slots[] = $this->slot($cursor, $reservationStart, $officeTimezone, $requestedTimezone);
            }

            if ($reservationEnd->greaterThan($cursor)) {
                $cursor = $reservationEnd;
            }
        }

        if ($cursor->lessThan($windowEnd)) {
            $slots[] = $this->slot($cursor, $windowEnd, $officeTimezone, $requestedTimezone);
        }

        return [
            'room' => [
                'id' => $room->id,
                'name' => $room->name,
                'office' => $room->office->name,
            ],
            'date' => $date,
            'office_timezone' => $officeTimezone,
            'working_hours' => [
                'start' => WorkingHours::openLabel(),
                'end' => WorkingHours::closeLabel(),
            ],
            'slots' => $slots,
        ];
    }

    private function clampLower(CarbonImmutable $value, CarbonImmutable $lowerBound): CarbonImmutable
    {
        return $value->lessThan($lowerBound) ? $lowerBound : $value;
    }

    private function clampUpper(CarbonImmutable $value, CarbonImmutable $upperBound): CarbonImmutable
    {
        return $value->greaterThan($upperBound) ? $upperBound : $value;
    }

    /**
     * @return array{start: array<string, string>, end: array<string, string>}
     */
    private function slot(CarbonImmutable $start, CarbonImmutable $end, string $officeTimezone, ?string $requestedTimezone): array
    {
        return [
            'start' => MomentFormatter::format($start, $officeTimezone, $requestedTimezone),
            'end' => MomentFormatter::format($end, $officeTimezone, $requestedTimezone),
        ];
    }
}
