<?php

namespace App\Http\Resources;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Project $project */
        $project = $this->resource;

        $tasksCount = $project->tasks_count
            ?? ($project->relationLoaded('tasks') ? $project->tasks->count() : null);

        $completedTasksCount = $project->completed_tasks_count
            ?? ($project->relationLoaded('tasks')
                ? $project->tasks->where('status', TaskStatus::DONE)->count()
                : null);

        return [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'status' => $project->status->value,
            'status_label' => $project->status->label(),
            'status_color' => $project->status->color(),
            'priority' => $project->priority->value,
            'priority_label' => $project->priority->label(),
            'priority_color' => $project->priority->color(),
            'start_date' => $project->start_date?->toISOString(),
            'end_date' => $project->end_date?->toISOString(),
            'owner_id' => $project->owner_id,
            'owner' => $project->relationLoaded('owner') ? UserResource::make($project->owner)->resolve() : null,
            'reviewer_id' => $project->relationLoaded('projectMembers')
                ? $project->projectMembers->firstWhere('role', Roles::REVIEWER)?->user_id
                : null,
            'reviewer' => $project->relationLoaded('projectMembers') && $project->projectMembers->firstWhere('role', Roles::REVIEWER)?->user
                ? UserResource::make($project->projectMembers->firstWhere('role', Roles::REVIEWER)->user)->resolve()
                : null,
            'members_count' => $project->members_count ?? ($project->relationLoaded('projectMembers') ? $project->projectMembers->count() : null),
            'members' => $project->relationLoaded('projectMembers') ? ProjectMemberResource::collection($project->projectMembers)->resolve() : null,
            'tasks_count' => $tasksCount,
            'completed_tasks_count' => $completedTasksCount,
            'active_tasks' => $project->relationLoaded('activeTasks')
                ? $project->activeTasks->map(fn ($task) => [
                    'id' => $task->id,
                    'title' => $task->title,
                    'status' => $task->status->value,
                    'status_label' => $task->status->label(),
                    'status_color' => $task->status->color(),
                    'assignee' => $task->assignee ? [
                        'id' => $task->assignee->id,
                        'name' => $task->assignee->name,
                        'initials' => $task->assignee->initials,
                        'avatar' => $task->assignee->avatar,
                    ] : null,
                ])->values()->all()
                : null,
            'progress_percent' => ($tasksCount ?? 0) > 0
                ? (int) round(($completedTasksCount ?? 0) / $tasksCount * 100)
                : 0,
            'tasks' => $project->relationLoaded('tasks') && $request->user()?->can('tasks.view')
                ? TaskResource::collection($project->tasks)->resolve()
                : null,
            'can_update' => $project->can_update,
            'can_delete' => $project->can_delete,
            'can_manage_members' => $request->user()?->can('manageMembers', $this->resource) ?? false,
            'can_upload_files' => $request->user()?->can('uploadFiles', $this->resource) ?? false,
            'created_at' => $project->created_at?->toISOString(),
            'updated_at' => $project->updated_at?->toISOString(),
            'deleted_at' => $project->deleted_at?->toISOString(),
        ];
    }
}
