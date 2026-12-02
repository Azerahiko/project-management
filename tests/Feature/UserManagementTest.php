<?php

use App\Enums\ProjectRole;
use App\Mail\InvitationCreated;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

describe('User Management RBAC', function () {
    beforeEach(function () {
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->admin->assignRole('administrator');

        $this->user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->user->assignRole('developer');
    });

    describe('Web UI access', function () {
        it('allows admin to access user management index', function () {
            $this->actingAs($this->admin)
                ->get('/users')
                ->assertOk();
        });

        it('allows admin to access user management create', function () {
            $this->actingAs($this->admin)
                ->get('/users/create')
                ->assertOk();
        });

        it('denies non-admin access to user management', function () {
            // Non-admin with users.view (developer) can read users list
            $this->actingAs($this->user)
                ->get('/users')
                ->assertOk();

            // But cannot create new users
            $this->actingAs($this->user)
                ->get('/users/create')
                ->assertForbidden();

            // And cannot mutate users via API
            $this->actingAs($this->user)
                ->postJson('/api/users', [
                    'name' => 'New User',
                    'email' => 'new@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertForbidden();
        });
    });

    describe('API CRUD', function () {
        it('allows admin to create user via API', function () {
            $this->actingAs($this->admin)
                ->postJson('/api/users', [
                    'name' => 'New User',
                    'email' => 'new@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertCreated()
                ->assertJsonStructure(['data' => ['id', 'name', 'email']]);

            $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
        });

        it('rejects creating user with already existing invitation email', function () {
            Invitation::create([
                'name' => 'Existing Invite',
                'email' => 'invited@example.com',
                'role' => 'developer',
                'token_hash' => hash('sha256', Str::random(64)),
                'expires_at' => now()->addHours(72),
                'invited_by' => $this->admin->id,
            ]);

            $this->actingAs($this->admin)
                ->postJson('/api/users', [
                    'name' => 'Duplicate User',
                    'email' => 'invited@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('email');
        });

        it('cleans up invitation when deleting user', function () {
            $target = User::factory()->create([
                'email' => 'target-delete@example.com',
                'is_active' => true,
            ]);
            $target->assignRole('developer');

            Invitation::create([
                'name' => $target->name,
                'email' => $target->email,
                'role' => 'developer',
                'token_hash' => hash('sha256', Str::random(64)),
                'expires_at' => now()->addHours(72),
                'invited_by' => $this->admin->id,
            ]);

            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$target->id}")
                ->assertNoContent();

            $this->assertSoftDeleted('users', ['id' => $target->id]);
            $this->assertDatabaseMissing('invitations', ['email' => $target->email]);
        });

        it('sends temporary password in invitation email', function () {
            Mail::fake();

            $this->actingAs($this->admin)
                ->postJson('/api/users', [
                    'name' => 'Temp Password User',
                    'email' => 'temp-email@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertCreated();

            Mail::assertSent(InvitationCreated::class, function ($mail) {
                return $mail->temporaryPassword === 'TemporaryPass123!';
            });
        });

        it('includes invitation URL in email', function () {
            Mail::fake();

            $this->actingAs($this->admin)
                ->postJson('/api/users', [
                    'name' => 'URL Test User',
                    'email' => 'url-test@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertCreated();

            Mail::assertSent(InvitationCreated::class, function ($mail) {
                return $mail->token !== null && $mail->invitation !== null;
            });
        });

        it('denies non-admin creating user via API', function () {
            $this->actingAs($this->user)
                ->postJson('/api/users', [
                    'name' => 'New User',
                    'email' => 'new@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                ])
                ->assertForbidden();
        });

        it('allows admin to update user via API', function () {
            $target = User::factory()->create([
                'email' => 'target@example.com',
                'is_active' => true,
            ]);
            $target->assignRole('developer');

            $this->actingAs($this->admin)
                ->putJson("/api/users/{$target->id}", [
                    'name' => 'Updated Name',
                    'email' => 'updated@example.com',
                    'role' => 'project_manager',
                ])
                ->assertOk()
                ->assertJsonStructure(['data' => ['id', 'name', 'email']]);

            $this->assertDatabaseHas('users', [
                'id' => $target->id,
                'name' => 'Updated Name',
            ]);
        });

        it('denies non-admin updating user via API', function () {
            $target = User::factory()->create([
                'email' => 'target@example.com',
                'is_active' => true,
            ]);
            $target->assignRole('developer');

            $this->actingAs($this->user)
                ->putJson("/api/users/{$target->id}", [
                    'name' => 'Updated Name',
                ])
                ->assertForbidden();
        });

        it('allows admin to delete user via API', function () {
            $target = User::factory()->create([
                'email' => 'target@example.com',
                'is_active' => true,
            ]);
            $target->assignRole('developer');

            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$target->id}")
                ->assertNoContent();

            $this->assertSoftDeleted('users', ['id' => $target->id]);
        });

        it('denies non-admin deleting user via API', function () {
            $target = User::factory()->create([
                'email' => 'target@example.com',
                'is_active' => true,
            ]);
            $target->assignRole('developer');

            $this->actingAs($this->user)
                ->deleteJson("/api/users/{$target->id}")
                ->assertForbidden();
        });

        it('blocks self-delete', function () {
            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$this->admin->id}")
                ->assertForbidden();
        });

        it('blocks deleting last active administrator', function () {
            $otherAdmin = User::factory()->create([
                'email' => 'admin2@example.com',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]);
            $otherAdmin->assignRole('administrator');

            // Deactivate the other admin first
            $otherAdmin->update(['is_active' => false]);

            // Now only this admin is active — try to delete self
            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$this->admin->id}")
                ->assertForbidden();
        });

        it('blocks deactivating last active administrator', function () {
            $otherAdmin = User::factory()->create([
                'email' => 'admin2@example.com',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]);
            $otherAdmin->assignRole('administrator');

            // Deactivate the other admin first
            $otherAdmin->update(['is_active' => false]);

            // Now only this admin is active — try to deactivate self
            $this->actingAs($this->admin)
                ->putJson("/api/users/{$this->admin->id}", [
                    'name' => $this->admin->name,
                    'email' => $this->admin->email,
                    'role' => 'administrator',
                    'is_active' => false,
                ])
                ->assertForbidden();
        });

        it('allows the last active administrator to update their own profile', function () {
            $this->actingAs($this->admin)
                ->putJson("/api/users/{$this->admin->id}", [
                    'name' => 'Updated Administrator',
                    'email' => 'updated-admin@example.com',
                    'role' => 'administrator',
                    'is_active' => true,
                ])
                ->assertOk()
                ->assertJsonPath('data.name', 'Updated Administrator');

            $this->assertDatabaseHas('users', [
                'id' => $this->admin->id,
                'name' => 'Updated Administrator',
                'is_active' => true,
            ]);
        });

        it('blocks demoting the last active administrator', function () {
            $this->actingAs($this->admin)
                ->putJson("/api/users/{$this->admin->id}", [
                    'name' => $this->admin->name,
                    'email' => $this->admin->email,
                    'role' => 'developer',
                ])
                ->assertForbidden();

            expect($this->admin->fresh()->hasRole('administrator'))->toBeTrue();
        });

        it('allows demoting an administrator when another active administrator exists', function () {
            $otherAdmin = User::factory()->create([
                'email' => 'admin2@example.com',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]);
            $otherAdmin->assignRole('administrator');

            $this->actingAs($this->admin)
                ->putJson("/api/users/{$this->admin->id}", [
                    'name' => $this->admin->name,
                    'email' => $this->admin->email,
                    'role' => 'developer',
                ])
                ->assertOk();

            expect($this->admin->fresh()->hasRole('administrator'))->toBeFalse();
            expect($this->admin->fresh()->hasRole('developer'))->toBeTrue();
        });
    });

    describe('Temporary password', function () {
        it('generates a temporary password', function () {
            $response = $this->actingAs($this->admin)
                ->postJson('/api/users/generate-temporary-password')
                ->assertOk()
                ->assertJsonStructure(['temporary_password', 'message']);

            expect($response->json('temporary_password'))->toBeString();
        });

        it('generates a 20 character password with mixed character classes', function () {
            $password = $this->actingAs($this->admin)
                ->postJson('/api/users/generate-temporary-password')
                ->json('temporary_password');

            expect($password)->toHaveLength(20)
                ->and($password)->toMatch('/[A-Z]/')
                ->and($password)->toMatch('/[a-z]/')
                ->and($password)->toMatch('/[0-9]/')
                ->and($password)->toMatch('/[^A-Za-z0-9]/');
        });

        it('returns a different password on each regeneration', function () {
            $first = $this->actingAs($this->admin)
                ->postJson('/api/users/generate-temporary-password')
                ->json('temporary_password');

            $second = $this->actingAs($this->admin)
                ->postJson('/api/users/generate-temporary-password')
                ->json('temporary_password');

            expect($second)->not->toBe($first);
        });

        it('stores the submitted temporary password hashed and usable for login', function () {
            $password = 'TemporaryPass123!';

            $this->actingAs($this->admin)
                ->postJson('/api/users', [
                    'name' => 'Temp Password User',
                    'email' => 'temp-password@example.com',
                    'temporary_password' => $password,
                    'role' => 'developer',
                ])
                ->assertCreated();

            $user = User::where('email', 'temp-password@example.com')->firstOrFail();

            expect($user->password)->not->toBe($password)
                ->and(Hash::check($password, $user->password))->toBeTrue();
        });

        it('does not create a user when generating a temporary password', function () {
            $before = User::count();

            $this->actingAs($this->admin)
                ->postJson('/api/users/generate-temporary-password')
                ->assertOk();

            expect(User::count())->toBe($before);
        });

        it('denies temporary password generation to non-admin users', function () {
            $this->actingAs($this->user)
                ->postJson('/api/users/generate-temporary-password')
                ->assertForbidden();
        });

        it('rate limits temporary password generation', function () {
            $this->actingAs($this->admin);

            for ($i = 0; $i < 60; $i++) {
                $this->postJson('/api/users/generate-temporary-password')->assertOk();
            }

            $this->postJson('/api/users/generate-temporary-password')->assertStatus(429);
        });
    });

    describe('API list and roles', function () {
        it('allows admin to list users with filters', function () {
            $this->actingAs($this->admin)
                ->getJson('/api/users?search=user&role=developer&is_active=true&sort_by=name&sort_direction=asc')
                ->assertOk()
                ->assertJsonStructure([
                    'data',
                    'meta' => ['current_page', 'last_page', 'total'],
                ]);

            $this->actingAs($this->admin)
                ->getJson('/api/users?per_page=-5')
                ->assertOk()
                ->assertJsonPath('meta.per_page', 1);
        });

        it('allows admin to get assignable roles', function () {
            $this->actingAs($this->admin)
                ->getJson('/api/roles')
                ->assertOk()
                ->assertJsonStructure(['data' => [['id', 'name', 'label']]]);
        });

        it('denies non-admin getting assignable roles', function () {
            $client = User::factory()->create(['is_active' => true]);
            $client->assignRole('client');

            $this->actingAs($client)
                ->getJson('/api/roles')
                ->assertForbidden();
        });
    });

    describe('User deletion integrity (C-1)', function () {
        it('prevents deleting a user who owns projects', function () {
            $project = Project::factory()->create(['owner_id' => $this->user->id]);
            ProjectMember::create([
                'project_id' => $project->id,
                'user_id' => $this->user->id,
                'role' => 'owner',
            ]);

            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$this->user->id}")
                ->assertUnprocessable();

            $this->assertDatabaseHas('users', ['id' => $this->user->id]);
            $this->assertDatabaseHas('projects', ['id' => $project->id, 'owner_id' => $this->user->id]);
        });

        it('soft deletes user without owned projects and preserves history', function () {
            // User creates a task in another's project
            $project = Project::factory()->create(['owner_id' => $this->admin->id]);
            ProjectMember::create([
                'project_id' => $project->id,
                'user_id' => $this->user->id,
                'role' => ProjectRole::FRONTEND,
            ]);

            $task = Task::factory()->create([
                'project_id' => $project->id,
                'creator_id' => $this->user->id,
                'assignee_id' => $this->user->id,
            ]);

            $comment = TaskComment::factory()->create([
                'task_id' => $task->id,
                'user_id' => $this->user->id,
            ]);

            $this->actingAs($this->admin)
                ->deleteJson("/api/users/{$this->user->id}")
                ->assertNoContent();

            // User is soft deleted
            $this->assertSoftDeleted('users', ['id' => $this->user->id]);

            // Task and comment remain; creator/assignee still accessible via withTrashed
            $task->refresh();
            expect($task->creator->id)->toBe($this->user->id);
            expect($task->assignee->id)->toBe($this->user->id);

        });
    });

    describe('Role privilege escalation prevention (H-2)', function () {
        it('blocks non-administrators from assigning administrator role via user API even with users.create permission', function () {
            // Grant users.create permission directly to a project_manager
            $pm = User::factory()->create(['is_active' => true]);
            $pm->assignRole('project_manager');
            $pm->givePermissionTo('users.create');

            $response = $this->actingAs($pm)
                ->postJson('/api/users', [
                    'name' => 'New Admin',
                    'email' => 'newadmin@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'administrator',
                    'is_active' => true,
                ]);

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['role']);

            $this->assertDatabaseMissing('users', ['email' => 'newadmin@example.com']);
        });

        it('allows non-administrators with users.create permission to assign developer role', function () {
            $pm = User::factory()->create(['is_active' => true]);
            $pm->assignRole('project_manager');
            $pm->givePermissionTo('users.create');

            $response = $this->actingAs($pm)
                ->postJson('/api/users', [
                    'name' => 'New Developer',
                    'email' => 'newmember@example.com',
                    'temporary_password' => 'TemporaryPass123!',
                    'role' => 'developer',
                    'is_active' => true,
                ]);

            $response->assertCreated();
            $this->assertDatabaseHas('users', ['email' => 'newmember@example.com', 'name' => 'New Developer']);
        });
    });
});

it('logs out user when admin changes their email', function () {
    $this->seed(RolePermissionSeeder::class);

    // Ensure administrator role exists (seeder may not run for tests outside RBAC describe)
    $adminRole = Role::firstOrCreate(
        ['name' => 'administrator', 'guard_name' => 'web'],
        ['name' => 'Administrator']
    );

    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole($adminRole);

    $targetUser = User::factory()->create([
        'email' => 'original@example.com',
        'is_active' => true,
    ]);
    $targetUser->assignRole('developer');

    $originalToken = $targetUser->remember_token;

    $this->actingAs($admin)
        ->put("/api/users/{$targetUser->id}", [
            'email' => 'newemail@example.com',
        ])
        ->assertOk();

    // Assert remember token was rotated
    $targetUser->refresh();
    expect($targetUser->remember_token)->not->toBe($originalToken);

    // Assert session was invalidated (only when using database session driver)
    if (config('session.driver') === 'database') {
        $this->assertDatabaseMissing(config('session.table', 'sessions'), [
            'user_id' => $targetUser->id,
        ]);
    }
});
