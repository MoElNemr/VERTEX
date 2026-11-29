<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * قصر مسارات الإدارة الشخصية والاشتراكات والمتاجر على المالك (User) وليس أعضاء الفريق.
 */
class EnsureOwnerApi
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return response()->json([
                'message' => 'هذه الصلاحية مخصصة لمالك الحساب فقط.',
            ], 403);
        }

        return $next($request);
    }
}
