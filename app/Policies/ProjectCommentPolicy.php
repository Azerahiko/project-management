<?php

namespace App\Policies;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\User;

class ProjectCommentPolicy
{
    public function view(User $user, ProjectComment $comment): bool
    {
        return $user->can('view', $comment->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function update(User $user, ProjectComment $comment): bool
    {
        if (! $user->can('view', $comment->project)) {
            return false;
        }

        if ($user->hasRole('administrator') || $comment->user_id === $user->id) {
            return true;
        }

        $role = $comment->project->getMemberRole($user);

        return $role === ProjectRole::OWNER || $role === ProjectRole::MANAGER;
    }

    public function delete(User $user, ProjectComment $comment): bool
    {
        if (! $user->can('view', $comment->project)) {
            return false;
        }

        if ($user->hasRole('administrator') || $comment->user_id === $user->id) {
            return true;
        }

        return $comment->project->getMemberRole($user) === ProjectRole::OWNER;
    }
}
