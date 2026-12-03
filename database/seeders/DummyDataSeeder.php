<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskStatusChanged;
use App\Services\NotificationSender;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DummyDataSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed 18 tugas (6 skenario alur kerja per proyek) pada 3 proyek ProjectSeeder.
     * Aman dijalankan ulang: activities & comments lama dibersihkan sebelum timeline baru.
     * Tidak ada faker acak untuk data alur kerja inti; timestamp ditentukan secara eksplisit.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();
        if (! $admin) {
            $this->command?->warn('Admin user not found, run AdminUserSeeder first.');

            return;
        }

        $budi = User::where('email', 'pm@example.com')->first();
        $siti = User::where('email', 'pm2@example.com')->first();
        $dewi = User::where('email', 'reviewer@example.com')->first();
        $agus = User::where('email', 'reviewer2@example.com')->first();
        $rina = User::where('email', 'frontend@example.com')->first();
        $dimas = User::where('email', 'backend@example.com')->first();
        $andi = User::where('email', 'developer@example.com')->first();
        $fani = User::where('email', 'uiux@example.com')->first();

        $projects = [
            [
                'name' => 'Portal E-Commerce & Manajemen Stok',
                'creator' => $budi,
                'reviewer' => $dewi,
                'daysAgo' => 4,
            ],
            [
                'name' => 'Sistem Informasi Akademik Terpadu',
                'creator' => $siti,
                'reviewer' => $agus,
                'daysAgo' => 14,
            ],
            [
                'name' => 'Aplikasi Mobile Layanan Pelanggan',
                'creator' => $budi,
                'reviewer' => $dewi,
                'daysAgo' => 24,
            ],
        ];

        $devs = [
            'frontend' => $rina,
            'backend' => $dimas,
            'fullstack' => $andi,
            'ui_ux' => $fani,
        ];

        $notificationSender = app(NotificationSender::class);

        foreach ($projects as $proj) {
            $project = Project::where('name', $proj['name'])->first();
            if (! $project) {
                continue;
            }

            $this->seedProject(
                $project,
                $proj['creator'],
                $proj['reviewer'],
                $devs,
                $proj['daysAgo'],
                $notificationSender,
            );
        }

        $this->seedGlobalChat();

        $this->command?->info('18 dummy task dengan timeline & komentar alur kerja telah dibuat.');
    }

    /**
     * Seed 12 pesan Global Chat tahun 2026. Idempoten: firstOrCreate + stamp().
     */
    private function seedGlobalChat(): void
    {
        $emails = [
            'budi' => 'pm@example.com',
            'dewi' => 'reviewer@example.com',
            'agus' => 'reviewer2@example.com',
            'rina' => 'frontend@example.com',
            'dimas' => 'backend@example.com',
            'andi' => 'developer@example.com',
            'fani' => 'uiux@example.com',
            'admin' => 'admin@example.com',
        ];

        $users = [];

        foreach ($emails as $key => $email) {
            $users[$key] = User::where('email', $email)->first();
        }

        if (in_array(null, $users, true)) {
            $this->command?->warn('Beberapa user tidak ditemukan untuk seeding Global Chat.');

            return;
        }

        $stamp = function (ChatMessage $message, Carbon $at): void {
            $message->forceFill([
                'created_at' => $at,
                'updated_at' => $at,
            ])->saveQuietly();
        };

        $messages = [
            [
                'author' => 'budi',
                'at' => '2026-12-01 09:00',
                'body' => 'Selamat pagi tim. Sprint Q1 2026 resmi dimulai. Fokus kita minggu ini: checkout, stok, dan performa katalog.',
                'reply_to' => null,
                'mentions' => ['rina', 'dimas'],
            ],
            [
                'author' => 'rina',
                'at' => '2026-12-01 09:12',
                'body' => 'Pagi Budi. Komponen checkout sudah aku siapkan, tinggal integrasi validasi stok.',
                'reply_to' => 1,
                'mentions' => ['dimas'],
            ],
            [
                'author' => 'dimas',
                'at' => '2026-12-01 09:18',
                'body' => 'Endpoint stok sudah tersedia di /api/stock/availability. Aku kirim contoh payload di dokumentasi.',
                'reply_to' => 2,
                'mentions' => ['rina'],
            ],
            [
                'author' => 'dewi',
                'at' => '2026-12-01 10:05',
                'body' => 'Aku mulai review alur checkout hari ini. Tolong pastikan state error dan loading sudah tercover.',
                'reply_to' => 1,
                'mentions' => ['rina', 'dimas'],
            ],
            [
                'author' => 'fani',
                'at' => '2026-12-01 10:22',
                'body' => 'Untuk halaman katalog, aku sudah update spacing dan empty state. Mockup terbaru ada di Figma tim.',
                'reply_to' => null,
                'mentions' => [],
            ],
            [
                'author' => 'budi',
                'at' => '2026-12-01 13:40',
                'body' => 'Terima kasih Fani. Tolong tambahkan catatan perubahan di deskripsi tugas agar reviewer tahu konteksnya.',
                'reply_to' => 5,
                'mentions' => ['fani'],
            ],
            [
                'author' => 'andi',
                'at' => '2026-12-02 08:50',
                'body' => 'Aku bantu cek query katalog yang lambat kemarin. Setelah analisis, indeks komposit perlu ditambah di product_id, created_at.',
                'reply_to' => null,
                'mentions' => ['dimas'],
            ],
            [
                'author' => 'dimas',
                'at' => '2026-12-02 09:05',
                'body' => 'Setuju. Aku tambahkan migrasi indeksnya sore ini, lalu ukur ulang response time.',
                'reply_to' => 7,
                'mentions' => ['andi'],
            ],
            [
                'author' => 'dewi',
                'at' => '2026-12-02 09:30',
                'body' => 'Setelah indeks terpasang, kirim angka before/after ke thread ini. Aku butuh untuk checklist rilis.',
                'reply_to' => 8,
                'mentions' => ['dimas', 'andi'],
            ],
            [
                'author' => 'rina',
                'at' => '2026-12-03 08:45',
                'body' => 'Pagi, aku lanjut QA checkout. Ada satu kasus: tombol bayar tetap aktif saat stok habis. Aku buat tugas baru ya.',
                'reply_to' => null,
                'mentions' => ['budi', 'dewi'],
            ],
            [
                'author' => 'budi',
                'at' => '2026-12-03 08:52',
                'body' => 'Baik, assign ke Dimas untuk validasi backend, Rina untuk disable tombol di frontend. Dewi tolong review setelah fix.',
                'reply_to' => 10,
                'mentions' => ['dimas', 'rina', 'dewi'],
            ],
            [
                'author' => 'dewi',
                'at' => '2026-12-03 09:10',
                'body' => 'Siap. Aku tunggu PR-nya, nanti aku review bersamaan dengan checklist performa.',
                'reply_to' => 11,
                'mentions' => ['budi'],
            ],
        ];

        $created = [];

        foreach ($messages as $index => $data) {
            $author = $users[$data['author']];

            $replyToMessage = $data['reply_to'] === null
                ? null
                : ($created[$data['reply_to'] - 1] ?? null);

            $replyToId = $replyToMessage?->id;

            $mentionIds = array_map(
                fn (string $key): int => $users[$key]->id,
                $data['mentions']
            );

            $message = ChatMessage::firstOrCreate(
                [
                    'user_id' => $author->id,
                    'body' => $data['body'],
                ],
                [
                    'reply_to_id' => $replyToId,
                    'mentions' => $mentionIds,
                ]
            );

            $stamp($message, Carbon::parse($data['at']));

            $created[$index] = $message;
        }

        $this->command?->info('12 pesan Global Chat tahun 2026 telah dibuat.');
    }

    /**
     * Bangun 6 skenario State-Driven Auto-Handoff untuk satu proyek.
     *
     * @param  array<string, User>  $devs
     */
    private function seedProject(Project $project, User $creator, User $reviewer, array $devs, int $daysAgo, NotificationSender $notificationSender): void
    {
        $rina = $devs['frontend'];
        $dimas = $devs['backend'];
        $andi = $devs['fullstack'];
        $fani = $devs['ui_ux'];

        $stamp = function ($model, Carbon $at) {
            $attributes = ['created_at' => $at];
            if ($model->usesTimestamps() && $model->timestamps) {
                $attributes['updated_at'] = $at;
            }
            $model->forceFill($attributes)->saveQuietly();
        };

        $activity = function (Task $task, User $user, string $type, string $desc, Carbon $at, array $meta = []) use ($stamp) {
            $act = TaskActivity::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'activity_type' => $type,
                'description' => $desc,
                'from_assignee_id' => $meta['from'] ?? null,
                'to_assignee_id' => $meta['to'] ?? null,
                'metadata' => $meta,
            ]);
            $stamp($act, $at);
        };

        $comment = function (Task $task, User $user, string $content, Carbon $at, ?string $decisionType = null) use ($stamp) {
            $c = TaskComment::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'content' => $content,
                'decision_type' => $decisionType,
            ]);
            $stamp($c, $at);
        };

        $at = function (int $daysAgo, int $hour = 9, int $minute = 0): Carbon {
            return Carbon::now()->subDays($daysAgo)->setHour($hour)->setMinute($minute)->setSecond(0);
        };

        $upsertTask = function (string $title, string $desc, TaskStatus $status, ?string $reviewStatus,
            TaskPriority $priority, User $assignee, ?Carbon $startDate, ?Carbon $dueDate, ?Carbon $completedAt) use ($project, $creator): Task {
            return Task::updateOrCreate(
                ['project_id' => $project->id, 'title' => $title],
                [
                    'description' => $desc,
                    'status' => $status,
                    'review_status' => $reviewStatus,
                    'priority' => $priority,
                    'assignee_id' => $assignee->id,
                    'creator_id' => $creator->id,
                    'start_date' => $startDate,
                    'due_date' => $dueDate,
                    'completed_at' => $completedAt,
                ]
            );
        };

        $notifyAssigned = function (Task $task, User $assignee) use ($notificationSender, $project): void {
            $notificationSender->send(
                $assignee,
                TaskAssigned::class,
                [
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'action' => 'assigned',
                    'event_id' => "seed-task-{$task->id}-assigned",
                ]
            );
        };

        $notifyStatus = function (Task $task, string $oldStatus, string $newStatus, ?string $reviewStatus) use (
            $notificationSender,
            $project,
            $reviewer
        ): void {
            $notificationSender->send(
                $reviewer,
                TaskStatusChanged::class,
                [
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'status' => $newStatus,
                    'review_status' => $reviewStatus,
                    'message' => 'Notifikasi status tugas dari seeder.',
                    'action' => 'status_changed',
                    'event_id' => "seed-task-{$task->id}-status-{$newStatus}",
                ]
            );
        };

        // --- Skenario 1: TODO (Vue/Tailwind → Rina) ---
        $t1 = $upsertTask(
            'Setup Tailwind & Komponen Desain Sistem',
            'Setup base styling, token warna, typografi, dan komponen reusable dengan Tailwind CSS.',
            TaskStatus::TODO, null, TaskPriority::MEDIUM, $rina,
            $at(4), $at(4)->addDays(7), null
        );
        $this->resetTimeline($t1);
        $stamp($t1, $at(4));
        $activity($t1, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(4));
        $notifyAssigned($t1, $rina);

        // --- Skenario 2: IN_PROGRESS (REST/PostgreSQL → Dimas) ---
        $t2 = $upsertTask(
            'Implementasi REST API & Query PostgreSQL',
            'Membangun endpoint REST API dan query PostgreSQL untuk katalog produk dengan indeks komposit.',
            TaskStatus::IN_PROGRESS, null, TaskPriority::HIGH, $dimas,
            $at(4), $at(4)->addDays(7), null
        );
        $this->resetTimeline($t2);
        $stamp($t2, $at(4));
        $activity($t2, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(4));
        $activity($t2, $dimas, 'started', "{$dimas->name} mulai mengerjakan tugas.", $at(3),
            ['from' => $dimas->id, 'to' => $dimas->id]);
        $comment($t2, $creator, 'Konfigurasi koneksi database dan skema awal sudah disetujui tim.', $at(2));
        $comment($t2, $dimas, 'Endpoint katalog dan query indeks sedang dalam implementasi.', $at(2)->addHours(1));
        $notifyAssigned($t2, $dimas);

        // --- Skenario 3: REVIEW (end-to-end → Andi dikerjakan, assignee Reviewer) ---
        $t3 = $upsertTask(
            'Pengujian End-to-End Alur Transaksi',
            'Uji coba alur transaksi secara menyeluruh dari frontend hingga backend PostgreSQL.',
            TaskStatus::REVIEW, null, TaskPriority::MEDIUM, $reviewer,
            $at(6), $at(6)->addDays(7), null
        );
        $this->resetTimeline($t3);
        $stamp($t3, $at(6));
        $activity($t3, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(6));
        $activity($t3, $andi, 'started', "{$andi->name} mulai mengerjakan tugas.", $at(5),
            ['from' => $andi->id, 'to' => $andi->id]);
        $activity($t3, $andi, 'submitted_review', "{$andi->name} mengirim tugas untuk direview.", $at(2),
            ['from' => $andi->id, 'to' => $reviewer->id]);
        $comment($t3, $andi, 'Implementasi end-to-end selesai dan siap untuk ditinjau reviewer.', $at(2)->addHours(1));
        $notifyAssigned($t3, $reviewer);
        $notifyStatus($t3, 'todo', TaskStatus::REVIEW->value, null);

        // --- Skenario 4: IN_PROGRESS + revision (wireframe/design → Fani) ---
        $t4 = $upsertTask(
            'Wireframe & Design System Halaman Produk',
            'Membuat wireframe dan design system untuk halaman katalog dan detail produk.',
            TaskStatus::IN_PROGRESS, TaskComment::DECISION_REVISION, TaskPriority::HIGH, $fani,
            $at(8), $at(8)->addDays(7), null
        );
        $this->resetTimeline($t4);
        $stamp($t4, $at(8));
        $activity($t4, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(8));
        $activity($t4, $fani, 'started', "{$fani->name} mulai mengerjakan tugas.", $at(7),
            ['from' => $fani->id, 'to' => $fani->id]);
        $activity($t4, $fani, 'submitted_review', "{$fani->name} mengirim tugas untuk direview.", $at(5),
            ['from' => $fani->id, 'to' => $reviewer->id]);
        $activity($t4, $reviewer, 'revision_requested', "{$reviewer->name} meminta revisi tugas.", $at(3),
            ['from' => $reviewer->id, 'to' => $fani->id, 'decision' => 'revision', 'note' => 'Perbaiki penanganan state error.']);
        $comment($t4, $reviewer, 'Perbaiki penanganan state error pada komponen wireframe.', $at(3)->addHours(1),
            TaskComment::DECISION_REVISION);
        $notifyAssigned($t4, $fani);
        $notifyStatus($t4, 'in_progress', TaskStatus::IN_PROGRESS->value, TaskComment::DECISION_REVISION);

        // --- Skenario 5: TODO + rejected (end-to-end → Andi) ---
        $t5 = $upsertTask(
            'Uji Coba End-to-End Modul Pembayaran',
            'Uji coba alur pembayaran akhir ke akhir termasuk webhook dan verifikasi transaksi.',
            TaskStatus::TODO, TaskComment::DECISION_REJECTED, TaskPriority::MEDIUM, $andi,
            $at(10), $at(10)->addDays(7), null
        );
        $this->resetTimeline($t5);
        $stamp($t5, $at(10));
        $activity($t5, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(10));
        $activity($t5, $andi, 'started', "{$andi->name} mulai mengerjakan tugas.", $at(9),
            ['from' => $andi->id, 'to' => $andi->id]);
        $activity($t5, $andi, 'submitted_review', "{$andi->name} mengirim tugas untuk direview.", $at(6),
            ['from' => $andi->id, 'to' => $reviewer->id]);
        $activity($t5, $reviewer, 'rejected', "{$reviewer->name} menolak tugas.", $at(4),
            ['from' => $reviewer->id, 'to' => $andi->id, 'decision' => 'rejected', 'note' => 'Desain tidak sesuai requirement brief.']);
        $comment($t5, $reviewer, 'Desain tidak sesuai requirement brief, dikembalikan ke To Do.', $at(4)->addHours(1),
            TaskComment::DECISION_REJECTED);
        $notifyAssigned($t5, $andi);
        $notifyStatus($t5, 'in_progress', TaskStatus::TODO->value, TaskComment::DECISION_REJECTED);

        // --- Skenario 6: DONE + approved (REST/PostgreSQL → Dimas dikerjakan, assignee Reviewer) ---
        $t6 = $upsertTask(
            'Pengoptimalan Indeks PostgreSQL & Cache',
            'Mengoptimasi indeks tabel besar dan menambahkan lapisan cache Redis untuk katalog.',
            TaskStatus::DONE, TaskComment::DECISION_APPROVED, TaskPriority::URGENT, $reviewer,
            $at(12), $at(12)->addDays(7), $at(2)
        );
        $this->resetTimeline($t6);
        $stamp($t6, $at(12));
        $activity($t6, $creator, 'task.created', "{$creator->name} membuat tugas baru.", $at(12));
        $activity($t6, $dimas, 'started', "{$dimas->name} mulai mengerjakan tugas.", $at(11),
            ['from' => $dimas->id, 'to' => $dimas->id]);
        $activity($t6, $dimas, 'submitted_review', "{$dimas->name} mengirim tugas untuk direview.", $at(4),
            ['from' => $dimas->id, 'to' => $reviewer->id]);
        $activity($t6, $reviewer, 'approved', "{$reviewer->name} menyetujui tugas.", $at(2),
            ['from' => $reviewer->id, 'to' => $dimas->id, 'decision' => 'approved', 'note' => 'Implementasi sangat baik.']);
        $comment($t6, $reviewer, 'Implementasi sangat baik, siap produksi.', $at(2)->addHours(1),
            TaskComment::DECISION_APPROVED);
        $notifyAssigned($t6, $reviewer);
        $notifyStatus($t6, 'review', TaskStatus::DONE->value, TaskComment::DECISION_APPROVED);
    }

    /**
     * Hapus aktivitas dan komentar lama milik tugas agar seeding ulang tidak tumpang tindih.
     */
    private function resetTimeline(Task $task): void
    {
        $task->activities()->delete();
        $task->comments()->delete();
    }
}
