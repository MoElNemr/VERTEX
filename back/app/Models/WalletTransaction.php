<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public $timestamps = false;

    public const TYPES = [
        'topup',
        'subscription',
        'addon',
        'ai_usage',
        'admin_adjustment',
        'refund',
    ];

    public const DIRECTIONS = [
        'credit',
        'debit',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'type',
        'direction',
        'amount_egp',
        'balance_before',
        'balance_after',
        'reference_type',
        'reference_id',
        'description',
        'meta',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (WalletTransaction $transaction): void {
            $transaction->created_at ??= now();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_egp' => 'decimal:4',
            'balance_before' => 'decimal:4',
            'balance_after' => 'decimal:4',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
