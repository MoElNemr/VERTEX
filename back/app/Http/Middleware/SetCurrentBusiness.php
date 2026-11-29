<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\TeamMember;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentBusiness
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantContext = app(TenantContext::class);
        $teamMember = $request->user('team');
        $ownerUser = $request->user('web');

        if ($teamMember instanceof TeamMember && ! $teamMember->is_active) {
            Auth::guard('team')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $tenantContext->clear();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'حسابك معطل حالياً. يرجى التواصل مع إدارة المتجر.',
                ], 403);
            }

            return redirect()->route('team.login')->with('error', 'حسابك معطل حالياً. يرجى التواصل مع إدارة المتجر.');
        }

        $user = $ownerUser ?: $teamMember;
        $isOwner = (bool) $ownerUser;

        if (! $user) {
            $tenantContext->clear();

            return $next($request);
        }

        $resolvedBusinessId = null;
        $headerBusinessId = $request->header('X-Business-Id');

        if ($headerBusinessId && is_numeric($headerBusinessId) && $this->userHasBusinessAccess($user, $isOwner, (int) $headerBusinessId)) {
            $resolvedBusinessId = (int) $headerBusinessId;
        }

        if ($resolvedBusinessId === null) {
            $sessionBusinessId = session('current_business_id');
            if ($sessionBusinessId && $this->userHasBusinessAccess($user, $isOwner, (int) $sessionBusinessId)) {
                $resolvedBusinessId = (int) $sessionBusinessId;
            }
        }

        if ($resolvedBusinessId === null) {
            $firstBusiness = $isOwner
                ? Business::where('user_id', $user->id)->first()
                : $user->businesses()->first();

            if ($firstBusiness) {
                $resolvedBusinessId = (int) $firstBusiness->id;
            }
        }

        if ($resolvedBusinessId !== null) {
            session(['current_business_id' => $resolvedBusinessId]);
            $tenantContext->set($resolvedBusinessId);
        } else {
            session()->forget('current_business_id');
            $tenantContext->clear();
        }

        return $next($request);
    }

    /**
     * Verify whether the authenticated owner or team member can access the given business.
     */
    protected function userHasBusinessAccess(mixed $user, bool $isOwner, int $businessId): bool
    {
        if ($isOwner && (bool) $user->is_super_admin) {
            return Business::where('id', $businessId)->exists();
        }

        return Business::where('id', $businessId)
            ->where(function ($query) use ($user, $isOwner) {
                if ($isOwner) {
                    $query->where('user_id', $user->id);
                } else {
                    $query->whereHas('teamMembers', function ($tmQuery) use ($user) {
                        $tmQuery->where('team_members.id', $user->id)
                            ->where('team_members.is_active', true);
                    });
                }
            })->exists();
    }
}
