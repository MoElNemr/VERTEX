<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Auth\User as Authenticatable;

class ConversationPolicy
{
    public function before(Authenticatable $actor, string $ability): ?bool
    {
        return $actor instanceof Admin ? true : null;
    }

    /**
     * Determine whether the actor can view the conversation.
     */
    public function view(Authenticatable $actor, Conversation $conversation): bool
    {
        if ($actor instanceof User) {
            return (int) $conversation->business?->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            if (! $actor->is_active) {
                return false;
            }

            $role = $actor->roleForBusiness((int) $conversation->business_id);

            if (in_array($role, ['admin', 'supervisor'], true)) {
                return true;
            }

            if ($role === 'agent') {
                return (int) $conversation->assigned_to === (int) $actor->id;
            }

            return false;
        }

        return false;
    }

    /**
     * Determine whether the actor can reply to the conversation.
     */
    public function reply(Authenticatable $actor, Conversation $conversation): bool
    {
        return $this->view($actor, $conversation);
    }

    /**
     * Determine whether the actor can toggle AI on the conversation.
     */
    public function toggleAi(Authenticatable $actor, Conversation $conversation): bool
    {
        return $this->view($actor, $conversation);
    }

    /**
     * Determine whether the actor can update the conversation status.
     */
    public function updateStatus(Authenticatable $actor, Conversation $conversation): bool
    {
        return $this->view($actor, $conversation);
    }

    /**
     * Determine whether the actor can assign an agent to the conversation.
     */
    public function assign(Authenticatable $actor, Conversation $conversation): bool
    {
        if ($actor instanceof User) {
            return (int) $conversation->business?->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return $actor->hasBusinessRole((int) $conversation->business_id, ['admin', 'supervisor']);
        }

        return false;
    }

    /**
     * Determine whether the actor can transfer the conversation to another store.
     */
    public function transfer(Authenticatable $actor, Conversation $conversation): bool
    {
        return $this->assign($actor, $conversation);
    }
}
