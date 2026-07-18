<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $table = 'notification';

    protected $primaryKey = 'notification_id';

    public $timestamps = false;

    protected $fillable = [
        'resident_id',
        'admin_id',
        'staff_id',
        'recipient_role',
        'recipient_email',
        'title',
        'message',
        'notification_type',
        'is_read',
        'created_at',
        'updated_at',
    ];

    public function resident()
    {
        return $this->belongsTo(Resident::class, 'resident_id', 'resident_id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'admin_id');
    }

    public function maintenanceStaff()
    {
        return $this->belongsTo(MaintenanceStaff::class, 'staff_id', 'staff_id');
    }
}