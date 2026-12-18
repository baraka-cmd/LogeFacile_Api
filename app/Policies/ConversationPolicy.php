<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $this->participates($user, $conversation);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return $this->participates($user, $conversation);
    }

    public function email(User $user, Conversation $conversation): bool
    {
        return $this->participates($user, $conversation);
    }

    public function archive(User $user, Conversation $conversation): bool
    {
        return $this->participates($user, $conversation);
    }

    private function participates(User $user, Conversation $conversation): bool
    {
        return $conversation->tenant_id === $user->id
            || $conversation->owner_id === $user->id;
    }
}
