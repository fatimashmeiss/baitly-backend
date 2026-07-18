<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $table = 'booking';

    protected $primaryKey = 'booking_id';

    public $timestamps = false;

    protected $fillable = [
        'resident_id',
        'room_id',
        'check_in_date',
        'check_out_date',
        'total_price',
        'booking_status',
        'admin_note',
        'created_at',
        'admin_id',
    ];

    public function resident()
    {
        return $this->belongsTo(Resident::class, 'resident_id', 'resident_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'admin_id');
    }

    public function documents()
    {
        return $this->hasMany(Document::class, 'booking_id', 'booking_id');
    }

    public function document()
    {
        return $this->hasOne(Document::class, 'booking_id', 'booking_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'booking_id', 'booking_id');
    }

    public function payment()
    {
        return $this->hasOne(Payment::class, 'booking_id', 'booking_id');
    }

    public function maintenanceRequests()
    {
        return $this->hasMany(MaintenanceRequest::class, 'booking_id', 'booking_id');
    }
}
