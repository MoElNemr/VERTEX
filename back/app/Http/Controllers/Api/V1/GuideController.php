<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuideController extends Controller
{
    /**
     * Return active business context for the system user guide.
     */
    public function index(Request $request): JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();
        $business = $currentBusinessId ? Business::select(['id', 'name'])->find($currentBusinessId) : null;

        return response()->json([
            'data' => [
                'business' => $business,
            ],
        ]);
    }
}
