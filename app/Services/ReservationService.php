<?php

namespace App\Services;

use App\Exceptions\CancellationTooLateException;
use App\Exceptions\ReservationOverlapException;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    /**
     * Create a reservation, guaranteeing that two overlapping reservations can
     * never be persisted for the same room, even under concurrent requests.
     *
     * @param  array{room_id: int, starts_at: string, ends_at: string, email: string, title: string}  $data
     */
    public function create(array $data): Reservation
    {
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'])->utc();

        return DB::transaction(function () use ($data, $start, $end): Reservation {
            // Serialize concurrent bookings for the same room by taking a
            // pessimistic lock on the room row before checking for overlaps.
            DB::table('rooms')->where('id', $data['room_id'])->lockForUpdate()->first();

            // First consistent read in this transaction, after acquiring the room lock.
            $overlaps = Reservation::query()
                ->where('room_id', $data['room_id'])
                ->where('starts_at', '<', $end->format('Y-m-d H:i:s'))
                ->where('ends_at', '>', $start->format('Y-m-d H:i:s'))
                ->exists();

            if ($overlaps) {
                throw new ReservationOverlapException;
            }

            return Reservation::create([
                'room_id' => $data['room_id'],
                'starts_at' => $start,
                'ends_at' => $end,
                'email' => $data['email'],
                'title' => $data['title'],
            ]);
        });
    }

    /**
     * Cancel a reservation. Allowed only up to 24 hours before it starts.
     */
    public function cancel(Reservation $reservation): void
    {
        $cutoff = $reservation->starts_at->subDay();

        if (CarbonImmutable::now()->greaterThan($cutoff)) {
            throw new CancellationTooLateException;
        }

        $reservation->delete();
    }
}
