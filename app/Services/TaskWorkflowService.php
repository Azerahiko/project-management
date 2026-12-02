<?php

namespace App\Services;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskStatusChanged;
use App\Support\Roles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaskWorkflowService
{
    public function __construct(
        protected TaskActivityLogger $activityLogger,
        protected NotificationSender $notificationSender,
    ) {}

    /**
     * Create a new task in To Do status and record the creation activity.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTask(User $actor, array $data): Task
    {
        return DB::transaction(function () use ($actor, $data): Task {
            $task = Task::create(array_merge($data, [
                'creator_id' => $actor->id,
                'status' => TaskStatus::TODO,
                'review_status' => null,
                'completed_at' => null,
            ]));

            $this->activityLogger->record($task, 'task.created', $actor, null, $task->assignee_id, ['status_to' => TaskStatus::TODO->value]);

            if ($task->assignee_id !== null && $task->assignee_id !== $actor->id) {
                DB::afterCommit(function () use ($task): void {
                    $this->notificationSender->send($task->assignee, TaskAssigned::class, [
                        'task_id' => $task->id,
                        'task_title' => $task->title,
                        'project_id' => $task->project_id,
                        'project_name' => $task->project->name,
                        'action' => 'assigned',
                        'event_id' => Str::uuid()->toString(),
                    ]);
                });
            }

            return $task->load(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Start work on a To Do task assigned to the actor.
     */
    public function startWork(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== $actor->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Hanya assignee aktif yang dapat memulai pekerjaan.']);
            }

            if ($locked->status !== TaskStatus::TODO) {
                throw ValidationException::withMessages(['status' => 'Tugas hanya dapat dimulai dari status To Do.']);
            }

            $locked->update(['status' => TaskStatus::IN_PROGRESS]);

            $this->activityLogger->record($locked, 'started', $actor, $actor->id, $actor->id, ['status_from' => 'todo', 'status_to' => 'in_progress']);

            DB::afterCommit(function () use ($locked, $actor): void {
                $this->notifyStatusChanged($locked, $actor, 'todo', 'in_progress');
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Submit an In Progress task to the project reviewer for review.
     */
    public function submitForReview(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== $actor->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Hanya assignee aktif yang dapat mengirim tugas ke review.']);
            }

            if ($locked->status !== TaskStatus::IN_PROGRESS) {
                throw ValidationException::withMessages(['status' => 'Tugas hanya dapat dikirim ke review dari status In Progress.']);
            }

            $reviewer = $this->resolveProjectReviewer($locked);

            $fromId = $locked->assignee_id;

            $locked->update([
                'status' => TaskStatus::REVIEW,
                'review_status' => null,
                'assignee_id' => $reviewer->id,
                'completed_at' => null,
            ]);

            $this->activityLogger->record($locked, 'submitted_review', $actor, $fromId, $reviewer->id, ['status_from' => 'in_progress', 'status_to' => 'review']);

            DB::afterCommit(function () use ($locked, $reviewer): void {
                $this->notificationSender->send($reviewer, TaskStatusChanged::class, [
                    'task_id' => $locked->id,
                    'task_title' => $locked->title,
                    'project_id' => $locked->project_id,
                    'project_name' => $locked->project->name,
                    'old_status' => 'in_progress',
                    'new_status' => TaskStatus::REVIEW->value,
                    'status' => TaskStatus::REVIEW->value,
                    'review_status' => null,
                    'message' => 'Tugas dikirim untuk keputusan review Anda.',
                    'action' => 'status_changed',
                    'event_id' => Str::uuid()->toString(),
                ]);
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Approve a review task and mark it done.
     */
    public function approve(Task $task, User $actor, ?string $note = null): Task
    {
        return DB::transaction(function () use ($task, $actor, $note): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== $actor->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Hanya reviewer yang menanggapi tugas dapat menyetujui.']);
            }

            if ($locked->status !== TaskStatus::REVIEW) {
                throw ValidationException::withMessages(['status' => 'Tugas harus berada di status Review.']);
            }

            $developer = $this->resolvePreviousDeveloper($locked);

            $locked->markCompleted('approved');

            if ($note !== null && trim($note) !== '') {
                TaskComment::create([
                    'task_id' => $locked->id,
                    'user_id' => $actor->id,
                    'content' => $note,
                    'decision_type' => TaskComment::DECISION_APPROVED,
                ]);
            }

            $this->activityLogger->record($locked, 'approved', $actor, $actor->id, $developer?->id, ['decision' => 'approved', 'note' => $note]);

            DB::afterCommit(function () use ($locked, $developer): void {
                if ($developer) {
                    $this->notificationSender->send($developer, TaskStatusChanged::class, [
                        'task_id' => $locked->id,
                        'task_title' => $locked->title,
                        'project_id' => $locked->project_id,
                        'project_name' => $locked->project->name,
                        'old_status' => 'review',
                        'new_status' => TaskStatus::DONE->value,
                        'status' => TaskStatus::DONE->value,
                        'review_status' => 'approved',
                        'message' => 'Tugas Anda telah disetujui.',
                        'action' => 'status_changed',
                        'event_id' => Str::uuid()->toString(),
                    ]);
                }
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Request revision and hand the task back to the previous developer.
     */
    public function requestRevision(Task $task, User $actor, string $note): Task
    {
        return DB::transaction(function () use ($task, $actor, $note): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== $actor->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Hanya reviewer yang menanggapi tugas dapat meminta revisi.']);
            }

            if ($locked->status !== TaskStatus::REVIEW) {
                throw ValidationException::withMessages(['status' => 'Tugas harus berada di status Review.']);
            }

            if (trim($note) === '') {
                throw ValidationException::withMessages(['note' => 'Catatan revisi wajib diisi.']);
            }

            $developer = $this->resolvePreviousDeveloper($locked);
            if (! $developer) {
                throw ValidationException::withMessages(['assignee_id' => 'Developer sebelumnya tidak ditemukan.']);
            }

            $locked->update([
                'status' => TaskStatus::IN_PROGRESS,
                'review_status' => 'revision',
                'assignee_id' => $developer->id,
                'completed_at' => null,
            ]);

            TaskComment::create([
                'task_id' => $locked->id,
                'user_id' => $actor->id,
                'content' => $note,
                'decision_type' => TaskComment::DECISION_REVISION,
            ]);

            $this->activityLogger->record($locked, 'revision_requested', $actor, $actor->id, $developer->id, ['decision' => 'revision', 'note' => $note]);

            DB::afterCommit(function () use ($locked, $developer, $note): void {
                $this->notificationSender->send($developer, TaskStatusChanged::class, [
                    'task_id' => $locked->id,
                    'task_title' => $locked->title,
                    'project_id' => $locked->project_id,
                    'project_name' => $locked->project->name,
                    'old_status' => 'review',
                    'new_status' => TaskStatus::IN_PROGRESS->value,
                    'status' => TaskStatus::IN_PROGRESS->value,
                    'review_status' => 'revision',
                    'message' => 'Reviewer meminta revisi: '.$note,
                    'action' => 'status_changed',
                    'event_id' => Str::uuid()->toString(),
                ]);
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Reject a review task and return it to To Do.
     */
    public function reject(Task $task, User $actor, string $note): Task
    {
        return DB::transaction(function () use ($task, $actor, $note): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== $actor->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Hanya reviewer yang menanggapi tugas dapat menolak.']);
            }

            if ($locked->status !== TaskStatus::REVIEW) {
                throw ValidationException::withMessages(['status' => 'Tugas harus berada di status Review.']);
            }

            if (trim($note) === '') {
                throw ValidationException::withMessages(['note' => 'Catatan penolakan wajib diisi.']);
            }

            $developer = $this->resolvePreviousDeveloper($locked);
            if (! $developer) {
                throw ValidationException::withMessages(['assignee_id' => 'Developer sebelumnya tidak ditemukan.']);
            }

            $locked->update([
                'status' => TaskStatus::TODO,
                'review_status' => 'rejected',
                'assignee_id' => $developer->id,
                'completed_at' => null,
            ]);

            TaskComment::create([
                'task_id' => $locked->id,
                'user_id' => $actor->id,
                'content' => $note,
                'decision_type' => TaskComment::DECISION_REJECTED,
            ]);

            $this->activityLogger->record($locked, 'rejected', $actor, $actor->id, $developer->id, ['decision' => 'rejected', 'note' => $note]);

            DB::afterCommit(function () use ($locked, $developer, $note): void {
                $this->notificationSender->send($developer, TaskStatusChanged::class, [
                    'task_id' => $locked->id,
                    'task_title' => $locked->title,
                    'project_id' => $locked->project_id,
                    'project_name' => $locked->project->name,
                    'old_status' => 'review',
                    'new_status' => TaskStatus::TODO->value,
                    'status' => TaskStatus::TODO->value,
                    'review_status' => 'rejected',
                    'message' => 'Tugas ditolak reviewer: '.$note,
                    'action' => 'status_changed',
                    'event_id' => Str::uuid()->toString(),
                ]);
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Reassign a task to another project developer.
     */
    public function reassign(Task $task, User $actor, ?int $assigneeId): Task
    {
        return DB::transaction(function () use ($task, $actor, $assigneeId): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if (in_array($locked->status, [TaskStatus::REVIEW, TaskStatus::DONE], true)) {
                throw ValidationException::withMessages(['assignee_id' => 'Tugas yang sedang direview atau selesai tidak dapat diubah penugasannya.']);
            }

            $fromId = $locked->assignee_id;

            if ($assigneeId !== null) {
                $member = $locked->project->projectMembers()
                    ->where('user_id', $assigneeId)
                    ->where('project_role', ProjectRole::DEVELOPER)
                    ->whereHas('user', fn ($q) => $q->where('is_active', true)->role(Roles::DEVELOPER))
                    ->first();

                if (! $member) {
                    throw ValidationException::withMessages(['assignee_id' => 'Assignee harus anggota proyek dengan peran Developer dan role global developer.']);
                }
            }

            $locked->update(['assignee_id' => $assigneeId]);

            $this->activityLogger->record($locked, 'task.reassigned', $actor, $fromId, $assigneeId, ['from_assignee_id' => $fromId, 'to_assignee_id' => $assigneeId]);

            DB::afterCommit(function () use ($locked, $actor, $assigneeId): void {
                if ($assigneeId !== null && $assigneeId !== $actor->id) {
                    $this->notificationSender->send($locked->assignee, TaskAssigned::class, [
                        'task_id' => $locked->id,
                        'task_title' => $locked->title,
                        'project_id' => $locked->project_id,
                        'project_name' => $locked->project->name,
                        'action' => 'assigned',
                        'event_id' => Str::uuid()->toString(),
                    ]);
                }
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Manager/admin override of a task status.
     */
    public function managerUpdateStatus(Task $task, User $actor, TaskStatus $status): Task
    {
        return DB::transaction(function () use ($task, $actor, $status): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->status === $status) {
                return $locked->fresh(['project', 'assignee', 'creator']);
            }

            $oldStatus = $locked->status->value;

            match ($status) {
                TaskStatus::REVIEW => $locked->update([
                    'status' => TaskStatus::REVIEW,
                    'review_status' => null,
                    'assignee_id' => $this->resolveProjectReviewer($locked)->id,
                    'completed_at' => null,
                ]),
                TaskStatus::DONE => $locked->markCompleted('approved'),
                default => $locked->update([
                    'status' => $status,
                    'completed_at' => null,
                ]),
            };

            $this->activityLogger->record($locked, 'status_changed', $actor, null, null, ['status_from' => $oldStatus, 'status_to' => $status->value]);

            DB::afterCommit(function () use ($locked, $actor, $oldStatus, $status): void {
                $this->notifyStatusChanged($locked, $actor, $oldStatus, $status->value);
            });

            return $locked->fresh(['project', 'assignee', 'creator']);
        });
    }

    /**
     * Resolve the active project reviewer based on project_role.
     *
     * @throws ValidationException
     */
    public function resolveProjectReviewer(Task $task): User
    {
        $member = $task->project->projectMembers()
            ->with('user')
            ->where('project_role', ProjectRole::REVIEWER)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->orderBy('id')
            ->first();

        if (! $member?->user) {
            throw ValidationException::withMessages(['assignee_id' => 'Proyek belum memiliki reviewer aktif. Tambahkan reviewer proyek terlebih dahulu.']);
        }

        return $member->user;
    }

    /**
     * Resolve the previous developer from the latest submitted_review activity.
     */
    public function resolvePreviousDeveloper(Task $task): ?User
    {
        $activity = $task->activities()->where('activity_type', 'submitted_review')->latest('id')->first();

        if (! $activity) {
            return null;
        }

        return User::withTrashed()->find($activity->user_id);
    }

    private function notifyStatusChanged(Task $task, User $actor, string $oldStatus, string $newStatus): void
    {
        $recipients = $this->statusChangeRecipients($task, $actor);

        if ($recipients->isEmpty()) {
            return;
        }

        $eventId = Str::uuid()->toString();

        $this->notificationSender->sendMany($recipients, TaskStatusChanged::class, [
            'task_id' => $task->id,
            'task_title' => $task->title,
            'project_id' => $task->project_id,
            'project_name' => $task->project->name,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'status' => $newStatus,
            'review_status' => $task->review_status,
            'message' => "{$task->title} status diubah dari {$oldStatus} ke {$newStatus}.",
            'action' => 'status_changed',
            'event_id' => $eventId,
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function statusChangeRecipients(Task $task, User $actor): Collection
    {
        $recipients = collect();

        // Assignee
        if ($task->assignee_id && $task->assignee_id !== $actor->id) {
            $recipients->push($task->assignee);
        }

        // Creator
        if ($task->creator_id !== $actor->id && $task->creator_id !== ($task->assignee_id ?? 0)) {
            $recipients->push($task->creator);
        }

        // Project owners & managers (excluding actor, assignee, creator)
        $projectMembers = $task->project->members()
            ->wherePivotIn('role', ['owner', 'manager'])
            ->where('users.id', '!=', $actor->id)
            ->where('users.id', '!=', $task->assignee_id ?? 0)
            ->where('users.id', '!=', $task->creator_id)
            ->get();

        $recipients = $recipients->merge($projectMembers);

        return $recipients->unique('id');
    }

    /**
     * Transition a task to review status and auto-assign a project reviewer.
     *
     * @return array{reviewer: User|null, originalStatus: string, originalAssignee: int|null}
     */
    public function startReview(Task $task, User $actor): array
    {
        $originalStatus = $task->status->value;
        $originalAssignee = $task->assignee_id;

        $reviewer = $this->resolveProjectReviewer($task);

        $changes = [
            'status' => TaskStatus::REVIEW->value,
            'review_status' => null,
        ];

        if ($task->assignee_id !== $reviewer->id) {
            $changes['assignee_id'] = $reviewer->id;
        }

        $task->update($changes);

        $activities = [
            ['task.updated', 'status', $originalStatus, TaskStatus::REVIEW->value],
            ['task.updated', 'review_status', null, null],
        ];

        if (isset($changes['assignee_id']) && $changes['assignee_id'] !== $originalAssignee) {
            $activities[] = ['task.updated', 'assignee_id', $originalAssignee, $changes['assignee_id']];
        }

        $this->activityLogger->logMultiple($task, $activities, $actor);

        if ($reviewer->id !== $actor->id) {
            $eventId = Str::uuid()->toString();
            DB::afterCommit(function () use ($task, $reviewer, $originalStatus, $eventId): void {
                $task->loadMissing('project');
                $this->notificationSender->send($reviewer, TaskStatusChanged::class, [
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'project_id' => $task->project_id,
                    'project_name' => $task->project->name,
                    'old_status' => $originalStatus,
                    'new_status' => TaskStatus::REVIEW->value,
                    'action' => 'status_changed',
                    'event_id' => $eventId,
                ]);
            });
        }

        return [
            'reviewer' => $reviewer,
            'originalStatus' => $originalStatus,
            'originalAssignee' => $originalAssignee,
        ];
    }

    /**
     * Record the reviewer's decision for a task awaiting review.
     *
     * @return array{developer: User|null, originalStatus: string, newStatus: string}
     */
    public function submitReview(Task $task, User $actor, string $decision, ?string $note): array
    {
        $originalStatus = $task->status->value;
        $developer = $decision === TaskComment::DECISION_APPROVED ? null : $this->resolveHandoffDeveloper($task);

        $changes = ['review_status' => $decision];

        if ($decision === TaskComment::DECISION_APPROVED) {
            $changes['status'] = TaskStatus::DONE->value;
            $changes['completed_at'] = now();
        } else {
            $changes['status'] = $decision === TaskComment::DECISION_REVISION
                ? TaskStatus::IN_PROGRESS->value
                : TaskStatus::TODO->value;
            $changes['completed_at'] = null;

            if ($developer) {
                $changes['assignee_id'] = $developer->id;
            }
        }

        DB::transaction(function () use ($task, $changes, $note, $actor, $decision): void {
            $task->update($changes);

            if ($note) {
                TaskComment::create([
                    'task_id' => $task->id,
                    'user_id' => $actor->id,
                    'content' => $note,
                    'decision_type' => $decision,
                ]);
            }
        });

        $this->activityLogger->logMultiple($task, [
            ['task.updated', 'review_status', null, $decision],
            ['task.updated', 'status', $originalStatus, $changes['status']],
        ], $actor);

        if ($developer) {
            $eventId = Str::uuid()->toString();
            DB::afterCommit(function () use ($task, $developer, $originalStatus, $changes, $eventId): void {
                $task->loadMissing('project');
                $this->notificationSender->send($developer, TaskStatusChanged::class, [
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'project_id' => $task->project_id,
                    'project_name' => $task->project->name,
                    'old_status' => $originalStatus,
                    'new_status' => $changes['status'],
                    'action' => 'status_changed',
                    'event_id' => $eventId,
                ]);
            });
        }

        return [
            'developer' => $developer,
            'originalStatus' => $originalStatus,
            'newStatus' => $changes['status'],
        ];
    }

    /**
     * Resolve the developer a revision/rejection is handed back to.
     */
    private function resolveHandoffDeveloper(Task $task): ?User
    {
        $activities = $task->activities()
            ->where('field', 'assignee_id')
            ->latest('id')
            ->get();

        foreach ($activities as $activity) {
            foreach ([$activity->old_value, $activity->new_value] as $val) {
                if ($val) {
                    $dev = User::find((int) $val);
                    if ($dev?->hasRole(Roles::DEVELOPER) && $task->project->hasMember($dev)) {
                        return $dev;
                    }
                }
            }
        }

        return $task->project->members()
            ->whereHas('roles', fn ($query) => $query->where('name', Roles::DEVELOPER))
            ->first();
    }
}
