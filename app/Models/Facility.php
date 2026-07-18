<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Facility extends Model
{
    protected $table = 'facility';
    protected $primaryKey = 'facility_id';
    public $timestamps = false;

    protected $fillable = [
        'facility_name',
    ];

    public function rooms()
    {
        return $this->belongsToMany(Room::class, 'roomfacility', 'facility_id', 'room_id');
    }
}