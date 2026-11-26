<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use Predis\Client;

class MessageQuotaService
{
    protected const SUMMARIZE_KEY_TTL_SECONDS = 172800;

    /**
     * Check if user/owner has sufficient message quota on active subscription.
     */
    public function canSend(User $owner, int $count = 1, bool $isAi = false): bool
    {
        if ($owner->isSuperAdmin()) {
            return true;
        }

        $sub = $owner->activeSubscription()->first();
        if (! $sub) {
            return false;
        }

        $sub = $this->resetQuotaIfDue($sub);

        if ($isAi) {
            if ($sub->ai_messages_limit === null) {
                return true;
            }

            return max(0, $sub->ai_messages_limit - (int) $sub->ai_messages_used) >= $count;
        }

        if ($sub->messages_limit === null) {
            return true;
        }

        return max(0, $sub->messages_limit - (int) $sub->messages_used) >= $count;
    }

    /**
     * Specific check for regular (non-AI) message quota.
     */
    public function canSendRegular(User $owner, int $count = 1): bool
    {
        return $this->canSend($owner, $count, false);
    }

    /**
     * Specific check for AI message quota.
     */
    public function canSendAi(User $owner, int $count = 1): bool
    {
        return $this->canSend($owner, $count, true);
    }

    /**
     * Atomically consume quota for sent messages from subscription.
     * Strictly called AFTER external outbound API succeeds.
     */
    public function consumeQuota(
        User $owner,
        int $businessId,
        string $platform,
        int $count = 1,
        ?string $description = null,
        bool $isAi = false
    ): bool {
        if ($count <= 0) {
            return true;
        }

        if ($owner->isSuperAdmin()) {
            return true;
        }

        return DB::transaction(function () use ($owner, $count, $isAi): bool {
            $sub = Subscription::where('user_id', $owner->id)
                ->whereIn('status', ['active', 'trial'])
                ->where(function ($q): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $sub) {
                return false;
            }

            if ($sub->quota_resets_at && $sub->quota_resets_at->isPast()) {
                $sub->messages_used = 0;
                $sub->ai_messages_used = 0;
                $sub->quota_resets_at = Carbon::now()->addMonth();
            }

            if ($isAi) {
                if ($sub->ai_messages_limit !== null && ($sub->ai_messages_limit - (int) $sub->ai_messages_used) < $count) {
                    return false;
                }

                $sub->ai_messages_used = (int) $sub->ai_messages_used + $count;
            } else {
                if ($sub->messages_limit !== null && ($sub->messages_limit - (int) $sub->messages_used) < $count) {
                    return false;
                }

                $sub->messages_used = (int) $sub->messages_used + $count;
            }

            $sub->save();

            return true;
        });
    }

    /**
     * Check whether the business can run an AI conversation summary today.
     *
     * @return array{allowed: bool, used: int, limit: ?int}
     */
    public function canSummarize(User $owner, int $businessId): array
    {
        $key = $this->summarizeRedisKey($businessId);
        $used = $this->getSummarizeUsage($key);

        if ($owner->isSuperAdmin()) {
            return [
                'allowed' => true,
                'used' => $used,
                'limit' => null,
            ];
        }

        $sub = $owner->activeSubscription()->with('plan')->first();
        if (! $sub) {
            return [
                'allowed' => false,
                'used' => $used,
                'limit' => 0,
            ];
        }

        $limit = $sub->plan?->daily_summarize_limit;

        if ($limit === null) {
            return [
                'allowed' => true,
                'used' => $used,
                'limit' => null,
            ];
        }

        return [
            'allowed' => $used < (int) $limit,
            'used' => $used,
            'limit' => (int) $limit,
        ];
    }

    /**
     * Atomically consume one daily AI summarize unit in Redis.
     */
    public function consumeSummarize(User $owner, int $businessId): bool
    {
        if ($owner->isSuperAdmin()) {
            return true;
        }

        $sub = $owner->activeSubscription()->with('plan')->first();
        if (! $sub) {
            return false;
        }

        $limit = $sub->plan?->daily_summarize_limit;
        if ($limit !== null && (int) $limit <= 0) {
            return false;
        }

        $key = $this->summarizeRedisKey($businessId);
        $newUsed = $this->incrementSummarizeUsage($key);

        if ($limit !== null && $newUsed > (int) $limit) {
            $this->decrementSummarizeUsage($key);

            return false;
        }

        return true;
    }

