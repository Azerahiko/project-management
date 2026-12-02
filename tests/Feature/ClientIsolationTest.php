<?php

require_once __DIR__.'/helpers.php';

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Client Isolation', function () {
    beforeEach(function () {
        [$this->admin, $this->pm, $this->developer, $this->reviewer] = createTestUsers();
        $this->client = User::factory()->create([
            'email' => 'client_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
            'email_verified_at' => now(),
            'onboarding_password_changed_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
        $this->client->assignRole('client');
        [$this->project] = createTestProjects($this->admin, $this->pm, $this->developer, $this->client);
        // Add client as project member so project view returns 200 (idempotent: createTestProjects already attaches)
        $this->project->members()->syncWithoutDetaching([$this->client->id => ['role' => 'client']]);
    });

    it('403 client on announcements', function () {
        $this->actingAs($this->client)
            ->get('/announcements')
            ->assertStatus(403);
    });

    it('403 client on collaboration', function () {
        $this->actingAs($this->client)
            ->get('/collaboration')
            ->assertStatus(403);
    });

    it('403 client on tasks', function () {
        $task = Task::factory()->create(['project_id' => $this->project->id]);
        $this->actingAs($this->client)
            ->get("/tasks/{$task->id}")
            ->assertStatus(403);
    });

    it('403 client on users', function () {
        $this->actingAs($this->client)
            ->get('/users')
            ->assertStatus(403);
    });

    it('403 client on documents', function () {
        $this->actingAs($this->client)
            ->get('/documents')
            ->assertStatus(403);
    });

    it('client 200 on projects view', function () {
        $this->actingAs($this->client)
            ->get("/projects/{$this->project->id}")
            ->assertStatus(200);
    });
});
