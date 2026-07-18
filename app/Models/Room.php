<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    protected $table = 'room';
    protected $primaryKey = 'room_id';
    public $timestamps = false;

    protected $fillable = [
        'dorm_id',
        'room_number',
        'room_type',
        'room_capacity',
        'current_occupancy',
        'occupancy_limit',
        'room_price',
        'availability_status',
    ];

    public function dorm()
    {
        return $this->belongsTo(Dorm::class, 'dorm_id', 'dorm_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'room_id', 'room_id');
    }

    public function availabilities()
    {
        return $this->hasMany(RoomAvailability::class, 'room_id', 'room_id');
    }

    public function facilities()
    {
        return $this->belongsToMany(Facility::class, 'roomfacility', 'room_id', 'facility_id');
    }

    public function images()
    {
        return $this->hasMany(Image::class, 'room_id', 'room_id');
    }
}