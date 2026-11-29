<?php

namespace App\Jobs;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Channels\ChannelManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendOutboundMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 40;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $conversationId,
        public int $messageId
    ) {
        $this->onQueue('outbound-messages');
    }

    /**
     * Execute the job.
     */
    public function handle(ChannelManager $channelManager): void
    {
        $conversation = Conversation::withoutGlobalScopes()
            ->with(['business.user', 'contact', 'assignedAgent:id,name,role'])
            ->find($this->conversationId);

        $message = Message::with(['attachments', 'senderAgent:id,name'])->find($this->messageId);

        if (! $conversation || ! $message) {
            return;
        }

        try {
            $result = $channelManager->sendMessage($conversation, $message);

            if (($result['status'] ?? '') === 'failed' && empty($message->fresh()?->metadata['error'])) {
                $message->update([
                    'status' => 'failed',
                    'metadata' => array_merge($message->metadata ?? [], [
                        'error' => $result['error'] ?? 'تعذر إرسال الرسالة عبر القناة.',
                    ]),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('SendOutboundMessageJob failed.', [
                'conversation_id' => $this->conversationId,
                'message_id' => $this->messageId,
                'error' => $e->getMessage(),
            ]);

            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], [
                    'error' => $e->getMessage(),
                ]),
            ]);
        }

        $message->refresh()->load(['senderAgent:id,name', 'attachments']);

        try {
            broadcast(new MessageSent($conversation, $message));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after SendOutboundMessageJob.', [
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
