<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Conversation extends Model
{
    use BelongsToBusiness, HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id',
        'contact_id',
        'platform',
        'status',
        'ai_enabled',
        'needs_human_attention',
        'escalation_reason',
        'ai_paused_until',
        'unread_count',
        'assigned_to',
        'last_message_at',
        'first_response_at',
        'followup_sent_at',
    ];

    protected $attributes = [
        'ai_enabled' => true,
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'needs_human_attention' => 'boolean',
        'ai_paused_until' => 'datetime',
        'unread_count' => 'integer',
        'last_message_at' => 'datetime',
        'first_response_at' => 'datetime',
        'followup_sent_at' => 'datetime',
    ];

    public function isAiPaused(): bool
    {
        return $this->ai_paused_until !== null && $this->ai_paused_until->isFuture();
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignedAgent()
    {
        return $this->belongsTo(TeamMember::class, 'assigned_to');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function latestPendingOrder()
    {
        return $this->hasOne(Order::class)
            ->where('status', 'pending')
            ->latestOfMany();
    }
}
