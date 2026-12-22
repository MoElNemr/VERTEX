<?php

namespace App\Jobs;

use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Services\AiBillingService;
use App\Services\AiService;
use App\Services\AutoReplyService;
use App\Services\MessageQuotaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessBufferedAiReplyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 50;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $conversationId,
        public string $token
    ) {
        $this->onQueue('ai-replies');
    }

    /**
     * Execute the job.
     */
    public function handle(
        AutoReplyService $autoReplyService,
        AiService $aiService,
        MessageQuotaService $quotaService
    ): void {
        if (! $autoReplyService->isLatestBufferToken($this->conversationId, $this->token)) {
            return;
        }

        $items = $autoReplyService->drainAiBuffer($this->conversationId);
        if ($items === []) {
            return;
        }

        $mergedText = implode("\n", $items);

        $conversation = Conversation::withoutGlobalScopes()
            ->with(['business.user', 'contact', 'assignedAgent:id,name,role'])
            ->find($this->conversationId);

        $business = $conversation?->business;
        $owner = $business?->user;

        if (! $conversation || ! $business || ! $owner) {
            return;
        }

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            return;
        }

        if (! $conversation->ai_enabled || $conversation->isAiPaused()) {
            return;
        }

        $aiSetting = BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        if (! $aiSetting || ! $aiSetting->ai_enabled) {
            return;
        }

        $allowedPlatforms = $aiSetting->auto_reply_platforms ?? ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];
        if (! in_array($conversation->platform, $allowedPlatforms, true)) {
            return;
        }

        if (! $quotaService->canSendAi($owner, 1)) {
            return;
        }

        if (! app(AiBillingService::class)->preFlightCheck($business)) {
            return;
        }

        $replyText = $aiService->autoReplyRaw($conversation, $aiSetting, $mergedText);
        if ($replyText === null || trim($replyText) === '') {
            return;
        }

        $autoReplyService->dispatchBotReply($conversation, $replyText, 'AI Assistant auto-reply', true);
    }
}
