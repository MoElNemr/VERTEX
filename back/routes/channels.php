<?php

use App\Models\Admin;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id): bool {
    return $user instanceof User && (int) $user->id === (int) $id;
}, ['guards' => ['sanctum']]);

Broadcast::channel('business.{businessId}', function ($user, $businessId): bool {
    if ($user instanceof Admin) {
        return true;
    }

    if ($user instanceof User) {
        return $user->businesses()->where('businesses.id', (int) $businessId)->exists();
    }

    if ($user instanceof TeamMember) {
        return $user->hasBusinessRole((int) $businessId, ['admin', 'supervisor']);
    }

    return false;
}, ['guards' => ['sanctum']]);

Broadcast::channel('business.{businessId}.agent.{agentId}', function ($user, $businessId, $agentId): bool {
    if (! $user instanceof TeamMember) {
        return false;
    }

    return (int) $user->id === (int) $agentId
        && (bool) $user->is_active
        && $user->businesses()->where('businesses.id', (int) $businessId)->exists();
}, ['guards' => ['sanctum']]);
