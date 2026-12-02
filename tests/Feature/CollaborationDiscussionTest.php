<?php

require_once __DIR__.'/helpers.php';

use App\Models\CollaborationThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Collaboration Discussion', function () {
    beforeEach(function () {
        [$this->admin, $this->pm, $this->developer] = createTestUsers();
        $this->reviewer = User::factory()->create([
            'email' => 'reviewer_collab_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
            'email_verified_at' => now(),
            'onboarding_password_changed_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
        $this->reviewer->assignRole('reviewer');
        $this->client = User::factory()->create([
            'email' => 'client_collab_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
            'email_verified_at' => now(),
            'onboarding_password_changed_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
        $this->client->assignRole('client');
        [$this->project] = createTestProjects($this->admin, $this->pm, $this->developer, $this->client);
    });

    it('developer can view collaboration threads', function () {
        $this->actingAs($this->developer)
            ->get('/api/collaboration/threads')
            ->assertStatus(200);
    });

    it('reviewer can view collaboration threads', function () {
        $this->actingAs($this->reviewer)
            ->get('/api/collaboration/threads')
            ->assertStatus(200);
    });

    it('403 client on collaboration threads', function () {
        $this->actingAs($this->client)
            ->get('/api/collaboration/threads')
            ->assertStatus(403);
    });

    it('developer can create collaboration thread', function () {
        $this->actingAs($this->developer)
            ->postJson('/api/collaboration/threads', [
                'title' => 'Test Thread',
                'content' => 'Test content',
            ])
            ->assertStatus(201);
    });

    it('403 client on create collaboration thread', function () {
        $this->actingAs($this->client)
            ->postJson('/api/collaboration/threads', [
                'title' => 'Test Thread',
                'content' => 'Test content',
            ])
            ->assertStatus(403);
    });

    it('developer can create reply', function () {
        $this->actingAs($this->developer)
            ->postJson('/api/collaboration/threads', [
                'title' => 'Test Thread',
                'content' => 'Test content',
            ]);

        $thread = CollaborationThread::latest('id')->first();
        $this->actingAs($this->developer)
            ->postJson("/api/collaboration/threads/{$thread->id}/replies", [
                'content' => 'Test reply',
            ])
            ->assertStatus(201);
    });

    it('403 client on create reply', function () {
        // Create a thread first
        $this->actingAs($this->developer)
            ->postJson('/api/collaboration/threads', [
                'title' => 'Thread for Reply Test',
                'content' => 'Test content',
            ]);

        $thread = CollaborationThread::latest('id')->first();
        $this->actingAs($this->client)
            ->postJson("/api/collaboration/threads/{$thread->id}/replies", [
                'content' => 'Test reply',
            ])
            ->assertStatus(403);
    });

    it('developer can delete thread', function () {
        $this->actingAs($this->developer)
            ->postJson('/api/collaboration/threads', [
                'title' => 'Thread to Delete',
                'content' => 'Content',
            ]);

        $thread = CollaborationThread::latest('id')->first();
        $this->actingAs($this->developer)
            ->delete("/api/collaboration/threads/{$thread->id}")
            ->assertStatus(204);
    });

    it('403 client on delete thread', function () {
        $this->actingAs($this->client)
            ->delete('/api/collaboration/threads/1')
            ->assertStatus(403);
    });

    it('creator can delete their own thread', function () {
        $this->actingAs($this->developer)
            ->postJson('/api/collaboration/threads', [
                'title' => 'My Thread',
                'content' => 'Content',
            ]);

        $thread = CollaborationThread::latest('id')->first();
        $this->actingAs($this->developer)
            ->delete("/api/collaboration/threads/{$thread->id}")
            ->assertStatus(204);
    });
});
