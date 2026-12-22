<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InsufficientWalletBalanceException;
use App\Http\Controllers\Controller;
use App\Models\AddonPack;
use App\Models\AiUsageLog;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\WalletTopupRequest;
use App\Models\WalletTransaction;
use App\Services\FawryService;
use App\Services\PushNotificationService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    public function __construct(
        protected FawryService $fawryService,
        protected WalletService $walletService
    ) {}

    /**
     * Return active subscription, available plans, wallet state, ledgers, and gateway settings.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();
        $businessIds = $user->businesses()->pluck('id');

        $activeSubscription = $user->activeSubscription()->with('plan')->first();
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();
        $addonPacks = AddonPack::where('is_active', true)->orderBy('type')->orderBy('price')->get();
        $recentTransactions = PaymentTransaction::where('user_id', $user->id)
            ->with('plan:id,name')
            ->latest()
            ->limit(15)
            ->get();

        $walletLedger = WalletTransaction::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $topupRequests = WalletTopupRequest::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $aiUsageLogs = $businessIds->isEmpty()
            ? []
            : AiUsageLog::whereIn('tenant_id', $businessIds)
                ->orderByDesc('id')
                ->limit(25)
                ->get();

        $config = $this->fawryService->getConfig();

        return response()->json([
            'data' => [
                'activeSubscription' => $activeSubscription,
                'plans' => $plans,
                'addonPacks' => $addonPacks,
                'recentTransactions' => $recentTransactions,
                'wallet' => [
                    'balance' => round((float) $user->wallet_balance, 4),
                    'free_ai_balance' => round((float) $user->free_ai_balance, 4),
                    'total_ai_available' => $user->totalAiAvailable(),
                    'currency' => 'EGP',
                ],
                'walletLedger' => $walletLedger,
                'topupRequests' => $topupRequests,
                'aiUsageLogs' => $aiUsageLogs,
                'manualGateways' => $this->walletService->getManualGatewaySettings(),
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
     * Purchase an add-on pack directly from the owner's unified wallet (users.wallet_balance).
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

        $amount = round((float) $pack->price, 2);

        try {
            $result = DB::transaction(function () use ($user, $pack, $amount): array {
                $subscription = Subscription::where('user_id', $user->id)
                    ->whereIn('status', ['active', 'trial'])
                    ->where(function ($query): void {
                        $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                    })
                    ->latest('id')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($amount > 0) {
                    $this->walletService->debit(
                        $user,
                        $amount,
                        'addon',
                        "شراء إضافة: {$pack->name}",
                        AddonPack::class,
                        (int) $pack->id,
                        [
                            'addon_pack_id' => $pack->id,
                            'addon_type' => $pack->type,
                            'quantity' => $pack->quantity,
                        ]
                    );
                }

                if ($pack->type === 'ai_quota' && $subscription->ai_messages_limit !== null) {
                    $subscription->increment('ai_messages_limit', $pack->quantity);
                } elseif ($pack->type === 'message_quota' && $subscription->messages_limit !== null) {
                    $subscription->increment('messages_limit', $pack->quantity);
                } elseif ($pack->type === 'extra_business') {
                    $subscription->increment('extra_businesses_limit', $pack->quantity);
                } elseif ($pack->type === 'ai_wallet') {
                    $this->walletService->credit(
                        $user,
                        (float) $pack->quantity,
                        'addon',
                        "تحويل إضافة رصيد AI إلى المحفظة: {$pack->name}",
                        AddonPack::class,
                        (int) $pack->id
                    );
                }

                $transaction = PaymentTransaction::create([
                    'user_id' => $user->id,
                    'plan_id' => null,
                    'reference_number' => 'W_ADD_'.$user->id.'_'.time().'_'.random_int(100, 999),
                    'type' => 'addon',
                    'billing_cycle' => null,
                    'amount' => $amount,
                    'currency' => 'EGP',
                    'status' => 'paid',
                    'payment_method' => 'wallet',
                    'payment_data' => [
                        'addon_pack_id' => $pack->id,
                        'addon_name' => $pack->name,
                        'addon_type' => $pack->type,
                        'addon_quantity' => $pack->quantity,
                    ],
                    'paid_at' => now(),
                ]);

                return [
                    'subscription' => $subscription->fresh()->load('plan'),
                    'transaction' => $transaction,
                ];
            });

            $freshUser = $user->fresh();

            return response()->json([
                'data' => [
                    'activeSubscription' => $result['subscription'],
                    'transaction' => $result['transaction'],
                    'wallet' => [
                        'balance' => round((float) $freshUser->wallet_balance, 4),
                        'free_ai_balance' => round((float) $freshUser->free_ai_balance, 4),
                        'total_ai_available' => $freshUser->totalAiAvailable(),
                        'currency' => 'EGP',
                    ],
                ],
                'message' => "تم شراء الإضافة ({$pack->name}) وتفعيلها فوراً من رصيد المحفظة.",
            ]);
        } catch (InsufficientWalletBalanceException $e) {
            return response()->json([
                'code' => 'INSUFFICIENT_WALLET_BALANCE',
                'shortfall_egp' => $e->shortfallEgp,
                'required_egp' => $e->requiredAmount,
                'wallet_balance' => $e->currentBalance,
                'message' => "رصيد المحفظة غير كافٍ. تحتاج لشحن {$e->shortfallEgp} ج.م لإتمام شراء الإضافة.",
            ], 402);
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
            $freshUser = $user->fresh();
            $payload['activeSubscription'] = $freshUser->activeSubscription()->with('plan')->first();
            $payload['wallet'] = [
                'balance' => round((float) $freshUser->wallet_balance, 4),
                'free_ai_balance' => round((float) $freshUser->free_ai_balance, 4),
                'total_ai_available' => $freshUser->totalAiAvailable(),
                'currency' => 'EGP',
            ];
        }

        return response()->json([
            'data' => $payload,
        ]);
    }

    /**
     * Subscribe to or renew a plan by debiting the owner's unified wallet directly.
     */
    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
        ]);

        $user = $request->user();
        $plan = Plan::findOrFail((int) $validated['plan_id']);
        $billingCycle = (string) $validated['billing_cycle'];
        $amount = $billingCycle === 'yearly'
            ? round((float) $plan->price_yearly, 2)
            : round((float) $plan->price_monthly, 2);

        try {
            $result = DB::transaction(function () use ($user, $plan, $billingCycle, $amount): array {
                if ($amount > 0) {
                    $this->walletService->debit(
                        $user,
                        $amount,
                        'subscription',
                        "اشتراك باقة {$plan->name} ({$billingCycle})",
                        Plan::class,
                        (int) $plan->id,
                        [
                            'plan_id' => $plan->id,
                            'plan_name' => $plan->name,
                            'billing_cycle' => $billingCycle,
                        ]
                    );
                }

                $user->subscriptions()
                    ->whereIn('status', ['active', 'trial'])
                    ->update(['status' => 'cancelled']);

                $endsAt = $billingCycle === 'yearly' ? now()->addYear() : now()->addMonth();

                $subscription = $user->subscriptions()->create([
                    'plan_id' => $plan->id,
                    'status' => 'active',
                    'messages_limit' => $plan->monthly_message_quota,
                    'messages_used' => 0,
                    'ai_messages_limit' => $plan->monthly_ai_quota,
                    'ai_messages_used' => 0,
                    'quota_resets_at' => now()->addMonth(),
                    'starts_at' => now(),
                    'ends_at' => $endsAt,
                ]);

                $transaction = PaymentTransaction::create([
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'reference_number' => 'W_SUB_'.$user->id.'_'.time().'_'.random_int(100, 999),
                    'type' => 'subscription',
                    'billing_cycle' => $billingCycle,
                    'amount' => $amount,
                    'currency' => 'EGP',
                    'status' => 'paid',
                    'payment_method' => 'wallet',
                    'payment_data' => [
                        'plan_name' => $plan->name,
                        'billing_cycle' => $billingCycle,
                    ],
                    'paid_at' => now(),
                ]);

                return [
                    'subscription' => $subscription->load('plan'),
                    'transaction' => $transaction,
                ];
            });

            $freshUser = $user->fresh();

            app(PushNotificationService::class)->notifyBillingEvent(
                $freshUser,
                "تم تفعيل باقة {$plan->name}",
                "تم خصم {$amount} ج.م من محفظتك وتفعيل الاشتراك بنجاح."
            );

            return response()->json([
                'data' => [
                    'activeSubscription' => $result['subscription'],
                    'transaction' => $result['transaction'],
                    'wallet' => [
                        'balance' => round((float) $freshUser->wallet_balance, 4),
                        'free_ai_balance' => round((float) $freshUser->free_ai_balance, 4),
                        'total_ai_available' => $freshUser->totalAiAvailable(),
                        'currency' => 'EGP',
                    ],
                ],
                'message' => "تم تفعيل باقة {$plan->name} فوراً من رصيد المحفظة!",
            ]);
        } catch (InsufficientWalletBalanceException $e) {
            return response()->json([
                'code' => 'INSUFFICIENT_WALLET_BALANCE',
                'shortfall_egp' => $e->shortfallEgp,
                'required_egp' => $e->requiredAmount,
                'wallet_balance' => $e->currentBalance,
                'message' => "رصيد المحفظة غير كافٍ. تحتاج لشحن {$e->shortfallEgp} ج.م لإتمام الاشتراك.",
            ], 402);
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

        $freshUser = $request->user()->fresh();

        return response()->json([
            'data' => [
                'activated' => true,
                'wallet' => [
                    'balance' => round((float) $freshUser->wallet_balance, 4),
                    'free_ai_balance' => round((float) $freshUser->free_ai_balance, 4),
                    'total_ai_available' => $freshUser->totalAiAvailable(),
                    'currency' => 'EGP',
                ],
            ],
            'message' => $transaction->type === 'wallet_topup'
                ? 'تم محاكاة الدفع وشحن رصيد محفظتك بنجاح!'
                : 'تم محاكاة الدفع وتفعيل اشتراكك بنجاح!',
        ]);
    }
}
