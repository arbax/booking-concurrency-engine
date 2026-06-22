<?php

use App\Http\Controllers\Api\BookingController;
use Illuminate\Support\Facades\Route;

Route::prefix('flights/{flightId}')->group(function () {
    Route::post('reserve', [BookingController::class, 'reserve']);
    Route::post('callback', [BookingController::class, 'callback']);
});
