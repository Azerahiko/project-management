<?php

namespace App\Policies;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Support\Roles;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('tasks.view');
    }

    public function view(User $user, Task $task): bool
    {
        if (! $user->can('tasks.view')) {
            return false;
        }

        if ($user->hasRole('administrator')) {
            return true;
        }

        // Project reviewer can view tasks in their project (any status)
        if ($task->project->getMemberRole($user) === ProjectRole::REVIEWER) {
            return true;
        }

        // Reviewer can view tasks in projects they belong to (any status)
        if ($user->hasRole(Roles::REVIEWER)) {
            return $task->project->hasMember($user);
        }

        // Developer can view tasks in projects they belong to (any role member)
        if ($user->hasRole(Roles::DEVELOPER)) {
            return $task->project->hasMember($user)
                || $task->assignee_id === $user->id
                || $task->creator_id === $user->id;
        }

        // Project managers & owners can view tasks in projects they belong to
        if ($user->hasRole(Roles::PROJECT_MANAGER) && $task->project->hasMember($user)) {
            return true;
        }

        if ($task->project->owner_id === $user->id) {
            return true;
        }

        if ($task->creator_id === $user->id || $task->assignee_id === $user->id) {
            return true;
        }

        return false;
    }

    public function viewTrashed(User $user): bool
    {
        return $user->can('tasks.view');
    }

    public function create(User $user): bool
    {
        if (! $user->hasRole([Roles::ADMINISTRATOR, Roles::PROJECT_MANAGER])) {
            return false;
        }

        return true;
    }

    public function update(User $user, Task $task): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        if ($user->hasRole(Roles::PROJECT_MANAGER) && $task->project->hasMember($user)) {
            return true;
        }

        // Reviewer updates are handled via dedicated review endpoint, not general update
        if ($user->hasRole(Roles::REVIEWER)) {
            return false;
        }

        // Developer can only update assigned tasks outside review/done
        if ($user->hasRole(Roles::DEVELOPER)) {
            return $task->assignee_id === $user->id
                && $task->project->hasMember($user)
                && ! in_array($task->status, [TaskStatus::REVIEW, TaskStatus::DONE], true);
        }

        return false;
    }

    public function review(User $user, Task $task): bool
    {
        if ($task->status !== TaskStatus::REVIEW || $task->assignee_id !== $user->id) {
            return false;
        }

        return $user->hasRole(Roles::REVIEWER)
            || $task->project->getMemberRole($user) === ProjectRole::REVIEWER;
    }

    public function start(User $user, Task $task): bool
    {
        return $user->hasRole(Roles::DEVELOPER)
            && $task->assignee_id === $user->id
            && $task->status === TaskStatus::TODO
            && $task->project->getMemberRole($user) === ProjectRole::DEVELOPER;
    }

    public function submitReview(User $user, Task $task): bool
    {
        return $user->hasRole(Roles::DEVELOPER)
            && $task->assignee_id === $user->id
            && $task->status === TaskStatus::IN_PROGRESS
            && $task->project->getMemberRole($user) === ProjectRole::DEVELOPER;
    }

    public function delete(User $user, Task $task): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        if ($user->hasRole(Roles::PROJECT_MANAGER) && $task->project->hasMember($user)) {
            return true;
        }

        if ($user->hasRole(Roles::DEVELOPER) || $user->hasRole('reviewer') || $user->hasRole('client')) {
            return false;
        }

        return false;
    }

    public function restore(User $user, Task $task): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        if ($user->hasRole(Roles::PROJECT_MANAGER) && $task->project->hasMember($user)) {
            return true;
        }

        if ($user->hasRole(Roles::DEVELOPER) || $user->hasRole('reviewer') || $user->hasRole('client')) {
            return false;
        }

        return false;
    }

    public function forceDelete(User $user, Task $task): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        if ($user->hasRole(Roles::PROJECT_MANAGER) && $task->project->hasMember($user)) {
            return true;
        }

        if ($user->hasRole(Roles::DEVELOPER) || $user->hasRole('reviewer') || $user->hasRole('client')) {
            return false;
        }

        return false;
    }
}
