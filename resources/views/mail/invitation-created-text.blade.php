UNDANGAN RUANG KERJA — {{ $appName }}
============================================================

Halo, {{ $recipientName }}!

Anda telah diundang untuk bergabung ke ruang kerja kolaborasi {{ $appName }}.

Detail Akun:
- Email : {{ $recipientEmail }}
- Peran : {{ $roleLabel }}
@if ($expiresAtFormatted)
- Berlaku hingga : {{ $expiresAtFormatted }}
@endif

Verifikasi Akun Anda melalui tautan berikut:
{{ $invitationUrl }}
@if ($temporaryPassword)

Kata Sandi Sementara:
{{ $temporaryPassword }}

Gunakan kata sandi sementara ini untuk masuk setelah verifikasi, lalu segera ganti kata sandi Anda di menu Pengaturan Akun -> Keamanan.
@endif

Langkah Aktivasi:
1. Buka tautan verifikasi di atas.
2. Masuk menggunakan email {{ $recipientEmail }} dan kata sandi sementara Anda.
3. Perbarui kata sandi Anda di menu Pengaturan Akun.

Tautan ini berlaku selama {{ $expiryHours }} jam dan hanya dapat digunakan satu kali.
Jika Anda tidak merasa meminta akses ini, abaikan email ini dengan aman.

--
{{ $appName }} · Dijital Code Workspace
