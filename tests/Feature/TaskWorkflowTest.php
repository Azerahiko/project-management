<?php

require_once __DIR__.'/helpers.php';

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Services\TaskWorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolePermissionSeeder)->run();

    [$this->admin, $this->pm, $this->developer, $this->client] = createTestUsers();

    $this->reviewer = User::factory()->create([
        'email' => 'reviewer@example.com',
    ]);
    $this->reviewer->assignRole('reviewer');

    [$this->project] = createTestProjects($this->admin, $this->pm, $this->developer);
    addProjectReviewer($this->project, $this->reviewer);

    $this->service = app(TaskWorkflowService::class);
});

describe('workflow', function () {
    it('pm_create_records_todo_activity_and_notification', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Implement API',
            'description' => 'Build REST API endpoints',
            'assignee_id' => $this->developer->id,
        ]);

        expect($task->status->value)->toBe(TaskStatus::TODO->value);
        expect($task->review_status)->toBeNull();
        expect($task->completed_at)->toBeNull();

        $this->assertDatabaseHas('task_activities', [
            'task_id' => $task->id,
            'activity_type' => 'task.created',
            'user_id' => $this->pm->id,
            'to_assignee_id' => $this->developer->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->developer->id,
            'type' => TaskAssigned::class,
        ]);
    });

    it('developer_can_start_work', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Start work task',
            'assignee_id' => $this->developer->id,
        ]);

        $updated = $this->service->startWork($task, $this->developer);

        expect($updated->status->value)->toBe(TaskStatus::IN_PROGRESS->value);
        expect($updated->completed_at)->toBeNull();

        $this->assertDatabaseHas('task_activities', [
            'task_id' => $task->id,
            'activity_type' => 'started',
            'user_id' => $this->developer->id,
            'from_assignee_id' => $this->developer->id,
            'to_assignee_id' => $this->developer->id,
        ]);
    });

    it('developer_submits_review_and_assignee_moves_to_reviewer', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Submit review task',
            'assignee_id' => $this->developer->id,
        ]);

        $this->service->startWork($task, $this->developer);
        $updated = $this->service->submitForReview($task, $this->developer);

        expect($updated->status->value)->toBe(TaskStatus::REVIEW->value);
        expect($updated->review_status)->toBeNull();
        expect($updated->assignee_id)->toBe($this->reviewer->id);

        $this->assertDatabaseHas('task_activities', [
            'task_id' => $task->id,
            'activity_type' => 'submitted_review',
            'user_id' => $this->developer->id,
            'from_assignee_id' => $this->developer->id,
            'to_assignee_id' => $this->reviewer->id,
        ]);
    });

    it('reviewer_approves_sets_done_and_completed_at', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Approve task',
            'assignee_id' => $this->developer->id,
        ]);

        $this->service->startWork($task, $this->developer);
        $this->service->submitForReview($task, $this->developer);
        $updated = $this->service->approve($task, $this->reviewer, 'Looks good');

        expect($updated->status->value)->toBe(TaskStatus::DONE->value);
        expect($updated->review_status)->toBe('approved');
        expect($updated->completed_at)->not->toBeNull();

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->reviewer->id,
            'decision_type' => TaskComment::DECISION_APPROVED,
            'content' => 'Looks good',
        ]);

        $this->assertDatabaseHas('task_activities', [
            'task_id' => $task->id,
            'activity_type' => 'approved',
            'user_id' => $this->reviewer->id,
        ]);
    });

    it('reviewer_revision_returns_to_previous_developer', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Revision task',
            'assignee_id' => $this->developer->id,
        ]);

        $this->service->startWork($task, $this->developer);
        $this->service->submitForReview($task, $this->developer);
        $updated = $this->service->requestRevision($task, $this->reviewer, 'Needs fixes');

        expect($updated->status->value)->toBe(TaskStatus::IN_PROGRESS->value);
        expect($updated->review_status)->toBe('revision');
        expect($updated->assignee_id)->toBe($this->developer->id);
        expect($updated->completed_at)->toBeNull();

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'decision_type' => TaskComment::DECISION_REVISION,
            'content' => 'Needs fixes',
        ]);
    });

    it('reviewer_rejects_returns_to_todo', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Reject task',
            'assignee_id' => $this->developer->id,
        ]);

        $this->service->startWork($task, $this->developer);
        $this->service->submitForReview($task, $this->developer);
        $updated = $this->service->reject($task, $this->reviewer, 'Not acceptable');

        expect($updated->status->value)->toBe(TaskStatus::TODO->value);
        expect($updated->review_status)->toBe('rejected');
        expect($updated->assignee_id)->toBe($this->developer->id);
        expect($updated->completed_at)->toBeNull();

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'decision_type' => TaskComment::DECISION_REJECTED,
            'content' => 'Not acceptable',
        ]);
    });

    it('submit_review_fails_when_project_has_no_reviewer', function () {
        $noReviewerProject = Project::factory()->create(['owner_id' => $this->admin->id]);
        ProjectMember::create([
            'project_id' => $noReviewerProject->id,
            'user_id' => $this->developer->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        $task = Task::factory()->create([
            'project_id' => $noReviewerProject->id,
            'title' => 'No reviewer task',
            'assignee_id' => $this->developer->id,
            'status' => TaskStatus::IN_PROGRESS,
        ]);

        expect(fn () => $this->service->submitForReview($task, $this->developer))
            ->toThrow(ValidationException::class);

        // Rollback penuh: task tidak berubah.
        expect($task->fresh()->status->value)->toBe(TaskStatus::IN_PROGRESS->value);
        expect($task->fresh()->assignee_id)->toBe($this->developer->id);
    });

    it('non_assignee_cannot_start_or_submit', function () {
        $todoTask = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Todo task',
            'assignee_id' => $this->developer->id,
        ]);

        $inProgressTask = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'In progress task',
            'assignee_id' => $this->developer->id,
        ]);
        $this->service->startWork($inProgressTask, $this->developer);

        // Assignee sendiri boleh memulai.
        $this->actingAs($this->developer)
            ->postJson("/api/tasks/{$todoTask->id}/start")
            ->assertOk();

        // Developer lain yang bukan assignee: 403.
        $otherDeveloper = User::factory()->create([
            'email' => 'otherdev@example.com',
        ]);
        $otherDeveloper->assignRole('developer');
        ProjectMember::create([
            'project_id' => $this->project->id,
            'user_id' => $otherDeveloper->id,
            'role' => ProjectRole::FRONTEND,
        ]);

        $this->actingAs($otherDeveloper)
            ->postJson("/api/tasks/{$todoTask->id}/start")
            ->assertStatus(403);

        $this->actingAs($otherDeveloper)
            ->postJson("/api/tasks/{$inProgressTask->id}/submit-review")
            ->assertStatus(403);
    });

    it('revision_and_reject_require_note', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Review note task',
            'assignee_id' => $this->developer->id,
        ]);
        $this->service->startWork($task, $this->developer);
        $this->service->submitForReview($task, $this->developer);

        $this->actingAs($this->reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'revision',
            ])
            ->assertStatus(422);

        $this->actingAs($this->reviewer)
            ->postJson("/api/tasks/{$task->id}/review", [
                'decision' => 'rejected',
            ])
            ->assertStatus(422);

        // Status tidak berubah tanpa catatan.
        expect($task->fresh()->status->value)->toBe(TaskStatus::REVIEW->value);
    });

    it('previous_developer_resolution_uses_latest_submitted_review_activity', function () {
        $task = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Revision cycle task',
            'assignee_id' => $this->developer->id,
        ]);

        // Siklus revisi 1.
        $this->service->startWork($task, $this->developer);
        $this->service->submitForReview($task, $this->developer);
        $this->service->requestRevision($task, $this->reviewer, 'Perbaiki bab 1');

        // Siklus revisi 2.
        $this->service->submitForReview($task->fresh(), $this->developer);
        $this->service->requestRevision($task->fresh(), $this->reviewer, 'Perbaiki bab 2');

        // Kembali ke developer asli, bukan reviewer.
        expect($task->fresh()->assignee_id)->toBe($this->developer->id);
        expect($task->fresh()->status->value)->toBe(TaskStatus::IN_PROGRESS->value);
    });

    it('task_resource_exposes_workflow_flags', function () {
        $todoTask = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Todo flags task',
            'assignee_id' => $this->developer->id,
        ]);

        $inProgressTask = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'In progress flags task',
            'assignee_id' => $this->developer->id,
        ]);
        $this->service->startWork($inProgressTask, $this->developer);

        $reviewTask = $this->service->createTask($this->pm, [
            'project_id' => $this->project->id,
            'title' => 'Review flags task',
            'assignee_id' => $this->developer->id,
        ]);
        $this->service->startWork($reviewTask, $this->developer);
        $this->service->submitForReview($reviewTask, $this->developer);

        // Developer pada TODO: boleh mulai kerja.
        $this->actingAs($this->developer)
            ->getJson("/api/tasks/{$todoTask->id}")
            ->assertOk()
            ->assertJsonFragment(['can_start_work' => true, 'can_submit_review' => false]);

        // Developer pada IN_PROGRESS: boleh kirim review.
        $this->actingAs($this->developer)
            ->getJson("/api/tasks/{$inProgressTask->id}")
            ->assertOk()
            ->assertJsonFragment(['can_start_work' => false, 'can_submit_review' => true]);

        // Reviewer pada REVIEW: boleh keputusan, tidak terkunci.
        $this->actingAs($this->reviewer)
            ->getJson("/api/tasks/{$reviewTask->id}")
            ->assertOk()
            ->assertJsonFragment(['can_decide_review' => true, 'is_review_locked' => false]);

        // Developer pengirim review (last submitted_review user) pada REVIEW: tidak boleh keputusan, terkunci (Card Aksi Cepat tetap muncul mode read-only).
        $this->actingAs($this->developer)
            ->getJson("/api/tasks/{$reviewTask->id}")
            ->assertOk()
            ->assertJsonFragment(['is_review_locked' => true, 'can_decide_review' => false]);

        // Developer lain (bukan pengirim, bukan assignee) pada REVIEW: tidak boleh keputusan, tidak terkunci.
        $otherDev = User::factory()->create([
            'email' => 'other.developer@example.com',
        ]);
        $otherDev->assignRole('developer');
        $this->project->projectMembers()->updateOrCreate(
            ['project_id' => $this->project->id, 'user_id' => $otherDev->id],
            ['role' => ProjectRole::FRONTEND, 'project_role' => ProjectRole::DEVELOPER, 'specialization' => ProjectRole::FRONTEND, 'joined_at' => now()]
        );
        $this->actingAs($otherDev)
            ->getJson("/api/tasks/{$reviewTask->id}")
            ->assertOk()
            ->assertJsonFragment(['is_review_locked' => false, 'can_decide_review' => false]);
    });

    it('assignees_endpoint_only_returns_project_developers_with_label', function () {
        $response = $this->actingAs($this->developer)
            ->getJson("/api/projects/{$this->project->id}/assignees")
            ->assertOk();

        $assignees = $response->json('data');

        $developerAssignees = array_filter($assignees, fn ($u) => $u['project_role'] === 'developer');
        expect(count($developerAssignees))->toBe(1);
        expect($developerAssignees[0]['label'])->toBe("{$this->developer->name} — Frontend");
        expect($developerAssignees[0]['specialization'])->toBe('frontend');
        expect($developerAssignees[0]['specialization_label'])->toBe('Frontend');

        $roles = collect($assignees)->pluck('project_role')->all();
        expect($roles)->not->toContain('reviewer');
        expect($roles)->not->toContain('manager');
        expect($roles)->not->toContain('owner');
        expect($roles)->not->toContain('client');

        foreach ($assignees as $assignee) {
            expect($assignee['label'])->toBeString();
            expect($assignee['project_role_label'])->toBeString();
            expect($assignee['specialization_label'])->toBeString();
        }
    });
});
