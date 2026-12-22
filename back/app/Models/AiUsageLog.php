<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'raw_cost_usd',
        'exchange_rate',
        'markup_percentage',
        'charged_cost_egp',
        'deducted_from',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (AiUsageLog $log): void {
            $log->created_at ??= now();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'raw_cost_usd' => 'decimal:6',
            'exchange_rate' => 'decimal:4',
            'markup_percentage' => 'decimal:2',
            'charged_cost_egp' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'tenant_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'tenant_id');
    }
}
