<?php

namespace App\Policies;

use App\Models\CollaborationReply;
use App\Models\CollaborationThread;
use App\Models\User;

class CollaborationPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->hasRole('client') && $user->can('task-collaboration.view');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function reply(User $user, CollaborationThread $thread): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, CollaborationThread|CollaborationReply $model): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $user->hasRole('administrator') || $model->user_id === $user->id;
    }
}
