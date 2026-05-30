<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename', 'original_name', 'mime_type', 'size', 'path', 'data_request_id'
    ];

    public function request()
    {
        return $this->belongsTo(DataRequest::class, 'data_request_id');
    }
}