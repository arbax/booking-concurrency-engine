<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\FinalizeBookingJob;
use App\Services\FlightConcurrencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function __construct(private readonly FlightConcurrencyService $concurrency) {}

    public function reserve(Request $request, int $flightId): JsonResponse
    {

        $userId = $request->input('user_id');

        $reservationId = Str::uuid()->toString();

        $result = $this->concurrency->attemptReservation($flightId, $userId);

        return match ($result) {
            1  => response()->json([
                'reservation_id' => $reservationId,
                'status'         => 'reserved',
                'message'        => 'Seat reserved. Complete payment to confirm.',
            ], 202),

            0  => response()->json([
                'error_code' => 'SOLD_OUT',
                'message'    => 'No seats available.',
            ], 409),

            -1 => response()->json([
                'error_code' => 'DUPLICATE_RESERVATION',
                'message'    => 'You already have a pending reservation for this flight.',
            ], 409),
        };
    }

    public function callback(Request $request, int $flightId): JsonResponse
    {
        $userId = $request->input('user_id');
        $reservationId = $request->input('reservation_id');
        $paymentStatus = $request->input('payment_status');

        if ($paymentStatus !== 'success') {
            return response()->json([
                'error_code' => 'PAYMENT_FAILED',
                'message'    => 'Payment failed. Reservation will expire shortly.',
            ], 402);
        }

        FinalizeBookingJob::dispatch(
            $flightId, 
            $userId, 
            $reservationId, 
            $this->concurrency 
        );

        return response()->json([
            'status'  => 'processing',
            'message' => 'Payment received. Booking is being finalized in background.',
        ], 200);
    }
}