<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DummyUserSeeder extends Seeder
{
    /**
     * Create the full 2026 demo team (11 accounts).
     *
     * 2 PM, 2 Reviewer, 3 Client, 4 Developer. Semua password `password`,
     * email terverifikasi, onboarding selesai, avatar null (initials otomatis).
     * Spesialisasi hanya di project_members, bukan role global.
     */
    public function run(): void
    {
        $users = [
            // PM
            ['name' => 'Budi Santoso', 'email' => 'pm@example.com', 'role' => Roles::PROJECT_MANAGER],
            ['name' => 'Siti Rahmawati', 'email' => 'pm2@example.com', 'role' => Roles::PROJECT_MANAGER],
            // Reviewer
            ['name' => 'Dewi Lestari', 'email' => 'reviewer@example.com', 'role' => Roles::REVIEWER],
            ['name' => 'Agus Pratama', 'email' => 'reviewer2@example.com', 'role' => Roles::REVIEWER],
            // Client
            ['name' => 'Rudi Hartono', 'email' => 'client@example.com', 'role' => Roles::CLIENT],
            ['name' => 'Maya Kusuma', 'email' => 'client2@example.com', 'role' => Roles::CLIENT],
            ['name' => 'Hendra Wijaya', 'email' => 'client3@example.com', 'role' => Roles::CLIENT],
            // Developer
            ['name' => 'Andi Pratama', 'email' => 'developer@example.com', 'role' => Roles::DEVELOPER],
            ['name' => 'Rina Wulandari', 'email' => 'frontend@example.com', 'role' => Roles::DEVELOPER],
            ['name' => 'Dimas Setiawan', 'email' => 'backend@example.com', 'role' => Roles::DEVELOPER],
            ['name' => 'Fani Anggraini', 'email' => 'uiux@example.com', 'role' => Roles::DEVELOPER],
        ];

        $now = now();

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make('password'),
                    'is_active' => true,
                    'avatar' => null,
                    'email_verified_at' => $now,
                    'onboarding_password_changed_at' => $now,
                    'onboarding_completed_at' => $now,
                ]
            );

            $user->syncRoles($data['role']);
        }

        $this->command?->info('Dummy users seeded (11 accounts, password: password).');
    }
}
