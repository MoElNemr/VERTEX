<?php

namespace App\Services;

use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Jobs\ProcessBufferedAiReplyJob;
use App\Jobs\SendOutboundMessageJob;
use App\Models\AutoReplyRule;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Predis\Client;

class AutoReplyService
{
    public const AI_BUFFER_DELAY_SECONDS = 6;

    public const AI_BUFFER_TTL_SECONDS = 120;

    public function __construct(
        protected MessageQuotaService $quotaService,
        protected AiService $aiService
    ) {}

    /**
     * Process an inbound direct message through the unified auto-reply pipeline.
     */
    public function handleInboundDirectMessage(Conversation $conversation, Message $inboundMessage, ?string $overrideText = null): ?Message
    {
        $business = $conversation->business;
        $owner = $business?->user;

        if (! $owner) {
            return null;
        }

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            Log::info("Auto-reply skipped for business {$business->id}: subscription inactive (read-only mode).");

            return null;
        }

        $platform = $conversation->platform;
        $text = trim((string) ($overrideText ?? $inboundMessage->body));
        $canSendRegular = $this->quotaService->canSendRegular($owner, 1);

        // 1. Priority 1: Welcome trigger (contact's first inbound message)
        if ($canSendRegular) {
            $inboundCount = $conversation->messages()->where('sender_type', 'contact')->count();
            if ($inboundCount <= 1) {
                $welcomeRule = AutoReplyRule::withoutGlobalScopes()
                    ->where('business_id', $business->id)
                    ->where('is_active', true)
                    ->where('trigger_type', 'welcome')
                    ->whereIn('platform', [$platform, 'all'])
                    ->orderBy('priority')
                    ->first();

                if ($welcomeRule) {
                    return $this->dispatchBotReply($conversation, $welcomeRule->reply_text, "Welcome message rule: {$welcomeRule->name}");
                }
            }

            // 2. Priority 1 (b): Static Keyword Rules
            if ($text !== '') {
                $rules = AutoReplyRule::withoutGlobalScopes()
                    ->where('business_id', $business->id)
                    ->where('is_active', true)
                    ->where('trigger_type', 'keyword')
                    ->whereIn('platform', [$platform, 'all'])
                    ->orderBy('priority')
                    ->get();

                foreach ($rules as $rule) {
                    if ($this->matchesKeywords($text, (array) ($rule->keywords ?? []), $rule->match_type)) {
                        return $this->dispatchBotReply($conversation, $rule->reply_text, "Keyword rule: {$rule->name}");
                    }
                }
            }
        }

        // 3. Priority 2: Buffered AI Auto-Reply (independent AI quota + per-chat toggle/human pause)
        if ($text !== '' && $this->shouldBufferAiReply($conversation, $owner)) {
            $this->enqueueAiBuffer($conversation, $text);

            return null;
        }

        // 4. Priority 3: Fallback Rule (with 24h cooldown, uses regular quota)
        if ($canSendRegular) {
            $fallbackRule = AutoReplyRule::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->where('trigger_type', 'fallback')
                ->whereIn('platform', [$platform, 'all'])
                ->orderBy('priority')
                ->first();

            if ($fallbackRule) {
                $cacheKey = "auto_reply_fallback_{$conversation->id}";
                if (! Cache::has($cacheKey)) {
                    Cache::put($cacheKey, true, now()->addHours(24));

                    return $this->dispatchBotReply($conversation, $fallbackRule->reply_text, "Fallback rule: {$fallbackRule->name}");
                }
            }
        }

