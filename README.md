# DigitalCode Workspace — Project Management Application

Aplikasi manajemen proyek dan kolaborasi tim modern yang dibangun dengan **Laravel 13**, **Inertia.js v3**, **Vue 3**, **TypeScript**, dan **PostgreSQL**. Dilengkapi manajemen proyek & tugas, kalender & timeline/roadmap, global chat, pengumuman tim, laporan KPI, unggah berkas & foto profil terkelola, serta kontrol akses berbasis peran (RBAC).

---

## 📋 Technology Stack

| Layer                | Teknologi                            | Versi / Detail                                      |
| :------------------- | :----------------------------------- | :-------------------------------------------------- |
| **Backend**          | Laravel Framework                    | v13.x                                               |
| **Runtime PHP**      | PHP (CLI & FPM)                      | ^8.3 (Docker & CI menggunakan PHP 8.5)              |
| **Frontend**         | Vue 3 + TypeScript                   | ^3.5 / ^5.x                                         |
| **SPA Bridge**       | Inertia.js + Laravel Wayfinder       | v3.x / v0.1.x                                       |
| **Autentikasi**      | Laravel Fortify + Sanctum + Passkeys | v1.x / v4.x                                         |
| **Otorisasi**        | Spatie Laravel Permission            | v8.x                                                |
| **Styling**          | Tailwind CSS                         | v4.1                                                |
| **Bundler & Linter** | Vite + Vite-Plus (`vp`)              | ^1.3                                                |
| **Database**         | PostgreSQL (Utama & Pengujian)       | PostgreSQL 16 (`pgsql`)                             |
| **Queue & Cache**    | Database Driver                      | `QUEUE_CONNECTION=database`, `CACHE_STORE=database` |
| **Testing**          | Pest PHP                             | v5.x (528+ tests)                                   |
| **Static Analysis**  | PHPStan (Larastan) & Laravel Pint    | Level 7                                             |
| **Containerization** | Docker & Docker Compose              | Multi-stage Alpine + Nginx + Mailpit                |

---

## 🐳 Menjalankan dengan Docker Compose (Direkomendasikan)

Repositori ini telah dilengkapi `Dockerfile` multi-stage dan `compose.yml` untuk menjalankan seluruh layanan secara terisolasi tanpa perlu menginstal PHP, Node.js, maupun PostgreSQL di mesin host.

### Layanan di dalam `compose.yml`

| Service        | Container     | Port Host (Default)        | Fungsi                                                                               |
| :------------- | :------------ | :------------------------- | :----------------------------------------------------------------------------------- |
| **`nginx`**    | `pm_nginx`    | `8080` → `80`              | Web server & reverse proxy ke `app:9000`                                             |
| **`app`**      | `pm_app`      | `9000` (internal)          | Runtime PHP-FPM 8.5 + sinkronisasi `public/` & `storage:link`                        |
| **`postgres`** | `pm_postgres` | `5433` → `5432`            | PostgreSQL 16 (otomatis membuat DB `project_management` & `project_management_test`) |
| **`queue`**    | `pm_queue`    | —                          | Worker antrean latar belakang (`php artisan queue:work`)                             |
| **`mailpit`**  | `pm_mailpit`  | `8025` (UI), `1025` (SMTP) | Penangkap email lokal untuk pengujian notifikasi & undangan                          |

### Langkah Setup Docker

1. **Clone repositori dan siapkan `.env`:**

    ```bash
    git clone <repository-url>
    cd project-management
    cp .env.example .env
    ```

2. **Generate `APP_KEY` dan sesuaikan kredensial di `.env`:**
   Pastikan `DB_HOST=postgres`, `MAIL_HOST=mailpit`, dan `APP_URL=http://localhost:8080`. Jika port host `5433`, `8025`, atau `1025` sudah dipakai layanan lain di laptop Anda, atur port cadangan di `.env`:

    ```env
    DB_FORWARD_PORT=5433
    MAIL_UI_PORT=8026
    MAIL_FORWARD_PORT=1026
    ```

3. **Build image dan jalankan seluruh container:**

    ```bash
    docker compose up -d --build
    ```

4. **Generate `APP_KEY` (jika `.env` baru dibuat) dan jalankan migrasi + seeder:**

    ```bash
    docker compose exec app php artisan key:generate
    docker compose exec app php artisan migrate --force
    docker compose exec app php artisan db:seed
    ```

5. **Akses Aplikasi:**
    - **Aplikasi Web:** `http://localhost:8080`
    - **Mailpit Dashboard:** `http://localhost:8025` (atau `http://localhost:8026` jika disesuaikan)
    - **PostgreSQL dari Host:** `127.0.0.1:5433`

> **Kredensial Admin Default (setelah `db:seed`):**
>
> - **Email:** `admin@example.com`
> - **Password:** `password`

---

## 💻 Menjalankan Secara Lokal (Tanpa Docker)

### Prasyarat

