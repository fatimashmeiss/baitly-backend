<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dorm extends Model
{
    protected $table = 'dorm';
    protected $primaryKey = 'dorm_id';
    public $timestamps = false;

    protected $fillable = [
        'dorm_name',
        'city',
        'area',
        'street',
        'building_number',
        'gps_location',
        'dorm_description',
        'eligibility_requirements',
        'contact_email',
        'contact_phone',
        'rating',
        'created_at',
        'admin_id',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'admin_id');
    }

    public function rooms()
    {
        return $this->hasMany(Room::class, 'dorm_id', 'dorm_id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class, 'dorm_id', 'dorm_id');
    }

    public function images()
    {
        return $this->hasMany(Image::class, 'dorm_id', 'dorm_id')
            ->orderBy('image_id');
    }
}
