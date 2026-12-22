<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * حدث بث تحديث بيانات المحادثة (الحالة، تعيين الوكيل، إلخ)
 */
class ConversationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Conversation $conversation,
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
            'conversation' => $this->conversation->load(['contact', 'assignedAgent:id,name,role', 'latestMessage', 'latestPendingOrder'])->toArray(),
        ];
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }
}