- **PHP** 8.3+ dengan ekstensi: `pdo_pgsql`, `pgsql`, `gd` (dengan dukungan JPEG & WebP), `exif`, `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `intl`, `pcntl`
- **Composer** 2.x
- **Node.js** 22+ & **npm** 11+
- **PostgreSQL** 16+

### Langkah Instalasi Lokal

1. **Instal dependensi PHP & JavaScript:**

    ```bash
    composer install
    npm install
    ```

2. **Konfigurasi Environment:**

    ```bash
    cp .env.example .env
    php artisan key:generate
    ```

    Ubah konfigurasi host di `.env` agar mengarah ke layanan lokal:

    ```env
    APP_URL=http://localhost:8000
    DB_CONNECTION=pgsql
    DB_HOST=127.0.0.1
    DB_PORT=5432
    DB_DATABASE=project_management
    DB_USERNAME=project_management
    DB_PASSWORD=your_secure_password
    MAIL_HOST=127.0.0.1
    ```

3. **Siapkan Database PostgreSQL & Storage Link:**
   Buat database `project_management` (serta `project_management_test` untuk pengujian) di PostgreSQL, lalu jalankan:

    ```bash
    php artisan storage:link
    php artisan migrate --seed
    ```

4. **Jalankan Server Pengembangan:**
    ```bash
    composer run dev
    ```
    Perintah ini menjalankan server Laravel (`http://localhost:8000`), Vite HMR (`http://localhost:5173`), queue listener, dan log viewer secara bersamaan.

---

## 🖼️ Penyimpanan Berkas & Foto Profil

Aplikasi memanfaatkan disk `public` Laravel (`storage/app/public`) yang ditautkan ke `public/storage` melalui `php artisan storage:link`:

- **Foto Profil Pengguna:** Dapat diunggah, diganti, maupun dihapus melalui halaman **Pengaturan → Profil Akun** (`/settings`). Mendukung format `JPG`, `JPEG`, `PNG`, dan `WebP` dengan ukuran maksimal **2 MB**.
- **Fallback Otomatis:** Jika pengguna belum mengunggah foto profil atau menghapus fotonya, komponen avatar di seluruh aplikasi otomatis menampilkan inisial nama pengguna.
- **Pada Docker:** Container `app` otomatis menjalankan `storage:link` saat booting dan menyinkronkan aset ke volume bersama `public_shared` serta `storage_data` agar langsung terbaca oleh Nginx.

---

## 🧪 Pengujian (Testing) & Kualitas Kode

Proyek ini **wajib menggunakan PostgreSQL (`project_management_test`)** untuk seluruh pengujian dan tidak menggunakan SQLite.

### Menjalankan Test di Dalam Docker

> **Penting:** Sertakan flag `-e DB_DATABASE=project_management_test` saat menjalankan Pest di container agar variabel environment `DB_DATABASE=project_management` milik container tidak menimpa database pengujian.

```bash
docker compose exec -e DB_DATABASE=project_management_test app php artisan test --compact
```

### Menjalankan Test & Validasi di Lingkungan Lokal

```bash
# Jalankan seluruh test suite (Pest + PostgreSQL)
php artisan test --compact

# Jalankan test spesifik
php artisan test --compact tests/Feature/SettingsTest.php

# Format & cek gaya kode PHP (Laravel Pint)
vendor/bin/pint --parallel --test

# Analisis statis PHP (PHPStan Level 7)
vendor/bin/phpstan analyse

# Cek tipe TypeScript & linting frontend
npm run types:check
npm run check

# Jalankan seluruh gate validasi CI sekaligus
composer run ci:check
```

---

## 📁 Struktur Direktori Proyek

```text
project-management/
├── app/
│   ├── Actions/Fortify/       # Aksi autentikasi & manajemen profil Fortify
│   ├── Enums/                 # Enum status proyek, prioritas tugas, dll.
│   ├── Http/
│   │   ├── Controllers/       # Controller Web (Inertia) & API
│   │   ├── Middleware/        # HandleInertiaRequests & middleware custom
│   │   ├── Requests/          # FormRequest validasi & otorisasi
│   │   └── Resources/         # API Resource transformer
│   ├── Models/                # Model Eloquent (User, Project, Task, dll.)
│   ├── Policies/              # Policy otorisasi
│   ├── Services/              # Layanan logika bisnis, notifikasi & webhook
│   └── Support/               # Konstanta Permissions & helper
├── database/
│   ├── factories/             # Factory untuk pengujian
│   ├── migrations/            # Skema migrasi PostgreSQL
│   └── seeders/               # Seeder role, permission, admin & dummy data
├── docker/
│   ├── entrypoint.sh          # Inisialisasi storage, symlink & sinkronisasi public/
│   ├── nginx/default.conf     # Konfigurasi virtual host Nginx
│   └── postgres/              # Script init database testing PostgreSQL
├── resources/
│   ├── css/                   # Konfigurasi Tailwind CSS v4
│   └── js/
│       ├── components/        # Komponen Vue (UI, navbar, sidebar, fitur)
│       ├── composables/       # Vue composables
│       ├── layouts/           # Layout Inertia
│       ├── pages/             # Halaman Inertia (Settings, Projects, Tasks, Auth, dll.)
│       ├── routes/            # Helper route otomatis dari Laravel Wayfinder
│       └── types/             # Definisi tipe TypeScript
├── routes/
│   ├── web.php                # Route halaman utama & Settings
│   ├── api.php                # Route REST API (Sanctum)
│   └── console.php            # Command Artisan terjadwal
├── tests/
│   ├── Feature/               # Feature & integration tests (PostgreSQL)
│   └── Pest.php               # Konfigurasi Pest
├── compose.yml                # Orkestrasi container Docker Compose
├── Dockerfile                 # Multi-stage build PHP 8.5 + Node 22 + Wayfinder
└── phpunit.xml                # Konfigurasi pengujian PostgreSQL
```
