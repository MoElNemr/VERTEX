<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'description',
        'max_businesses',
        'monthly_message_quota',
        'monthly_ai_quota',
        'daily_summarize_limit',
        'included_ai_credit_egp',
        'price_monthly',
        'price_yearly',
        'features',
        'is_active',
        'is_trial_default',
    ];

    protected $casts = [
        'max_businesses' => 'integer',
        'monthly_message_quota' => 'integer',
        'monthly_ai_quota' => 'integer',
        'daily_summarize_limit' => 'integer',
        'included_ai_credit_egp' => 'decimal:4',
        'price_monthly' => 'decimal:2',
        'price_yearly' => 'decimal:2',
        'features' => 'array',
        'is_active' => 'boolean',
        'is_trial_default' => 'boolean',
    ];

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}
