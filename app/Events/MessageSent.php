<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * حدث بث إرسال أو استقبال رسالة جديدة في المحادثة عبر WebSockets
 */
class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Conversation $conversation,
        public Message $message,
    ) {}

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('business.'.$this->conversation->business_id),
        ];

        if ($this->conversation->assigned_to) {
            $channels[] = new PrivateChannel('business.'.$this->conversation->business_id.'.agent.'.$this->conversation->assigned_to);
        }

        return $channels;
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'message' => $this->message->load(['senderAgent:id,name', 'attachments'])->toArray(),
            'conversation' => [
                'id' => $this->conversation->id,
                'status' => $this->conversation->status,
                'ai_enabled' => $this->conversation->ai_enabled,
                'ai_paused_until' => $this->conversation->ai_paused_until,
                'assigned_to' => $this->conversation->assigned_to,
                'assigned_agent' => $this->conversation->assignedAgent?->only(['id', 'name', 'role']),
                'last_message_at' => $this->conversation->last_message_at,
                'unread_count' => $this->conversation->unread_count,
                'contact' => $this->conversation->contact,
            ],
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }
}
