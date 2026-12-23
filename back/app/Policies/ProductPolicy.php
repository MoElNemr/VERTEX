<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Business;
use App\Models\Product;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Auth\User as Authenticatable;

class ProductPolicy
{
    public function before(Authenticatable $actor, string $ability): ?bool
    {
        return $actor instanceof Admin ? true : null;
    }

    /**
     * Determine whether the actor can list products in the business.
     */
    public function viewAny(Authenticatable $actor, Business $business): bool
    {
        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can view the product.
     */
    public function view(Authenticatable $actor, Product $product): bool
    {
        if (! $this->matchesCurrentTenant($product)) {
            return false;
        }

        $business = $product->business;
        if (! $business) {
            return false;
        }

        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can create products in the business.
     */
    public function create(Authenticatable $actor, Business $business): bool
    {
        return $this->canManageBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can update the product.
     */
    public function update(Authenticatable $actor, Product $product): bool
    {
        if (! $this->matchesCurrentTenant($product)) {
            return false;
        }

        $business = $product->business;
        if (! $business) {
            return false;
        }

        return $this->canManageBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can delete the product.
     */
    public function delete(Authenticatable $actor, Product $product): bool
    {
        return $this->update($actor, $product);
    }

    protected function matchesCurrentTenant(Product $product): bool
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if ($currentBusinessId !== null && (int) $product->business_id !== (int) $currentBusinessId) {
            return false;
        }

        return true;
    }

    protected function canAccessBusiness(Authenticatable $actor, Business $business): bool
    {
        if ($actor instanceof User) {
            return (int) $business->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return (bool) $actor->is_active
                && $actor->businesses()->where('businesses.id', $business->id)->exists();
        }

        return false;
    }

    protected function canManageBusiness(Authenticatable $actor, Business $business): bool
    {
        if ($actor instanceof User) {
            return (int) $business->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return $actor->hasBusinessRole($business->id, ['admin']);
        }

        return false;
    }
}
