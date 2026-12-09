<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use App\Support\MomentFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = $this->room->office->timezone;

        return [
            'id' => $this->id,
            'room' => [
                'id' => $this->room->id,
                'name' => $this->room->name,
                'office' => $this->room->office->name,
            ],
            'title' => $this->title,
            'email' => $this->email,
            'starts_at' => MomentFormatter::format($this->starts_at, $timezone),
            'ends_at' => MomentFormatter::format($this->ends_at, $timezone),
        ];
    }
}
