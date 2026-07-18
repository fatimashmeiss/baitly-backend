<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $table = 'review';

    protected $primaryKey = 'review_id';

    public $timestamps = false;

    protected $fillable = [
        'resident_id',
        'dorm_id',
        'rating',
        'review_comment',
        'created_at',
    ];

    public function resident()
    {
        return $this->belongsTo(Resident::class, 'resident_id', 'resident_id');
    }

    public function dorm()
    {
        return $this->belongsTo(Dorm::class, 'dorm_id', 'dorm_id');
    }
}