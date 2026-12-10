<?php

require_once __DIR__.'/helpers.php';

use App\Models\TaskActivity;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolePermissionSeeder)->run();
});

it('exposes raw developer roles on the teams page', function () {
    [$admin, $pm, $developer] = createTestUsers();
    [$project] = createTestProjects($admin, $pm, $developer);

    $response = $this->actingAs($admin)->get(route('teams'));

    $response->assertOk();

    $team = collect($response->inertiaProps('projects'))->firstWhere('id', $project->id);

    expect($team)->not->toBeNull()
        ->and(collect($team['members'])->pluck('role')->all())
        ->toContain('owner', 'manager', 'frontend');
});

it('exposes project status values and integer task counts on reports', function () {
    [$admin, $pm, $developer] = createTestUsers();
    [$project, $pmProject, $otherProject] = createTestProjects($admin, $pm, $developer);
    createTestTasks($admin, $pm, $developer, $project, $pmProject, $otherProject);

    $response = $this->actingAs($admin)->get(route('reports'));

    $response->assertOk();

    $report = collect($response->inertiaProps('projects'))->firstWhere('id', $project->id);

    expect($report)->not->toBeNull()
        ->and($report['status'])->toBe('active')
        ->and($report['tasks_count'])->toBeInt()
        ->and($report['completed_tasks_count'])->toBeInt();

    $taskCounts = $response->inertiaProps('task_counts');

    expect($taskCounts)->not->toBeEmpty();

    foreach ($taskCounts as $count) {
        expect($count)->toBeInt();
    }
});

it('filters the activity log by keyword and activity type', function () {
    [$admin, $pm, $developer] = createTestUsers();
    [$project, $pmProject, $otherProject] = createTestProjects($admin, $pm, $developer);
    [$task] = createTestTasks($admin, $pm, $developer, $project, $pmProject, $otherProject);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $admin->id,
        'activity_type' => 'task.updated',
        'description' => 'System Administrator mengubah status tugas menjadi Sedang Dikerjakan.',
    ]);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $pm->id,
        'activity_type' => 'comment.created',
        'description' => 'Project Manager menambahkan komentar pada desain.',
    ]);

    $searchResponse = $this->actingAs($admin)->get(route('activity-log', ['search' => 'komentar']));

    $searchResponse->assertOk();

    $searchResults = collect($searchResponse->inertiaProps('activities')['data']);

    expect($searchResults)->toHaveCount(1)
        ->and($searchResults->first()['activity_type'])->toBe('comment.created')
        ->and($searchResponse->inertiaProps('stats.comment_activities'))->toBe(1)
        ->and($searchResponse->inertiaProps('stats.task_activities'))->toBe(0);

    $typeResponse = $this->actingAs($admin)->get(route('activity-log', ['type' => 'task']));

    $typeResponse->assertOk();

    $typeResults = collect($typeResponse->inertiaProps('activities')['data']);

    expect($typeResults)->toHaveCount(1)
        ->and($typeResults->first()['activity_type'])->toBe('task.updated')
        ->and($typeResponse->inertiaProps('stats.total'))->toBe(2);
});

it('tracks and filters workflow activities exhaustively on the activity log', function () {
    [$admin, $pm, $developer] = createTestUsers();
    [$project, $pmProject, $otherProject] = createTestProjects($admin, $pm, $developer);
    [$task] = createTestTasks($admin, $pm, $developer, $project, $pmProject, $otherProject);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $admin->id,
        'activity_type' => 'task.created',
        'description' => 'Tugas baru dibuat.',
    ]);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $developer->id,
        'activity_type' => 'submitted_review',
        'description' => 'Tugas dikirim untuk peninjauan.',
    ]);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $pm->id,
        'activity_type' => 'approved',
        'description' => 'Tugas disetujui reviewer.',
    ]);

    TaskActivity::factory()->create([
        'task_id' => $task->id,
        'user_id' => $pm->id,
        'activity_type' => 'comment.created',
        'description' => 'Komentar peninjauan ditambahkan.',
    ]);

    $response = $this->actingAs($admin)->get(route('activity-log', ['type' => 'workflow']));

    $response->assertOk();

    $results = collect($response->inertiaProps('activities')['data']);
    $stats = $response->inertiaProps('stats');

    expect($results)->toHaveCount(2)
        ->and($results->pluck('activity_type')->all())->toEqualCanonicalizing(['submitted_review', 'approved'])
        ->and($stats['total'])->toBe(4)
        ->and($stats['task_activities'])->toBe(1)
        ->and($stats['workflow_activities'])->toBe(2)
        ->and($stats['comment_activities'])->toBe(1)
        ->and($stats['task_activities'] + $stats['workflow_activities'] + $stats['comment_activities'])->toBe($stats['total']);
});
