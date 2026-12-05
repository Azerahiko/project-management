<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

describe('Remember me cookie', function () {
    it('does not set the recaller cookie when remember is false', function () {
        $user = User::factory()->create([
            'email' => 'no-remember@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email' => 'no-remember@example.com',
            'password' => 'password',
            'remember' => false,
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($user);
    });

    it('sets the recaller cookie when remember is true', function () {
        $user = User::factory()->create([
            'email' => 'remember@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email' => 'remember@example.com',
            'password' => 'password',
            'remember' => true,
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($user);
    });
});
