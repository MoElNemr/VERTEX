<?php

namespace App\Http\Middleware;

use App\Models\TeamMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * التحقق من أن حساب عضو الفريق المصادق عليه عبر Sanctum ما زال نشطاً في كل طلب API.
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
