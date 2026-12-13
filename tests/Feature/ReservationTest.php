<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Freeze time so "future" and "24h before" rules are deterministic.
        Carbon::setTestNow(Carbon::parse('2026-12-08T09:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function roomIn(string $officeCode): Room
    {
        return Room::whereHas('office', fn ($query) => $query->where('code', $officeCode))->firstOrFail();
    }

    public function test_it_creates_a_reservation(): void
    {
        $room = $this->roomIn('GDN');

        $response = $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T09:00:00+01:00',
            'ends_at' => '2026-12-15T10:00:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'Sprint planning',
        ]);

        $response->assertCreated()
            ->assertJsonPath('starts_at.utc', '2026-12-15T08:00:00Z')
            ->assertJsonPath('starts_at.local', '2026-12-15T09:00:00+01:00');

        $this->assertDatabaseHas('reservations', [
            'room_id' => $room->id,
            'email' => 'alice@example.com',
        ]);
    }

    public function test_it_rejects_overlapping_reservations(): void
    {
        $room = $this->roomIn('GDN');

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T09:00:00+01:00',
            'ends_at' => '2026-12-15T10:00:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'First',
        ])->assertCreated();

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T09:30:00+01:00',
            'ends_at' => '2026-12-15T10:30:00+01:00',
            'email' => 'bob@example.com',
            'title' => 'Clashing',
        ])->assertStatus(409)->assertJsonPath('error', 'reservation_overlap');

        $this->assertSame(1, Reservation::where('room_id', $room->id)->count());
    }

    public function test_it_allows_back_to_back_reservations(): void
    {
        $room = $this->roomIn('GDN');

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T09:00:00+01:00',
            'ends_at' => '2026-12-15T10:00:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'First',
        ])->assertCreated();

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T10:00:00+01:00',
            'ends_at' => '2026-12-15T11:00:00+01:00',
            'email' => 'bob@example.com',
            'title' => 'Second',
        ])->assertCreated();
    }

    public function test_it_rejects_an_end_time_seconds_past_closing(): void
    {
        $room = $this->roomIn('GDN');

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T17:00:00+01:00',
            'ends_at' => '2026-12-15T18:00:30+01:00',
            'email' => 'alice@example.com',
            'title' => 'Past closing',
        ])->assertStatus(422)->assertJsonValidationErrors('ends_at');
    }

    public function test_it_allows_a_reservation_ending_exactly_at_closing(): void
    {
        $room = $this->roomIn('GDN');

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T17:00:00+01:00',
            'ends_at' => '2026-12-15T18:00:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'Until close',
        ])->assertCreated();
    }

    public function test_it_rejects_reservations_outside_office_hours(): void
    {
        $room = $this->roomIn('GDN');

        $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T07:00:00+01:00',
            'ends_at' => '2026-12-15T08:30:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'Too early',
        ])->assertStatus(422)->assertJsonValidationErrors('starts_at');
    }

    public function test_office_hours_are_evaluated_in_the_office_timezone(): void
    {
        // 17:30Z == 17:30 in London (inside hours) but 18:30 in Gdansk (outside).
        $this->postJson('/reservations', [
            'room_id' => $this->roomIn('LON')->id,
            'starts_at' => '2026-12-15T17:00:00+00:00',
            'ends_at' => '2026-12-15T17:30:00+00:00',
            'email' => 'alice@example.com',
            'title' => 'London late afternoon',
        ])->assertCreated();

        $this->postJson('/reservations', [
            'room_id' => $this->roomIn('GDN')->id,
            'starts_at' => '2026-12-15T17:00:00+00:00',
            'ends_at' => '2026-12-15T17:30:00+00:00',
            'email' => 'alice@example.com',
            'title' => 'Gdansk too late',
        ])->assertStatus(422)->assertJsonValidationErrors('ends_at');
    }

    public function test_it_creates_and_cancels_a_multi_day_booking_as_one_reservation(): void
    {
        $room = $this->roomIn('GDN');

        $response = $this->postJson('/reservations', [
            'room_id' => $room->id,
            'starts_at' => '2026-12-15T09:00:00+01:00',
            'ends_at' => '2026-12-17T16:00:00+01:00',
            'email' => 'trainer@example.com',
            'title' => 'Three-day training',
        ])->assertCreated();

        $this->assertDatabaseCount('reservations', 1);
        $this->deleteJson('/reservations/'.$response->json('id'))->assertNoContent();
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_it_rejects_fractional_and_non_iso_timestamps(): void
    {
        $booking = [
            'room_id' => $this->roomIn('GDN')->id,
            'starts_at' => '2026-12-15T12:31:22+01:00',
            'ends_at' => '2026-12-15T12:32:23+01:00',
            'email' => 'alice@example.com',
            'title' => 'Invalid timestamp',
        ];

        $this->postJson('/reservations', array_replace($booking, [
            'starts_at' => '2026-12-15T12:31:22.800+01:00',
            'ends_at' => '2026-12-15T12:31:23.200+01:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'ends_at']);

        $this->postJson('/reservations', array_replace($booking, [
            'starts_at' => '15 December 2026 12:31:22 +0100',
        ]))->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_it_rejects_a_booking_entirely_outside_working_hours_across_midnight(): void
    {
        $booking = [
            'room_id' => $this->roomIn('GDN')->id,
            'starts_at' => '2026-12-15T17:00:00Z',
            'ends_at' => '2026-12-16T07:00:00',
            'email' => 'alice@example.com',
            'title' => 'Overnight booking',
        ];

        $this->postJson('/reservations', $booking)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at');

        $this->assertDatabaseCount('reservations', 0);

        $this->postJson('/reservations', array_replace($booking, [
            'ends_at' => '2026-12-17T07:00:00',
        ]))->assertCreated();
    }

    public function test_it_rejects_timestamps_outside_the_database_range_in_utc(): void
    {
        $booking = [
            'room_id' => $this->roomIn('LON')->id,
            'starts_at' => '9999-12-31T23:00:00-10:00',
            'ends_at' => '9999-12-31T23:45:00-10:00',
            'email' => 'alice@example.com',
            'title' => 'Outside database range',
        ];

        $this->postJson('/reservations', $booking)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at', 'ends_at']);

        $this->postJson('/reservations', array_replace($booking, [
            'starts_at' => '9999-12-31T15:00:00Z',
            'ends_at' => '9999-12-31T16:00:00Z',
        ]))->assertCreated();
    }

    public function test_it_rejects_invalid_input(): void
    {
        $this->postJson('/reservations', [
            'room_id' => 999999,
            'starts_at' => 'not-a-date',
            'email' => 'not-an-email',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['room_id', 'starts_at', 'ends_at', 'email', 'title']);
    }

    public function test_it_cancels_a_reservation_more_than_24h_ahead(): void
    {
        $room = $this->roomIn('GDN');
        $reservation = Reservation::create([
            'room_id' => $room->id,
            'starts_at' => CarbonImmutable::parse('2026-12-15T08:00:00Z'),
            'ends_at' => CarbonImmutable::parse('2026-12-15T09:00:00Z'),
            'email' => 'alice@example.com',
            'title' => 'Cancellable',
        ]);

        $this->deleteJson("/reservations/{$reservation->id}")->assertNoContent();

        $this->assertDatabaseMissing('reservations', ['id' => $reservation->id]);
    }

    public function test_it_rejects_cancellation_within_24h(): void
    {
        $room = $this->roomIn('GDN');
        $reservation = Reservation::create([
            'room_id' => $room->id,
            'starts_at' => CarbonImmutable::parse('2026-12-15T08:00:00Z'),
            'ends_at' => CarbonImmutable::parse('2026-12-15T09:00:00Z'),
            'email' => 'alice@example.com',
            'title' => 'Too late to cancel',
        ]);

        // 12 hours before the start -> inside the 24h window.
        Carbon::setTestNow(Carbon::parse('2026-12-14T20:00:00Z'));

        $this->deleteJson("/reservations/{$reservation->id}")
            ->assertStatus(422)
            ->assertJsonPath('error', 'cancellation_window_passed');

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
    }

    public function test_it_rejects_a_boolean_room_id_and_preserves_numeric_string_ids(): void
    {
        $booking = [
            'room_id' => true,
            'starts_at' => '2026-12-15T09:00:00+01:00',
            'ends_at' => '2026-12-15T10:00:00+01:00',
            'email' => 'alice@example.com',
            'title' => 'Room ID validation',
        ];

        $this->postJson('/reservations', $booking)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_id');

        $booking['room_id'] = (string) $this->roomIn('GDN')->id;
        $this->postJson('/reservations', $booking)->assertCreated();
    }

    public function test_a_malformed_id_cannot_delete_a_reservation_at_the_cancellation_cutoff(): void
    {
        $reservation = Reservation::create([
            'room_id' => $this->roomIn('GDN')->id,
            'starts_at' => CarbonImmutable::parse('2026-12-09T09:00:00Z'),
            'ends_at' => CarbonImmutable::parse('2026-12-09T10:00:00Z'),
            'email' => 'alice@example.com',
            'title' => 'Exactly 24 hours ahead',
        ]);

        foreach (["{$reservation->id}abc", "{$reservation->id}.0", "{$reservation->id}e0"] as $invalidId) {
            $this->deleteJson("/reservations/{$invalidId}")->assertNotFound();
        }
        $this->assertModelExists($reservation);

        $this->deleteJson("/reservations/{$reservation->id}")->assertNoContent();
        $this->assertModelMissing($reservation);
    }

    public function test_it_returns_404_when_cancelling_unknown_reservation(): void
    {
        $this->deleteJson('/reservations/999999')->assertNotFound();
    }
}
