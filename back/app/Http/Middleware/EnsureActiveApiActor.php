<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\TeamMember;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * التحقق من أن حساب المستخدم أو عضو الفريق المصادق عليه عبر Sanctum ما زال نشطاً وغير موقوف.
 */
class EnsureActiveApiActor
{
    /**
     * Handle an incoming API request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();

        if ($actor instanceof Admin) {
            return $next($request);
        }

        if ($actor instanceof User && (bool) $actor->is_suspended) {
            $token = $actor->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json([
                'message' => $actor->suspended_reason
                    ? "تم إيقاف حسابك: {$actor->suspended_reason}"
                    : 'تم إيقاف حسابك حالياً. يرجى التواصل مع إدارة المنصة.',
                'code' => 'ACCOUNT_SUSPENDED',
                'reason' => $actor->suspended_reason,
            ], 403);
        }

        if ($actor instanceof TeamMember && ! $actor->is_active) {
            $token = $actor->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json([
                'message' => 'حسابك معطل حالياً. يرجى التواصل مع إدارة المتجر.',
                'code' => 'ACCOUNT_DISABLED',
            ], 403);
        }

        return $next($request);
    }
}
