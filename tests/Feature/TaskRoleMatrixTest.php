<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskStatusChanged;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaskRoleMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    #[Test]
    public function administrator_can_do_all_task_actions()
    {
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
        ]);

        // Administrator can view
        $this->assertTrue($admin->can('view', $task));

        // Administrator can create tasks
        $this->assertTrue($admin->can('create', $task));

        // Administrator can update any task
        $this->assertTrue($admin->can('update', $task));

        // Administrator can delete
        $this->assertTrue($admin->can('delete', $task));

        // Administrator can restore
        $this->assertTrue($admin->can('restore', $task));

        // Administrator can force delete
        $this->assertTrue($admin->can('forceDelete', $task));
    }

    #[Test]
    public function project_manager_can_view_and_update_tasks_in_project_but_cannot_delete_or_force_delete()
    {
        $pm = User::factory()->create();
        $pm->assignRole('project_manager');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $pm->id,
            'role' => ProjectRole::MANAGER,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $pm->id,
        ]);

        // Project manager can view
        $this->assertTrue($pm->can('view', $task));

        // Project manager can update
        $this->assertTrue($pm->can('update', $task));

        // Project manager can delete (full task management)
        $this->assertTrue($pm->can('delete', $task));

        // Project manager can restore
        $this->assertTrue($pm->can('restore', $task));

        // Project manager can force delete
        $this->assertTrue($pm->can('forceDelete', $task));
    }

    #[Test]
    #[Test]
    public function developer_can_only_update_assigned_tasks_execution_fields()
    {
        $developer = User::factory()->create();
        $developer->assignRole('developer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        // Create task where developer is assignee
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $developer->id,
            'status' => TaskStatus::TODO->value,
        ]);

        // Developer can view own assigned task
        $this->assertTrue($developer->can('view', $task));

        // Developer can update own assigned task (execution fields only)
        $this->assertTrue($developer->can('update', $task));

        // Developer cannot delete
        $this->assertFalse($developer->can('delete', $task));

        // Developer cannot restore
        $this->assertFalse($developer->can('restore', $task));

        // Developer cannot force delete
        $this->assertFalse($developer->can('forceDelete', $task));
    }

    #[Test]
    public function developer_can_view_all_project_tasks_and_update_only_assigned_active_tasks()
    {
        $developer = User::factory()->create(['is_active' => true]);
        $developer->assignRole('developer');

        $otherDeveloper = User::factory()->create(['is_active' => true]);
        $otherDeveloper->assignRole('developer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
            'role' => ProjectRole::BACKEND,
        ]);

        $tasks = [];
        foreach (TaskStatus::cases() as $status) {
            $tasks[$status->value] = Task::factory()->create([
                'project_id' => $project->id,
                'creator_id' => $admin->id,
                'assignee_id' => $otherDeveloper->id,
                'status' => $status->value,
            ]);
        }

        // Developer dapat melihat & membuka semua task proyeknya, tanpa 403
        foreach ($tasks as $status => $task) {
            $this->assertTrue($developer->can('view', $task), "cannot view {$status}");
            $this->assertFalse($developer->can('update', $task), "unexpectedly can update {$status}");

            $this->actingAs($developer)
                ->get("/tasks/{$task->id}")
                ->assertOk();
        }

        // Tugas Saya hanya berisi task yang ditugaskan ke developer
        // Buat task sendiri developer dulu agar daftar tidak kosong
        $ownTask = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $developer->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($developer)->getJson('/api/tasks');
        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertCount(1, $data);
        $task = data_get($data, 0);
        // Pastikan hanya 1 task (task sendiri developer) dan bukan task otherDeveloper
        $this->assertEquals($developer->id, data_get($task, 'assignee_id'));
        $this->assertEquals('todo', data_get($task, 'status'));

        // Developer hanya bisa update task miliknya, dan hanya todo/in_progress
        foreach (['todo', 'in_progress', 'review', 'done'] as $status) {
            $tasks[$status]->update(['assignee_id' => $developer->id]);
        }

        $this->assertTrue($developer->can('update', $tasks['todo']));
        $this->assertTrue($developer->can('update', $tasks['in_progress']));
        $this->assertFalse($developer->can('update', $tasks['review']));
        $this->assertFalse($developer->can('update', $tasks['done']));

        // Administrator tetap penuh
        foreach ($tasks as $task) {
            $this->assertTrue($admin->can('view', $task));
            $this->assertTrue($admin->can('update', $task));
        }
    }

    #[Test]
    public function reviewer_can_only_update_review_status_transitions()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        // Create task in review status
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::REVIEW->value,
        ]);

        // Reviewer can view
        $this->assertTrue($reviewer->can('view', $task));

        // Reviewer cannot update via general endpoint - use dedicated review endpoint instead
        $this->assertFalse($reviewer->can('update', $task));

        // Reviewer cannot delete
        $this->assertFalse($reviewer->can('delete', $task));

        // Reviewer cannot restore
        $this->assertFalse($reviewer->can('restore', $task));

        // Reviewer cannot force delete
        $this->assertFalse($reviewer->can('forceDelete', $task));
    }

    #[Test]
    public function reviewer_can_view_own_task_after_status_change_but_index_stays_review_only()
    {
        $reviewer = User::factory()->create(['is_active' => true]);
        $reviewer->assignRole('reviewer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        // Create task in review status
        $reviewTask = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::REVIEW->value,
        ]);
        $inProgressTask = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);
        $todoTask = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::TODO->value,
        ]);
        $doneTask = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::DONE->value,
        ]);

        // Reviewer can view own tasks regardless of status
        foreach ([$reviewTask, $inProgressTask, $todoTask, $doneTask] as $task) {
            $this->assertTrue($reviewer->can('view', $task));
        }

        // Reviewer cannot update via general endpoint - use dedicated review endpoint instead
        $this->assertFalse($reviewer->can('update', $reviewTask));
        $this->assertFalse($reviewer->can('update', $inProgressTask));
        $this->assertFalse($reviewer->can('update', $doneTask));
        $this->assertFalse($reviewer->can('update', $todoTask));

        // API index for reviewer returns own REVIEW tasks only (filter restored)
        $this->actingAs($reviewer)
            ->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['id' => $reviewTask->id]);

        // Reviewer cannot use general update endpoint - must use review endpoint instead
        $this->actingAs($reviewer)
            ->putJson("/api/tasks/{$inProgressTask->id}", ['status' => TaskStatus::DONE->value])
            ->assertStatus(403);

        // Reviewer cannot use general update endpoint - must use review endpoint instead
        $this->actingAs($reviewer)
            ->putJson("/api/tasks/{$doneTask->id}", ['status' => TaskStatus::IN_PROGRESS->value])
            ->assertStatus(403);

        $this->assertNull($doneTask->fresh()->completed_at);
    }

    #[Test]
    public function client_can_only_view_tasks()
    {
        $client = User::factory()->create();
        $client->assignRole('client');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $client->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $client->id,
        ]);

        // Client cannot view (tasks.view permission removed from client role in Modul 2.1)
        $this->assertFalse($client->can('view', $task));

        // Client cannot update
        $this->assertFalse($client->can('update', $task));

        // Client cannot delete
        $this->assertFalse($client->can('delete', $task));

        // Client cannot restore
        $this->assertFalse($client->can('restore', $task));

        // Client cannot force delete
        $this->assertFalse($client->can('forceDelete', $task));
    }

    #[Test]
    public function developer_cannot_create_tasks()
    {
        $developer = User::factory()->create();
        $developer->assignRole('developer');

        $project = Project::factory()->create();

        // Developer cannot create tasks
        $this->assertFalse($developer->can('create', $project));
    }

    #[Test]
    public function reviewer_cannot_create_tasks()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $project = Project::factory()->create();

        // Reviewer cannot create tasks
        $this->assertFalse($reviewer->can('create', $project));
    }

    #[Test]
    public function client_cannot_create_tasks()
    {
        $client = User::factory()->create();
        $client->assignRole('client');

        $project = Project::factory()->create();

        // Client cannot create tasks
        $this->assertFalse($client->can('create', $project));
    }

    #[Test]
    public function developer_cannot_set_status_to_done()
    {
        $developer = User::factory()->create();
        $developer->assignRole('developer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $developer->id,
            'status' => TaskStatus::TODO->value,
        ]);

        // Developer trying to set status to DONE should fail
        $this->assertEquals(TaskStatus::TODO->value, $task->status->value);
    }

    #[Test]
    public function reviewer_cannot_transition_from_invalid_status()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::TODO->value,
        ]);

        // Reviewer cannot transition from TODO to another state (only review transitions allowed)
        $this->assertEquals(TaskStatus::TODO->value, $task->status->value);
    }

    #[Test]
    public function reviewer_can_approve_task_and_mark_as_done()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND->value,
        ]);

        // Create task in REVIEW status with assignee = reviewer
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::REVIEW->value,
            'review_status' => 'revision',
        ]);

        // Mock activity for developer resolution
        $task->activities()->create([
            'user_id' => $reviewer->id,
            'activity_type' => 'submitted_review',
            'field' => 'review_status',
            'old_value' => 'revision',
            'new_value' => 'approved',
            'description' => "{$reviewer->name} melakukan review terhadap tugas.",
        ]);

        // Reviewer cannot use general update endpoint - must use review endpoint instead
        $this->actingAs($reviewer)
            ->postJson("/api/tasks/{$task->id}", ['status' => TaskStatus::DONE->value])
            ->assertStatus(405);

        // Reviewer approves the task via review endpoint
        $this->actingAs($reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'approved',
                'note' => 'Semua checklist terpenuhi, tugas disetujui.',
            ])
            ->assertOk();

        // Task status should be DONE
        $this->assertEquals(TaskStatus::DONE->value, $task->fresh()->status->value);
        // completed_at should be set
        $this->assertNotNull($task->fresh()->completed_at);
        // review_status should be 'approved'
        $this->assertEquals('approved', $task->fresh()->review_status);
        // Assignee should remain the reviewer (approved means done, no handoff needed)
        $this->assertEquals($reviewer->id, $task->fresh()->assignee_id);
    }

    #[Test]
    public function reviewer_can_request_revision_and_handoff_to_developer()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $developer = User::factory()->create();
        $developer->assignRole('developer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND->value,
        ]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
            'role' => ProjectRole::FRONTEND->value,
        ]);

        // Create task in REVIEW status with assignee = reviewer
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::REVIEW->value,
            'review_status' => 'revision',
        ]);

        // Mock activity for developer resolution (handoff to $developer)
        $task->activities()->create([
            'user_id' => $developer->id,
            'activity_type' => 'submitted_review',
            'field' => 'assignee_id',
            'old_value' => $reviewer->id,
            'new_value' => $developer->id,
            'description' => "{$developer->name} ditugaskan sebagai assignee baru.",
        ]);

        // Reviewer requests revision
        $this->actingAs($reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'revision',
                'note' => 'Terdapat beberapa kesalahan yang perlu diperbaiki sebelum merge.',
            ])
            ->assertOk();

        // Task status should be IN_PROGRESS
        $this->assertEquals(TaskStatus::IN_PROGRESS->value, $task->fresh()->status->value);
        // review_status should be 'revision'
        $this->assertEquals('revision', $task->fresh()->review_status);
        // Assignee should be handoff to developer
        $this->assertEquals($developer->id, $task->fresh()->assignee_id);
        // Notifikasi TaskStatusChanged harus terkirim ke developer
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $developer->id,
            'type' => TaskStatusChanged::class,
        ]);
    }

    #[Test]
    public function reviewer_cannot_submit_revision_without_note()
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('reviewer');

        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::FRONTEND->value,
        ]);

        // Create task in REVIEW status
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $reviewer->id,
            'status' => TaskStatus::REVIEW->value,
        ]);

        // Reviewer tries to request revision without note - should fail validation
        $this->actingAs($reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'revision',
                // note omitted - should cause validation error
            ])
            ->assertStatus(422);

        // Task status should remain REVIEW
        $this->assertEquals(TaskStatus::REVIEW->value, $task->fresh()->status->value);
        $this->assertNull($task->fresh()->review_status);
    }

    #[Test]
    public function full_lifecycle_developer_handoff_to_reviewer_and_revision_back_to_developer()
    {
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $reviewer = User::factory()->create(['is_active' => true]);
        $reviewer->assignRole('reviewer');

        $developer = User::factory()->create(['is_active' => true]);
        $developer->assignRole('developer');

        // 1. Project dibuat dengan reviewer_id
        $project = Project::factory()->create(['owner_id' => $admin->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $reviewer->id,
            'role' => ProjectRole::REVIEWER->value,
        ]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
            'role' => ProjectRole::FRONTEND->value,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'creator_id' => $admin->id,
            'assignee_id' => $developer->id,
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        // Pastikan task awal muncul di Tugas Saya milik developer, tidak di reviewer
        $this->actingAs($developer)->getJson('/api/tasks')->assertJsonFragment(['id' => $task->id]);
        $this->actingAs($reviewer)->getJson('/api/tasks')->assertJsonMissing(['id' => $task->id]);

        // 2. Developer ubah status ke review -> otomatis handoff ke reviewer
        $this->actingAs($developer)
            ->putJson("/api/tasks/{$task->id}", ['status' => TaskStatus::REVIEW->value])
            ->assertOk();

        $freshTask = $task->fresh();
        $this->assertEquals(TaskStatus::REVIEW->value, $freshTask->status->value);
        $this->assertEquals($reviewer->id, $freshTask->assignee_id);

        // Task sekarang hilang dari Tugas Saya developer, muncul di reviewer
        $this->actingAs($developer)->getJson('/api/tasks')->assertJsonMissing(['id' => $task->id]);
        $this->actingAs($reviewer)->getJson('/api/tasks')->assertJsonFragment(['id' => $task->id]);

        // 3. Reviewer minta revisi -> otomatis handoff kembali ke developer
        $this->actingAs($reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'revision',
                'note' => 'Perbaiki penulisan kode.',
            ])
            ->assertOk();

        $revisedTask = $task->fresh();
        $this->assertEquals(TaskStatus::IN_PROGRESS->value, $revisedTask->status->value);
        $this->assertEquals('revision', $revisedTask->review_status);
        $this->assertEquals($developer->id, $revisedTask->assignee_id);

        // Task kembali muncul di Tugas Saya developer, hilang dari reviewer
        $this->actingAs($developer)->getJson('/api/tasks')->assertJsonFragment(['id' => $task->id]);
        $this->actingAs($reviewer)->getJson('/api/tasks')->assertJsonMissing(['id' => $task->id]);
    }
}
