<?php

namespace Tests\Feature;

use App\Models\Flight;
use App\Services\FlightConcurrencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ConcurrencyStressTest extends TestCase
{
    use RefreshDatabase;

    private FlightConcurrencyService $concurrency;
    private Flight $flight;

    protected function setUp(): void
    {
        parent::setUp();

        $this->concurrency = app(FlightConcurrencyService::class);

        Redis::flushdb();

        $this->flight = Flight::create([
            'flight_number'   => 'BCE-TEST',
            'origin'          => 'THR',
            'destination'     => 'AMS',
            'departs_at'      => now()->addDays(7),
            'total_seats'     => 1,
            'available_seats' => 1,
        ]);

        $this->concurrency->forceResetStock($this->flight->id, 1);
    }


    public function test_user_cannot_double_book(): void
    {
        $first  = $this->concurrency->attemptReservation($this->flight->id, 999);
        $second = $this->concurrency->attemptReservation($this->flight->id, 999);

        $this->assertSame(1, $first);
        $this->assertSame(-1, $second);
    }

    public function test_atomic_release_works_correctly(): void
    {
        $this->concurrency->attemptReservation($this->flight->id, 42);
        $released = $this->concurrency->releaseReservation($this->flight->id, 42);

        $this->assertTrue($released);
        $this->assertSame(1, $this->concurrency->getRemainingStock($this->flight->id));
    }

    public function test_double_release_does_not_inflate_stock(): void
    {
        $this->concurrency->attemptReservation($this->flight->id, 42);
        $this->concurrency->releaseReservation($this->flight->id, 42);
        $this->concurrency->releaseReservation($this->flight->id, 42);

        $this->assertSame(1, $this->concurrency->getRemainingStock($this->flight->id));
    }


    public function test_only_one_succeeds_out_of_100_concurrent_http_requests(): void
    {
        $responses = Http::pool(
            fn($pool) =>
            collect(range(1, 100))->map(
                fn($id) =>
                $pool->as("user_{$id}")->post(url("/api/flights/{$this->flight->id}/reserve"), [
                    'user_id' => $id
                ])
            )->toArray()
        );

        $successCount = 0;
        $soldOutCount = 0;
        $duplicateCount = 0;

        foreach ($responses as $response) {
            if ($response instanceof \Illuminate\Http\Client\ConnectionException) {
                continue;
            }

            $data = $response->json();

            match ($response->status()) {
                202 => $successCount++,
                409 => ($data['error_code'] === 'SOLD_OUT') ? $soldOutCount++ : $duplicateCount++,
                default => null,
            };
        }

        $this->assertEquals(1, $successCount, 'Exactly one user should succeed.');
        $this->assertEquals(99, $soldOutCount + $duplicateCount, '99 users should fail.');

        $this->assertGreaterThanOrEqual(0, $this->concurrency->getRemainingStock($this->flight->id));
    }
}
