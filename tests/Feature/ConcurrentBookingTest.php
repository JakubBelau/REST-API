<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * True concurrency test. It fires many simultaneous POST /reservations for the
 * exact same slot against a live, MySQL-backed instance of the app and asserts
 * that exactly one request wins while every other gets a 409 conflict.
 *
 * This cannot run on the default SQLite (:memory:) suite: an in-memory SQLite
 * database is private to a single connection and SQLite uses database-level
 * locking instead of the InnoDB row-level `FOR UPDATE` lock the booking logic
 * relies on. The test is therefore opt-in and skipped unless CONCURRENCY_BASE_URL
 * points at a running MySQL-backed app.
 */
#[Group('concurrency')]
class ConcurrentBookingTest extends TestCase
{
    public function test_only_one_of_many_simultaneous_requests_wins(): void
    {
        $baseUrl = getenv('CONCURRENCY_BASE_URL') ?: null;

        if ($baseUrl === null) {
            $this->markTestSkipped('Set CONCURRENCY_BASE_URL to a running MySQL-backed app to run the concurrency test.');
        }

        $baseUrl = rtrim($baseUrl, '/');

        // A unique, far-future slot inside Gdansk (room 1) working hours, so
        // repeated runs do not collide with each other or with seed data.
        $start = CarbonImmutable::parse('2027-01-01 00:00', 'Europe/Warsaw')
            ->addDays(random_int(0, 300))
            ->setTime(random_int(8, 16), 0);
        $end = $start->addHour();

        $payload = json_encode([
            'room_id' => 1,
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
            'email' => 'concurrency@example.com',
            'title' => 'Concurrency probe',
        ]);

        $attempts = 12;
        $multiHandle = curl_multi_init();
        $handles = [];

        for ($i = 0; $i < $attempts; $i++) {
            $handle = curl_init("{$baseUrl}/reservations");
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_multi_add_handle($multiHandle, $handle);
            $handles[] = $handle;
        }

        $running = null;
        do {
            curl_multi_exec($multiHandle, $running);
            curl_multi_select($multiHandle);
        } while ($running > 0);

        $created = 0;
        $conflict = 0;
        $createdId = null;
        $codes = [];

        foreach ($handles as $handle) {
            $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $body = curl_multi_getcontent($handle);
            $codes[] = $code;

            if ($code === 201) {
                $created++;
                $createdId = json_decode($body, true)['id'] ?? $createdId;
            } elseif ($code === 409) {
                $conflict++;
            }

            curl_multi_remove_handle($multiHandle, $handle);
            curl_close($handle);
        }

        curl_multi_close($multiHandle);

        // Clean up the winning reservation (far-future slot, so > 24h rule passes).
        if ($createdId !== null) {
            $cleanup = curl_init("{$baseUrl}/reservations/{$createdId}");
            curl_setopt_array($cleanup, [
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_exec($cleanup);
            curl_close($cleanup);
        }

        $context = 'Response codes: '.implode(', ', $codes);
        $this->assertSame(1, $created, "Exactly one concurrent request must succeed. {$context}");
        $this->assertSame($attempts - 1, $conflict, "Every other concurrent request must get 409. {$context}");
    }
}
