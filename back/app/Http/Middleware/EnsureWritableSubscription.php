<?php

namespace App\Http\Middleware;

use App\Models\TeamMember;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWritableSubscription
{
    public const READ_ONLY_MESSAGE = 'انتهى اشتراكك. حسابك في وضع القراءة فقط، يرجى تجديد الباقة للمتابعة.';

    /**
     * Enforce an active or trial subscription on write endpoints.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user('sanctum')
            ?: Auth::guard('team')->user()
            ?: Auth::guard('web')->user()
            ?: $request->user('team')
            ?: $request->user('web')
            ?: $request->user();

        if (! $actor) {
            return $next($request);
        }

        if ($actor instanceof User && $actor->is_super_admin) {
            return $next($request);
        }

        $hasActiveSubscription = false;

        if ($actor instanceof TeamMember) {
            $owner = $actor->owner;
            $hasActiveSubscription = $owner !== null && $owner->activeSubscription()->exists();
        } elseif ($actor instanceof User) {
            $hasActiveSubscription = $actor->activeSubscription()->exists();
        }

        if (! $hasActiveSubscription) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'SUBSCRIPTION_READ_ONLY',
                    'message' => self::READ_ONLY_MESSAGE,
                    'error' => self::READ_ONLY_MESSAGE,
                ], 402);
            }

            return redirect()->back()->with('error', self::READ_ONLY_MESSAGE);
        }

        return $next($request);
    }
}
