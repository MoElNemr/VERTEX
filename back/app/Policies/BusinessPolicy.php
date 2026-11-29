<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Auth\User as Authenticatable;

class BusinessPolicy
{
    /**
     * Determine whether the actor can view or switch to the business.
     */
    public function view(Authenticatable $actor, Business $business): bool
    {
        if ($actor instanceof User) {
            return (bool) $actor->is_super_admin || (int) $business->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return (bool) $actor->is_active
                && $actor->businesses()->where('businesses.id', $business->id)->exists();
        }

        return false;
    }

    /**
     * Determine whether the actor can manage channels, rules, and AI settings for the business.
     */
    public function manageChannels(Authenticatable $actor, Business $business): bool
    {
        if ($actor instanceof User) {
            return (bool) $actor->is_super_admin || (int) $business->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return $actor->hasBusinessRole($business->id, ['admin']);
        }

        return false;
    }

    /**
     * Determine whether the actor can manage team members for the business.
     */
    public function manageTeam(Authenticatable $actor, Business $business): bool
    {
        return $this->manageChannels($actor, $business);
    }
}
