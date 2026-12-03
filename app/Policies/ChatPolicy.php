<?php

namespace App\Policies;

use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Roles;

class ChatPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::CHAT_VIEW)
            && ! $user->hasRole(Roles::CLIENT);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, ChatMessage $message): bool
    {
        return $user->hasRole(Roles::ADMINISTRATOR)
            || $message->user_id === $user->id;
    }
}
