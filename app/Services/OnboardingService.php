<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OnboardingService
{
    /**
     * Provision a newly registered merchant with a default business and a 14-day trial subscription.
     */
    public function provisionMerchant(User $user, ?int $planId = null): Business
    {
        return DB::transaction(function () use ($user, $planId): Business {
            $business = $user->businesses()->create([
                'name' => "متجر {$user->name}",
            ]);

            $plan = $planId
                ? Plan::where('is_active', true)->find($planId)
                : null;

            if (! $plan) {
                $plan = Plan::where('is_trial_default', true)->where('is_active', true)->first()
                    ?? Plan::where('is_trial_default', true)->first()
                    ?? Plan::where('is_active', true)->orderBy('price_monthly')->first();
            }

            if ($plan) {
                $user->subscriptions()->create([
                    'plan_id' => $plan->id,
                    'status' => 'trial',
                    'messages_limit' => $plan->monthly_message_quota,
                    'messages_used' => 0,
                    'ai_messages_limit' => $plan->monthly_ai_quota,
                    'ai_messages_used' => 0,
                    'quota_resets_at' => now()->addMonth(),
                    'starts_at' => now(),
                    'ends_at' => now()->addDays(14),
                ]);
            }

            return $business;
        });
    }
}
