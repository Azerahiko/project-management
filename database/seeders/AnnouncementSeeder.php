<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Seeder;

class AnnouncementSeeder extends Seeder
{
    /**
     * Seed announcements internal 2026.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();
        $budi = User::where('email', 'pm@example.com')->first();
        $siti = User::where('email', 'pm2@example.com')->first();

        if (! $admin) {
            return;
        }

        // Hapus pengumuman lama.
        Announcement::whereIn('title', [
            'Selamat Datang di Tasks Flow',
            'Pengingat Sprint Review Minggu Ini',
            'Pembaruan Panduan Penulisan Tugas',
        ])->delete();

        $announcements = [
            [
                'author' => $admin,
                'title' => 'Kickoff Sprint Q1 2026 Workspace Tasks Flow',
                'body' => "Halo tim!\n\nSprint Q1 2026 resmi dimulai. Gunakan menu Timeline Gantt untuk melihat jadwal proyek, dan halaman Pengumuman Tim untuk informasi penting seputar pekerjaan.\n\nSelamat bekerja.",
                'is_pinned' => true,
                'published_at' => now()->subDays(10),
            ],
            [
                'author' => $budi ?? $admin,
                'title' => 'Jadwal Review & Demo Fitur Proyek',
                'body' => "Jadwal review dan demo fitur proyek telah diterbitkan.\n\nMohon setiap pemilik tugas memperbarui status tugas sebelum sesi review dimulai agar diskusi berjalan efektif.",
                'is_pinned' => false,
                'published_at' => now()->subDays(5),
            ],
            [
                'author' => $siti ?? $admin,
                'title' => 'Panduan State-Driven Auto-Handoff Reviewer',
                'body' => "Panduan alur State-Driven Auto-Handoff untuk Reviewer sudah tersedia.\n\nTugas yang diserahkan ke review akan ditetapkan kepada reviewer sebagai assignee. Keputusan approved/revision/rejected dicatat dengan decision_type pada komentar tugas.",
                'is_pinned' => false,
                'published_at' => now()->subDays(2),
            ],
            [
                'author' => $admin,
                'title' => 'Pengingat Update Status Task Harian',
                'body' => "Pengingat untuk memperbarui status task harian setiap sore.\n\nPastikan semua tugas yang sedang dikerjakan memiliki status terkini di dashboard timeline.",
                'is_pinned' => false,
                'published_at' => now()->subHours(6),
            ],
        ];

        foreach ($announcements as $announcement) {
            Announcement::firstOrCreate(
                ['title' => $announcement['title']],
                [
                    'user_id' => $announcement['author']->id,
                    'body' => $announcement['body'],
                    'is_pinned' => $announcement['is_pinned'],
                    'published_at' => $announcement['published_at'],
                ]
            );
        }

        $this->command?->info('Pengumuman internal 2026 telah dibuat.');
    }
}
