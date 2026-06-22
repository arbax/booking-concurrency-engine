<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Services\FlightConcurrencyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class FinalizeBookingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(
        private readonly int $flightId,
        private readonly int $userId,
        private readonly string $reservationId,
        private readonly FlightConcurrencyService $concurrency,
    ) {}

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(): void
    {
        DB::transaction(function () {
            Booking::create([
                'reservation_id' => $this->reservationId,
                'flight_id'      => $this->flightId,
                'user_id'        => $this->userId,
                'seats'          => 1,
                'status'         => 'confirmed',
                'booked_at'      => now(),
            ]);
        });

        Redis::del("flight:{$this->flightId}:lock:{$this->userId}");
    }

    public function failed(\Throwable $e): void
    {
        Log::error('FinalizeBookingJob permanently failed', [
            'flight_id'      => $this->flightId,
            'user_id'        => $this->userId,
            'reservation_id' => $this->reservationId,
            'error'          => $e->getMessage(),
        ]);

        $this->concurrency->releaseReservation($this->flightId, $this->userId);
    }
}