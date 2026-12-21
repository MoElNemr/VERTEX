<?php

namespace App\Traits;

use App\Models\Business;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToBusiness
{
    protected static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $builder) {
            $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

            if ($currentBusinessId) {
                $builder->where($builder->getModel()->getTable().'.business_id', $currentBusinessId);
            }
        });

        static::creating(function ($model) {
            $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

            if (empty($model->business_id) && $currentBusinessId) {
                $model->business_id = $currentBusinessId;
            }
        });
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Resolve the route binding for the model without tenant global scope
     * so controller authorization methods can validate and synchronize tenant context properly.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->withoutGlobalScope('business')->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
    }
}
