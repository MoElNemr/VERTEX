<?php

namespace App\Models;

use App\Services\AiBillingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'plan_id',
        'status',
        'messages_limit',
        'messages_used',
        'ai_messages_limit',
        'ai_messages_used',
        'extra_businesses_limit',
        'quota_resets_at',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'messages_limit' => 'integer',
        'messages_used' => 'integer',
        'ai_messages_limit' => 'integer',
        'ai_messages_used' => 'integer',
        'extra_businesses_limit' => 'integer',
        'quota_resets_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Subscription $sub) {
            $attributes = $sub->getAttributes();
            if (! array_key_exists('messages_limit', $attributes) || ! array_key_exists('ai_messages_limit', $attributes)) {
                $plan = $sub->relationLoaded('plan') ? $sub->plan : Plan::find($sub->plan_id);
                if ($plan) {
                    if (! array_key_exists('messages_limit', $attributes)) {
                        $sub->messages_limit = $plan->monthly_message_quota;
                    }
                    if (! array_key_exists('ai_messages_limit', $attributes)) {
                        $sub->ai_messages_limit = $plan->monthly_ai_quota;
                    }
                }
            }
        });

        static::saving(function (Subscription $sub) {
            if (empty($sub->quota_resets_at)) {
                $sub->quota_resets_at = now()->addMonth();
            }
        });

        static::created(function (Subscription $sub): void {
            if ($sub->isActive()) {
                $plan = $sub->relationLoaded('plan') ? $sub->plan : Plan::find($sub->plan_id);
                if ($plan) {
                    app(AiBillingService::class)->creditPlanFreeBalanceForUser(
                        (int) $sub->user_id,
                        (float) ($plan->included_ai_credit_egp ?? 0)
                    );
                }
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['active', 'trial']) &&
            (! $this->ends_at || $this->ends_at->isFuture());
    }
}
