<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Admin extends Model
{
    protected $table = 'admin';

    protected $primaryKey = 'admin_id';

    public $timestamps = false;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'api_token',
    ];

    protected $hidden = [
        'password',
        'api_token',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'admin_id', 'admin_id');
    }

    public function dorms()
    {
        return $this->hasMany(Dorm::class, 'admin_id', 'admin_id');
    }
}