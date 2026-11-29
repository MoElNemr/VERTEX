<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * التأكد من أن المستخدم المصادق عليه هو Super Admin ويحمل صلاحية role:super_admin.
 */
class EnsureSuperAdminApi
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User || ! (bool) $actor->is_super_admin || ! $actor->tokenCan('role:super_admin')) {
            return response()->json([
                'message' => 'غير مصرح لك بالوصول إلى لوحة التحكم الرئيسية (Super Admin).',
            ], 403);
        }

        return $next($request);
    }
}
