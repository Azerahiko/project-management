<?php

require_once __DIR__.'/helpers.php';

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Announcement;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolePermissionSeeder)->run();

    [$this->admin, $this->pm, $this->developer, $this->client] = createTestUsers();

    [$this->project, $this->pmProject, $this->otherProject] = createTestProjects(
        $this->admin,
        $this->pm,
        $this->developer,
        $this->client,
    );

    $this->reviewer = User::factory()->create([
        'email' => 'reviewer_search_'.uniqid().'@example.com',
        'is_active' => true,
        'onboarding_completed_at' => now(),
    ]);
    $this->reviewer->assignRole('reviewer');
});

it('requires authentication', function () {
    $this->getJson('/api/global-search?q=design')->assertUnauthorized();
});

it('returns grouped results for a role with full access', function () {
    $project = Project::factory()->create([
        'name' => 'Global Search Project',
        'status' => ProjectStatus::ACTIVE,
        'owner_id' => $this->pm->id,
    ]);

    $task = Task::factory()->create([
        'project_id' => $project->id,
        'title' => 'Global Search Task',
        'assignee_id' => $this->developer->id,
        'creator_id' => $this->pm->id,
    ]);

    $member = User::factory()->create([
        'name' => 'Global Search Member',
        'email' => 'global_search_member@example.com',
        'is_active' => true,
    ]);

    Announcement::factory()->pinned()->create([
        'user_id' => $this->admin->id,
        'title' => 'Global Search Announcement',
        'body' => 'Pengumuman untuk pengujian pencarian global.',
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/global-search?q=Global+Search');

    $response->assertOk()
        ->assertJsonPath('query', 'Global Search')
        ->assertJsonCount(1, 'projects')
        ->assertJsonCount(1, 'tasks')
        ->assertJsonCount(1, 'users')
        ->assertJsonCount(1, 'announcements')
        ->assertJsonPath('projects.0.url', '/projects/'.$project->id)
        ->assertJsonPath('tasks.0.title', 'Global Search Task')
        ->assertJsonPath('tasks.0.url', '/tasks/'.$task->id)
        ->assertJsonPath('tasks.0.project.name', 'Global Search Project')
        ->assertJsonPath('users.0.id', $member->id)
        ->assertJsonPath('users.0.url', '/users/'.$member->id)
        ->assertJsonPath('announcements.0.is_pinned', true);
});

it('limits every category to five results', function () {
    foreach (range(1, 7) as $index) {
        Task::factory()->create([
            'project_id' => $this->project->id,
            'title' => "Limit Search Task {$index}",
            'assignee_id' => $this->developer->id,
            'creator_id' => $this->admin->id,
        ]);
    }

    $this->actingAs($this->admin)
        ->getJson('/api/global-search?q=Limit+Search')
        ->assertOk()
        ->assertJsonCount(5, 'tasks');
});

it('exposes only accessible projects to a client and hides privileged sections', function () {
    $response = $this->actingAs($this->client)
        ->getJson('/api/global-search?q=Redesain');

    $response->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.name', 'Redesain Website Perusahaan')
        ->assertJsonCount(0, 'tasks')
        ->assertJsonCount(0, 'users')
        ->assertJsonCount(0, 'announcements');
});

it('does not leak tasks or projects from inaccessible projects to a developer', function () {
    Task::factory()->create([
        'project_id' => $this->otherProject->id,
        'title' => 'Secret Search Hidden',
        'assignee_id' => $this->admin->id,
        'creator_id' => $this->pm->id,
    ]);

    Task::factory()->create([
        'project_id' => $this->project->id,
        'title' => 'Secret Search Visible',
        'assignee_id' => $this->developer->id,
        'creator_id' => $this->admin->id,
    ]);

    $response = $this->actingAs($this->developer)
        ->getJson('/api/global-search?q=Secret+Search');

    $response->assertOk()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.title', 'Secret Search Visible');
});

it('restricts reviewer results to review tasks assigned to them', function () {
    Task::factory()->create([
        'project_id' => $this->project->id,
        'title' => 'Review Search Pending',
        'status' => TaskStatus::REVIEW,
        'assignee_id' => $this->reviewer->id,
        'creator_id' => $this->pm->id,
    ]);

    Task::factory()->create([
        'project_id' => $this->project->id,
        'title' => 'Review Search Done',
        'status' => TaskStatus::DONE,
        'assignee_id' => $this->reviewer->id,
        'creator_id' => $this->pm->id,
    ]);

    $this->actingAs($this->reviewer)
        ->getJson('/api/global-search?q=Review+Search')
        ->assertOk()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.title', 'Review Search Pending');
});

it('hides user results from roles without users.view', function () {
    User::factory()->create([
        'name' => 'Admin Search Target',
        'email' => 'admin_search_target@example.com',
        'is_active' => true,
    ]);

    $this->actingAs($this->client)
        ->getJson('/api/global-search?q=Admin+Search')
        ->assertOk()
        ->assertJsonCount(0, 'users');
});

it('returns only active accessible projects for an empty query', function () {
    Project::factory()->create([
        'name' => 'Active Search Project',
        'status' => ProjectStatus::ACTIVE,
        'owner_id' => $this->pm->id,
    ]);

    Project::factory()->create([
        'name' => 'Archived Search Project',
        'status' => ProjectStatus::ARCHIVED,
        'owner_id' => $this->pm->id,
    ]);

    $this->actingAs($this->pm)
        ->getJson('/api/global-search')
        ->assertOk()
        ->assertJsonPath('query', '')
        ->assertJsonCount(0, 'tasks')
        ->assertJsonCount(0, 'users')
        ->assertJsonCount(0, 'announcements')
        ->assertJsonMissing(['name' => 'Archived Search Project'])
        ->assertJsonFragment(['name' => 'Active Search Project']);
});
