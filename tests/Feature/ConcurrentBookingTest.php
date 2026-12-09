<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('concurrency')]
class ConcurrentBookingTest extends TestCase
{
    public static function bookingScenarios(): array
    {
        return [
            'same room' => [array_fill(0, 12, 1), 1],
            'six different seeded rooms' => [range(1, 6), 6],
        ];
    }

    #[DataProvider('bookingScenarios')]
    public function test_parallel_bookings(array $roomIds, int $expectedCreated): void
    {
        $baseUrl = getenv('CONCURRENCY_BASE_URL');
        if (! $baseUrl) {
            $this->markTestSkipped('Set CONCURRENCY_BASE_URL to a running MySQL-backed app.');
        }

        $url = rtrim($baseUrl, '/').'/reservations';
        $start = CarbonImmutable::now('Europe/Warsaw')
            ->addDays(random_int(30, 365))
            ->setTime(12, random_int(0, 59), random_int(0, 59));

        $responses = Http::pool(function (Pool $pool) use ($roomIds, $url, $start) {
            foreach ($roomIds as $roomId) {
                $pool->acceptJson()->post($url, [
                    'room_id' => $roomId,
                    'starts_at' => $start->toIso8601String(),
                    'ends_at' => $start->addMinute()->toIso8601String(),
                    'email' => 'concurrency@example.com',
                    'title' => 'Concurrency probe',
                ]);
            }
        });

        try {
            $codes = array_map(fn ($response) => $response->status(), $responses);
            $expected = array_merge(array_fill(0, $expectedCreated, 201), array_fill(0, count($roomIds) - $expectedCreated, 409));
            sort($codes);
            $this->assertSame($expected, $codes);
        } finally {
            foreach ($responses as $response) {
                if ($response instanceof \Illuminate\Http\Client\Response && $response->created()) {
                    Http::acceptJson()->delete($url.'/'.$response->json('id'))->throw();
                }
            }
        }
    }
}
