<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\SystemSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تفعيل وضع الصيانة الشامل على مسارات الـ API لغير المشرفين العامين (Super Admin).
 */
class CheckPlatformMaintenanceMode
{
    /**
     * Handle an incoming API request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('api.v1.auth.admin.login')) {
            return $next($request);
        }

        $actor = $request->user() ?? auth('sanctum')->user();

        if ($actor instanceof Admin) {
            return $next($request);
        }

        $maintenanceEnabled = filter_var(
            SystemSetting::get('maintenance_mode_enabled', false),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($maintenanceEnabled) {
            $message = trim((string) SystemSetting::get('maintenance_mode_message', ''));

            return response()->json([
                'message' => $message !== '' ? $message : 'المنصة في وضع الصيانة المؤقتة حالياً. يرجى المحاولة لاحقاً.',
                'code' => 'MAINTENANCE_MODE',
            ], 503);
        }

        return $next($request);
    }
}
