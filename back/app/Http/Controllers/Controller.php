<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /**
     * Resolve the currently authenticated owner or team member actor.
     */
    protected function resolveActor(?Request $request = null): User|TeamMember|Admin
    {
        $req = $request ?? request();

        $actor = $req->is('api/*')
            ? ($req->user('sanctum') ?: $req->user())
            : ($req->user('admin') ?: $req->user('web') ?: $req->user('team') ?: $req->user('sanctum') ?: $req->user());

        if (! $actor) {
            abort(401);
        }

        return $actor;
    }

    /**
     * Authorize an ability against the active guard actor (web or team).
     */
    protected function authorizeActor(string $ability, mixed $arguments, ?Request $request = null): void
    {
        Gate::forUser($this->resolveActor($request))->authorize($ability, $arguments);
    }
}
