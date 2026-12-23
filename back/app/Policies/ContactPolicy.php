<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Contact;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Auth\User as Authenticatable;

class ContactPolicy
{
    public function before(Authenticatable $actor, string $ability): ?bool
    {
        return $actor instanceof Admin ? true : null;
    }

    /**
     * Determine whether the actor can view the contact.
     */
    public function view(Authenticatable $actor, Contact $contact): bool
    {
        if ($actor instanceof User) {
            return (int) $contact->business?->user_id === (int) $actor->id;
        }

        if ($actor instanceof TeamMember) {
            return (bool) $actor->is_active
                && $actor->businesses()->where('businesses.id', $contact->business_id)->exists();
        }

        return false;
    }

    /**
     * Determine whether the actor can update the contact.
     */
    public function update(Authenticatable $actor, Contact $contact): bool
    {
        return $this->view($actor, $contact);
    }
}
