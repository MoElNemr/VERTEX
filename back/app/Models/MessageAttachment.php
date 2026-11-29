<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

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

    protected $hidden = [
        'file_path',
        'disk',
    ];

    protected $appends = [
        'url',
        'signed_preview_url',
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

        if (Route::has('api.v1.media.show')) {
            return route('api.v1.media.show', $this->id);
        }

        if (Route::has('media.show')) {
            return route('media.show', $this->id);
        }

        return null;
    }

    public function getSignedPreviewUrlAttribute(): ?string
    {
        if ($this->is_expired || empty($this->file_path)) {
            return null;
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        if (Route::has('media.signed')) {
            return URL::temporarySignedRoute('media.signed', now()->addMinutes(15), [
                'attachment' => $this->id,
            ]);
        }

        return null;
    }

    public function message()
    {
        return $this->belongsTo(Message::class);
    }
}