        return null;
    }

    /**
     * Check whether AI auto-reply is eligible for a conversation.
     */
    public function shouldBufferAiReply(Conversation $conversation, ?User $owner = null): bool
    {
        $business = $conversation->business;
        $owner ??= $business?->user;

        if (! $business || ! $owner) {
            return false;
        }

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            return false;
        }

        if (! $conversation->ai_enabled || $conversation->isAiPaused()) {
            return false;
        }

        $aiSetting = BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        if (! $aiSetting || ! $aiSetting->ai_enabled) {
            return false;
        }

        $allowedPlatforms = $aiSetting->auto_reply_platforms ?? ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];
        if (! in_array($conversation->platform, $allowedPlatforms, true)) {
            return false;
        }

        if ($aiSetting->working_hours_only && ! $this->isWithinWorkingHours($aiSetting)) {
            return false;
        }

        if (! $this->quotaService->canSendAi($owner, 1)) {
            Log::info("AI Auto-reply skipped: AI message quota exhausted for business {$business->id}");

            return false;
        }

        if (! app(AiBillingService::class)->preFlightCheck($business)) {
            return false;
        }

        return true;
    }

    /**
     * Push an inbound customer message into the conversation's 6-second Redis debounce buffer.
     */
    public function enqueueAiBuffer(Conversation $conversation, string $text): string
    {
        $token = Str::uuid()->toString();
        $listKey = "ai_buffer:{$conversation->id}";
        $tokenKey = "ai_buffer_token:{$conversation->id}";

        $this->pushBufferItem($listKey, $tokenKey, $text, $token);

        ProcessBufferedAiReplyJob::dispatch($conversation->id, $token)
            ->delay(now()->addSeconds(self::AI_BUFFER_DELAY_SECONDS));

        return $token;
    }

    /**
     * Verify whether a buffered job token is still the latest token for this conversation.
     */
    public function isLatestBufferToken(int $conversationId, string $token): bool
    {
        $tokenKey = "ai_buffer_token:{$conversationId}";

        if ($this->canUseRedisFacade()) {
            try {
                return Redis::get($tokenKey) === $token;
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }
            }
        }

        return Cache::get($tokenKey) === $token;
    }

    /**
     * Atomically drain all buffered customer messages for a conversation.
     *
     * @return array<int, string>
     */
    public function drainAiBuffer(int $conversationId): array
    {
        $listKey = "ai_buffer:{$conversationId}";
        $tokenKey = "ai_buffer_token:{$conversationId}";

        if ($this->canUseRedisFacade()) {
            try {
                $items = Redis::lrange($listKey, 0, -1);
                Redis::del($listKey);
                Redis::del($tokenKey);

                return array_values(array_filter(array_map('strval', is_array($items) ? $items : [])));
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }
            }
        }

        return Cache::lock("lock:{$listKey}", 5)->block(3, function () use ($listKey, $tokenKey): array {
            $items = Cache::pull($listKey, []);
            Cache::forget($tokenKey);

            return array_values(array_filter(array_map('strval', is_array($items) ? $items : [])));
        });
    }

    /**
     * Process an inbound comment and trigger public comment reply + optional private DM.
     * Unified handler with Redis idempotency lock and strict channel flag/keyword enforcement.
     */
    public function handleInboundComment(
        Business $business,
        string $platform,
        string $commentId,
        string $commentText,
        string $commenterId,
        ?string $commenterName,
        callable $publicReplySender,
        ?callable $privateDmSender = null
    ): bool {
        $owner = $business->user;
        if (! $owner) {
            return false;
        }

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            Log::info("Comment auto-reply skipped for business {$business->id}: subscription inactive (read-only mode).");

            return false;
        }

        $account = match ($platform) {
            'facebook' => $business->facebookAccount,
            'instagram' => $business->instagramAccount,
            'tiktok' => $business->tiktokAccount,
            default => null,
        };

        if (! $account || ! $account->comment_reply_enabled) {
            return false;
        }

        if ($commentId !== '' && Cache::has("comment_handled:{$platform}:{$commentId}")) {
            return false;
        }

        $isAiMode = $account->comment_reply_mode === 'ai';
        $accountKeywords = array_values(array_filter(array_map('trim', (array) ($account->comment_keywords ?? []))));

        // Mode 1: AI Generated Reply (via Centralized Groq)
        if ($isAiMode) {
            if ($accountKeywords !== [] && ! $this->matchesKeywords($commentText, $accountKeywords, 'contains')) {
                return false;
            }

            if (! $this->quotaService->canSendAi($owner, 1)) {
                Log::info("Comment AI reply skipped for business {$business->id}: AI quota exhausted.");

                return false;
            }

            if (! app(AiBillingService::class)->preFlightCheck($business)) {
                return false;
            }

            if (! $this->acquireCommentLock($platform, $commentId)) {
                return false;
            }

            $aiReplyText = $this->aiService->generateCommentReply($commentText, $commenterName, $platform, $business->aiSetting, (int) $business->id);
            if (! $aiReplyText) {
                $this->releaseCommentLock($platform, $commentId);

                return false;
            }

            $publicSuccess = $publicReplySender($aiReplyText);
            if ($publicSuccess) {
                $this->quotaService->consumeQuota(
                    $owner,
                    $business->id,
                    $platform,
                    1,
                    "AI Comment auto-reply to {$commenterName}",
                    true
                );

                if (! empty($account->dm_message_text) && $privateDmSender) {
                    $dmText = $this->interpolate($account->dm_message_text, $commenterName, $platform);
                    $privateDmSender($dmText);
                }

                return true;
            }

            return false;
        }

        // Mode 2: Fixed Text / Comment Rule Reply
        if (! $this->quotaService->canSendRegular($owner, 1)) {
            Log::info("Comment auto-reply skipped for business {$business->id}: regular quota exhausted.");

            return false;
        }

        $rules = AutoReplyRule::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->where('trigger_type', 'comment')
            ->whereIn('platform', [$platform, 'all'])
            ->orderBy('priority')
            ->get();

        $matchedRule = null;
        foreach ($rules as $rule) {
            $keywords = (array) ($rule->keywords ?? []);
            if ($keywords === [] || $this->matchesKeywords($commentText, $keywords, $rule->match_type)) {
                $matchedRule = $rule;
                break;
            }
        }

        $replyText = null;
        $dmText = null;

        if ($matchedRule) {
            $replyText = $matchedRule->reply_text;
            $dmText = $matchedRule->private_dm_text;
        } else {
            if ($accountKeywords !== [] && ! $this->matchesKeywords($commentText, $accountKeywords, 'contains')) {
                return false;
            }

            $replyText = $account->comment_reply_text;
            $dmText = $account->dm_message_text;
        }

        if (empty($replyText) && empty($dmText)) {
            return false;
        }

        if (! $this->acquireCommentLock($platform, $commentId)) {
            return false;
        }

        $publicSuccess = false;
        if (! empty($replyText)) {
            $interpolatedReply = $this->interpolate($replyText, $commenterName, $platform);
            $publicSuccess = (bool) $publicReplySender($interpolatedReply);
        }

        $dmSuccess = false;
        if (! empty($dmText) && $privateDmSender) {
            $interpolatedDm = $this->interpolate($dmText, $commenterName, $platform);
            $dmSuccess = (bool) $privateDmSender($interpolatedDm);
        }

        if ($publicSuccess || $dmSuccess) {
            $this->quotaService->consumeQuota(
                $owner,
                $business->id,
                $platform,
                1,
                "Comment auto-reply to {$commenterName}",
                false
            );

            return true;
        }

        return false;
    }

    /**
     * Record a bot reply message as pending and queue asynchronous outbound delivery.
     */
    public function dispatchBotReply(Conversation $conversation, string $text, string $reason, bool $isAi = false): Message
    {
        $contact = $conversation->contact;
        $extractedOrder = AiService::extractOrderFromReply($text);
        $extractedEscalation = AiService::extractEscalationFromReply($extractedOrder['clean_reply']);
        $cleanText = $extractedEscalation['clean_reply'];
        $interpolatedText = $this->interpolate($cleanText, $contact?->name, $conversation->platform);
        $shouldBroadcastConversationUpdate = false;

        $capturedOrder = null;
        if ($isAi && $extractedOrder['order'] !== null) {
            $orderData = $extractedOrder['order'];
            $capturedOrder = Order::withoutGlobalScopes()->create([
                'business_id' => $conversation->business_id,
                'conversation_id' => $conversation->id,
                'contact_id' => $conversation->contact_id,
                'customer_name' => $orderData['customer_name'] !== ''
                    ? $orderData['customer_name']
                    : ($contact?->name ?: 'عميل'),
                'customer_phone' => $orderData['customer_phone'] ?? $contact?->phone,
                'governorate' => $orderData['governorate'],
                'address' => $orderData['address'],
                'items' => $orderData['items'],
                'total_amount' => $orderData['total_amount'],
                'currency' => $orderData['currency'],
                'status' => 'pending',
                'notes' => $orderData['notes'],
                'source_platform' => $conversation->platform,
                'assigned_to' => $conversation->assigned_to,
            ]);

            $shouldBroadcastConversationUpdate = true;
            app(PushNotificationService::class)->notifyNewOrder($capturedOrder);
        }

        $conversationUpdates = [
            'status' => 'open',
            'last_message_at' => now(),
            'first_response_at' => $conversation->first_response_at ?? now(),
        ];

        if ($isAi && $extractedEscalation['escalate']) {
            $conversationUpdates['needs_human_attention'] = true;
            $conversationUpdates['escalation_reason'] = $extractedEscalation['reason'] ?? 'complaint';
            $conversationUpdates['ai_paused_until'] = now()->addHours(4);
            $shouldBroadcastConversationUpdate = true;
        }

        $message = $conversation->messages()->create([
            'sender_type' => 'bot',
            'body' => $interpolatedText,
            'type' => 'text',
            'status' => 'pending',
            'metadata' => [
                'trigger_reason' => $reason,
                'is_ai' => $isAi,
            ],
        ]);

        $conversation->update($conversationUpdates);

        if ($isAi && $extractedEscalation['escalate']) {
            app(PushNotificationService::class)->notifyHumanEscalation(
                $conversation->fresh() ?? $conversation,
                (string) $conversationUpdates['escalation_reason']
            );
        }

        if ($shouldBroadcastConversationUpdate) {
            try {
                broadcast(new ConversationUpdated($conversation->fresh() ?? $conversation));
            } catch (\Throwable $e) {
                Log::warning("ConversationUpdated broadcast failed in dispatchBotReply: {$e->getMessage()}");
            }
        }

        try {
            broadcast(new MessageSent($conversation, $message));
        } catch (\Throwable $e) {
            Log::warning("Broadcast failed in dispatchBotReply: {$e->getMessage()}");
        }

        SendOutboundMessageJob::dispatch($conversation->id, $message->id);

        return $message->fresh() ?? $message;
    }

    /**
     * Check if text matches given keywords with match_type.
     *
     * @param  array<int, string>  $keywords
     */
    public function matchesKeywords(string $text, array $keywords, string $matchType): bool
    {
        if (empty($keywords)) {
            return true;
        }

        $normalizedText = mb_strtolower(trim($text), 'UTF-8');

        foreach ($keywords as $kw) {
            $normalizedKw = mb_strtolower(trim((string) $kw), 'UTF-8');
            if ($normalizedKw === '') {
                continue;
            }

            if ($matchType === 'exact' && $normalizedText === $normalizedKw) {
                return true;
            }

            if ($matchType === 'starts_with' && str_starts_with($normalizedText, $normalizedKw)) {
                return true;
            }

            if ($matchType === 'contains' && str_contains($normalizedText, $normalizedKw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Replace placeholders {name}, {sender_name}, {username}, and {platform}.
     */
    protected function interpolate(string $text, ?string $name, string $platform): string
    {
        $platformLabels = [
            'whatsapp' => 'واتساب',
            'facebook' => 'فيسبوك',
            'instagram' => 'إنستجرام',
            'telegram' => 'تيليجرام',
            'tiktok' => 'تيك توك',
        ];

        $resolvedName = $name ?: 'عميلنا العزيز';

        return str_replace(
            ['{name}', '{sender_name}', '{username}', '{platform}'],
            [$resolvedName, $resolvedName, $resolvedName, $platformLabels[$platform] ?? $platform],
            $text
        );
    }

    /**
     * Check working hours supporting overnight shift ranges.
     */
    protected function isWithinWorkingHours(BusinessAiSetting $setting): bool
    {
        $hour = now()->hour;
        $start = (int) ($setting->work_start_hour ?? 9);
        $end = (int) ($setting->work_end_hour ?? 18);

        if ($start <= $end) {
            return $hour >= $start && $hour < $end;
        }

        return $hour >= $start || $hour < $end;
    }

    protected function acquireCommentLock(string $platform, string $commentId): bool
    {
        if ($commentId === '') {
            return true;
        }

        return Cache::add("comment_handled:{$platform}:{$commentId}", true, now()->addHours(24));
    }

    protected function releaseCommentLock(string $platform, string $commentId): void
    {
        if ($commentId !== '') {
            Cache::forget("comment_handled:{$platform}:{$commentId}");
        }
    }

    protected function pushBufferItem(string $listKey, string $tokenKey, string $text, string $token): void
    {
        if ($this->canUseRedisFacade()) {
            try {
                Redis::rpush($listKey, $text);
                Redis::expire($listKey, self::AI_BUFFER_TTL_SECONDS);
                Redis::setex($tokenKey, self::AI_BUFFER_TTL_SECONDS, $token);

                return;
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }

                Log::warning('Redis unavailable for AI buffer push; using cache fallback.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Cache::lock("lock:{$listKey}", 5)->block(3, function () use ($listKey, $tokenKey, $text, $token): void {
            $items = Cache::get($listKey, []);
            if (! is_array($items)) {
                $items = [];
            }
            $items[] = $text;
            Cache::put($listKey, $items, self::AI_BUFFER_TTL_SECONDS);
            Cache::put($tokenKey, $token, self::AI_BUFFER_TTL_SECONDS);
        });
    }

    protected function canUseRedisFacade(): bool
    {
        return Redis::getFacadeRoot() instanceof MockInterface
            || extension_loaded('redis')
            || class_exists(Client::class);
    }
}
