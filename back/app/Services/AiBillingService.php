<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Dynamic AI token cost calculator connected to the unified Owner Wallet (users.wallet_balance).
 */
class AiBillingService
{
    public const DEFAULT_USD_TO_EGP_RATE = 54.00;

    public const DEFAULT_MARKUP_PERCENTAGE = 15.00;

    /**
     * @var array<string, array{input_price_per_1m_usd: float, output_price_per_1m_usd: float}>
     */
    public const DEFAULT_MODEL_PRICES = [
        'llama-3.1-8b-instant' => [
            'input_price_per_1m_usd' => 0.05,
            'output_price_per_1m_usd' => 0.08,
        ],
        'llama-3.3-70b-versatile' => [
            'input_price_per_1m_usd' => 0.59,
            'output_price_per_1m_usd' => 0.79,
        ],
    ];

    protected WalletService $walletService;

    public function __construct(?WalletService $walletService = null)
    {
        $this->walletService = $walletService ?? app(WalletService::class);
    }

    /**
     * Return active global AI pricing configuration (with safe defaults).
     *
     * @return array{usd_to_egp_rate: float, ai_markup_percentage: float, models: array<string, array{input_price_per_1m_usd: float, output_price_per_1m_usd: float}>}
     */
    public function getPricingSettings(): array
    {
        $rate = SystemSetting::get('usd_to_egp_rate', self::DEFAULT_USD_TO_EGP_RATE);
        $markup = SystemSetting::get('ai_markup_percentage', self::DEFAULT_MARKUP_PERCENTAGE);
        $storedModels = SystemSetting::get('ai_model_prices', []);

        $models = self::DEFAULT_MODEL_PRICES;
        if (is_array($storedModels)) {
            foreach ($storedModels as $modelKey => $priceRow) {
                $key = trim((string) $modelKey);
                if ($key === '' || ! is_array($priceRow)) {
                    continue;
                }

                $models[$key] = [
                    'input_price_per_1m_usd' => max(0.0, (float) ($priceRow['input_price_per_1m_usd'] ?? $models[$key]['input_price_per_1m_usd'] ?? 0.59)),
                    'output_price_per_1m_usd' => max(0.0, (float) ($priceRow['output_price_per_1m_usd'] ?? $models[$key]['output_price_per_1m_usd'] ?? 0.79)),
                ];
            }
        }

        return [
            'usd_to_egp_rate' => round(max(0.0, (float) $rate), 4),
            'ai_markup_percentage' => round(max(0.0, (float) $markup), 2),
            'models' => $models,
        ];
    }

    /**
     * Persist updated global AI pricing settings from Super Admin panel.
     *
     * @param  array<string, array<string, mixed>>  $models
     * @return array{usd_to_egp_rate: float, ai_markup_percentage: float, models: array<string, array{input_price_per_1m_usd: float, output_price_per_1m_usd: float}>}
     */
    public function updatePricingSettings(float $usdToEgpRate, float $markupPercentage, array $models): array
    {
        $normalizedModels = self::DEFAULT_MODEL_PRICES;
        foreach ($models as $modelKey => $priceRow) {
            $key = trim((string) $modelKey);
            if ($key === '' || ! is_array($priceRow)) {
                continue;
            }

            $normalizedModels[$key] = [
                'input_price_per_1m_usd' => round(max(0.0, (float) ($priceRow['input_price_per_1m_usd'] ?? 0.0)), 6),
                'output_price_per_1m_usd' => round(max(0.0, (float) ($priceRow['output_price_per_1m_usd'] ?? 0.0)), 6),
            ];
        }

        SystemSetting::set('usd_to_egp_rate', round(max(0.0, $usdToEgpRate), 4), 'ai_pricing');
        SystemSetting::set('ai_markup_percentage', round(max(0.0, $markupPercentage), 2), 'ai_pricing');
        SystemSetting::set('ai_model_prices', $normalizedModels, 'ai_pricing');

        return $this->getPricingSettings();
    }

    /**
     * Lookup token prices per 1M tokens in USD for the given model.
     *
     * @return array{input_price_per_1m_usd: float, output_price_per_1m_usd: float}
     */
    public function getModelPrice(string $model): array
    {
        $models = $this->getPricingSettings()['models'];

        if (isset($models[$model])) {
            return $models[$model];
        }

        return $models['llama-3.3-70b-versatile'] ?? self::DEFAULT_MODEL_PRICES['llama-3.3-70b-versatile'];
    }

