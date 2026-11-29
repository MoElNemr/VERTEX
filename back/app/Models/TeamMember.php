<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class TeamMember extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected array $businessRoleCache = [];

    protected $fillable = [
        'user_id',
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function businesses()
    {
        return $this->belongsToMany(Business::class, 'business_team_member')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor';
    }

    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function assignedConversations()
    {
        return $this->hasMany(Conversation::class, 'assigned_to');
    }

    /**
     * Get the team member's role for a specific business from the pivot table.
     */
    public function roleForBusiness(int $businessId): ?string
    {
        if (array_key_exists($businessId, $this->businessRoleCache)) {
            return $this->businessRoleCache[$businessId];
        }

        $business = $this->relationLoaded('businesses')
            ? $this->businesses->firstWhere('id', $businessId)
            : $this->businesses()->where('businesses.id', $businessId)->first();

        if (! $business) {
            return $this->businessRoleCache[$businessId] = null;
        }

        return $this->businessRoleCache[$businessId] = ($business->pivot?->role ?: $this->role);
    }

    /**
     * Check if the active team member holds one of the given roles for the business.
     *
     * @param  array<int, string>  $roles
     */
    public function hasBusinessRole(int $businessId, array $roles): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $role = $this->roleForBusiness($businessId);

        return $role !== null && in_array($role, $roles, true);
    }

    /**
     * Clear cached per-business roles for this instance.
     */
    public function clearBusinessRoleCache(): void
    {
        $this->businessRoleCache = [];
    }
}
