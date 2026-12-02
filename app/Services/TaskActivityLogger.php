<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TaskActivityLogger
{
    /**
     * Log an activity after the current transaction commits.
     * If no transaction is active, logs immediately.
     */
    public function log(Task $task, string $type, ?string $field, mixed $oldValue, mixed $newValue, ?User $user = null): void
    {
        if ($oldValue === $newValue) {
            return;
        }

        $description = $this->buildDescription($type, $field, $oldValue, $newValue, $user);

        $callback = function () use ($task, $type, $field, $oldValue, $newValue, $user, $description): void {
            TaskActivity::create([
                'task_id' => $task->id,
                'user_id' => $user?->id,
                'activity_type' => $type,
                'field' => $field,
                'old_value' => is_scalar($oldValue) ? (string) $oldValue : null,
                'new_value' => is_scalar($newValue) ? (string) $newValue : null,
                'description' => $description,
            ]);
        };

        // Use afterCommit so activity is only logged if the main transaction commits successfully.
        // If no transaction is active, DB::afterCommit still executes the callback.
        DB::afterCommit($callback);
    }

    /**
     * Log multiple activities after commit.
     *
     * @param  array<int, array{0: string, 1: string|null, 2: mixed, 3: mixed}>  $activities
     */
    public function logMultiple(Task $task, array $activities, ?User $user = null): void
    {
        $callbacks = [];

        foreach ($activities as [$type, $field, $oldValue, $newValue]) {
            if ($oldValue === $newValue) {
                continue;
            }

            $description = $this->buildDescription($type, $field, $oldValue, $newValue, $user);

            $callbacks[] = function () use ($task, $type, $field, $oldValue, $newValue, $user, $description): void {
                TaskActivity::create([
                    'task_id' => $task->id,
                    'user_id' => $user?->id,
                    'activity_type' => $type,
                    'field' => $field,
                    'old_value' => is_scalar($oldValue) ? (string) $oldValue : null,
                    'new_value' => is_scalar($newValue) ? (string) $newValue : null,
                    'description' => $description,
                ]);
            };
        }

        if ($callbacks === []) {
            return;
        }

        DB::afterCommit(function () use ($callbacks): void {
            foreach ($callbacks as $callback) {
                $callback();
            }
        });
    }

    /**
     * Record a workflow activity synchronously so it rolls back together with
     * the enclosing service transaction.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Task $task,
        string $action,
        ?User $actor = null,
        ?int $fromAssigneeId = null,
        ?int $toAssigneeId = null,
        array $metadata = [],
        ?string $description = null
    ): TaskActivity {
        return TaskActivity::create([
            'task_id' => $task->id,
            'user_id' => $actor?->id,
            'activity_type' => $action,
            'from_assignee_id' => $fromAssigneeId,
            'to_assignee_id' => $toAssigneeId,
            'metadata' => $metadata,
            'description' => $description ?? $this->defaultWorkflowDescription($action, $actor, $metadata),
        ]);
    }

    /**
     * Build a human-readable description for the activity.
     */
    private function buildDescription(string $type, ?string $field, mixed $oldValue, mixed $newValue, ?User $user): string
    {
        $userName = $user->name ?? 'Sistem';

        $descriptions = [
            'task.created' => "{$userName} membuat tugas baru.",
            'task.updated' => "{$userName} memperbarui {$field} tugas.",
            'task.deleted' => "{$userName} menghapus tugas.",
            'comment.created' => "{$userName} menambahkan komentar.",
            'comment.updated' => "{$userName} mengedit komentar.",
            'comment.deleted' => "{$userName} menghapus komentar.",
        ];

        $base = $descriptions[$type] ?? "{$userName} melakukan aktivitas {$type}.";

        if ($field && ($oldValue !== null || $newValue !== null)) {
            if ($field === 'status') {
                $oldValue = TaskStatus::tryFrom((string) $oldValue)?->label() ?? $oldValue;
                $newValue = TaskStatus::tryFrom((string) $newValue)?->label() ?? $newValue;
            }

            if ($field === 'review_status') {
                $oldStr = match ((string) $oldValue) {
                    'approved' => 'Disetujui',
                    'revision' => 'Perlu Revisi',
                    'rejected' => 'Ditolak',
                    default => (string) $oldValue,
                };
                $newStr = match ((string) $newValue) {
                    'approved' => 'Disetujui',
                    'revision' => 'Perlu Revisi',
                    'rejected' => 'Ditolak',
                    default => (string) $newValue,
                };
            } else {
                $oldStr = $this->toDisplayString($oldValue);
                $newStr = $this->toDisplayString($newValue);
            }

            return "{$base} ({$field}: {$oldStr} → {$newStr})";
        }

        return $base;
    }

    private function toDisplayString(mixed $value): string
    {
        if ($value === null) {
            return 'kosong';
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof Carbon) {
            return $value->toISOString();
        }

        return (string) $value;
    }

    /**
     * Default description for workflow actions.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function defaultWorkflowDescription(string $action, ?User $actor, array $metadata): string
    {
        $name = $actor?->name ?? 'Sistem';

        return match ($action) {
            'task.created' => "{$name} membuat tugas baru.",
            'started' => "{$name} mulai mengerjakan tugas.",
            'submitted_review' => "{$name} mengirim tugas untuk direview.",
            'approved' => "{$name} menyetujui tugas.",
            'revision_requested' => "{$name} meminta revisi tugas.",
            'rejected' => "{$name} menolak tugas.",
            'status_changed' => "{$name} mengubah status tugas menjadi {$metadata['status_to']}.",
            default => "{$name} melakukan aktivitas {$action}.",
        };
    }
}
