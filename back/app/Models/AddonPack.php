<?php

namespace App\Models;

use Database\Factories\AddonPackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AddonPack extends Model
{
    /** @use HasFactory<AddonPackFactory> */
    use HasFactory;

    public const TYPES = [
        'ai_quota',
        'ai_wallet',
        'message_quota',
        'extra_business',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'type',
        'quantity',
        'price',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
