<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    protected $table = 'image';
    protected $primaryKey = 'image_id';
    public $timestamps = false;

    protected $fillable = [
        'dorm_id',
        'room_id',
        'maintenance_request_id',
        'image_url',
        'uploaded_at',
    ];

    public function dorm()
    {
        return $this->belongsTo(Dorm::class, 'dorm_id', 'dorm_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function maintenanceRequest()
    {
        return $this->belongsTo(
            MaintenanceRequest::class,
            'maintenance_request_id',
            'request_id'
        );
    }
}
