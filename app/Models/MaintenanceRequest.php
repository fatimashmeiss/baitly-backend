<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceRequest extends Model
{
    protected $table = 'maintenancerequest';

    protected $primaryKey = 'request_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'staff_id',
        'request_title',
        'maintenance_category',
        'priority',
        'issue_description',
        'request_status',
        'request_date',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function staff()
    {
        return $this->belongsTo(MaintenanceStaff::class, 'staff_id', 'staff_id');
    }

    public function maintenanceStaff()
    {
        return $this->belongsTo(MaintenanceStaff::class, 'staff_id', 'staff_id');
    }
}
