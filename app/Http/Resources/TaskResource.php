<?php

namespace App\Http\Resources;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Task $task */
        $task = $this->resource;

        $user = $request->user();
        $userId = $user?->id ?? 0;
        $isReviewStatus = $task->status === TaskStatus::REVIEW;
        $canReview = $user?->can('review', $task) ?? false;

        // Deteksi Developer pengirim aktivitas submitted_review terakhir.
        // Setelah submitForReview(), assignee_id sudah dipindahkan ke Reviewer,
        // jadi deteksi melalui activity_type 'submitted_review' agar Developer
        // pengirim tetap melihat Card Aksi Cepat dalam mode terkunci.
        $lastSubmittedReviewUserId = $task->relationLoaded('activities')
            ? $task->activities->where('activity_type', 'submitted_review')->sortByDesc('id')->first()?->user_id
            : $task->activities()->where('activity_type', 'submitted_review')->latest('id')->value('user_id');

        $isSubmittedDeveloper = $userId > 0 && (int) $lastSubmittedReviewUserId === $userId;

        return [
            'id' => $task->id,
            'project_id' => $task->project_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'status_color' => $task->status->color(),
            'review_status' => $task->review_status,
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            'priority_color' => $task->priority->color(),
            'assignee_id' => $task->assignee_id,
            'creator_id' => $task->creator_id,
            'start_date' => $task->start_date?->toISOString(),
            'due_date' => $task->due_date?->toISOString(),
            'completed_at' => $task->completed_at?->toISOString(),
            'assignee' => $task->relationLoaded('assignee') && $task->assignee
                ? UserResource::make($task->assignee)->resolve()
                : null,
            'creator' => $task->relationLoaded('creator')
                ? UserResource::make($task->creator)->resolve()
                : null,
            'project' => $task->relationLoaded('project') ? [
                'id' => $task->project->id,
                'name' => $task->project->name,
            ] : null,
            'can_update' => $task->can_update,
            'can_delete' => $task->can_delete,
            'can_restore' => $this->when(isset($task->can_restore), (bool) $task->can_restore),
            'can_force_delete' => $this->when(isset($task->can_force_delete), (bool) $task->can_force_delete),
            'can_review' => $user?->can('review', $task) ?? false,
            'can_start_work' => $task->assignee_id === $userId
                && ($user?->can('start', $task) ?? false),
            'can_submit_review' => $task->assignee_id === $userId
                && ($user?->can('submitReview', $task) ?? false),
            'is_review_locked' => ($task->assignee_id === $userId || $isSubmittedDeveloper)
                && $isReviewStatus
                && ! $canReview,
            'can_decide_review' => $user !== null
                && $isReviewStatus
                && $user->can('review', $task),
            'is_overdue' => $task->isOverdue(),
            'created_at' => $task->created_at?->toISOString(),
            'updated_at' => $task->updated_at?->toISOString(),
            'deleted_at' => $task->deleted_at?->toISOString(),
        ];
    }
}
