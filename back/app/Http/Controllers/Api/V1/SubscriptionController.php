<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AddonPack;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Services\FawryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(
        protected FawryService $fawryService
    ) {}

    /**
     * Return active subscription, available plans, recent transactions, and Fawry config.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $activeSubscription = $user->activeSubscription()->with('plan')->first();
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();
        $addonPacks = AddonPack::where('is_active', true)->orderBy('type')->orderBy('price')->get();
        $recentTransactions = PaymentTransaction::where('user_id', $user->id)
            ->with('plan:id,name')
            ->latest()
            ->limit(10)
            ->get();

        $config = $this->fawryService->getConfig();

        return response()->json([
            'data' => [
                'activeSubscription' => $activeSubscription,
                'plans' => $plans,
                'addonPacks' => $addonPacks,
                'recentTransactions' => $recentTransactions,
                'fawryConfig' => [
                    'merchant_code' => $config['merchant_code'],
                    'mode' => $config['mode'],
                ],
            ],
        ]);
    }

    /**
     * List active top-up / add-on packs.
     */
    public function addonPacks(): JsonResponse
    {
        $addonPacks = AddonPack::where('is_active', true)
            ->orderBy('type')
            ->orderBy('price')
            ->get();

        return response()->json([
            'data' => [
                'addonPacks' => $addonPacks,
            ],
        ]);
    }

    /**
     * Initiate Fawry checkout for a top-up / add-on pack.
     */
    public function addonCheckout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'addon_pack_id' => ['required', 'integer', 'exists:addon_packs,id'],
        ]);

        $user = $request->user();
        $activeSubscription = $user->activeSubscription()->first();

        if (! $activeSubscription) {
            return response()->json([
                'message' => 'يجب أن يكون لديك اشتراك نشط قبل شراء الإضافات الفورية.',
            ], 422);
        }

        $pack = AddonPack::findOrFail((int) $validated['addon_pack_id']);

        if (! $pack->is_active) {
            return response()->json([
                'message' => 'هذه الإضافة غير متاحة للشراء حالياً.',
            ], 422);
        }

        try {
            $chargeData = $this->fawryService->createAddonCharge($user, $pack);

            return response()->json([
                'data' => [
                    'charge' => $chargeData,
                ],
                'message' => 'تم إنشاء مرجع الدفع للإضافة بنجاح.',
            ]);
        } catch (\Throwable) {
            return response()->json([
                'message' => 'تعذر الاتصال ببوابة الدفع فوري. يرجى المحاولة مرة أخرى.',
            ], 502);
        }
    }

    /**
     * Poll payment transaction status scoped strictly to the authenticated user.
     */
    public function transactionStatus(Request $request, string $reference): JsonResponse
    {
        $user = $request->user();

        $transaction = PaymentTransaction::where('user_id', $user->id)
            ->where(function ($query) use ($reference): void {
                $query->where('reference_number', $reference)
                    ->orWhere('fawry_reference_number', $reference);
            })
            ->first();

        if (! $transaction) {
            return response()->json([
                'message' => 'المعاملة غير موجودة.',
            ], 404);
        }

        $payload = [
            'reference_number' => $transaction->reference_number,
            'fawry_reference_number' => $transaction->fawry_reference_number,
            'type' => $transaction->type,
            'status' => $transaction->status,
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
            'paid_at' => $transaction->paid_at?->toIso8601String(),
        ];

        if ($transaction->status === 'paid') {
            $payload['activeSubscription'] = $user->activeSubscription()->with('plan')->first();
        }

        return response()->json([
            'data' => $payload,
        ]);
    }

    /**
     * Initiate Fawry checkout for a plan.
     */
    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
        ]);

        $user = $request->user();
        $plan = Plan::findOrFail((int) $validated['plan_id']);

        try {
            $chargeData = $this->fawryService->createSubscriptionCharge(
                $user,
                $plan,
                $validated['billing_cycle']
            );

            return response()->json([
                'data' => [
                    'charge' => $chargeData,
                ],
                'message' => 'تم إنشاء مرجع الدفع بنجاح.',
            ]);
        } catch (\Throwable) {
            return response()->json([
                'message' => 'تعذر الاتصال ببوابة الدفع فوري. يرجى المحاولة مرة أخرى.',
            ], 502);
        }
    }

    /**
     * Sandbox simulation for local/testing environments only.
     */
    public function simulatePayment(Request $request): JsonResponse
    {
        if (! app()->environment('local', 'testing')) {
            return response()->json([
                'message' => 'محاكاة السداد غير متاحة في بيئة الإنتاج.',
            ], 403);
        }

        if ($this->fawryService->getConfig()['mode'] !== 'sandbox') {
            return response()->json([
                'message' => 'وضع بوابة فوري ليس في وضع التجربة (Sandbox).',
            ], 403);
        }

        $validated = $request->validate([
            'reference_number' => ['required', 'string'],
        ]);

        $transaction = PaymentTransaction::where('reference_number', $validated['reference_number'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($transaction->status === 'paid') {
            return response()->json([
                'data' => ['already_paid' => true],
                'message' => 'تم تفعيل هذه المعاملة مسبقاً.',
            ]);
        }

        $this->fawryService->handleSuccessfulPayment($transaction, 'SIM_'.rand(100000, 999999));

        return response()->json([
            'data' => ['activated' => true],
            'message' => 'تم محاكاة الدفع وتفعيل اشتراكك بنجاح!',
        ]);
    }
}
