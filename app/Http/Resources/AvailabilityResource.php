<?php

namespace App\Http\Resources;

use App\Support\MomentFormatter;
use App\Support\RoomAvailability;
use App\Support\TimeSlot;
use App\Support\WorkingHours;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoomAvailability
 */
class AvailabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'room' => [
                'id' => $this->room->id,
                'name' => $this->room->name,
                'office' => $this->room->office->name,
            ],
            'date' => $this->date,
            'office_timezone' => $this->officeTimezone,
            'working_hours' => [
                'start' => WorkingHours::openLabel(),
                'end' => WorkingHours::closeLabel(),
            ],
            'slots' => array_map(
                fn (TimeSlot $slot): array => [
                    'start' => MomentFormatter::format($slot->start, $this->officeTimezone, $this->requestedTimezone),
                    'end' => MomentFormatter::format($slot->end, $this->officeTimezone, $this->requestedTimezone),
                ],
                $this->slots,
            ),
        ];
    }
}
