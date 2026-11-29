<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\BootstrapService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    public function __construct(
        protected BootstrapService $bootstrapService
    ) {}

    /**
     * List businesses owned by the merchant with channel summaries and subscription info.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $businesses = $user->businesses()
            ->with([
                'whatsappAccount:business_id,phone_number,status',
                'facebookAccount:business_id,page_name,status',
                'instagramAccount:business_id,username,status',
                'telegramAccount:business_id,bot_username,status',
                'tiktokAccount:business_id,username,display_name,status',
            ])
            ->withCount(['conversations', 'teamMembers'])
            ->latest()
            ->get();

        return response()->json([
            'data' => [
                'businesses' => $businesses,
                'canCreateBusiness' => $user->canCreateBusiness(),
                'currentSubscription' => $user->activeSubscription()->with('plan')->first(),
            ],
        ]);
    }

    /**
     * Create a new business within subscription limits.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->canCreateBusiness()) {
            throw ValidationException::withMessages([
                'name' => ['لقد وصلت للحد الأقصى لعدد البيزنسس المسموح بها في باقتك الحالية. يرجى الترقية للمتابعة.'],
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $business = $user->businesses()->create($validated);
        app(TenantContext::class)->set((int) $business->id);

        return response()->json([
            'data' => [
                'business' => $business,
                'bootstrap' => $this->bootstrapService->build($user, (int) $business->id),
            ],
            'message' => 'تم إنشاء البيزنس بنجاح',
        ], 201);
    }

    /**
     * Validate business access and return refreshed bootstrap payload for the selected store.
     */
    public function switch(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('view', $business, $request);

        app(TenantContext::class)->set((int) $business->id);
        $actor = $this->resolveActor($request);

        return response()->json([
            'data' => [
                'business' => $business->only(['id', 'name', 'logo']),
                'bootstrap' => $this->bootstrapService->build($actor, (int) $business->id),
            ],
            'message' => "تم التحويل إلى متجر {$business->name}",
        ]);
    }
}
