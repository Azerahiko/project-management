<?php

use App\Mail\InvitationCreated;
use App\Models\Invitation;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole('administrator');
});

it('renders the invitation email with subject, recipient, and activation URL', function () {
    Mail::fake();

    $this->actingAs($this->admin)
        ->postJson('/api/invitations', [
            'name' => 'Render Check',
            'email' => 'render-check@example.com',
            'role' => 'developer',
        ])
        ->assertCreated();

    Mail::assertSent(InvitationCreated::class, function (InvitationCreated $mail) {
        $mail->assertHasSubject('Undangan Bergabung ke '.config('app.name'));
        $mail->assertSeeInHtml(route('invitations.show', ['token' => $mail->token]));
        $mail->assertSeeInHtml('Halo, Render Check!');
        $mail->assertSeeInHtml('Developer');
        $mail->assertSeeInText(route('invitations.show', ['token' => $mail->token]));
        $mail->assertSeeInText('Render Check');

        return $mail->hasTo('render-check@example.com');
    });
});

it('renders the temporary password for administrator-created users', function () {
    Mail::fake();

    $this->actingAs($this->admin)
        ->postJson('/api/users', [
            'name' => 'Password Check',
            'email' => 'password-check@example.com',
            'temporary_password' => 'TemporaryPass123!',
            'role' => 'developer',
        ])
        ->assertCreated();

    Mail::assertSent(InvitationCreated::class, function (InvitationCreated $mail) {
        $mail->assertSeeInHtml('TemporaryPass123!');

        return $mail->hasTo('password-check@example.com');
    });
});

it('serves the activation page from the emailed URL', function () {
    Mail::fake();

    $this->actingAs($this->admin)
        ->postJson('/api/invitations', [
            'name' => 'Link Check',
            'email' => 'link-check@example.com',
            'role' => 'developer',
        ])
        ->assertCreated();

    Mail::assertSent(InvitationCreated::class, function (InvitationCreated $mail) {
        $path = parse_url(route('invitations.show', ['token' => $mail->token]), PHP_URL_PATH);

        auth()->guard('web')->logout();
        auth()->forgetGuards();

        $this->get($path)->assertOk();

        return true;
    });
});

it('resends a new token and invalidates the previous activation URL', function () {
    Mail::fake();

    $this->actingAs($this->admin)
        ->postJson('/api/invitations', [
            'name' => 'Resend Check',
            'email' => 'resend-check@example.com',
            'role' => 'developer',
        ])
        ->assertCreated();

    $firstToken = null;
    Mail::assertSent(InvitationCreated::class, function (InvitationCreated $mail) use (&$firstToken) {
        $firstToken = $mail->token;

        return true;
    });

    $invitation = Invitation::where('email', 'resend-check@example.com')->firstOrFail();

    $this->actingAs($this->admin)
        ->postJson("/api/invitations/{$invitation->id}/resend")
        ->assertOk();

    $secondToken = null;
    Mail::assertSent(InvitationCreated::class, function (InvitationCreated $mail) use (&$secondToken, $firstToken) {
        $secondToken = $mail->token;

        $mail->assertSeeInHtml(route('invitations.show', ['token' => $mail->token]));

        return $mail->token !== $firstToken;
    });

    auth()->guard('web')->logout();
    auth()->forgetGuards();

    $oldPath = parse_url(route('invitations.show', ['token' => $firstToken]), PHP_URL_PATH);
    $newPath = parse_url(route('invitations.show', ['token' => $secondToken]), PHP_URL_PATH);

    $this->get($oldPath)->assertNotFound();
    $this->get($newPath)->assertOk();
});

it('reports a visible error and keeps the account when SMTP delivery fails', function () {
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => 1,
        'mail.mailers.smtp.username' => null,
        'mail.mailers.smtp.password' => null,
        'mail.mailers.smtp.scheme' => null,
    ]);
    Mail::purge();

    $this->actingAs($this->admin)
        ->postJson('/api/invitations', [
            'name' => 'SMTP Failure',
            'email' => 'smtp-failure@example.com',
            'role' => 'developer',
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.form.0', 'Pengguna dibuat, tetapi email undangan gagal dikirim. Periksa konfigurasi email, lalu gunakan tombol "Kirim Ulang Undangan".');

    $this->assertDatabaseHas('users', ['email' => 'smtp-failure@example.com']);
    $this->assertDatabaseHas('invitations', ['email' => 'smtp-failure@example.com']);
});
