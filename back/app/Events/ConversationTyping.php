<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Real-time agent typing indicator event for unified inbox conversations.
 */
class ConversationTyping implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Conversation $conversation,
        public int $actorId,
        public string $actorType,
        public string $actorName,
        public bool $isTyping = true,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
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

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'actor_id' => $this->actorId,
            'actor_type' => $this->actorType,
            'actor_name' => $this->actorName,
            'is_typing' => $this->isTyping,
        ];
    }

    public function broadcastAs(): string
    {
        return 'conversation.typing';
    }
}
