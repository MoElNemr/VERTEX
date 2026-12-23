<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTopupRequest extends Model
{
    public const METHODS = [
        'instapay',
        'vodafone_cash',
    ];

    public const STATUSES = [
        'pending',
        'approved',
        'rejected',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'method',
        'amount_egp',
        'sender_reference',
        'receipt_path',
        'status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_egp' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
