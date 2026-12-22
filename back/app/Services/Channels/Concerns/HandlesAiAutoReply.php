<?php

namespace App\Services\Channels\Concerns;

use App\Jobs\TranscribeVoiceNoteJob;
use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\AutoReplyService;
use App\Services\MessageQuotaService;
use App\Services\PushNotificationService;

/**
 * Trait to handle automated auto-reply pipelines across all communication channels.
 */
trait HandlesAiAutoReply
{
    /**
     * Dispatch incoming message through the unified auto-reply or Whisper transcription pipeline.
     */
    protected function handleAiAutoReply(Conversation $conversation, string $messageText, ?Message $inboundMessage = null): void
    {
        if (! $inboundMessage) {
            $inboundMessage = $conversation->messages()
                ->where('sender_type', 'contact')
                ->latest('id')
                ->first();
        }

        if (! $inboundMessage) {
            return;
        }

        $business = $conversation->business;
        $owner = $business?->user;
        if (! $owner) {
            return;
        }

        app(PushNotificationService::class)->notifyNewCustomerMessage($conversation, $inboundMessage);

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            return;
        }

        if ($inboundMessage->type === 'audio') {
            $inboundMessage->loadMissing('attachments');
            $hasLocalAudio = $inboundMessage->attachments->contains(
                fn ($att): bool => ! $att->is_expired && ! empty($att->file_path) && ! str_starts_with($att->file_path, 'http')
            );

            $aiSetting = BusinessAiSetting::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->first();

            if ($hasLocalAudio && $aiSetting && $aiSetting->ai_enabled && app(MessageQuotaService::class)->canSendAi($owner, 1)) {
                TranscribeVoiceNoteJob::dispatch($inboundMessage->id);

                return;
            }
        }

        app(AutoReplyService::class)->handleInboundDirectMessage($conversation, $inboundMessage);
    }
}
