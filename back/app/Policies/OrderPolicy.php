<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Business;
use App\Models\Order;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Auth\User as Authenticatable;

class OrderPolicy
{
    public function before(Authenticatable $actor, string $ability): ?bool
    {
        return $actor instanceof Admin ? true : null;
    }

    /**
     * Determine whether the actor can list orders in the business.
     */
    public function viewAny(Authenticatable $actor, Business $business): bool
    {
        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can view the order.
     */
    public function view(Authenticatable $actor, Order $order): bool
    {
        if (! $this->matchesCurrentTenant($order)) {
            return false;
        }

        $business = $order->business;
        if (! $business) {
            return false;
        }

        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can create orders in the business.
     */
    public function create(Authenticatable $actor, Business $business): bool
    {
        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can update the order (e.g. status transitions).
     */
    public function update(Authenticatable $actor, Order $order): bool
    {
        if (! $this->matchesCurrentTenant($order)) {
            return false;
        }

        $business = $order->business;
        if (! $business) {
            return false;
        }

        return $this->canAccessBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can delete the order (owner/admin only).
     */
    public function delete(Authenticatable $actor, Order $order): bool
    {
        if (! $this->matchesCurrentTenant($order)) {
            return false;
        }

        $business = $order->business;
        if (! $business) {
            return false;
        }

        return $this->canManageBusiness($actor, $business);
    }

    /**
     * Determine whether the actor can manage order webhook settings.
     */
    public function manageSettings(Authenticatable $actor, Business $business): bool
    {
        return $this->canManageBusiness($actor, $business);
    }

    protected function matchesCurrentTenant(Order $order): bool
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if ($currentBusinessId !== null && (int) $order->business_id !== (int) $currentBusinessId) {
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
