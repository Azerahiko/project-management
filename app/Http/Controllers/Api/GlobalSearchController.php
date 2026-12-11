<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GlobalSearchController extends Controller
{
    private const LIMIT = 5;

    /**
     * Search projects, tasks, users, and announcements the actor may access.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $query = trim((string) $request->query('q', ''));
        $searching = $query !== '';

        $projectQuery = Project::query()->accessibleBy($user);

        if ($searching) {
            $projectQuery->search($query)->latest('updated_at');
        } else {
            $projectQuery->where('status', ProjectStatus::ACTIVE)->orderBy('name');
        }

        $projects = $projectQuery
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'status'])
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'status_color' => $project->status->color(),
                'url' => route('projects.show', $project, false),
            ])
            ->values()
            ->all();

        $tasks = [];

        if ($searching && $user->can(Permissions::TASKS_VIEW)) {
            $tasks = Task::query()
                ->accessibleBy($user)
                ->search($query)
                ->with('project:id,name')
                ->latest('updated_at')
                ->limit(self::LIMIT)
                ->get(['id', 'title', 'status', 'priority', 'project_id'])
                ->map(fn (Task $task): array => [
                    'id' => $task->id,
                    'title' => $task->title,
                    'status' => $task->status->value,
                    'status_label' => $task->status->label(),
                    'status_color' => $task->status->color(),
                    'priority' => $task->priority->value,
                    'priority_label' => $task->priority->label(),
                    'priority_color' => $task->priority->color(),
                    'project' => [
                        'id' => $task->project->id,
                        'name' => $task->project->name,
                    ],
                    'url' => route('tasks.show', $task, false),
                ])
                ->values()
                ->all();
        }

        $users = [];

        if ($searching && $user->can(Permissions::USERS_VIEW)) {
            $users = User::query()
                ->with('roles')
                ->where('is_active', true)
                ->where(function ($builder) use ($query): void {
                    $builder->where('name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%");
                })
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->get(['id', 'name', 'email', 'avatar', 'avatar_path'])
                ->map(fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'avatar' => $member->avatar,
                    'initials' => $member->initials,
                    'roles' => $member->getRoleNames()->all(),
                    'url' => route('users.show', $member, false),
                ])
                ->values()
                ->all();
        }

        $announcements = [];

        if ($searching && $user->can(Permissions::CHAT_VIEW)) {
            $like = '%'.mb_strtolower($query).'%';

            $announcements = Announcement::query()
                ->where(function ($builder) use ($like): void {
                    $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(body) LIKE ?', [$like]);
                })
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(self::LIMIT)
                ->get(['id', 'title', 'body', 'is_pinned', 'published_at'])
                ->map(fn (Announcement $announcement): array => [
                    'id' => $announcement->id,
                    'title' => $announcement->title,
                    'excerpt' => Str::limit($announcement->body, 90),
                    'is_pinned' => $announcement->is_pinned,
                    'published_at' => $announcement->published_at?->toISOString(),
                    'url' => route('announcements.index', ['search' => $query], false),
                ])
                ->values()
                ->all();
        }

        return response()->json([
            'query' => $query,
            'projects' => $projects,
            'tasks' => $tasks,
            'users' => $users,
            'announcements' => $announcements,
        ]);
    }
}
