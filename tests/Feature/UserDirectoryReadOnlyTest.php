<?php

require_once __DIR__.'/helpers.php';

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('User Directory Read-Only', function () {
    beforeEach(function () {
        [$this->admin, $this->pm, $this->developer] = createTestUsers();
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
    });

    it('users view accessible for developer', function () {
        $this->actingAs($this->developer)
            ->get('/users')
            ->assertStatus(200);
    });

    it('users view blocked for client', function () {
        $this->actingAs($this->client)
            ->get('/users')
            ->assertStatus(403);
    });

    it('user detail accessible for developer', function () {
        $this->actingAs($this->developer)
            ->get("/users/{$this->developer->id}")
            ->assertStatus(200);
    });

    it('user detail blocked for client', function () {
        $this->actingAs($this->client)
            ->get("/users/{$this->client->id}")
            ->assertStatus(403);
    });
});
