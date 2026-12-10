# DigitalCode Taskflow

Aplikasi manajemen proyek, pelacakan tugas (*task workflow*), dan kolaborasi tim berbasis web yang dibangun dengan **Laravel 13**, **Inertia.js v3**, **Vue 3**, **TypeScript**, dan **Tailwind CSS v4**.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tech Stack](#tech-stack)
- [Prasyarat Sistem](#prasyarat-sistem)
- [Instalasi & Konfigurasi Lokal](#instalasi--konfigurasi-lokal)
- [Menjalankan Aplikasi](#menjalankan-aplikasi)
- [Role, Hak Akses & Akun Demo](#role-hak-akses--akun-demo)
- [Alur Kerja Sistem Penting](#alur-kerja-sistem-penting)
- [Pengujian & Kualitas Kode](#pengujian--kualitas-kode)

---

## Fitur Utama

### Ruang Kerja & Manajemen Proyek
- **Ringkasan Eksekutif (`/dashboard`):** Statistik proyek aktif, beban tugas pribadi, ketepatan jadwal, distribusi status pipeline, kalender tenggat, dan proyek berjalan.
- **Manajemen Proyek Tim (`/projects`):** Pembuatan proyek, transfer kepemilikan (*ownership*), manajemen anggota dengan peran & spesialisasi, unggah berkas lampiran (maks. 25 MB), diskusi proyek, serta fitur *trash* (*soft delete* & pemulihan).
- **Manajemen Tugas (`/tasks` & `/penugasan`):** Pembuatan dan penugasan tugas, pelacakan progres, proses *code/work review* (`TODO` → `IN_PROGRESS` → `REVIEW` → `DONE` / `REVISION` / `REJECTED`), serta riwayat aktivitas tugas.
- **Jadwal & Kalender (`/calendar`):** Visualisasi jadwal tugas berdasarkan tanggal mulai (`start_date`) dan tenggat (`due_date`).
- **Timeline & Roadmap (`/timeline`):** Tampilan Gantt untuk pemantauan linimasa proyek serta daftar terpisah untuk tugas tanpa tanggal.

### Kolaborasi & Komunikasi
- **Global Chat (`/chat`):** Ruang percakapan tim dengan dukungan balasan (*reply*), *mention*, penyuntingan/penghapusan pesan, pencarian pesan, dan pembaruan otomatis (*polling* 4 detik).
- **Notifikasi (`/notifications`):** Pusat notifikasi berbasis database dengan idempotensi dan pembaruan berkala untuk penugasan tugas, perubahan status, komentar, dan pembaruan keanggotaan proyek.
- **Pengumuman Tim (`/announcements`):** Publikasi pengumuman internal dengan dukungan penyematan (*pin*).
- **Berkas Dokumen (`/documents`):** Arsip dokumentasi berbasis proyek.

### Administrasi, Keamanan & Monitoring
- **Undangan Pengguna & Onboarding (`/invite/{token}`, `/onboarding/*`):** Registrasi publik dinonaktifkan; akun dibuat oleh Administrator melalui tautan undangan bertoken (berlaku 72 jam) dengan alur *onboarding* wajib (ganti kata sandi sementara dan aktivasi *Two-Factor Authentication* / 2FA).
- **Manajemen Anggota & Hak Akses (`/users`, `/teams`, `/roles/permissions`):** Kontrol akses berbasis peran global (26 *permissions* via Spatie Laravel Permission) dan peran tingkat proyek.
- **Laporan & KPI (`/reports`) serta Log Aktivitas (`/activity-log`):** Ringkasan metrik performa proyek/tugas dan jejak audit aktivitas.
- **Pengaturan Akun (`/settings`):** Pembaruan foto profil, kata sandi, preferensi notifikasi, serta pusat Bantuan & FAQ.

---

## Tech Stack

| Lapisan | Teknologi & Versi |
| :--- | :--- |
| **Backend** | PHP `^8.3` (diuji pada `8.5`), Laravel `13.x`, Laravel Fortify `1.x`, Laravel Sanctum `4.x`, Laravel Wayfinder, Spatie Laravel Permission `8.x` |
| **Frontend** | Vue `3.5`, Inertia.js `3.x`, TypeScript `5.9`, Tailwind CSS `4.x`, Lucide Icons, GSAP `3.x` |
| **Build & Tooling** | Vite+ (`vite-plus` / `vp`), `vue-tsc`, Laravel Pint, PHPStan (Level 7) |
| **Database & Infra** | PostgreSQL (`pgsql`), Database Queue (`QUEUE_CONNECTION=database`), Mailpit / SMTP lokal |
| **Testing** | Pest `5.x`, PHPUnit `13.x` |

---

## Prasyarat Sistem

Pastikan layanan berikut sudah terpasang dan berjalan di lingkungan lokal Anda:

1. **PHP >= 8.3** (disarankan PHP 8.5) beserta ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`.
2. **Composer** versi 2.x.
3. **Node.js >= 22** (CI menggunakan Node 26) & **npm**.
4. **PostgreSQL** (default port `5432`) dengan dua database:
   - `project_management` (aplikasi utama)
   - `project_management_test` (pengujian otomatis)
5. **Mailpit** (atau server SMTP lokal pada `127.0.0.1:1025`, web UI `http://127.0.0.1:8025`) untuk menangkap email undangan pengguna baru.

---

## Instalasi & Konfigurasi Lokal

1. **Clone repositori dan masuk ke direktori proyek:**
   ```bash
   git clone <url-repositori-anda> project-management
   cd project-management
   ```

2. **Instal dependensi backend dan frontend:**
   ```bash
   composer install
   npm install
   ```

3. **Salin file konfigurasi environment dan buat application key:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Sesuaikan konfigurasi database dan mail di `.env`:**
   ```dotenv
   APP_NAME="DigitalCode Taskflow"
   APP_URL=http://localhost:8000

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=project_management
   DB_USERNAME=postgres
   DB_PASSWORD=secret

   QUEUE_CONNECTION=database

   MAIL_MAILER=smtp
   MAIL_HOST=127.0.0.1
   MAIL_PORT=1025
   MAIL_USERNAME=null
   MAIL_PASSWORD=null
   MAIL_SCHEME=null
   ```

5. **Buat database PostgreSQL (`project_management` & `project_management_test`), lalu jalankan migrasi dan seeder:**
   ```bash
   php artisan migrate --seed
   ```

6. **Build aset frontend:**
   ```bash
   npm run build
   ```

---

## Menjalankan Aplikasi

Gunakan perintah berikut untuk menjalankan seluruh proses pengembangan secara bersamaan (server Laravel, *queue listener*, log *pail*, dan Vite dev server):

```bash
composer dev
```

Atau jalankan masing-masing layanan secara terpisah:

```bash
# Server HTTP Laravel (http://localhost:8000)
php artisan serve

# Frontend Vite Dev Server (port 5173)
npm run dev

# Queue Worker (wajib jika menggunakan antrean database)
php artisan queue:listen --tries=1

# Scheduler (pembersihan notifikasi lama & berkas yatim secara berkala)
php artisan schedule:work
```

---

## Role, Hak Akses & Akun Demo

### Peran Global (*Global Roles*)
Sistem memiliki **5 role global** dengan total **26 permissions**:
- **`administrator` (26 permissions):** Akses penuh ke seluruh modul, manajemen pengguna, undangan, serta pengaturan role & permission.
- **`project_manager` (22 permissions):** Mengelola proyek, tugas, anggota proyek, pengumuman, laporan KPI, dan log aktivitas.
- **`developer` (13 permissions):** Melihat proyek terkait, mengerjakan dan memperbarui progres tugas yang ditugaskan, berkomentar, serta menggunakan kalender dan Global Chat.
- **`reviewer` (13 permissions):** Melakukan peninjauan hasil pekerjaan (`approved`, `revision`, `rejected`) pada tugas yang masuk tahap `REVIEW`.
- **`client` (7 permissions):** Memantau progres proyek terkait, kalender, dokumen, dan memberikan masukan melalui komentar.

### Peran Tingkat Proyek (*Project Roles*)
Setiap anggota proyek memiliki peran spesifik di dalam proyek: `owner`, `manager`, `developer` (dengan spesialisasi `frontend`, `backend`, `fullstack`, `ui_ux`), `reviewer`, dan `client`.

### Akun Demo (`DatabaseSeeder`)
Saat menjalankan `php artisan migrate --seed` pada environment `local` / `development`, akun-akun berikut otomatis dibuat dengan kata sandi **`password`** (dan status *onboarding* sudah selesai):

| Role | Email | Kata Sandi |
| :--- | :--- | :--- |
| **Administrator** | `admin@example.com` | `password` |
| **Project Manager** | `pm@example.com`, `pm2@example.com` | `password` |
| **Reviewer** | `reviewer@example.com`, `reviewer2@example.com` | `password` |
| **Developer** | `developer@example.com`, `frontend@example.com`, `backend@example.com`, `uiux@example.com` | `password` |
| **Client** | `client@example.com`, `client2@example.com`, `client3@example.com` | `password` |

> **Peringatan Keamanan:** Seluruh akun bawaan di atas menggunakan kata sandi `password`. Pastikan untuk mengganti kata sandi dan menonaktifkan seeder data demo sebelum melakukan deployment ke lingkungan produksi.

---

## Alur Kerja Sistem Penting

1. **Undangan & Aktivasi Pengguna Baru:**
   - Pendaftaran mandiri dinonaktifkan. Administrator membuat akun baru melalui menu **Anggota Tim** (`/users`).
   - Sistem mengirimkan email berisi tautan aktivasi (`/invite/{token}`, berlaku 72 jam) dan kata sandi sementara.
   - Setelah tautan aktivasi diklik dan pengguna masuk menggunakan kata sandi sementara, *middleware onboarding* akan mengarahkan pengguna untuk mengganti kata sandi dan mengaktifkan autentikasi dua faktor (2FA) sebelum mengakses workspace.

2. **Siklus Hidup Tugas (*Task Workflow*):**
   - `TODO` → `IN_PROGRESS`: Dimulai oleh *assignee*.
   - `IN_PROGRESS` → `REVIEW`: Diajukan oleh *assignee*; tugas otomatis dialihkan ke *reviewer* aktif pada proyek terkait.
   - `REVIEW` → `DONE` / `REVISION` / `REJECTED`: Keputusan oleh *reviewer* (atau *override* oleh Manager/Administrator). Jika berstatus `REVISION` atau `REJECTED`, tugas otomatis dikembalikan ke *developer* sebelumnya.

3. **Pembaruan Real-Time via HTTP Polling:**
   - Aplikasi tidak menggunakan WebSocket/Reverb. Pembaruan **Global Chat** berjalan melalui *polling* setiap 4 detik, sedangkan **Notifikasi** berjalan setiap 5 detik saat tab aktif (20 detik saat tab tidak aktif).

4. **Scheduler Pemeliharaan:**
   - `routes/console.php` menjadwalkan pembersihan kunci idempotensi notifikasi (harian pukul 02:00), pembersihan berkas fisik yang tidak terpakai (mingguan pukul 03:00), dan pemangkasan notifikasi terbaca yang berusia lebih dari 60 hari.

---

## Pengujian & Kualitas Kode

Pastikan database PostgreSQL `project_management_test` sudah tersedia (konfigurasi pengujian diatur di `phpunit.xml` dan `.env.testing`).

```bash
# Menjalankan seluruh test suite (Pest + PostgreSQL)
php artisan test --compact

# Menjalankan pengecekan kualitas lengkap (Pint + PHPStan + Feature Tests)
composer test

# Menjalankan test secara paralel (2 proses)
composer parallel-test

# Pengecekan gaya kode PHP (Laravel Pint)
composer lint:check
composer lint          # otomatis memperbaiki format

# Analisis statis PHP (PHPStan Level 7)
composer types:check

# Pengecekan tipe TypeScript & kualitas frontend
npm run types:check
npm run check          # membutuhkan CPU dengan dukungan instruksi AVX2
```