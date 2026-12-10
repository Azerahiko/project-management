<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ config('app.name', 'DigitalCode Taskflow') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/images/logo-mark.png" type="image/png">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <script>
        (function () {
            try {
                var stored = localStorage.getItem('project-theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (stored === 'dark' || ((!stored || stored === 'system') && prefersDark)) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            --bg-canvas: #E3FBF5;
            --text-code: #0B5440;
            --text-heading: #0A3A2E;
            --text-body: #2E5248;
            --text-muted: #4C7066;
            --brand-teal: #47A389;
            --brand-deep: #0D7A5F;
            --brand-gold: #FFC107;
            --brand-gold-hover: #FFCA28;
            --brand-gold-ink: #0A2E24;
            --wave-dark: #0D7A5F;
            --wave-mid: #74D8C2;
            --wave-soft: #C6F4E9;
            --pill-bg: rgba(255, 255, 255, 0.72);
            --pill-border: rgba(13, 122, 95, 0.2);
            --pill-text: #0C5A46;
            --btn-sec-bg: rgba(255, 255, 255, 0.78);
            --btn-sec-hover: #FFFFFF;
            --btn-sec-border: rgba(13, 122, 95, 0.28);
            --btn-sec-text: #0B4A39;
        }

        [data-theme="dark"] {
            --bg-canvas: #080E10;
            --text-code: #7AD4BA;
            --text-heading: #F4F7FA;
            --text-body: #A9BAC8;
            --text-muted: #768899;
            --brand-teal: #47A389;
            --brand-deep: #58B499;
            --brand-gold: #FFC107;
            --brand-gold-hover: #FFD54F;
            --brand-gold-ink: #081C16;
            --wave-dark: #0E3C30;
            --wave-mid: #165545;
            --wave-soft: #0F2621;
            --pill-bg: rgba(17, 28, 26, 0.78);
            --pill-border: rgba(71, 163, 137, 0.3);
            --pill-text: #86D9C0;
            --btn-sec-bg: rgba(22, 31, 38, 0.85);
            --btn-sec-hover: #1D2832;
            --btn-sec-border: rgba(122, 212, 186, 0.28);
            --btn-sec-text: #E2E8F0;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            min-height: 100%;
            overflow-x: hidden;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg-canvas);
            color: var(--text-body);
            display: flex;
            flex-direction: column;
            min-height: 100dvh;
            position: relative;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        [data-theme="dark"] body {
            background: radial-gradient(ellipse at 28% 50%, #0E231D 0%, #091112 56%, #070B0E 100%);
        }

        /* Full-Bleed Organic Corner Waves & Subtle Brand Motifs */
        .bg-decor {
            position: fixed;
            inset: 0;
            pointer-events: none;
            overflow: hidden;
            z-index: 0;
        }

        .wave-tl {
            position: absolute;
            top: -12px;
            left: -12px;
            width: clamp(160px, 20vw, 300px);
            height: auto;
        }

        .wave-tr {
            position: absolute;
            top: -12px;
            right: -12px;
            width: clamp(160px, 21vw, 320px);
            height: auto;
        }

        .wave-bl {
            position: absolute;
            bottom: -10px;
            left: -10px;
            width: clamp(190px, 26vw, 390px);
            height: auto;
        }

        .wave-br {
            position: absolute;
            bottom: -10px;
            right: -10px;
            width: clamp(200px, 26vw, 400px);
            height: auto;
        }

        .dots-right {
            position: absolute;
            right: clamp(16px, 3vw, 42px);
            top: 56%;
            width: 56px;
            height: 56px;
            opacity: 0.42;
        }

        /* Fullscreen Edge-to-Edge Shell (Zero Boxed Card) */
        .fullscreen-shell {
            position: relative;
            z-index: 1;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            width: 100%;
            max-width: 1380px;
            margin: 0 auto;
            padding: clamp(1.25rem, 2.5vw, 2rem) clamp(1.25rem, 4vw, 3.25rem);
            gap: 1rem;
        }

        /* Minimal Floating Top Brand Strip */
        .top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .brand-link {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.32rem 0.85rem 0.32rem 0.4rem;
            border-radius: 999px;
            background: var(--pill-bg);
            border: 1px solid var(--pill-border);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            text-decoration: none;
            color: var(--text-heading);
            box-shadow: 0 4px 14px -4px rgba(11, 74, 58, 0.12);
        }

        .brand-mark {
            width: 30px;
            height: 30px;
            border-radius: 999px;
            object-fit: contain;
            background: #ffffff;
            padding: 3px;
            border: 1px solid var(--pill-border);
        }

        [data-theme="dark"] .brand-mark {
            background: #141E22;
        }

        .brand-name {
            font-size: 0.95rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-heading);
            white-space: nowrap;
        }

        .brand-name span {
            color: var(--brand-teal);
        }

        /* Fullscreen Open 2-Column Hero Stage */
        .hero-stage {
            flex: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.32fr) minmax(0, 0.88fr);
            align-items: center;
            gap: clamp(1.5rem, 4vw, 3.75rem);
            padding: clamp(0.5rem, 2vh, 1.5rem) 0;
        }

        .art-zone {
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .hero-art {
            width: 100%;
            max-width: 760px;
            max-height: 72dvh;
            height: auto;
            object-fit: contain;
            display: block;
            user-select: none;
            -webkit-user-drag: none;
            -webkit-mask-image: radial-gradient(ellipse 94% 94% at 50% 50%, #000 84%, transparent 100%);
            mask-image: radial-gradient(ellipse 94% 94% at 50% 50%, #000 84%, transparent 100%);
        }

        /* Dark Mode: Soft Elevated Floating Frame so bright mint art looks intentional & refined */
        [data-theme="dark"] .hero-art {
            -webkit-mask-image: none;
            mask-image: none;
            border-radius: 26px;
            box-shadow: 0 32px 80px -20px rgba(0, 0, 0, 0.75), 0 0 0 1px rgba(71, 163, 137, 0.28);
            filter: brightness(0.93) contrast(1.03);
        }

        .copy-zone {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            text-align: left;
            max-width: 480px;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--pill-text);
            background: var(--pill-bg);
            border: 1px solid var(--pill-border);
            padding: 0.35rem 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .code-row {
            display: inline-flex;
            align-items: flex-start;
            gap: 0.45rem;
            margin-bottom: 0.45rem;
        }

        .code-number {
            font-size: clamp(4.5rem, 9.2vw, 7.25rem);
            font-weight: 900;
            line-height: 0.88;
            letter-spacing: -0.055em;
            color: var(--text-code);
            font-variant-numeric: tabular-nums;
        }

        .code-spark {
            width: clamp(32px, 3.6vw, 46px);
            height: clamp(32px, 3.6vw, 46px);
            flex-shrink: 0;
            margin-top: 2px;
        }

        h1 {
            font-size: clamp(1.65rem, 3.1vw, 2.5rem);
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.03em;
            color: var(--text-heading);
            margin-bottom: 0.85rem;
        }

        .message {
            font-size: clamp(0.95rem, 1.25vw, 1.075rem);
            line-height: 1.65;
            color: var(--text-body);
            max-width: 38ch;
            margin-bottom: 2rem;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.875rem;
            width: 100%;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            min-height: 48px;
            padding: 0.75rem 1.6rem;
            border-radius: 999px;
            font-family: inherit;
            font-size: 0.9375rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: transform 0.16s ease, background-color 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        }

        .btn svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .btn-gold {
            background-color: var(--brand-gold);
            color: var(--brand-gold-ink);
            border: 2.5px solid #0A3C2E;
            box-shadow: 0 4px 0 #0A3C2E;
        }

        [data-theme="dark"] .btn-gold {
            border-color: #B38600;
            box-shadow: 0 4px 0 #7A5B00;
        }

        .btn-gold:hover {
            background-color: var(--brand-gold-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 0 #0A3C2E;
        }

        [data-theme="dark"] .btn-gold:hover {
            box-shadow: 0 6px 0 #7A5B00;
        }

        .btn-gold:active {
            transform: translateY(2px);
            box-shadow: 0 1px 0 #0A3C2E;
        }

        .btn-secondary {
            background-color: var(--btn-sec-bg);
            color: var(--btn-sec-text);
            border: 1.5px solid var(--btn-sec-border);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .btn-secondary:hover {
            background-color: var(--btn-sec-hover);
            border-color: var(--brand-teal);
            transform: translateY(-1px);
        }

        .btn:focus-visible {
            outline: 3px solid var(--brand-teal);
            outline-offset: 2px;
        }

        .footer-bar {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .footer-pill {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.45rem 0.75rem;
            padding: 0.35rem 0.9rem;
            border-radius: 999px;
            background: var(--pill-bg);
            border: 1px solid var(--pill-border);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            font-size: 0.75rem;
            color: var(--text-muted);
        }

        .footer-sep {
            opacity: 0.45;
        }

        .footer-mono {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--pill-text);
        }

        @media (max-width: 960px) {
            .hero-stage {
                grid-template-columns: 1fr;
                gap: 1.5rem;
                text-align: center;
                padding: 0.75rem 0 1.25rem;
            }

            .hero-art {
                max-width: 480px;
                max-height: 44dvh;
            }

            .copy-zone {
                align-items: center;
                text-align: center;
                margin: 0 auto;
            }

            .message {
                margin-left: auto;
                margin-right: auto;
                margin-bottom: 1.5rem;
            }

            .actions {
                justify-content: center;
            }

            .dots-right {
                display: none;
            }

            .footer-bar {
                justify-content: center;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .fullscreen-shell {
                padding: 1rem 1.125rem 1.25rem;
            }

            .brand-name {
                font-size: 0.85rem;
            }

            .actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                min-height: 46px;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <!-- Full-Bleed Organic Corner Waves -->
    <div class="bg-decor" aria-hidden="true">
        <svg class="wave-tl" viewBox="0 0 380 260" fill="none">
            <path d="M0 0H360C312 58 278 124 198 164C122 202 54 210 0 256V0Z" fill="var(--wave-soft)"/>
            <path d="M0 0H268C232 48 196 92 134 118C74 142 36 172 0 212V0Z" fill="var(--wave-dark)"/>
        </svg>
        <svg class="wave-tr" viewBox="0 0 340 240" fill="none">
            <path d="M340 0H70C115 58 158 100 226 134C278 160 310 194 340 238V0Z" fill="var(--wave-soft)"/>
            <path d="M340 0H184C212 44 244 80 284 104C312 120 328 148 340 180V0Z" fill="var(--wave-dark)"/>
        </svg>
        <svg class="wave-bl" viewBox="0 0 460 190" fill="none">
            <path d="M0 190H450C372 136 270 118 166 86C94 64 44 36 0 8V190Z" fill="var(--wave-mid)" fill-opacity="0.3"/>
            <path d="M0 190H320C246 154 166 138 92 110C48 94 22 74 0 54V190Z" fill="var(--wave-dark)"/>
        </svg>
        <svg class="wave-br" viewBox="0 0 480 200" fill="none">
            <path d="M480 200H32C122 146 220 122 322 90C392 68 438 40 480 10V200Z" fill="var(--wave-mid)" fill-opacity="0.32"/>
            <path d="M480 200H174C250 162 326 142 396 112C436 96 462 76 480 54V200Z" fill="var(--wave-dark)"/>
        </svg>
        <svg class="dots-right" viewBox="0 0 56 56" fill="none">
            <circle cx="8" cy="8" r="4" fill="var(--brand-teal)"/>
            <circle cx="28" cy="8" r="4" fill="var(--brand-teal)"/>
            <circle cx="48" cy="8" r="4" fill="var(--brand-teal)"/>
            <circle cx="8" cy="28" r="4" fill="var(--brand-teal)"/>
            <circle cx="28" cy="28" r="4" fill="var(--brand-teal)"/>
            <circle cx="48" cy="28" r="4" fill="var(--brand-teal)"/>
            <circle cx="8" cy="48" r="4" fill="var(--brand-teal)"/>
            <circle cx="28" cy="48" r="4" fill="var(--brand-teal)"/>
            <circle cx="48" cy="48" r="4" fill="var(--brand-teal)"/>
        </svg>
    </div>

    <div class="fullscreen-shell">
        <header class="top-bar">
            <a href="{{ url('/') }}" class="brand-link">
                <img src="/images/logo-mark.png" alt="{{ config('app.name', 'DigitalCode Taskflow') }}" class="brand-mark">
                <span class="brand-name">DIJITAL <span>CODE</span></span>
            </a>
        </header>

        <main class="hero-stage" aria-labelledby="error-heading">
            <div class="art-zone">
                <img
                    src="@yield('illustration', '/images/errors/error-404.jpg')"
                    alt="@yield('title')"
                    class="hero-art"
                    loading="eager"
                >
            </div>

            <div class="copy-zone">
                <span class="eyebrow">@yield('eyebrow', 'INFORMASI SISTEM')</span>

                <div class="code-row">
                    <span class="code-number">@yield('status_code')</span>
                    <svg class="code-spark" viewBox="0 0 42 42" fill="none" aria-hidden="true">
                        <path d="M9 16L16 4" stroke="#FFC107" stroke-width="4" stroke-linecap="round"/>
                        <path d="M18 22L34 13" stroke="#FFC107" stroke-width="4" stroke-linecap="round"/>
                        <path d="M22 31L36 31" stroke="#FFC107" stroke-width="4" stroke-linecap="round"/>
                    </svg>
                </div>

                <h1 id="error-heading">@yield('header')</h1>
                <p class="message">@yield('message')</p>

                <div class="actions">
                    @hasSection('primary_action')
                        @yield('primary_action')
                    @else
                        <a href="{{ url('/') }}" class="btn btn-gold">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 10.5L12 3l9 7.5"/>
                                <path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>
                            </svg>
                            <span>Kembali ke Beranda</span>
                        </a>
                    @endif

                    @hasSection('secondary_action')
                        @yield('secondary_action')
                    @else
                        <button
                            type="button"
                            class="btn btn-secondary"
                            onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ url('/') }}'; }"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 12H5"/>
                                <path d="m12 19-7-7 7-7"/>
                            </svg>
                            <span>Halaman Sebelumnya</span>
                        </button>
                    @endif
                </div>
            </div>
        </main>

        <footer class="footer-bar">
            <div class="footer-pill">
                <span>&copy; {{ date('Y') }} {{ config('app.name', 'DigitalCode Taskflow') }}</span>
                <span class="footer-sep" aria-hidden="true">&bull;</span>
                <span class="footer-mono">Kode Status: @yield('status_code')</span>
            </div>
        </footer>
    </div>
</body>
</html>
