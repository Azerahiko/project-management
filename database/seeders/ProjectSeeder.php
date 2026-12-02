<?php

namespace Database\Seeders;

use App\Enums\ProjectPriority;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ProjectSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $budi = User::where('email', 'pm@example.com')->first();
        $siti = User::where('email', 'pm2@example.com')->first();
        $dewi = User::where('email', 'reviewer@example.com')->first();
        $agus = User::where('email', 'reviewer2@example.com')->first();
        $rudi = User::where('email', 'client@example.com')->first();
        $maya = User::where('email', 'client2@example.com')->first();
        $hendra = User::where('email', 'client3@example.com')->first();
        $rina = User::where('email', 'frontend@example.com')->first();
        $dimas = User::where('email', 'backend@example.com')->first();
        $andi = User::where('email', 'developer@example.com')->first();
        $fani = User::where('email', 'uiux@example.com')->first();

        // Hapus proyek usang/random yang tidak termasuk dalam dataset 2026.
        Project::whereIn('name', [
            'Redesain Website Perusahaan',
            'Sistem Manajemen Inventaris',
            'Migrasi Server ke Cloud',
            'Aplikasi Mobile Internal',
            'Laporan Tahunan 2024',
        ])->forceDelete();

        // Helper: wajib isi role, project_role, dan specialization eksplisit
        // karena WithoutModelEvents mematikan hook saving ProjectMember.
        $addMember = function (Project $project, User $user, string $role, ProjectRole $projectRole, ?ProjectRole $specialization = null) {
            ProjectMember::updateOrCreate(
                ['project_id' => $project->id, 'user_id' => $user->id],
                [
                    'role' => $role,
                    'project_role' => $projectRole,
                    'specialization' => $specialization,
                    'joined_at' => $project->start_date->copy()->subDays(5),
                ]
            );
        };

        // Proyek 1: Portal E-Commerce & Manajemen Stok (Owner: Budi, Client: Rudi)
        $project1 = Project::updateOrCreate(
            ['name' => 'Portal E-Commerce & Manajemen Stok'],
            [
                'description' => 'Portal penjualan online dengan manajemen stok produk, integrasi pembayaran, dan laporan penjualan real-time.',
                'status' => ProjectStatus::ACTIVE,
                'priority' => ProjectPriority::HIGH,
                'start_date' => Carbon::parse('2026-10-01'),
                'end_date' => Carbon::parse('2027-02-28'),
                'owner_id' => $budi->id,
            ]
        );

        $addMember($project1, $budi, 'owner', ProjectRole::OWNER);
        $addMember($project1, $siti, 'manager', ProjectRole::MANAGER);
        $addMember($project1, $dewi, 'reviewer', ProjectRole::REVIEWER);
        $addMember($project1, $rudi, 'client', ProjectRole::CLIENT);
        $addMember($project1, $rina, 'frontend', ProjectRole::DEVELOPER, ProjectRole::FRONTEND);
        $addMember($project1, $dimas, 'backend', ProjectRole::DEVELOPER, ProjectRole::BACKEND);
        $addMember($project1, $andi, 'fullstack', ProjectRole::DEVELOPER, ProjectRole::FULLSTACK);
        $addMember($project1, $fani, 'ui_ux', ProjectRole::DEVELOPER, ProjectRole::UI_UX);

        // Proyek 2: Sistem Informasi Akademik Terpadu (Owner: Siti, Client: Maya)
        $project2 = Project::updateOrCreate(
            ['name' => 'Sistem Informasi Akademik Terpadu'],
            [
                'description' => 'Sistem akademik untuk manajemen data mahasiswa, mata kuliah, nilai, dan jadwal kuliah terpadu.',
                'status' => ProjectStatus::ACTIVE,
                'priority' => ProjectPriority::CRITICAL,
                'start_date' => Carbon::parse('2026-09-01'),
                'end_date' => Carbon::parse('2027-01-31'),
                'owner_id' => $siti->id,
            ]
        );

        $addMember($project2, $siti, 'owner', ProjectRole::OWNER);
        $addMember($project2, $budi, 'manager', ProjectRole::MANAGER);
        $addMember($project2, $agus, 'reviewer', ProjectRole::REVIEWER);
        $addMember($project2, $maya, 'client', ProjectRole::CLIENT);
        $addMember($project2, $rina, 'frontend', ProjectRole::DEVELOPER, ProjectRole::FRONTEND);
        $addMember($project2, $dimas, 'backend', ProjectRole::DEVELOPER, ProjectRole::BACKEND);
        $addMember($project2, $andi, 'fullstack', ProjectRole::DEVELOPER, ProjectRole::FULLSTACK);
        $addMember($project2, $fani, 'ui_ux', ProjectRole::DEVELOPER, ProjectRole::UI_UX);

        // Proyek 3: Aplikasi Mobile Layanan Pelanggan (Owner: Budi, Client: Hendra)
        $project3 = Project::updateOrCreate(
            ['name' => 'Aplikasi Mobile Layanan Pelanggan'],
            [
                'description' => 'Aplikasi mobile layanan pelanggan dengan fitur antrian, pemesanan, dan pelacakan pesanan secara real-time.',
                'status' => ProjectStatus::ACTIVE,
                'priority' => ProjectPriority::HIGH,
                'start_date' => Carbon::parse('2026-11-01'),
                'end_date' => Carbon::parse('2027-03-31'),
                'owner_id' => $budi->id,
            ]
        );

        $addMember($project3, $budi, 'owner', ProjectRole::OWNER);
        $addMember($project3, $siti, 'manager', ProjectRole::MANAGER);
        $addMember($project3, $dewi, 'reviewer', ProjectRole::REVIEWER);
        $addMember($project3, $hendra, 'client', ProjectRole::CLIENT);
        $addMember($project3, $rina, 'frontend', ProjectRole::DEVELOPER, ProjectRole::FRONTEND);
        $addMember($project3, $dimas, 'backend', ProjectRole::DEVELOPER, ProjectRole::BACKEND);
        $addMember($project3, $andi, 'fullstack', ProjectRole::DEVELOPER, ProjectRole::FULLSTACK);
        $addMember($project3, $fani, 'ui_ux', ProjectRole::DEVELOPER, ProjectRole::UI_UX);

        $this->command?->info('3 proyek 2026 dengan komposisi member lengkap telah dibuat.');
    }
}
