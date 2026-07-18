<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $table = 'document';

    protected $primaryKey = 'document_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'file_path',
        'document_type',
        'document_status',
        'uploaded_at',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }
}