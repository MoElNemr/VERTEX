<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessageAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'message_id',
        'disk',
        'file_path',
        'file_type',
        'file_size',
        'file_name',
        'expires_at',
        'is_expired',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'expires_at' => 'datetime',
        'is_expired' => 'boolean',
    ];

    public function message()
    {
        return $this->belongsTo(Message::class);
    }
}
