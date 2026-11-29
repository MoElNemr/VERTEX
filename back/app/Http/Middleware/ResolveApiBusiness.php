<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تحديد المتجر النشط للطلبات عديمة الحالة (API) عبر ترويسة X-Business-Id أو أول متجر متاح.
 */
class ResolveApiBusiness
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantContext = app(TenantContext::class);
        $actor = $request->user();

        if (! $actor) {
            $tenantContext->clear();

            return $next($request);
        }

        $headerBusinessId = $request->header('X-Business-Id');
        $resolvedBusinessId = null;

        if ($headerBusinessId !== null && $headerBusinessId !== '') {
            if (! is_numeric($headerBusinessId)) {
                return response()->json([
                    'message' => 'معرف المتجر في ترويسة X-Business-Id غير صالح.',
                ], 422);
            }

            $candidateId = (int) $headerBusinessId;
            if (! $this->actorHasBusinessAccess($actor, $candidateId)) {
                return response()->json([
                    'message' => 'غير مصرح لك بالوصول إلى هذا المتجر.',
                ], 403);
            }

            $resolvedBusinessId = $candidateId;
        }

        if ($resolvedBusinessId === null) {
            $firstBusiness = $this->resolveFirstBusiness($actor);
            if ($firstBusiness) {
                $resolvedBusinessId = (int) $firstBusiness->id;
            }
        }

        if ($resolvedBusinessId !== null) {
            $tenantContext->set($resolvedBusinessId);
        } else {
            $tenantContext->clear();
        }

        return $next($request);
    }

    protected function actorHasBusinessAccess(mixed $actor, int $businessId): bool
    {
        if ($actor instanceof User) {
            if ((bool) $actor->is_super_admin) {
                return Business::whereKey($businessId)->exists();
            }

            return Business::whereKey($businessId)
                ->where('user_id', $actor->id)
                ->exists();
        }

        if ($actor instanceof TeamMember && $actor->is_active) {
            return $actor->businesses()
                ->where('businesses.id', $businessId)
                ->exists();
        }

        return false;
    }

    protected function resolveFirstBusiness(mixed $actor): ?Business
    {
        if ($actor instanceof User) {
            $owned = Business::where('user_id', $actor->id)->first();
            if ($owned) {
                return $owned;
            }

            return (bool) $actor->is_super_admin ? Business::first() : null;
        }

        if ($actor instanceof TeamMember && $actor->is_active) {
            return $actor->businesses()->first();
        }

        return null;
    }
}
