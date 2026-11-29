<?php

namespace App\Services;

use App\Events\ConversationUpdated;
use App\Models\Conversation;
use App\Models\TeamMember;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use Predis\Client;

class ConversationRoutingService
{
    /**
     * Assign an unassigned conversation to an active store agent using atomic Round-Robin.
     */
    public function assignRoundRobin(Conversation $conversation): ?int
    {
        if ($conversation->assigned_to !== null) {
            return (int) $conversation->assigned_to;
        }

        $agentIds = TeamMember::query()
            ->join('business_team_member', 'team_members.id', '=', 'business_team_member.team_member_id')
            ->where('business_team_member.business_id', $conversation->business_id)
            ->where('business_team_member.role', 'agent')
            ->where('team_members.is_active', true)
            ->orderBy('team_members.id', 'asc')
            ->pluck('team_members.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($agentIds === []) {
            return null;
        }

        $cursor = $this->incrementCursor("rr_agent_cursor:{$conversation->business_id}");
        $index = ($cursor - 1) % count($agentIds);
        $selectedAgentId = $agentIds[$index];

        $conversation->update([
            'assigned_to' => $selectedAgentId,
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed after round-robin assignment.', [
                'conversation_id' => $conversation->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $selectedAgentId;
    }

    protected function incrementCursor(string $key): int
    {
        if ($this->canUseRedisFacade()) {
            try {
                return (int) Redis::incr($key);
            } catch (\Throwable $e) {
                if (Redis::getFacadeRoot() instanceof MockInterface || app()->environment('production')) {
                    throw $e;
                }

                Log::warning('Redis unavailable for round-robin cursor; using cache fallback.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return (int) Cache::lock("lock:{$key}", 5)->block(3, function () use ($key): int {
            $next = (int) Cache::get($key, 0) + 1;
            Cache::forever($key, $next);

            return $next;
        });
    }

    protected function canUseRedisFacade(): bool
    {
        return Redis::getFacadeRoot() instanceof MockInterface
            || extension_loaded('redis')
            || class_exists(Client::class);
    }
}
