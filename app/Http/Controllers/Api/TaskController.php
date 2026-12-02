<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReviewTaskRequest;
use App\Http\Requests\Api\StoreTaskRequest;
use App\Http\Requests\Api\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\NotificationSender;
use App\Services\TaskActivityLogger;
use App\Services\TaskWorkflowService;
use App\Support\Pagination;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class TaskController extends Controller
{
    public function __construct(
        protected TaskActivityLogger $activityLogger,
        protected NotificationSender $notificationSender,
        protected TaskWorkflowService $workflow,
    ) {}

    /**
     * Display a paginated listing of tasks.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Task::class);

        $tasks = Task::query()
            ->with(['project', 'assignee', 'creator'])
            ->accessibleBy($request->user())
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $query->search($request->string('search')->toString());
            })
            ->when($request->string('status')->isNotEmpty(), function ($query) use ($request) {
                $query->status($request->string('status')->toString());
            })
            ->when($request->string('priority')->isNotEmpty(), function ($query) use ($request) {
                $query->priority($request->string('priority')->toString());
            })
            ->when($request->has('assignee_id'), function ($query) use ($request) {
                $query->assignee($request->integer('assignee_id'));
            })
            ->when($request->has('project_id'), function ($query) use ($request) {
                $query->project($request->integer('project_id'));
            })
            ->when($request->string('sort_by')->isNotEmpty(), function ($query) use ($request) {
                $query->sort(
                    $request->string('sort_by')->toString(),
                    $request->string('sort_direction')->toString() === 'desc' ? 'desc' : 'asc'
                );
            }, fn ($query) => $query->latest())
            ->paginate(Pagination::perPage($request))
            ->withQueryString();

        // Add authorization flags to each task
        $tasks->getCollection()->transform(function ($task) use ($request) {
            $task->can_update = $request->user()?->can('update', $task) ?? false;
            $task->can_delete = $request->user()?->can('delete', $task) ?? false;
            $task->can_restore = $request->user()?->can('restore', $task) ?? false;
            $task->can_force_delete = $request->user()?->can('forceDelete', $task) ?? false;

            return $task;
        });

        return TaskResource::collection($tasks);
    }

    /**
     * Store a newly created task.
     */
    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->workflow->createTask($request->user(), $request->validated());

        return TaskResource::make($task)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified task.
     */
    public function show(Request $request, Task $task): TaskResource
    {
        $this->authorize('view', $task);

        $task->load(['project', 'assignee', 'creator']);
        $task->can_update = $request->user()?->can('update', $task) ?? false;
        $task->can_review = $request->user()?->can('review', $task) ?? false;
        $task->can_delete = $request->user()?->can('delete', $task) ?? false;
        $task->can_restore = $request->user()?->can('restore', $task) ?? false;
        $task->can_force_delete = $request->user()?->can('forceDelete', $task) ?? false;

        return TaskResource::make($task);
    }

    /**
     * Update the specified task.
     */
    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $this->authorize('update', $task);

        $validated = $request->validated();

        $newStatus = $validated['status'] ?? null;
        $assigneeProvided = array_key_exists('assignee_id', $validated);
        $newAssignee = $validated['assignee_id'] ?? null;

        // Metadata field changes inside a transaction, logged via TaskActivityLogger.
        $metadataFields = ['title', 'description', 'priority', 'start_date', 'due_date'];
        $metadataChanges = array_intersect_key($validated, array_flip($metadataFields));

        if ($metadataChanges !== []) {
            $originals = [];
            foreach ($metadataChanges as $field => $newValue) {
                $originals[$field] = $task->getOriginal($field);
            }

            DB::transaction(function () use ($task, $metadataChanges, $originals, $request) {
                $task->update($metadataChanges);

                $activities = [];
                foreach ($metadataChanges as $field => $newValue) {
                    $oldValue = $originals[$field] ?? null;
                    if ($oldValue !== $newValue) {
                        $activities[] = ['task.updated', $field, $oldValue, $newValue];
                    }
                }

                if ($activities !== []) {
                    $this->activityLogger->logMultiple($task, $activities, $request->user());
                }
            });
        }

        // Reassignment delegated to the workflow service.
        if ($assigneeProvided && $newAssignee !== $task->assignee_id) {
            $task = $this->workflow->reassign($task, $request->user(), $newAssignee);
        }

        // Always reload before evaluating a status transition.
        $task = $task->fresh();

        if ($newStatus !== null && $newStatus !== $task->status->value) {
            $isManagerial = $request->user()->hasRole('administrator')
                || $request->user()->hasRole(Roles::PROJECT_MANAGER);

            if (! $isManagerial && $request->user()->hasRole(Roles::DEVELOPER)) {
                if ($newStatus === TaskStatus::IN_PROGRESS->value) {
                    $task = $this->workflow->startWork($task, $request->user());
                } elseif ($newStatus === TaskStatus::REVIEW->value) {
                    $task = $this->workflow->submitForReview($task, $request->user());
                }
            } else {
                $task = $this->workflow->managerUpdateStatus($task, $request->user(), TaskStatus::from($newStatus));
            }
        }

        return TaskResource::make($task->load(['project', 'assignee', 'creator']));
    }

    /**
     * Record the reviewer's decision for a task awaiting review.
     */
    public function review(ReviewTaskRequest $request, Task $task): TaskResource
    {
        $this->authorize('review', $task);

        $data = $request->validated();
        $decision = (string) $data['decision'];
        $note = $data['note'] ?? null;

        return match ($decision) {
            'approved' => TaskResource::make($this->workflow->approve($task, $request->user(), $note)),
            'revision' => TaskResource::make($this->workflow->requestRevision($task, $request->user(), $note)),
            'rejected' => TaskResource::make($this->workflow->reject($task, $request->user(), $note)),
            default => TaskResource::make($task),
        };
    }

    /**
     * Start work on a To Do task assigned to the actor.
     */
    public function start(Request $request, Task $task): TaskResource
    {
        $this->authorize('start', $task);

        $task = $this->workflow->startWork($task, $request->user());

        return TaskResource::make($task->load(['project', 'assignee', 'creator']));
    }

    /**
     * Submit an In Progress task to the project reviewer for review.
     */
    public function submitReview(Request $request, Task $task): TaskResource
    {
        $this->authorize('submitReview', $task);

        $task = $this->workflow->submitForReview($task, $request->user());

        return TaskResource::make($task->load(['project', 'assignee', 'creator']));
    }

    /**
     * Remove the specified task.
     */
    public function destroy(Request $request, Task $task): JsonResponse
    {
        $this->authorize('delete', $task);

        DB::transaction(function () use ($task, $request): void {
            $this->activityLogger->log(
                $task,
                'task.deleted',
                null,
                null,
                $task->title,
                $request->user()
            );

            $task->delete();
        });

        return response()->json(status: 204);
    }

    /**
     * Get available assignees for a project (project members).
     */
    public function assignees(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        $members = $project->projectMembers()
            ->with('user')
            ->where('project_role', ProjectRole::DEVELOPER)
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->role(Roles::DEVELOPER))
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $members->map(function ($member) {
                $user = $member->user;

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar' => $user->avatar,
                    'initials' => $user->initials,
                    'roles' => $user->roles->pluck('name')->values()->all(),
                    'project_role' => $member->project_role?->value,
                    'project_role_label' => $member->project_role?->label(),
                    'specialization' => $member->specialization?->value,
                    'specialization_label' => $member->specialization?->label(),
                    'label' => "{$user->name} — ".($member->specialization?->label() ?? 'Developer'),
                ];
            }),
        ]);
    }

    /**
     * List soft-deleted tasks.
     *
     * Supports workspace scope (/tasks/trashed) and project scope (/projects/{project}/tasks/trashed).
     * Ensures user only sees trashed tasks from projects/workspaces they belong to.
     */
    public function trashed(Request $request, ?Project $project = null): AnonymousResourceCollection
    {
        $perPage = Pagination::perPage($request, 15, 100);

        $tasks = Task::onlyTrashed()
            ->with(['project', 'assignee', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->search($request->string('search')->toString());
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->status($request->string('status')->toString());
            })
            ->when($request->filled('priority'), function ($query) use ($request) {
                $query->priority($request->string('priority')->toString());
            })
            ->when($request->filled('assignee_id'), function ($query) use ($request) {
                $query->assignee($request->integer('assignee_id'));
            })
            ->when($request->filled('project_id'), function ($query) use ($request) {
                $query->project($request->integer('project_id'));
            })
            ->when($request->filled('sort_by'), function ($query) use ($request) {
                $query->sort(
                    $request->string('sort_by')->toString(),
                    $request->string('sort_direction')->toString() === 'desc' ? 'desc' : 'asc'
                );
            }, fn ($query) => $query->latest('deleted_at'))
            ->accessibleBy($request->user())
            ->paginate($perPage)
            ->withQueryString();

        $tasks->getCollection()->transform(function ($task) use ($request) {
            $task->can_update = $request->user()?->can('update', $task) ?? false;
            $task->can_delete = $request->user()?->can('delete', $task) ?? false;
            $task->can_restore = $request->user()?->can('restore', $task) ?? false;
            $task->can_force_delete = $request->user()?->can('forceDelete', $task) ?? false;

            return $task;
        });

        return TaskResource::collection($tasks);
    }

    /**
     * Restore a soft-deleted task.
     */
    public function restore(Request $request, Task $task): JsonResponse
    {
        $this->authorize('restore', $task);

        // Prevent restoring tasks into trashed projects
        $parentProject = $task->project()->withTrashed()->first();
        if ($parentProject?->trashed()) {
            return response()->json([
                'message' => 'Tidak dapat memulihkan tugas karena proyek induknya masih berada di sampah.',
            ], 422);
        }

        $task->restore();

        return response()->json(['message' => 'Tugas berhasil dipulihkan.']);
    }

    /**
     * Permanently force-delete a soft-deleted task.
     */
    public function forceDelete(Request $request, Task $task): JsonResponse
    {
        $this->authorize('forceDelete', $task);

        DB::transaction(function () use ($task): void {
            $task->forceDelete();
        });

        return response()->json(status: 204);
    }
}