    /**
     * Pre-flight balance check against the Owner's unified wallet + free AI credit before calling Groq API.
     */
    public function preFlightCheck(Business $tenant): bool
    {
        $owner = User::whereKey($tenant->user_id)->first(['id', 'wallet_balance', 'free_ai_balance']);

        if (! $owner) {
            return false;
        }

        $total = round((float) $owner->free_ai_balance + (float) $owner->wallet_balance, 4);

        if ($total <= 0) {
            BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                ['business_id' => $tenant->id],
                [
                    'ai_paused_for_billing' => true,
                    'ai_pause_reason' => 'insufficient_balance',
                ]
            );

            Log::info("AI call aborted for business {$tenant->id}: insufficient owner wallet balance.");

            return false;
        }

        BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $tenant->id)
            ->where('ai_paused_for_billing', true)
            ->update([
                'ai_paused_for_billing' => false,
                'ai_pause_reason' => null,
            ]);

        return true;
    }

    /**
     * Calculate exact raw USD cost and marked-up EGP charge for a Groq completion.
     *
     * @return array{raw_cost_usd: float, exchange_rate: float, markup_percentage: float, charged_cost_egp: float}
     */
    public function calculateCost(string $model, int $promptTokens, int $completionTokens): array
    {
        $pricing = $this->getPricingSettings();
        $modelPrice = $this->getModelPrice($model);
        $exchangeRate = (float) $pricing['usd_to_egp_rate'];
        $markupPercentage = (float) $pricing['ai_markup_percentage'];

        $safePrompt = max(0, $promptTokens);
        $safeCompletion = max(0, $completionTokens);

        $rawCostUsd = (($safePrompt / 1_000_000) * $modelPrice['input_price_per_1m_usd'])
            + (($safeCompletion / 1_000_000) * $modelPrice['output_price_per_1m_usd']);

        $chargedCostEgp = $rawCostUsd * $exchangeRate * (1 + ($markupPercentage / 100));

        return [
            'raw_cost_usd' => round($rawCostUsd, 6),
            'exchange_rate' => round($exchangeRate, 4),
            'markup_percentage' => round($markupPercentage, 2),
            'charged_cost_egp' => round($chargedCostEgp, 4),
        ];
    }

    /**
     * Atomically deduct AI cost from Owner's free_ai_balance first, then users.wallet_balance via WalletService.
     */
    public function deductAndLog(int $tenantId, string $model, int $promptTokens, int $completionTokens): AiUsageLog
    {
        return DB::transaction(function () use ($tenantId, $model, $promptTokens, $completionTokens): AiUsageLog {
            $tenant = Business::withoutGlobalScopes()->findOrFail($tenantId);
            $owner = User::whereKey($tenant->user_id)->lockForUpdate()->firstOrFail();

            $calc = $this->calculateCost($model, $promptTokens, $completionTokens);
            $cost = (float) $calc['charged_cost_egp'];
            $freeBefore = round((float) $owner->free_ai_balance, 4);
            $paidBefore = round((float) $owner->wallet_balance, 4);
            $paidDebit = 0.0;

            if ($cost <= 0) {
                $deductedFrom = ($freeBefore > 0 || $paidBefore <= 0) ? 'free' : 'paid';
            } elseif ($freeBefore >= $cost) {
                $owner->update(['free_ai_balance' => round($freeBefore - $cost, 4)]);
                $deductedFrom = 'free';
            } elseif ($freeBefore > 0) {
                $remainder = round($cost - $freeBefore, 4);
                $owner->update(['free_ai_balance' => 0.0000]);
                $paidDebit = round(min($paidBefore, $remainder), 4);
                $deductedFrom = $paidDebit > 0 ? 'split' : 'free';
            } else {
                $paidDebit = round(min($paidBefore, $cost), 4);
                $deductedFrom = 'paid';
            }

            $log = AiUsageLog::create([
                'tenant_id' => $tenant->id,
                'model' => $model,
                'prompt_tokens' => max(0, $promptTokens),
                'completion_tokens' => max(0, $completionTokens),
                'raw_cost_usd' => $calc['raw_cost_usd'],
                'exchange_rate' => $calc['exchange_rate'],
                'markup_percentage' => $calc['markup_percentage'],
                'charged_cost_egp' => $calc['charged_cost_egp'],
                'deducted_from' => $deductedFrom,
            ]);

            if ($paidDebit > 0) {
                $this->walletService->debit(
                    $owner,
                    $paidDebit,
                    'ai_usage',
                    "استهلاك ذكاء اصطناعي ({$model})",
                    AiUsageLog::class,
                    (int) $log->id,
                    [
                        'tenant_id' => $tenant->id,
                        'model' => $model,
                        'prompt_tokens' => max(0, $promptTokens),
                        'completion_tokens' => max(0, $completionTokens),
                        'charged_cost_egp' => $cost,
                    ],
                    true
                );
            }

            $owner->refresh();
            if (round((float) $owner->free_ai_balance + (float) $owner->wallet_balance, 4) <= 0) {
                $existingPause = BusinessAiSetting::withoutGlobalScopes()
                    ->where('business_id', $tenant->id)
                    ->value('ai_paused_for_billing');

                BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                    ['business_id' => $tenant->id],
                    [
                        'ai_paused_for_billing' => true,
                        'ai_pause_reason' => 'insufficient_balance',
                    ]
                );

                if (! $existingPause) {
                    app(PushNotificationService::class)->notifyBillingEvent(
                        $owner,
                        'نفاد رصيد الذكاء الاصطناعي',
                        "تم إيقاف الرد التلقائي مؤقتاً لمتجر {$tenant->name}. يرجى شحن المحفظة للاستمرار."
                    );
                }
            }

            return $log;
        });
    }

    /**
     * Credit free AI wallet balance on the owner's account from a newly activated or renewed subscription plan.
     */
    public function creditPlanFreeBalanceForUser(int $userId, float $creditEgp): void
    {
        $normalizedCredit = round(max(0.0, $creditEgp), 4);

        DB::transaction(function () use ($userId, $normalizedCredit): void {
            $owner = User::whereKey($userId)->lockForUpdate()->first();
            if (! $owner) {
                return;
            }

            $owner->update(['free_ai_balance' => $normalizedCredit]);

            if (round($normalizedCredit + (float) $owner->wallet_balance, 4) > 0) {
                $businessIds = Business::withoutGlobalScopes()
                    ->where('user_id', $owner->id)
                    ->pluck('id');

                if ($businessIds->isNotEmpty()) {
                    BusinessAiSetting::withoutGlobalScopes()
                        ->whereIn('business_id', $businessIds)
                        ->where('ai_paused_for_billing', true)
                        ->update([
                            'ai_paused_for_billing' => false,
                            'ai_pause_reason' => null,
                        ]);
                }
            }
        });
    }

    /**
     * Manually adjust or set the owner's free AI credit balance.
     */
    public function adjustFreeAiBalance(int $userId, string $operation, float $amount): User
    {
        return DB::transaction(function () use ($userId, $operation, $amount): User {
            $owner = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            $current = (float) $owner->free_ai_balance;
            $next = $operation === 'set'
                ? max(0.0, $amount)
                : max(0.0, $current + $amount);

            $owner->update(['free_ai_balance' => round($next, 4)]);

            $businessIds = Business::withoutGlobalScopes()
                ->where('user_id', $owner->id)
                ->pluck('id');

            if ($businessIds->isNotEmpty()) {
                if (round((float) $owner->free_ai_balance + (float) $owner->wallet_balance, 4) <= 0) {
                    foreach ($businessIds as $businessId) {
                        BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                            ['business_id' => $businessId],
                            [
                                'ai_paused_for_billing' => true,
                                'ai_pause_reason' => 'insufficient_balance',
                            ]
                        );
                    }
                } else {
                    BusinessAiSetting::withoutGlobalScopes()
                        ->whereIn('business_id', $businessIds)
                        ->where('ai_paused_for_billing', true)
                        ->update([
                            'ai_paused_for_billing' => false,
                            'ai_pause_reason' => null,
                        ]);
                }
            }

            return $owner->fresh();
        });
    }

    /**
     * Backwards-compatible wrapper that routes paid/free adjustments to the owner's unified wallet.
     */
    public function adjustBalance(int $tenantId, string $balanceType, string $operation, float $amount): Business
    {
        $tenant = Business::withoutGlobalScopes()->findOrFail($tenantId);

        if ($balanceType === 'free') {
            $this->adjustFreeAiBalance((int) $tenant->user_id, $operation, $amount);
        } else {
            $owner = User::whereKey($tenant->user_id)->firstOrFail();
            if ($operation === 'set') {
                $delta = round(max(0.0, $amount) - (float) $owner->wallet_balance, 4);
                if ($delta > 0) {
                    $this->walletService->credit($owner, $delta, 'admin_adjustment', 'تعديل إداري للرصيد المدفوع', Business::class, (int) $tenant->id);
                } elseif ($delta < 0) {
                    $this->walletService->debit($owner, abs($delta), 'admin_adjustment', 'تعديل إداري للرصيد المدفوع', Business::class, (int) $tenant->id, [], true);
                }
            } elseif ($amount > 0) {
                $this->walletService->credit($owner, $amount, 'admin_adjustment', 'إضافة إدارية للرصيد المدفوع', Business::class, (int) $tenant->id);
            } elseif ($amount < 0) {
                $this->walletService->debit($owner, abs($amount), 'admin_adjustment', 'خصم إداري من الرصيد المدفوع', Business::class, (int) $tenant->id, [], true);
            }
        }

        return $tenant->fresh(['user:id,name,email,wallet_balance,free_ai_balance']);
    }
}
