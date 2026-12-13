<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function roomIn(string $officeCode): Room
    {
        return Room::whereHas('office', fn ($query) => $query->where('code', $officeCode))->firstOrFail();
    }

    public function test_it_returns_the_full_window_when_no_reservations_exist(): void
    {
        $room = $this->roomIn('GDN');

        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-15")
            ->assertOk()
            ->assertJsonCount(1, 'slots')
            ->assertJsonPath('slots.0.start.local', '2026-12-15T08:00:00+01:00')
            ->assertJsonPath('slots.0.end.local', '2026-12-15T18:00:00+01:00')
            ->assertJsonPath('slots.0.start.utc', '2026-12-15T07:00:00Z');
    }

    public function test_it_subtracts_existing_reservations(): void
    {
        $room = $this->roomIn('GDN');
        Reservation::create([
            'room_id' => $room->id,
            'starts_at' => CarbonImmutable::parse('2026-12-15T10:00:00+01:00')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-12-15T11:00:00+01:00')->utc(),
            'email' => 'alice@example.com',
            'title' => 'Booked',
        ]);

        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-15")
            ->assertOk()
            ->assertJsonCount(2, 'slots')
            ->assertJsonPath('slots.0.start.local', '2026-12-15T08:00:00+01:00')
            ->assertJsonPath('slots.0.end.local', '2026-12-15T10:00:00+01:00')
            ->assertJsonPath('slots.1.start.local', '2026-12-15T11:00:00+01:00')
            ->assertJsonPath('slots.1.end.local', '2026-12-15T18:00:00+01:00');
    }

    public function test_it_clips_multi_day_reservations_to_the_requested_day(): void
    {
        $room = $this->roomIn('GDN');
        Reservation::create([
            'room_id' => $room->id,
            'starts_at' => CarbonImmutable::parse('2026-12-15T09:00:00+01:00')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-12-17T17:00:00+01:00')->utc(),
            'email' => 'trainer@example.com',
            'title' => 'Training',
        ]);

        // Middle day is fully occupied.
        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-16")
            ->assertOk()
            ->assertJsonCount(0, 'slots');

        // First day free only before 09:00.
        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-15")
            ->assertOk()
            ->assertJsonCount(1, 'slots')
            ->assertJsonPath('slots.0.end.local', '2026-12-15T09:00:00+01:00');

        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-17")
            ->assertOk()
            ->assertJsonCount(1, 'slots')
            ->assertJsonPath('slots.0.start.local', '2026-12-17T17:00:00+01:00')
            ->assertJsonPath('slots.0.end.local', '2026-12-17T18:00:00+01:00');
    }

    public function test_it_includes_requested_timezone_when_provided(): void
    {
        $room = $this->roomIn('GDN');

        $response = $this->getJson("/rooms/{$room->id}/availability?date=2026-12-15&tz=America/New_York")
            ->assertOk()
            ->assertJsonPath('slots.0.start.utc', '2026-12-15T07:00:00Z')
            ->assertJsonPath('slots.0.start.requested', '2026-12-15T02:00:00-05:00');

        $this->assertArrayHasKey('requested', $response->json('slots.0.start'));
    }

    public function test_it_rejects_an_invalid_date(): void
    {
        $room = $this->roomIn('GDN');

        $this->getJson("/rooms/{$room->id}/availability?date=15-12-2026")
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');
    }

    public function test_it_rejects_an_invalid_timezone(): void
    {
        $room = $this->roomIn('GDN');

        $this->getJson("/rooms/{$room->id}/availability?date=2026-12-15&tz=Mars/Phobos")
            ->assertStatus(422)
            ->assertJsonValidationErrors('tz');
    }

    public function test_it_rejects_malformed_room_ids(): void
    {
        $id = $this->roomIn('GDN')->id;

        foreach (["{$id}abc", "{$id}.0", "{$id}e0", '9223372036854775808'] as $invalidId) {
            $this->getJson("/rooms/{$invalidId}/availability?date=2026-12-15")->assertNotFound();
        }
    }

    public function test_it_rejects_dates_below_the_database_range(): void
    {
        $room = $this->roomIn('GDN');

        $this->getJson("/rooms/{$room->id}/availability?date=0999-12-31")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_availability_uses_the_office_offset_on_the_day_of_the_dst_change(): void
    {
        $room = $this->roomIn('LON');

        $this->getJson("/rooms/{$room->id}/availability?date=2027-03-28")
            ->assertOk()
            ->assertJsonPath('slots.0.start.local', '2027-03-28T08:00:00+01:00')
            ->assertJsonPath('slots.0.start.utc', '2027-03-28T07:00:00Z')
            ->assertJsonPath('slots.0.end.utc', '2027-03-28T17:00:00Z');
    }

    public function test_it_returns_404_for_unknown_room(): void
    {
        $this->getJson('/rooms/999999/availability?date=2026-12-15')
            ->assertNotFound();
    }
}
