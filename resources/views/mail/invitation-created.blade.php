<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Undangan Bergabung ke {{ $appName }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #EFF7F5; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0F2922; -webkit-font-smoothing: antialiased;">
    <!-- Hidden Inbox Preheader -->
    <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #EFF7F5; opacity: 0;">
        Halo {{ $recipientName }}, Anda diundang bergabung ke {{ $appName }} sebagai {{ $roleLabel }}. Verifikasi akun Anda dalam {{ $expiryHours }} jam.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #EFF7F5; padding: 32px 16px;">
        <tr>
            <td align="center">
                <!-- Main 600px Email Card -->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; background-color: #FFFFFF; border: 1px solid #D5E8E2; border-radius: 14px; overflow: hidden; box-shadow: 0 8px 24px -8px rgba(15, 41, 34, 0.1);">
                    <!-- Dual-Tone Brand Crown (#47A389 Teal + #FFC107 Gold) -->
                    <tr>
                        <td style="padding: 0; line-height: 0; font-size: 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="78%" height="4" style="background-color: #47A389; height: 4px; font-size: 0; line-height: 0;">&nbsp;</td>
                                    <td width="22%" height="4" style="background-color: #FFC107; height: 4px; font-size: 0; line-height: 0;">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Deep Emerald Brand Header -->
                    <tr>
                        <td style="background-color: #0B251E; padding: 28px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td>
                                        <span style="display: inline-block; padding: 4px 10px; border-radius: 6px; background-color: rgba(71, 163, 137, 0.2); border: 1px solid rgba(122, 212, 186, 0.32); font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11px; font-weight: 700; letter-spacing: 0.1em; color: #7AD4BA; text-transform: uppercase;">
                                            Undangan Ruang Kerja
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top: 12px;">
                                        <h1 style="margin: 0; font-size: 22px; line-height: 1.3; font-weight: 800; letter-spacing: -0.02em; color: #FFFFFF;">
                                            Selamat Datang di {{ $appName }}
                                        </h1>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top: 6px;">
                                        <p style="margin: 0; font-size: 13px; line-height: 1.5; color: #B4D7CC;">
                                            Akun ruang kerja kolaborasi Anda telah disiapkan oleh administrator.
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Main Body -->
                    <tr>
                        <td style="padding: 32px;">
                            <p style="margin: 0 0 12px; font-size: 16px; font-weight: 700; color: #0B251E;">
                                Halo, {{ $recipientName }}!
                            </p>

                            <p style="margin: 0 0 20px; font-size: 14px; line-height: 1.65; color: #3A544C;">
                                Anda telah diundang untuk bergabung ke ruang kerja kolaborasi <strong>{{ $appName }}</strong>. Sebelum masuk ke aplikasi, silakan verifikasi alamat email Anda melalui tombol di bawah ini.
                            </p>

                            <!-- Account Summary Table -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F4FAF8; border: 1px solid #D5EAE3; border-radius: 10px; margin-bottom: 24px;">
                                <tr>
                                    <td style="padding: 16px 20px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td style="padding: 4px 0; font-size: 12px; color: #547269; width: 120px;">Email Akun</td>
                                                <td style="padding: 4px 0; font-size: 13px; font-weight: 700; color: #0B251E; font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;">{{ $recipientEmail }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 4px 0; font-size: 12px; color: #547269;">Peran Tim</td>
                                                <td style="padding: 4px 0;">
                                                    <span style="display: inline-block; padding: 2px 9px; border-radius: 5px; background-color: #E3F5EE; border: 1px solid #B6E1D3; font-size: 12px; font-weight: 700; color: #165947;">
                                                        {{ $roleLabel }}
                                                    </span>
                                                </td>
                                            </tr>
                                            @if ($expiresAtFormatted)
                                            <tr>
                                                <td style="padding: 4px 0; font-size: 12px; color: #547269;">Berlaku Hingga</td>
                                                <td style="padding: 4px 0; font-size: 12px; font-weight: 600; color: #3A544C;">{{ $expiresAtFormatted }}</td>
                                            </tr>
                                            @endif
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Primary CTA Button -->
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 24px;">
                                <tr>
                                    <td align="center" style="border-radius: 999px; background-color: #FFC107; border: 2px solid #0B3D2F;">
                                        <a href="{{ $invitationUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 13px 26px; font-size: 14px; font-weight: 800; color: #0B251E; text-decoration: none; letter-spacing: -0.01em;">
                                            Verifikasi Akun Sekarang &rarr;
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Temporary Password Credential Box -->
                            @if ($temporaryPassword)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #FFFDF3; border: 1px solid #F3D57C; border-left: 4px solid #FFC107; border-radius: 10px; margin-bottom: 24px;">
                                <tr>
                                    <td style="padding: 18px 20px;">
                                        <p style="margin: 0 0 8px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: #8A5D00;">
                                            Kata Sandi Sementara
                                        </p>
                                        <div style="background-color: #FFFFFF; border: 1px solid #E5D49A; border-radius: 7px; padding: 12px 14px; text-align: center; font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 16px; font-weight: 700; letter-spacing: 1.5px; color: #0B251E; word-break: break-all;">
                                            {{ $temporaryPassword }}
                                        </div>
                                        <p style="margin: 10px 0 0; font-size: 12px; line-height: 1.55; color: #7A5200;">
                                            Gunakan kata sandi sementara ini setelah memverifikasi akun, lalu segera ganti kata sandi Anda melalui menu <strong>Pengaturan Akun &rarr; Keamanan</strong>.
                                        </p>
                                    </td>
                                </tr>
                            </table>
                            @endif

                            <!-- Accurate 3-Step Guide -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom: 22px;">
                                <tr>
                                    <td style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.07em; color: #547269; padding-bottom: 8px;">
                                        Langkah Aktivasi Akun
                                    </td>
                                </tr>
                                <tr>
                                    <td style="font-size: 13px; line-height: 1.65; color: #3A544C;">
                                        1. Klik tombol <strong>Verifikasi Akun Sekarang</strong> di atas.<br>
                                        2. Setelah verifikasi berhasil, masuk menggunakan email <strong>{{ $recipientEmail }}</strong> dan kata sandi sementara Anda.<br>
                                        3. Perbarui kata sandi akun Anda di menu <strong>Pengaturan Akun</strong>.
                                    </td>
                                </tr>
                            </table>

                            <!-- Fallback Plain URL -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px;">
                                <tr>
                                    <td style="padding: 12px 14px;">
                                        <p style="margin: 0 0 6px; font-size: 11px; font-weight: 600; color: #547269;">
                                            Jika tombol tidak dapat diklik, salin dan buka tautan berikut di browser Anda:
                                        </p>
                                        <p style="margin: 0; font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11px; line-height: 1.5; color: #1D6E59; word-break: break-all;">
                                            {{ $invitationUrl }}
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <!-- Expiry Security Notice -->
                            <hr style="border: none; border-top: 1px solid #E5EFEA; margin: 24px 0 18px;">
                            <p style="margin: 0; font-size: 12px; line-height: 1.6; color: #647C74;">
                                Tautan undangan ini berlaku selama <strong>{{ $expiryHours }} jam</strong> dan hanya dapat digunakan satu kali. Jika Anda merasa tidak mengharapkan undangan ini, Anda dapat mengabaikan email ini dengan aman.
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- Email Footer -->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px;">
                    <tr>
                        <td align="center" style="padding: 18px 16px 4px; font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11px; color: #647C74;">
                            &copy; {{ date('Y') }} {{ $appName }} &bull; Dijital Code Workspace
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
