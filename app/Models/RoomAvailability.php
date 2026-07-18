<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomAvailability extends Model
{
    protected $table = 'roomavailability';
    protected $primaryKey = 'availability_id';
    public $timestamps = false;

    protected $fillable = [
        'room_id',
        'available_date',
        'status',
    ];

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }
}