<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceOverviewController extends Controller
{
    public function calendar(Request $request): Response
    {
        Gate::authorize(Permissions::CALENDAR_VIEW);

        $user = $request->user();
        $userTimezone = $user->getTimezoneObject();

        $validated = $request->validate(['month' => ['sometimes', 'date_format:Y-m']]);
        $month = Carbon::createFromFormat('!Y-m', $validated['month'] ?? Carbon::now($userTimezone)->format('Y-m'), $userTimezone);
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $tasks = Task::accessibleBy($request->user())
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('start_date', [$start->toDateString(), $end->toDateString()]);
            })
            ->with(['project:id,name', 'assignee:id,name,avatar'])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date', 'desc')
            ->orderBy('start_date', 'desc')
            ->orderBy('id')
            ->get(['id', 'project_id', 'title', 'status', 'priority', 'assignee_id', 'due_date', 'start_date']);

        return Inertia::render('Calendar/Index', [
            'month' => $start->format('Y-m'),
            'userTimezone' => $user->getTimezone(),
            'tasks' => $tasks->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'status_label' => $task->status->label(),
                'priority' => $task->priority->value,
                'priority_label' => $task->priority->label(),
                'priority_color' => $task->priority->color(),
                'due_date' => $task->due_date ? $task->due_date->toDateString() : null,
                'start_date' => $task->start_date ? $task->start_date->toDateString() : null,
                'project_name' => $task->project->name,
                'assignee' => $task->assignee
                    ? [
                        'id' => $task->assignee->id,
                        'name' => $task->assignee->name,
                        'avatar' => $task->assignee->avatar,
                        'initials' => $task->assignee->initials,
                    ]
                    : null,
            ]),
            'can_view_tasks' => $request->user()->can('tasks.view'),
        ]);
    }

    public function chat(Request $request): Response
    {
        Gate::authorize(Permissions::CHAT_VIEW);

        $mentionableUsers = User::query()
            ->withoutRole(Roles::CLIENT)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'avatar'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'initials' => $user->initials,
            ]);

        return Inertia::render('Chat/Index', [
            'mentionableUsers' => $mentionableUsers,
        ]);
    }

    public function teams(Request $request): Response
    {
        Gate::authorize(Permissions::TEAMS_VIEW);

        $projects = Project::accessibleBy($request->user())
            ->with(['projectMembers.user:id,name,avatar'])
            ->orderBy('name')
            ->get(['id', 'name', 'owner_id']);

        return Inertia::render('Teams/Index', [
            'projects' => $projects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'members' => $project->projectMembers->map(fn (ProjectMember $developer): array => [
                    'id' => $developer->user_id,
                    'name' => $developer->user->name,
                    'avatar' => $developer->user->avatar,
                    'role' => $developer->role->value,
                ]),
            ]),
            'can_view_projects' => $request->user()->can('projects.view'),
        ]);
    }

    public function documents(Request $request): Response
    {
        Gate::authorize(Permissions::DOCUMENTS_VIEW);

        $accessibleProjects = Project::accessibleBy($request->user());
        $totalAccessibleProjects = (clone $accessibleProjects)->count();

        $projects = (clone $accessibleProjects)
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'owner_id', 'status', 'updated_at']);

        $totalTasksCount = $projects->sum('tasks_count');
        $completedTasksCount = $projects->sum('completed_tasks_count');

        $recentlyUpdated = (clone $projects)
            ->sortByDesc('updated_at')
            ->take(4)
            ->values();

        return Inertia::render('Documents/Index', [
            'project_notes' => $projects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'tasks_count' => (int) $project->tasks_count,
                'completed_tasks_count' => (int) $project->completed_tasks_count,
                'progress_percent' => $project->tasks_count > 0
                    ? (int) round(($project->completed_tasks_count / $project->tasks_count) * 100)
                    : 0,
                'updated_at' => $project->updated_at?->toISOString(),
            ]),
            'document_stats' => [
                'total_projects' => $totalAccessibleProjects,
                'documented_projects' => $projects->count(),
                'active_documented' => $projects->whereNotIn('status', [ProjectStatus::COMPLETED, ProjectStatus::ARCHIVED])->count(),
                'archived_documented' => $projects->whereIn('status', [ProjectStatus::COMPLETED, ProjectStatus::ARCHIVED])->count(),
                'total_tasks' => (int) $totalTasksCount,
                'completed_tasks' => (int) $completedTasksCount,
                'documentation_rate' => $totalAccessibleProjects > 0
                    ? (int) round(($projects->count() / $totalAccessibleProjects) * 100)
                    : 0,
            ],
            'recently_updated' => $recentlyUpdated->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'tasks_count' => (int) $project->tasks_count,
                'updated_at' => $project->updated_at?->toISOString(),
            ]),
            'can_view_projects' => $request->user()->can('projects.view'),
        ]);
    }

    public function reports(Request $request): Response
    {
        Gate::authorize(Permissions::REPORTS_VIEW);

        $projects = Project::accessibleBy($request->user())
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'status', 'owner_id']);

        $taskCounts = Task::accessibleBy($request->user())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total);

        return Inertia::render('Reports/Index', [
            'projects' => $projects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'status' => $project->status->value,
                'tasks_count' => $project->tasks_count,
                'completed_tasks_count' => $project->completed_tasks_count,
            ]),
            'task_counts' => $taskCounts,
            'can_view_projects' => $request->user()->can('projects.view'),
        ]);
    }

    public function activityLog(Request $request): Response
    {
        Gate::authorize(Permissions::ACTIVITY_LOG_VIEW);

        $user = $request->user();
        $userTimezone = $user->getTimezoneObject();

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:task,workflow,comment'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $type = $validated['type'] ?? null;

        $baseQuery = TaskActivity::query()
            ->whereHas('task.project', fn ($query) => $query->accessibleBy($request->user()))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereLike('description', "%{$search}%", caseSensitive: false)
                        ->orWhereHas('user', fn ($userQuery) => $userQuery->whereLike('name', "%{$search}%", caseSensitive: false))
                        ->orWhereHas('task', fn ($taskQuery) => $taskQuery->whereLike('title', "%{$search}%", caseSensitive: false));
                });
            });

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'today' => (clone $baseQuery)
                ->whereBetween('created_at', [
                    Carbon::now($userTimezone)->startOfDay()->utc(),
                    Carbon::now($userTimezone)->endOfDay()->utc(),
                ])
                ->count(),
            'contributors' => (clone $baseQuery)->whereNotNull('user_id')->distinct()->count('user_id'),
            'tasks' => (clone $baseQuery)->distinct()->count('task_id'),
            'task_activities' => (clone $baseQuery)->where('activity_type', 'like', 'task.%')->count(),
            'workflow_activities' => (clone $baseQuery)
                ->where('activity_type', 'not like', 'task.%')
                ->where('activity_type', 'not like', 'comment.%')
                ->count(),
            'comment_activities' => (clone $baseQuery)->where('activity_type', 'like', 'comment.%')->count(),
        ];

        $activities = $baseQuery
            ->when($type === 'task', fn ($query) => $query->where('activity_type', 'like', 'task.%'))
            ->when($type === 'comment', fn ($query) => $query->where('activity_type', 'like', 'comment.%'))
            ->when($type === 'workflow', fn ($query) => $query
                ->where('activity_type', 'not like', 'task.%')
                ->where('activity_type', 'not like', 'comment.%'))
            ->with(['user:id,name,avatar', 'task:id,project_id,title'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('ActivityLog/Index', [
            'activities' => $activities->through(fn (TaskActivity $activity): array => [
                'id' => $activity->id,
                'activity_type' => $activity->activity_type,
                'description' => $activity->description,
                'created_at' => $activity->created_at?->toISOString(),
                'user_name' => $activity->user ? $activity->user->name : 'Pengguna tidak tersedia',
                'user_avatar' => $activity->user?->avatar,
                'user_initials' => $activity->user?->initials,
                'task_id' => $activity->task->id,
                'task_title' => $activity->task->title,
            ]),
            'filters' => [
                'search' => $search,
                'type' => $type,
            ],
            'stats' => $stats,
            'can_view_tasks' => $request->user()->can('tasks.view'),
        ]);
    }
}
