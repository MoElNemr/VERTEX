<?php

use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('business.{businessId}', function ($user, $businessId) {
    $authUser = Auth::guard('web')->user() ?? Auth::guard('team')->user() ?? $user;

    if ($authUser instanceof User) {
        if ($authUser->is_super_admin) {
            return true;
        }

        return $authUser->businesses()->where('businesses.id', (int) $businessId)->exists();
    }

    if ($authUser instanceof TeamMember) {
        return $authUser->hasBusinessRole((int) $businessId, ['admin', 'supervisor']);
    }

    return false;
}, ['guards' => ['web', 'team']]);

Broadcast::channel('business.{businessId}.agent.{agentId}', function ($user, $businessId, $agentId) {
    $authUser = Auth::guard('team')->user() ?? $user;

    if (! $authUser instanceof TeamMember) {
        return false;
    }

    return (int) $authUser->id === (int) $agentId
        && (bool) $authUser->is_active
        && $authUser->businesses()->where('businesses.id', (int) $businessId)->exists();
}, ['guards' => ['web', 'team']]);
