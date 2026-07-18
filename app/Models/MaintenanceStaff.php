<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceStaff extends Model
{
    protected $table = 'maintenancestaff';
    protected $primaryKey = 'staff_id';
    public $timestamps = false;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'specialization',
    ];

    public function maintenanceRequests()
    {
        return $this->hasMany(MaintenanceRequest::class, 'staff_id', 'staff_id');
    }
}