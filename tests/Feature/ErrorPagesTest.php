<?php

require_once __DIR__.'/helpers.php';

use App\Models\Invitation;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolePermissionSeeder)->run();
});

it('renders the custom Dijital Code 404 error page without leaking raw Laravel route messages', function () {
    $response = $this->get('/halaman-yang-tidak-ada-sama-sekali');

    $response->assertNotFound()
        ->assertSee('Halaman Tidak Ditemukan')
        ->assertSee('/images/errors/error-404.jpg')
        ->assertSee('Kembali ke Beranda')
        ->assertDontSee('The route halaman-yang-tidak-ada-sama-sekali could not be found');
});

it('renders the custom Dijital Code 403 error page for unauthorized workspace routes', function () {
    $reviewer = User::factory()->create(['is_active' => true]);
    $reviewer->assignRole('reviewer');

    $response = $this->actingAs($reviewer)->get('/roles/permissions');

    $response->assertForbidden()
        ->assertSee('Akses Dibatasi')
        ->assertSee('/images/errors/error-403.jpg')
        ->assertSee('Kembali ke Beranda')
        ->assertDontSee('This action is unauthorized.');
});

it('renders the custom Dijital Code 410 error page with Indonesian copy for expired invitations', function () {
    $rawToken = 'expired-invitation-token-123';

    Invitation::factory()->create([
        'token_hash' => hash('sha256', $rawToken),
        'expires_at' => now()->subHour(),
        'accepted_at' => null,
    ]);

    $response = $this->get(route('invitations.show', ['token' => $rawToken]));

    $response->assertStatus(410)
        ->assertSee('Tautan Tidak Berlaku')
        ->assertSee('Undangan sudah kedaluwarsa.')
        ->assertSee('/images/errors/error-429.jpg');
});

it('renders the custom 419, 429, 500, and 503 error blade views cleanly', function (string $view, string $code, string $heading, string $illustration) {
    $html = view($view)->render();

    expect($html)
        ->toContain($code)
        ->toContain($heading)
        ->toContain($illustration)
        ->toContain('DIJITAL')
        ->toContain('project-theme');
})->with([
    '419' => ['errors.419', '419', 'Sesi Halaman Berakhir', '/images/errors/error-429.jpg'],
    '429' => ['errors.429', '429', 'Batas Percobaan Terlampaui', '/images/errors/error-429.jpg'],
    '500' => ['errors.500', '500', 'Terjadi Gangguan di Server', '/images/errors/error-server.jpg'],
    '503' => ['errors.503', '503', 'Sedang Dalam Pemeliharaan', '/images/errors/error-server.jpg'],
]);
