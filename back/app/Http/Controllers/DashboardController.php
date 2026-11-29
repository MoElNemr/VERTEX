<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\DashboardService;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * لوحة التحكم والإحصائيات والتحليلات لمتجر التاجر
 * Real Omnichannel Messaging & Marketing Analytics
 */
class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    /**
     * عرض لوحة الإحصائيات الشاملة للمتجر الحالي
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        if (! $currentBusinessId) {
            $user = $request->user('web') ?: $request->user('team');
            $firstBusiness = $user ? $user->businesses()->first() : null;
            if ($firstBusiness) {
                session(['current_business_id' => $firstBusiness->id]);
                app(TenantContext::class)->set((int) $firstBusiness->id);
                $currentBusinessId = $firstBusiness->id;
            } else {
                return redirect()->route('businesses.index');
            }
        }

        $business = Business::with('user')->findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        return Inertia::render('Dashboard', $this->dashboardService->getDashboardPayload($business));
    }
}
