<?php

require_once __DIR__.'/helpers.php';

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Task Assignee Role', function () {
    beforeEach(function () {
        [$this->admin, $this->pm, $this->developer, $this->reviewer] = createTestUsers();
        $this->client = User::factory()->create([
            'email' => 'client_assignee@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->client->assignRole('client');
        [$this->project] = createTestProjects($this->admin, $this->pm, $this->developer, $this->client);
    });

    it('dropdown assignee excludes client role', function () {
        $this->actingAs($this->developer)
            ->get("/api/projects/{$this->project->id}/assignees")
            ->assertStatus(200);

        $assignees = $this->getJson("/api/projects/{$this->project->id}/assignees")->json('data');
        $clientAssignees = array_filter($assignees, function ($u) {
            return in_array('client', $u['roles'] ?? []);
        });
        expect($clientAssignees)->toBeEmpty();
    });

    it('422 when assignee_id is client on StoreTaskRequest', function () {
        $this->actingAs($this->pm)
            ->postJson('/api/tasks', [
                'title' => 'Test Task',
                'description' => 'Test',
                'project_id' => $this->project->id,
                'assignee_id' => $this->client->id,
            ])
            ->assertStatus(422)
            ->assertSee('Assignee harus anggota proyek dengan peran Developer.');
    });

    it('422 when assignee_id is client on UpdateTaskRequest', function () {
        $task = Task::factory()->create(['project_id' => $this->project->id, 'assignee_id' => $this->developer->id]);

        $this->actingAs($this->pm)
            ->putJson("/api/tasks/{$task->id}", [
                'assignee_id' => $this->client->id,
            ])
            ->assertStatus(422)
            ->assertSee('Assignee harus anggota proyek dengan peran Developer.');
    });

    it('project manager can assign developer as assignee', function () {
        $this->actingAs($this->pm)
            ->postJson('/api/tasks', [
                'title' => 'Test Task',
                'description' => 'Test',
                'project_id' => $this->project->id,
                'assignee_id' => $this->developer->id,
            ])
            ->assertStatus(201);
    });
});
