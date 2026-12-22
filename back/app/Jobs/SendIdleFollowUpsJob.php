<?php

namespace App\Jobs;

use App\Events\MessageSent;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Services\MessageQuotaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendIdleFollowUpsJob implements ShouldQueue
{
    use Queueable;

    public const DEFAULT_FOLLOWUP_MESSAGE = 'أهلاً بك! لاحظنا توقف المحادثة، هل ما زلت مهتماً بالطلب أو لديك أي استفسار؟ نحن هنا لمساعدتك 😊';

    /**
     * Execute the job.
     */
    public function handle(MessageQuotaService $quotaService): void
    {
        $settings = BusinessAiSetting::withoutGlobalScopes()
            ->where('followup_enabled', true)
            ->get();

        foreach ($settings as $setting) {
            try {
                $this->processBusiness((int) $setting->business_id, $setting, $quotaService);
            } catch (\Throwable $e) {
                Log::warning('SendIdleFollowUpsJob failed for business.', [
                    'business_id' => $setting->business_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Process idle open conversations for a single business.
     */
    protected function processBusiness(int $businessId, BusinessAiSetting $setting, MessageQuotaService $quotaService): void
    {
        $business = Business::with('user')->find($businessId);
        $owner = $business?->user;

        if (! $business || ! $owner) {
            return;
        }

        if (! $owner->isSuperAdmin() && ! $owner->activeSubscription()->exists()) {
            return;
        }

        if (! $quotaService->canSendRegular($owner, 1)) {
            return;
        }

        $delayHours = max(1, min(20, (int) ($setting->followup_delay_hours ?? 3)));
        $cutoff = now()->subHours($delayHours);
        $metaWindowStart = now()->subHours(23);
        $messageBody = trim((string) ($setting->followup_message ?? ''));
        if ($messageBody === '') {
            $messageBody = self::DEFAULT_FOLLOWUP_MESSAGE;
        }

        $conversations = Conversation::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('status', 'open')
            ->where('needs_human_attention', false)
            ->whereNotNull('last_message_at')
            ->where('last_message_at', '<=', $cutoff)
            ->where(function ($query): void {
                $query->whereNull('followup_sent_at')
                    ->orWhereColumn('followup_sent_at', '<', 'last_message_at');
            })
            ->with(['latestMessage', 'contact'])
            ->get();

        foreach ($conversations as $conversation) {
            if ($conversation->isAiPaused()) {
                continue;
            }

            $latestMessage = $conversation->latestMessage;
            if (! $latestMessage || ! in_array($latestMessage->sender_type, ['bot', 'agent'], true)) {
                continue;
            }

            if (in_array($conversation->platform, ['facebook', 'instagram'], true)) {
                $lastContactMessage = $conversation->messages()
                    ->where('sender_type', 'contact')
                    ->latest('created_at')
                    ->first(['id', 'created_at']);

                if (! $lastContactMessage || ! $lastContactMessage->created_at || $lastContactMessage->created_at->lte($metaWindowStart)) {
                    continue;
                }
            }

            if (! $quotaService->canSendRegular($owner, 1)) {
                break;
            }

            $now = now();

            $message = $conversation->messages()->create([
                'sender_type' => 'bot',
                'body' => $messageBody,
                'type' => 'text',
                'status' => 'pending',
                'metadata' => [
                    'trigger_reason' => 'Automated follow-up',
                    'is_ai' => false,
                    'is_followup' => true,
                ],
            ]);

            $conversation->update([
                'last_message_at' => $now,
                'followup_sent_at' => $now,
            ]);

            try {
                broadcast(new MessageSent($conversation, $message));
            } catch (\Throwable $e) {
                Log::warning('Broadcast failed in SendIdleFollowUpsJob.', [
                    'conversation_id' => $conversation->id,
                    'message_id' => $message->id,
                    'error' => $e->getMessage(),
                ]);
            }

            SendOutboundMessageJob::dispatch($conversation->id, $message->id);
        }
    }
}
