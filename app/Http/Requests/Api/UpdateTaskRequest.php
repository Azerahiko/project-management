<?php

namespace App\Http\Requests\Api;

use App\Enums\ProjectRole;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $task = $this->route('task');

        // Use the gate to check update permission - policy handles role-based checks
        return $this->user()?->can('update', $task) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $task = $this->route('task');

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', 'string', Rule::in(array_column(TaskStatus::options(), 'value'))],
            'priority' => ['sometimes', 'required', 'string', Rule::in(array_column(TaskPriority::options(), 'value'))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Intentionally empty: no auto-status derivation on update.
    }

    /**
     * Get the validator instance for the request.
     *
     * @return Validator
     */
    protected function getValidatorInstance()
    {
        $validator = parent::getValidatorInstance();

        $validator->after(function ($validator) {
            $task = $this->route('task');
            $user = $this->user();

            if (! $task instanceof Task || ! $user) {
                return;
            }

            $isManagerial = $user->hasRole('administrator') || $user->hasRole(Roles::PROJECT_MANAGER);

            // Assignee must be a project developer with global developer role;
            // reject changes when the task is in REVIEW or DONE.
            if ($this->filled('assignee_id')) {
                $newAssigneeId = $this->integer('assignee_id');

                if (in_array($task->status->value, [TaskStatus::REVIEW->value, TaskStatus::DONE->value], true)) {
                    $validator->errors()->add('assignee_id', 'Tidak dapat mengubah assignee pada tugas yang sedang direview atau selesai.');
                }

                $project = $task->project;
                $member = $project?->projectMembers()
                    ->where('user_id', $newAssigneeId)
                    ->where('project_role', ProjectRole::DEVELOPER)
                    ->whereHas('user', fn ($q) => $q->where('is_active', true)->role(Roles::DEVELOPER))
                    ->first();

                if ($project && ! $member) {
                    $validator->errors()->add('assignee_id', 'Assignee harus anggota proyek dengan peran Developer.');
                }
            }

            // Developer (non-managerial) restrictions.
            if (! $isManagerial && $user->hasRole(Roles::DEVELOPER)) {
                // Lock assignee to self.
                if ($this->filled('assignee_id') && $this->integer('assignee_id') !== $user->id) {
                    $validator->errors()->add('assignee_id', 'Developer hanya dapat menugaskan tugas pada diri sendiri.');
                }

                // Block metadata changes.
                $forbiddenFields = ['title', 'description', 'priority', 'start_date', 'due_date', 'assignee_id', 'project_id'];
                foreach (array_keys($this->all()) as $field) {
                    if (in_array($field, $forbiddenFields)) {
                        $validator->errors()->add($field, "Developer tidak dapat memperbarui '{$field}'.");
                    }
                }

                // Limit status transitions: todo -> in_progress, in_progress -> review.
                if ($this->has('status')) {
                    $currentStatus = $task->status->value;
                    $newStatus = $this->input('status');
                    $allowed = [
                        TaskStatus::TODO->value => [TaskStatus::IN_PROGRESS->value],
                        TaskStatus::IN_PROGRESS->value => [TaskStatus::REVIEW->value],
                    ];
                    $allowedTransitions = $allowed[$currentStatus] ?? [];
                    if (! in_array($newStatus, $allowedTransitions, true)) {
                        $validator->errors()->add('status', 'Developer hanya dapat mengubah status dari To Do ke In Progress atau dari In Progress ke Review.');
                    }
                }
            }
        });

        return $validator;
    }
}
