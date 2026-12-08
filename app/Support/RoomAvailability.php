<?php

namespace App\Support;

use App\Models\Room;

/**
 * Result of an availability query: the room, the queried office-local day and
 * the free slots within the working window. Formatting is left to the resource.
 */
final readonly class RoomAvailability
{
    /**
     * @param  list<TimeSlot>  $slots
     */
    public function __construct(
        public Room $room,
        public string $date,
        public string $officeTimezone,
        public ?string $requestedTimezone,
        public array $slots,
    ) {}
}
