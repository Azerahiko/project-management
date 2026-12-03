<?php

require_once __DIR__.'/helpers.php';

use App\Models\ChatMessage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
beforeEach(function () {
    (new RolePermissionSeeder)->run();

    [$this->admin, $this->pm, $this->developer] = createTestUsers();

    $this->reviewer = User::factory()->create([
        'email' => 'reviewer_chat_'.uniqid().'@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
        'email_verified_at' => now(),
        'onboarding_password_changed_at' => now(),
        'onboarding_completed_at' => now(),
    ]);
    $this->reviewer->assignRole('reviewer');

    $this->client = User::factory()->create([
        'email' => 'client_chat_'.uniqid().'@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
        'email_verified_at' => now(),
        'email_verified_at' => now(),
        'onboarding_password_changed_at' => now(),
        'onboarding_completed_at' => now(),
    ]);
    $this->client->assignRole('client');

    $this->inactive = User::factory()->create([
        'email' => 'inactive_chat_'.uniqid().'@example.com',
        'password' => bcrypt('password'),
        'is_active' => false,
        'email_verified_at' => now(),
    ]);
    $this->inactive->assignRole('developer');
});

it('allows permitted roles to open the chat page', function () {
    foreach ([$this->admin, $this->pm, $this->reviewer, $this->developer] as $user) {
        $this->actingAs($user)->get('/chat')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Chat/Index')->has('mentionableUsers'));
    }
});

it('forbids clients from opening the chat page', function () {
    $this->actingAs($this->client)->get('/chat')->assertForbidden();
});

it('returns messages and mentionable users without clients or inactive users', function () {
    ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'Halo tim',
    ]);
    ChatMessage::factory()->create([
        'user_id' => $this->pm->id,
        'body' => 'Halo juga',
    ]);

    $response = $this->actingAs($this->developer)->getJson('/api/chat');
    $response->assertOk();

    $response->assertJsonStructure([
        'messages' => [
            '*' => ['id', 'body', 'mentions', 'created_at', 'can_delete', 'user', 'reply_to'],
        ],
        'mentionable_users' => [
            '*' => ['id', 'name', 'avatar', 'initials', 'role_label'],
        ],
    ]);

    $mentionableIds = collect($response->json('mentionable_users'))->pluck('id')->toArray();
    expect($mentionableIds)->not()->toContain($this->client->id);
    expect($mentionableIds)->not()->toContain($this->inactive->id);

    $bodies = collect($response->json('messages'))->pluck('body')->toArray();
    expect($bodies)->toBe(['Halo tim', 'Halo juga']);
});

it('returns only the latest sixty messages when after_id is absent', function () {
    for ($i = 1; $i <= 65; $i++) {
        ChatMessage::factory()->create([
            'user_id' => $this->developer->id,
            'body' => "pesan {$i}",
        ]);
    }

    $response = $this->actingAs($this->developer)->getJson('/api/chat');
    $response->assertOk();
    $response->assertJsonCount(60, 'messages');

    $bodies = collect($response->json('messages'))->pluck('body')->toArray();
    expect($bodies[0])->toBe('pesan 6');
    expect($bodies[count($bodies) - 1])->toBe('pesan 65');
});

it('returns only messages newer than after_id in ascending order', function () {
    $first = ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'pesan 1',
    ]);
    ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'pesan 2',
    ]);
    ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'pesan 3',
    ]);

    $response = $this->actingAs($this->developer)
        ->getJson('/api/chat?after_id='.$first->id);
    $response->assertOk();
    $response->assertJsonCount(2, 'messages');

    $bodies = collect($response->json('messages'))->pluck('body')->toArray();
    expect($bodies)->toBe(['pesan 2', 'pesan 3']);
});

it('allows a developer to post a message', function () {
    $response = $this->actingAs($this->developer)
        ->postJson('/api/chat', ['body' => 'Halo tim']);
    $response->assertCreated();
    $response->assertJsonPath('message.body', 'Halo tim');

    $this->assertDatabaseHas('global_chat_messages', [
        'user_id' => $this->developer->id,
        'body' => 'Halo tim',
    ]);

    $message = ChatMessage::latest('id')->first();
    expect($message->mentions)->toBe([]);
});

it('filters client ids out of mention_ids', function () {
    $response = $this->actingAs($this->developer)
        ->postJson('/api/chat', [
            'body' => 'Halo @Klien dan @Dev',
            'mention_ids' => [$this->client->id, $this->developer->id],
        ]);
    $response->assertCreated();

    $message = ChatMessage::latest('id')->first();
    expect($message->mentions)->toBe([$this->developer->id]);
});

it('validates chat message payloads', function () {
    $this->actingAs($this->developer)
        ->postJson('/api/chat', ['body' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body']);

    $this->actingAs($this->developer)
        ->postJson('/api/chat', ['body' => str_repeat('a', 2001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body']);

    $this->actingAs($this->developer)
        ->postJson('/api/chat', [
            'body' => 'Valid body',
            'reply_to_id' => 999999,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reply_to_id']);
});

it('stores reply_to_id and exposes the quote payload', function () {
    $parent = ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'Pesan induk',
    ]);

    $response = $this->actingAs($this->developer)
        ->postJson('/api/chat', [
            'body' => 'Balas pesan induk',
            'reply_to_id' => $parent->id,
        ]);
    $response->assertCreated();
    $response->assertJsonPath('message.reply_to.id', $parent->id);
    $response->assertJsonPath('message.reply_to.body', 'Pesan induk');
});

it('forbids clients from posting messages', function () {
    $this->actingAs($this->client)
        ->postJson('/api/chat', ['body' => 'Halo'])
        ->assertForbidden();
});

it('lets the author delete their own message', function () {
    $message = ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'Akan dihapus',
    ]);

    $this->actingAs($this->developer)
        ->deleteJson("/api/chat/{$message->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('global_chat_messages', ['id' => $message->id]);
});

it('forbids a developer from deleting another user message', function () {
    $message = ChatMessage::factory()->create([
        'user_id' => $this->pm->id,
        'body' => 'Pesan PM',
    ]);

    $this->actingAs($this->developer)
        ->deleteJson("/api/chat/{$message->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('global_chat_messages', ['id' => $message->id]);
});

it('lets an administrator delete any message', function () {
    $message = ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'Pesan developer',
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/chat/{$message->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('global_chat_messages', ['id' => $message->id]);
});

it('sets can_delete per viewer', function () {
    $message = ChatMessage::factory()->create([
        'user_id' => $this->developer->id,
        'body' => 'Pesan developer',
    ]);

    $devResponse = $this->actingAs($this->developer)->getJson('/api/chat');
    $devMessage = collect($devResponse->json('messages'))->firstWhere('id', $message->id);
    expect($devMessage['can_delete'])->toBeTrue();

    $pmResponse = $this->actingAs($this->pm)->getJson('/api/chat');
    $pmMessage = collect($pmResponse->json('messages'))->firstWhere('id', $message->id);
    expect($pmMessage['can_delete'])->toBeFalse();
});
