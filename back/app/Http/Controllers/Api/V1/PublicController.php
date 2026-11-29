<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\GoogleAuthService;
use Illuminate\Http\JsonResponse;

class PublicController extends Controller
{
    public function __construct(
        protected GoogleAuthService $googleAuthService
    ) {}

    /**
     * Return active pricing plans and public auth availability for Welcome / Register pages.
     */
    public function plans(): JsonResponse
    {
        $plans = Plan::where('is_active', true)
            ->orderBy('price_monthly')
            ->get();

        return response()->json([
            'data' => [
                'plans' => $plans,
                'google_auth_enabled' => $this->googleAuthService->isEnabled(),
            ],
        ]);
    }
}
