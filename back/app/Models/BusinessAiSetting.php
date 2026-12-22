<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessAiSetting extends Model
{
    use BelongsToBusiness, HasFactory;

    protected $fillable = [
        'business_id',
        'ai_enabled',
        'ai_model',
        'ai_personality',
        'ai_instructions',
        'working_hours_only',
        'work_start_hour',
        'work_end_hour',
        'is_enabled',
        'provider',
        'api_key',
        'model',
        'system_prompt',
        'auto_reply_platforms',
        'reply_delay_seconds',
        'followup_enabled',
        'followup_delay_hours',
        'followup_message',
        'ai_paused_for_billing',
        'ai_pause_reason',
    ];

    protected $attributes = [
        'provider' => 'groq',
        'ai_model' => 'llama-3.3-70b-versatile',
        'model' => 'llama-3.3-70b-versatile',
        'followup_enabled' => false,
        'followup_delay_hours' => 3,
        'ai_paused_for_billing' => false,
    ];

    protected $hidden = [
        'api_key',
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'working_hours_only' => 'boolean',
        'work_start_hour' => 'integer',
        'work_end_hour' => 'integer',
        'is_enabled' => 'boolean',
        'auto_reply_platforms' => 'array',
        'reply_delay_seconds' => 'integer',
        'followup_enabled' => 'boolean',
        'followup_delay_hours' => 'integer',
        'ai_paused_for_billing' => 'boolean',
        'api_key' => 'encrypted',
    ];

    public function getEffectiveApiKeyAttribute(): ?string
    {
        return $this->api_key ?: null;
    }

    public function getHasApiKeyAttribute(): bool
    {
        return ! empty($this->api_key);
    }
}
