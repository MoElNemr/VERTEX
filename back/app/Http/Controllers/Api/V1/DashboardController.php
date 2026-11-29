<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\DashboardService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    /**
     * Return cached dashboard analytics for the active business.
     */
    public function index(Request $request): JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();

        if (! $currentBusinessId) {
            return response()->json([
                'data' => null,
                'message' => 'لا يوجد متجر نشط حالياً.',
            ], 404);
        }

        $business = Business::with('user')->findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        return response()->json([
            'data' => $this->dashboardService->getDashboardPayload($business),
        ]);
    }
}
