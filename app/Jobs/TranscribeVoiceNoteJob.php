<?php

namespace App\Jobs;

use App\Events\MessageSent;
use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\AiService;
use App\Services\AutoReplyService;
use App\Services\MessageQuotaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class TranscribeVoiceNoteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 50;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $messageId
    ) {
        $this->onQueue('ai-replies');
    }

    /**
     * Execute the job.
     */
    public function handle(
        AiService $aiService,
        AutoReplyService $autoReplyService,
        MessageQuotaService $quotaService
    ): void {
        $message = Message::with(['attachments', 'senderAgent:id,name'])->find($this->messageId);
        if (! $message || $message->type !== 'audio') {
            return;
        }

        $conversation = Conversation::withoutGlobalScopes()
            ->with(['business.user', 'contact', 'assignedAgent:id,name,role'])
            ->find($message->conversation_id);

        $business = $conversation?->business;
        $owner = $business?->user;
        if (! $conversation || ! $business || ! $owner) {
            return;
        }

        if (! $owner->is_super_admin && ! $owner->activeSubscription()->exists()) {
            return;
        }

        $aiSetting = BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        if (! $aiSetting || ! $aiSetting->ai_enabled) {
            return;
        }

        if (! $quotaService->canSendAi($owner, 1)) {
            return;
        }

        $attachment = $message->attachments
            ->first(fn ($att): bool => ! $att->is_expired && ! empty($att->file_path) && ! str_starts_with($att->file_path, 'http'));

        if (! $attachment) {
            return;
        }

        $transcript = $aiService->transcribeAudio($attachment->file_path, $attachment->disk ?: 'local');
        if ($transcript === null || trim($transcript) === '') {
            return;
        }

        $message->update([
            'metadata' => array_merge($message->metadata ?? [], [
                'transcript' => $transcript,
            ]),
        ]);

        $message->refresh()->load(['senderAgent:id,name', 'attachments']);

        try {
            broadcast(new MessageSent($conversation, $message));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after voice note transcription.', [
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }

        $autoReplyService->handleInboundDirectMessage($conversation, $message, $transcript);
    }
}
