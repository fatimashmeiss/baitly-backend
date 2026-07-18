<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Resident extends Model
{
    protected $table = 'resident';

    protected $primaryKey = 'resident_id';

    public $timestamps = false;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'email_verified_at',
        'email_verification_token',
        'email_verification_sent_at',
        'password',
        'api_token',
        'phone',
        'user_type',
        'university_name',
        'major',
        'company_name',
        'job_position',
        'profile_image',
        'created_at',
    ];

    protected $hidden = [
        'password',
        'api_token',
        'email_verification_token',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'resident_id', 'resident_id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class, 'resident_id', 'resident_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'resident_id', 'resident_id');
    }
}