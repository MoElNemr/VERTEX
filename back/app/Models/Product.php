<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToBusiness, HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'business_id',
        'name',
        'sku',
        'price',
        'currency',
        'stock_quantity',
        'variants',
        'description',
        'image_url',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'variants' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope query to active products that are currently in stock.
     */
    public function scopeActiveInStock(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('stock_quantity', '>', 0);
    }
}
