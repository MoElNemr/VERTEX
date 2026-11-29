<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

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

    protected $appends = [
        'url',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'expires_at' => 'datetime',
        'is_expired' => 'boolean',
    ];

    public function getUrlAttribute(): ?string
    {
        if ($this->is_expired || empty($this->file_path)) {
            return null;
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        if (Route::has('media.show')) {
            return route('media.show', $this->id);
        }

        return null;
    }

    public function message()
    {
        return $this->belongsTo(Message::class);
    }
}
