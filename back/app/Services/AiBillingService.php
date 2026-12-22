<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Dynamic AI token cost calculator and race-condition-safe prepaid wallet service.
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
     * Pre-flight balance check before calling Groq API.
     * Pauses AI auto-reply gracefully when total balance is <= 0.
     */
    public function preFlightCheck(Business $tenant): bool
    {
        $row = Business::withoutGlobalScopes()
            ->whereKey($tenant->id)
            ->first(['id', 'free_ai_balance', 'paid_ai_balance']);

        if (! $row) {
            return false;
        }

        $total = round((float) $row->free_ai_balance + (float) $row->paid_ai_balance, 4);

        if ($total <= 0) {
            BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                ['business_id' => $row->id],
                [
                    'ai_paused_for_billing' => true,
                    'ai_pause_reason' => 'insufficient_balance',
                ]
            );

            Log::info("AI call aborted for business {$row->id}: insufficient AI wallet balance.");

            return false;
        }

        BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $row->id)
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
     * Atomically deduct AI cost from tenant wallet (free -> paid -> split, floor at 0) and write usage log.
     */
    public function deductAndLog(int $tenantId, string $model, int $promptTokens, int $completionTokens): AiUsageLog
    {
        return DB::transaction(function () use ($tenantId, $model, $promptTokens, $completionTokens): AiUsageLog {
            $tenant = Business::withoutGlobalScopes()
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            $calc = $this->calculateCost($model, $promptTokens, $completionTokens);
            $cost = (float) $calc['charged_cost_egp'];
            $freeBefore = (float) $tenant->free_ai_balance;
            $paidBefore = (float) $tenant->paid_ai_balance;

            if ($cost <= 0) {
                $newFree = $freeBefore;
                $newPaid = $paidBefore;
                $deductedFrom = ($freeBefore > 0 || $paidBefore <= 0) ? 'free' : 'paid';
            } elseif ($freeBefore >= $cost) {
                $newFree = round($freeBefore - $cost, 4);
                $newPaid = $paidBefore;
                $deductedFrom = 'free';
            } elseif ($freeBefore > 0) {
                $remainder = $cost - $freeBefore;
                $newFree = 0.0000;
                $newPaid = round(max(0.0, $paidBefore - $remainder), 4);
                $deductedFrom = $paidBefore > 0 ? 'split' : 'free';
            } else {
                $newFree = 0.0000;
                $newPaid = round(max(0.0, $paidBefore - $cost), 4);
                $deductedFrom = 'paid';
            }

            $tenant->update([
                'free_ai_balance' => $newFree,
                'paid_ai_balance' => $newPaid,
            ]);

            if (round($newFree + $newPaid, 4) <= 0) {
                BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                    ['business_id' => $tenant->id],
                    [
                        'ai_paused_for_billing' => true,
                        'ai_pause_reason' => 'insufficient_balance',
                    ]
                );
            }

            return AiUsageLog::create([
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
        });
    }

    /**
     * Credit free AI wallet balance from a newly activated or renewed subscription plan.
     */
    public function creditPlanFreeBalanceForUser(int $userId, float $creditEgp): void
    {
        $normalizedCredit = round(max(0.0, $creditEgp), 4);

        DB::transaction(function () use ($userId, $normalizedCredit): void {
            $businesses = Business::withoutGlobalScopes()
                ->where('user_id', $userId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($businesses as $business) {
                $business->update(['free_ai_balance' => $normalizedCredit]);

                $total = round((float) $business->free_ai_balance + (float) $business->paid_ai_balance, 4);
                if ($total > 0) {
                    BusinessAiSetting::withoutGlobalScopes()
                        ->where('business_id', $business->id)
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
     * Manually add/subtract or set free/paid AI balance for a tenant (atomic with lockForUpdate).
     */
    public function adjustBalance(int $tenantId, string $balanceType, string $operation, float $amount): Business
    {
        return DB::transaction(function () use ($tenantId, $balanceType, $operation, $amount): Business {
            $tenant = Business::withoutGlobalScopes()
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            $column = $balanceType === 'free' ? 'free_ai_balance' : 'paid_ai_balance';
            $current = (float) $tenant->{$column};
            $next = $operation === 'set'
                ? max(0.0, $amount)
                : max(0.0, $current + $amount);

            $tenant->update([
                $column => round($next, 4),
            ]);

            $total = round((float) $tenant->free_ai_balance + (float) $tenant->paid_ai_balance, 4);
            if ($total <= 0) {
                BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
                    ['business_id' => $tenant->id],
                    [
                        'ai_paused_for_billing' => true,
                        'ai_pause_reason' => 'insufficient_balance',
                    ]
                );
            } else {
                BusinessAiSetting::withoutGlobalScopes()
                    ->where('business_id', $tenant->id)
                    ->where('ai_paused_for_billing', true)
                    ->update([
                        'ai_paused_for_billing' => false,
                        'ai_pause_reason' => null,
                    ]);
            }

            return $tenant->fresh();
        });
    }
}
