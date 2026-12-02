<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProjectMemberRequest;
use App\Http\Requests\Api\StoreProjectRequest;
use App\Http\Requests\Api\UpdateProjectRequest;
use App\Http\Resources\ProjectMemberResource;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\ProjectActivity;
use App\Models\ProjectMember;
use App\Models\User;
use App\Notifications\ProjectMemberAdded;
use App\Notifications\ProjectOwnershipTransferred;
use App\Services\NotificationSender;
use App\Support\Pagination;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    public function __construct(
        protected NotificationSender $notificationSender,
    ) {}

    /**
     * Display a paginated listing of projects.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Project::class);

        $projects = Project::query()
            ->with(['owner', 'projectMembers.user', 'activeTasks.assignee:id,name,avatar'])
            ->withCount([
                'members',
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE),
            ])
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
            ->when($request->has('owner_id'), function ($query) use ($request) {
                $query->owner($request->integer('owner_id'));
            })
            ->when($request->string('sort_by')->isNotEmpty(), function ($query) use ($request) {
                $sortBy = $request->string('sort_by')->toString();
                $direction = $request->string('sort_direction')->toString() === 'desc' ? 'desc' : 'asc';

                $allowedSorts = ['name', 'status', 'priority', 'start_date', 'end_date', 'created_at'];
                $query->orderBy(in_array($sortBy, $allowedSorts, true) ? $sortBy : 'created_at', $direction);
            }, fn ($query) => $query->latest())
            ->paginate(Pagination::perPage($request))
            ->withQueryString();

        // Add authorization flags to each project
        $projects->getCollection()->transform(function ($project) use ($request) {
            $project->can_update = $request->user()?->can('update', $project) ?? false;
            $project->can_delete = $request->user()?->can('delete', $project) ?? false;
            $project->can_manage_members = $request->user()?->can('manageMembers', $project) ?? false;

            return $project;
        });

        return ProjectResource::collection($projects);
    }

    /**
     * Store a newly created project.
     */
    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = DB::transaction(function () use ($request) {
            $data = $request->validated();

            // The creator always owns the project; ignore any client-supplied owner.
            $data['owner_id'] = $request->user()->id;

            $project = Project::create($data);

            // Add owner as project developer with OWNER role
            ProjectMember::create([
                'project_id' => $project->id,
                'user_id' => $data['owner_id'],
                'role' => ProjectRole::OWNER,
                'joined_at' => now(),
            ]);

            // Add clients as project members with CLIENT role
            $addedClients = [];
            if (isset($data['client_ids']) && is_array($data['client_ids'])) {
                foreach ($data['client_ids'] as $clientId) {
                    $client = User::find($clientId);
                    if ($client instanceof User && $client->hasRole('client')) {
                        ProjectMember::create([
                            'project_id' => $project->id,
                            'user_id' => $clientId,
                            'role' => ProjectRole::CLIENT,
                            'joined_at' => now(),
                        ]);
                        $addedClients[] = $client;
                    }
                }
            }

            // Add reviewer as project member with REVIEWER role if provided
            if (! empty($data['reviewer_id'])) {
                $reviewer = User::find($data['reviewer_id']);
                if ($reviewer instanceof User && $reviewer->hasRole('reviewer')) {
                    ProjectMember::create([
                        'project_id' => $project->id,
                        'user_id' => $reviewer->id,
                        'role' => ProjectRole::REVIEWER,
                        'joined_at' => now(),
                    ]);
                }
            }

            // Send ProjectMemberAdded notification to assigned clients
            if ($addedClients !== []) {
                $creator = $request->user();
                DB::afterCommit(function () use ($project, $addedClients, $creator) {
                    foreach ($addedClients as $client) {
                        if ($client->id !== $creator->id) {
                            $this->notificationSender->send($client, ProjectMemberAdded::class, [
                                'project_id' => $project->id,
                                'project_name' => $project->name,
                                'role' => ProjectRole::CLIENT->value,
                                'added_by_name' => $creator->name,
                                'action' => 'project_member_added',
                            ]);
                        }
                    }
                });
            }

            return $project->load(['owner', 'projectMembers.user']);
        });

        return ProjectResource::make($project)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified project.
     */
    public function show(Request $request, Project $project): ProjectResource
    {
        $this->authorize('view', $project);

        $project->load(['owner', 'projectMembers.user', 'activeTasks.assignee:id,name,avatar']);
        $project->loadCount([
            'tasks',
            'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE),
        ]);
        $project->can_update = $request->user()?->can('update', $project) ?? false;
        $project->can_delete = $request->user()?->can('delete', $project) ?? false;
        $project->can_manage_members = $request->user()?->can('manageMembers', $project) ?? false;

        return ProjectResource::make($project);
    }

    /**
     * Update the specified project.
     */
    public function update(UpdateProjectRequest $request, Project $project): ProjectResource
    {
        $this->authorize('update', $project);

        $data = $request->validated();
        $previousOwnerId = $project->owner_id;
        $newOwnerId = isset($data['owner_id']) ? (int) $data['owner_id'] : $previousOwnerId;
        $ownerChanged = $newOwnerId !== $previousOwnerId;

        // Only the current owner or an administrator may transfer ownership.
        if ($ownerChanged
            && ! $request->user()->hasRole('administrator')
            && $project->owner_id !== $request->user()->id) {
            abort(403, 'Hanya pemilik proyek atau administrator yang dapat mengubah pemilik proyek.');
        }

        // Validate new owner is a developer of the project (or admin)
        if ($ownerChanged) {
            $newOwner = User::findOrFail($newOwnerId);
            if (! $newOwner->is_active) {
                abort(422, 'Pengguna yang dipilih tidak aktif.');
            }
            if (! $project->hasMember($newOwner) && ! $newOwner->hasRole('administrator')) {
                abort(422, 'Pemilik baru harus menjadi anggota proyek.');
            }
        }

        DB::transaction(function () use ($project, $data, $newOwnerId, $previousOwnerId, $ownerChanged, $request) {
            $project->fill($data);
            $project->save();

            if ($ownerChanged) {
                $this->syncProjectOwner($project, $newOwnerId, $previousOwnerId, $request->user());
            }

            // Sync client_ids: remove clients not in new list, add new clients
            if (isset($data['client_ids']) && is_array($data['client_ids'])) {
                $project->projectMembers()->whereNotIn('user_id', $data['client_ids'])
                    ->whereHas('user', fn ($q) => $q->whereHas('roles', function ($r) {
                        $r->where('name', 'client');
                    }))
                    ->delete();

                // Batch-load all clients in a single query to avoid N+1
                $clients = User::whereIn('id', $data['client_ids'])
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                foreach ($data['client_ids'] as $clientId) {
                    $client = $clients[$clientId] ?? null;
                    if ($client instanceof User && ! $project->projectMembers()
                        ->where('user_id', $clientId)
                        ->exists()) {
                        ProjectMember::create([
                            'project_id' => $project->id,
                            'user_id' => $clientId,
                            'role' => ProjectRole::CLIENT,
                        ]);
                    }
                }
            }

            // Sync reviewer_id if present in payload
            if (array_key_exists('reviewer_id', $data)) {
                $newReviewerId = $data['reviewer_id'] ? (int) $data['reviewer_id'] : null;
                $project->projectMembers()
                    ->where('role', ProjectRole::REVIEWER)
                    ->where(function ($q) use ($newReviewerId) {
                        if ($newReviewerId) {
                            $q->where('user_id', '!=', $newReviewerId);
                        }
                    })
                    ->delete();

                if ($newReviewerId) {
                    $reviewer = User::find($newReviewerId);
                    if ($reviewer instanceof User && $reviewer->hasRole('reviewer')) {
                        $project->projectMembers()->updateOrCreate(
                            ['project_id' => $project->id, 'user_id' => $newReviewerId],
                            ['role' => ProjectRole::REVIEWER, 'joined_at' => now()]
                        );
                    }
                }
            }
        });

        $project->refresh();

        // Dispatch ownership transfer notifications after commit
        if ($ownerChanged) {
            $transferredBy = $request->user();

            DB::afterCommit(function () use ($project, $previousOwnerId, $newOwnerId, $transferredBy) {
                $previousOwner = User::withTrashed()->where('id', $previousOwnerId)->first();
                $newOwner = User::query()->where('id', $newOwnerId)->first();

                // Notify previous owner (they lost ownership)
                if ($previousOwner instanceof User) {
                    $this->notificationSender->send($previousOwner, ProjectOwnershipTransferred::class, [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'previous_owner_id' => $previousOwnerId,
                        'new_owner_id' => $newOwnerId,
                        'action' => 'ownership_transferred',
                        'previous_owner_name' => $previousOwner->name,
                        'new_owner_name' => $newOwner instanceof User ? $newOwner->name : '',
                        'transferred_by_name' => $transferredBy->name,
                        'role' => 'previous_owner',
                    ]);
                }

                // Notify new owner (they gained ownership)
                if ($newOwner instanceof User) {
                    $this->notificationSender->send($newOwner, ProjectOwnershipTransferred::class, [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'previous_owner_id' => $previousOwnerId,
                        'new_owner_id' => $newOwnerId,
                        'action' => 'ownership_transferred',
                        'previous_owner_name' => $previousOwner instanceof User ? $previousOwner->name : '',
                        'new_owner_name' => $newOwner->name,
                        'transferred_by_name' => $transferredBy->name,
                        'role' => 'new_owner',
                    ]);
                }
            });
        }

        return ProjectResource::make($project->load(['owner', 'projectMembers.user']));
    }

    /**
     * Remove the specified project.
     */
    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorize('delete', $project);

        DB::transaction(function () use ($project) {
            $project->delete();
        });

        return response()->json(status: 204);
    }

    /**
     * List members of a project.
     */
    public function members(Request $request, Project $project): AnonymousResourceCollection
    {
        $this->authorize('view', $project);

        $members = $project->projectMembers()
            ->with('user')
            ->orderBy('role', 'desc')
            ->orderBy('joined_at')
            ->get();

        return ProjectMemberResource::collection($members);
    }

    /**
     * Add a developer to a project.
     */
    public function addMember(ProjectMemberRequest $request, Project $project): JsonResponse
    {
        $this->authorize('manageMembers', $project);

        $validated = $request->validated();

        $developer = DB::transaction(function () use ($project, $validated) {
            // Check if user is already a developer
            $user = User::findOrFail((int) $validated['user_id']);
            if ($project->hasMember($user)) {
                abort(422, 'Pengguna sudah menjadi anggota proyek ini.');
            }

            return ProjectMember::create(array_merge([
                'project_id' => $project->id,
                'user_id' => $validated['user_id'],
                'joined_at' => now(),
            ], Arr::only($validated, ['role', 'project_role', 'specialization'])))->load('user');
        });

        // Send ProjectMemberAdded notification to the new developer
        $user = $developer->user;
        DB::afterCommit(function () use ($project, $user, $validated, $request) {
            $this->notificationSender->send($user, ProjectMemberAdded::class, [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'role' => $validated['role'],
                'added_by_name' => $request->user()->name,
                'action' => 'project_member_added',
            ]);
        });

        return ProjectMemberResource::make($developer)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a developer's role in a project.
     */
    public function updateMember(ProjectMemberRequest $request, Project $project, User $user): ProjectMemberResource
    {
        $this->authorize('manageMembers', $project);

        // Cannot change owner's role
        if ($project->owner_id === $user->id) {
            abort(422, 'Tidak dapat mengubah peran pemilik proyek.');
        }

        $developer = $project->projectMembers()->where('user_id', $user->id)->firstOrFail();

        $developer->update(Arr::only($request->validated(), ['role', 'project_role', 'specialization']));

        return ProjectMemberResource::make($developer->load('user'));
    }

    /**
     * Remove a developer from a project.
     */
    public function removeMember(Request $request, Project $project, User $user): JsonResponse
    {
        $this->authorize('manageMembers', $project);

        // Cannot remove owner
        if ($project->owner_id === $user->id) {
            abort(422, 'Tidak dapat menghapus pemilik proyek.');
        }

        // Cannot remove the last remaining client (exclude owner from count)
        $isClient = $user->hasRole('client');
        $clientCount = $project->projectMembers()
            ->where('user_id', '!=', $project->owner_id)
            ->whereHas('user', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'client')))
            ->count();

        if ($isClient && $clientCount <= 1) {
            abort(422, 'Proyek harus mempertahankan minimal satu klien.');
        }

        $developer = $project->projectMembers()->where('user_id', $user->id)->firstOrFail();

        DB::transaction(function () use ($developer) {
            $developer->delete();
        });

        return response()->json(status: 204);
    }

    /**
     * List active users who can still be added to the project.
     */
    public function availableUsers(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manageMembers', $project);

        $perPage = Pagination::perPage($request, 20, 50);
        $search = $request->query('search', '');

        $query = User::query()
            ->with('roles')
            ->where('is_active', true)
            ->whereDoesntHave('projectMemberships', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate($perPage);

        return response()->json([
            'data' => $users->getCollection()->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
                'roles' => $user->roles->pluck('name')->all(),
            ]),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    /**
     * List users assignable as project owner.
     *
     * Global candidates: administrator, project_manager.
     * When `project` is provided, that project's owner and manager members
     * are included as well.
     */
    public function managers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project' => ['sometimes', 'integer', 'exists:projects,id'],
        ]);

        $projectId = $validated['project'] ?? null;

        $managers = User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($projectId): void {
                $query->whereHas('roles', fn ($roleQuery) => $roleQuery->whereIn('name', [
                    Roles::ADMINISTRATOR,
                    Roles::PROJECT_MANAGER,
                ]));

                if ($projectId === null) {
                    return;
                }

                $query->orWhereHas('projectMemberships', fn ($membershipQuery) => $membershipQuery
                    ->where('project_id', $projectId)
                    ->whereIn('role', [ProjectRole::OWNER->value, ProjectRole::MANAGER->value]));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'avatar']);

        return response()->json([
            'data' => $managers->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
            ]),
        ]);
    }

    /**
     * List active users with the client role.
     */
    public function clients(Request $request): JsonResponse
    {
        $clients = User::query()
            ->where('is_active', true)
            ->role(Roles::CLIENT)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'avatar']);

        return response()->json([
            'data' => $clients->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
            ]),
        ]);
    }

    /**
     * List active users with the reviewer role.
     */
    public function reviewers(Request $request): JsonResponse
    {
        $reviewers = User::query()
            ->where('is_active', true)
            ->role(Roles::REVIEWER)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'avatar']);

        return response()->json([
            'data' => $reviewers->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
            ]),
        ]);
    }

    /**
     * Keep the project developer pivot in sync when ownership changes.
     */
    private function syncProjectOwner(Project $project, int $newOwnerId, int $previousOwnerId, ?User $transferredBy): void
    {
        $project->projectMembers()
            ->where('user_id', $previousOwnerId)
            ->update(['role' => ProjectRole::MANAGER]);

        $project->projectMembers()->updateOrCreate(
            ['user_id' => $newOwnerId],
            ['role' => ProjectRole::OWNER]
        );

        // Log ownership transfer activity
        ProjectActivity::create([
            'project_id' => $project->id,
            'user_id' => $transferredBy?->id,
            'activity_type' => 'project.ownership_transferred',
            'field' => 'owner_id',
            'old_value' => (string) $previousOwnerId,
            'new_value' => (string) $newOwnerId,
            'description' => ($transferredBy->name ?? 'Sistem')." mentransfer pemilik proyek dari pengguna {$previousOwnerId} ke {$newOwnerId}.",
        ]);
    }

    /**
     * List soft-deleted projects.
     */
    public function trashed(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Project::class);

        $user = $request->user();
        $perPage = Pagination::perPage($request, 15, 100);
        $projects = Project::onlyTrashed()
            ->where(function ($query) use ($user) {
                $query->where('owner_id', $user->id)
                    ->orWhereHas('projectMembers', fn ($q) => $q->where('user_id', $user->id));
            })
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $query->search($request->string('search')->toString());
            })
            ->when($request->string('status')->isNotEmpty(), function ($query) use ($request) {
                $query->status($request->string('status')->toString());
            })
            ->when($request->string('priority')->isNotEmpty(), function ($query) use ($request) {
                $query->priority($request->string('priority')->toString());
            })
            ->when($request->string('sort_by')->isNotEmpty(), function ($query) use ($request) {
                $sortBy = $request->string('sort_by')->toString();
                $direction = $request->string('sort_direction')->toString() === 'desc' ? 'desc' : 'asc';

                $allowedSorts = ['name', 'status', 'priority', 'start_date', 'end_date', 'created_at', 'deleted_at'];
                $query->orderBy(in_array($sortBy, $allowedSorts, true) ? $sortBy : 'deleted_at', $direction);
            }, fn ($query) => $query->latest('deleted_at'))
            ->with(['owner', 'projectMembers.user', 'activeTasks.assignee:id,name,avatar'])
            ->withCount([
                'members',
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE),
            ])
            ->paginate($perPage)
            ->withQueryString();

        $projects->getCollection()->transform(function ($project) use ($request) {
            $project->can_update = $request->user()?->can('update', $project) ?? false;
            $project->can_delete = $request->user()?->can('delete', $project) ?? false;

            return $project;
        });

        return ProjectResource::collection($projects);
    }

    /**
     * Restore a soft-deleted project.
     */
    public function restore(Request $request, Project $project): JsonResponse
    {
        $this->authorize('restore', $project);

        $project->restore();

        return response()->json(['message' => 'Proyek berhasil dipulihkan.']);
    }
}
