<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvailabilityRequest;
use App\Http\Resources\AvailabilityResource;
use App\Models\Room;
use App\Services\AvailabilityService;

class RoomAvailabilityController extends Controller
{
    public function show(AvailabilityRequest $request, Room $room, AvailabilityService $service): AvailabilityResource
    {
        $validated = $request->validated();

        $availability = $service->forDate($room->load('office'), $validated['date'], $validated['tz'] ?? null);

        return AvailabilityResource::make($availability);
    }
}
