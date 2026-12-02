<?php

require_once __DIR__.'/helpers.php';

use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Project Comment', function () {
    beforeEach(function () {
        [$this->admin, $this->pm, $this->developer, $this->reviewer] = createTestUsers();
        $this->client = User::factory()->create([
            'email' => 'client_comment@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->client->assignRole('client');
        [$this->project] = createTestProjects($this->admin, $this->pm, $this->developer, $this->client);
        // Add client as project member (idempotent: createTestProjects already attaches)
        $this->project->members()->syncWithoutDetaching([$this->client->id => ['role' => 'client']]);
    });

    it('developer can view project comments', function () {
        $this->actingAs($this->developer)
            ->get("/api/projects/{$this->project->id}/comments")
            ->assertStatus(200);
    });

    it('client can view project comments', function () {
        $this->actingAs($this->client)
            ->get("/api/projects/{$this->project->id}/comments")
            ->assertStatus(200);
    });

    it('developer can create project comment', function () {
        $this->actingAs($this->developer)
            ->postJson("/api/projects/{$this->project->id}/comments", [
                'content' => 'Test comment',
            ])
            ->assertStatus(201);
    });

    it('client can create project comment', function () {
        $this->actingAs($this->client)
            ->postJson("/api/projects/{$this->project->id}/comments", [
                'content' => 'Test comment',
            ])
            ->assertStatus(201);
    });

    it('comment update only by administrator or owner', function () {
        $comment = new ProjectComment([
            'project_id' => $this->project->id,
            'user_id' => $this->developer->id,
            'content' => 'Test comment',
        ]);
        $comment->save();

        // Developer (owner) can update
        $this->actingAs($this->developer)
            ->putJson("/api/project-comments/{$comment->id}", [
                'content' => 'Updated comment',
            ])
            ->assertStatus(200);

        // Client cannot update
        $this->actingAs($this->client)
            ->putJson("/api/project-comments/{$comment->id}", [
                'content' => 'Updated comment',
            ])
            ->assertStatus(403);
    });

    it('comment delete by owner returns 204', function () {
        $comment = new ProjectComment([
            'project_id' => $this->project->id,
            'user_id' => $this->developer->id,
            'content' => 'Test comment',
        ]);
        $comment->save();

        // Developer (owner) can delete
        $this->actingAs($this->developer)
            ->delete("/api/project-comments/{$comment->id}")
            ->assertStatus(204);
    });

    it('client cannot delete developer-owned comment', function () {
        $comment = new ProjectComment([
            'project_id' => $this->project->id,
            'user_id' => $this->developer->id,
            'content' => 'Test comment',
        ]);
        $comment->save();

        // Client cannot delete comment owned by developer - policy: only owner or admin
        $this->actingAs($this->client)
            ->delete("/api/project-comments/{$comment->id}")
            ->assertStatus(403);
    });

    it('client can read own comment on project they belong to', function () {
        $comment = new ProjectComment([
            'project_id' => $this->project->id,
            'user_id' => $this->client->id,
            'content' => 'Test comment',
        ]);
        $comment->save();

        // Client can read
        $this->actingAs($this->client)
            ->get("/api/projects/{$this->project->id}/comments")
            ->assertStatus(200);

        // Client can delete own comment (as author) - policy allows author to delete
        $this->actingAs($this->client)
            ->delete("/api/project-comments/{$comment->id}")
            ->assertStatus(204);
    });
});
