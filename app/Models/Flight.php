<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Flight extends Model
{
    protected $fillable = [
        'flight_number',
        'origin',
        'destination',
        'departs_at',
        'total_seats',
        'available_seats',
    ];

    protected $casts = [
        'departs_at' => 'datetime',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