    /**
     * Get user quota summary for Inertia and UI.
     *
     * @return array<string, mixed>
     */
    public function getQuotaSummary(?User $owner): array
    {
        if (! $owner) {
            return [
                'limit' => null,
                'used' => 0,
                'remaining' => null,
                'resets_at' => null,
                'is_unlimited' => false,
                'ai_limit' => null,
                'ai_used' => 0,
                'ai_remaining' => null,
                'ai_is_unlimited' => false,
            ];
        }

        if ($owner->isSuperAdmin()) {
            return [
                'limit' => null,
                'used' => 0,
                'remaining' => null,
                'resets_at' => null,
                'is_unlimited' => true,
                'ai_limit' => null,
                'ai_used' => 0,
                'ai_remaining' => null,
                'ai_is_unlimited' => true,
            ];
        }

        $sub = $owner->activeSubscription()->first();
        if (! $sub) {
            return [
                'limit' => 0,
                'used' => 0,
                'remaining' => 0,
                'resets_at' => null,
                'is_unlimited' => false,
                'ai_limit' => 0,
                'ai_used' => 0,
                'ai_remaining' => 0,
                'ai_is_unlimited' => false,
            ];
        }

        $sub = $this->resetQuotaIfDue($sub);

        $isUnlimited = $sub->messages_limit === null;
        $remaining = $isUnlimited ? null : max(0, $sub->messages_limit - (int) $sub->messages_used);

        $aiIsUnlimited = $sub->ai_messages_limit === null;
        $aiRemaining = $aiIsUnlimited ? null : max(0, $sub->ai_messages_limit - (int) $sub->ai_messages_used);

        return [
            'limit' => $sub->messages_limit,
            'used' => (int) $sub->messages_used,
            'remaining' => $remaining,
            'resets_at' => $sub->quota_resets_at?->toDateString(),
            'is_unlimited' => $isUnlimited,
            'ai_limit' => $sub->ai_messages_limit,
            'ai_used' => (int) $sub->ai_messages_used,
            'ai_remaining' => $aiRemaining,
            'ai_is_unlimited' => $aiIsUnlimited,
        ];
    }

    /**
     * Atomically reset monthly usage counters inside a locked transaction if reset date has passed.
     */
    protected function resetQuotaIfDue(Subscription $sub): Subscription
    {
        if (! $sub->quota_resets_at || ! $sub->quota_resets_at->isPast()) {
            return $sub;
        }

        return DB::transaction(function () use ($sub): Subscription {
            $locked = Subscription::whereKey($sub->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return $sub;
            }

            if ($locked->quota_resets_at && $locked->quota_resets_at->isPast()) {
                $locked->update([
                    'messages_used' => 0,
                    'ai_messages_used' => 0,
                    'quota_resets_at' => Carbon::now()->addMonth(),
                ]);
                $locked->refresh();
            }

            return $locked;
        });
    }

    protected function summarizeRedisKey(int $businessId): string
    {
        return "ai_summarize_daily:{$businessId}:".now()->toDateString();
    }

    protected function canUseRedisFacade(): bool
    {
        return Redis::getFacadeRoot() instanceof MockInterface
            || extension_loaded('redis')
            || class_exists(Client::class);
    }

    protected function getSummarizeUsage(string $key): int
    {
        if ($this->canUseRedisFacade()) {
            try {
                return (int) (Redis::get($key) ?? 0);
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }

                Log::warning('Redis unavailable for summarize quota read; using cache fallback.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return (int) Cache::get($key, 0);
    }

    protected function incrementSummarizeUsage(string $key): int
    {
        if ($this->canUseRedisFacade()) {
            try {
                $count = (int) Redis::incr($key);
                Redis::expire($key, self::SUMMARIZE_KEY_TTL_SECONDS);

                return $count;
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }

                Log::warning('Redis unavailable for summarize quota increment; using cache fallback.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (! Cache::has($key)) {
            Cache::put($key, 0, self::SUMMARIZE_KEY_TTL_SECONDS);
        }

        return (int) Cache::increment($key);
    }

    protected function decrementSummarizeUsage(string $key): void
    {
        if ($this->canUseRedisFacade()) {
            try {
                Redis::decr($key);

                return;
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }
            }
        }

        Cache::decrement($key);
    }
}
