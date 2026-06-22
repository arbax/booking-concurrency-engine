<?php

namespace Database\Seeders;

use App\Models\Flight;
use App\Services\FlightConcurrencyService;
use Illuminate\Database\Seeder;

class FlightSeeder extends Seeder
{
    public function run(FlightConcurrencyService $concurrency): void
    {
        \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Flight::truncate();
        \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $flight = Flight::create([
            'flight_number'   => 'BCE-001',
            'origin'          => 'THR',
            'destination'     => 'AMS',
            'departs_at'      => now()->addDays(7),
            'total_seats'     => 1,
            'available_seats' => 1,
        ]);

        $concurrency->forceResetStock($flight->id, 1);

        $this->command->info("Flight {$flight->id} seeded with 1 seat.");
    }
}
