<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { activate } from '@/routes/api/invitations';
import api from '@/lib/api';
import ToastContainer from '@/components/ui/ToastContainer.vue';
import { useTheme } from '@/composables/useTheme';
import { useToast } from '@/composables/useToast';
import {
    AlertCircle,
    Home,
    Loader2,
    Moon,
    ShieldCheck,
    Sun,
} from '@lucide/vue';

defineOptions({
    layout: undefined,
});

const { resolvedTheme, toggleTheme } = useTheme();
const { success, error: toastError } = useToast();

const page = usePage<{
    token: string;
    email: string;
    name: string;
    role?: string | null;
}>();

const token = computed(() => page.props.token ?? '');
const email = computed(() => page.props.email ?? '');
const name = computed(() => page.props.name ?? '');
const role = computed(() => page.props.role ?? null);

const roleLabels: Record<string, string> = {
    administrator: 'Administrator',
    project_manager: 'Manajer Proyek',
    developer: 'Developer',
    reviewer: 'Reviewer',
    client: 'Klien',
};

const roleLabel = computed(() =>
    role.value ? (roleLabels[role.value] ?? role.value) : null,
);

const initials = computed(() => {
    const parts = name.value.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'DC';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
});

const currentYear = new Date().getFullYear();

const processing = ref(false);
const submitted = ref(false);
const errorMessage = ref<string | null>(null);
const redirectTarget = ref('/login');
const countdown = ref(4);

let countdownTimer: ReturnType<typeof setInterval> | null = null;

function clearRedirectTimer(): void {
    if (countdownTimer !== null) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
}

function startRedirectCountdown(url: string): void {
    clearRedirectTimer();
    redirectTarget.value = url;
    countdown.value = 4;

    countdownTimer = setInterval(() => {
        countdown.value -= 1;
        if (countdown.value <= 0) {
            clearRedirectTimer();
            router.visit(redirectTarget.value);
        }
    }, 1000);
}

async function handleVerify(): Promise<void> {
    if (processing.value || submitted.value) return;

    processing.value = true;
    errorMessage.value = null;

    try {
        const response = await api.post(
            activate.url({ token: token.value }),
            {},
        );
        submitted.value = true;

        const payload = response.data as {
            redirect?: string;
            message?: string;
        };
        const target = payload.redirect || '/login';

        success(
            'Verifikasi Berhasil',
            payload.message ||
                'Akun berhasil diverifikasi. Silakan masuk menggunakan kata sandi sementara Anda.',
        );

        startRedirectCountdown(target);
    } catch (err: unknown) {
        const axiosError = err as {
            response?: { data?: { message?: string } };
        };
        const msg =
            axiosError.response?.data?.message ||
            'Terjadi kesalahan saat memverifikasi undangan. Silakan coba kembali.';
        errorMessage.value = msg;
        toastError('Verifikasi Gagal', msg);
    } finally {
        processing.value = false;
    }
}

function goToLogin(): void {
    clearRedirectTimer();
    router.visit(redirectTarget.value);
}

onBeforeUnmount(clearRedirectTimer);
</script>

<template>
    <div
        class="invite-canvas relative flex min-h-dvh w-full flex-col overflow-x-hidden"
        :class="{ 'is-dark': resolvedTheme === 'dark' }"
    >
        <!-- Full-Bleed Organic Dijital Code Corner Waves & Motifs -->
        <div
            class="pointer-events-none fixed inset-0 z-0 overflow-hidden"
            aria-hidden="true"
        >
            <svg class="wave-tl" viewBox="0 0 380 260" fill="none">
                <path
                    d="M0 0H360C312 58 278 124 198 164C122 202 54 210 0 256V0Z"
                    fill="var(--wave-soft)"
                />
                <path
                    d="M0 0H268C232 48 196 92 134 118C74 142 36 172 0 212V0Z"
                    fill="var(--wave-dark)"
                />
            </svg>
            <svg class="wave-tr" viewBox="0 0 340 240" fill="none">
                <path
                    d="M340 0H70C115 58 158 100 226 134C278 160 310 194 340 238V0Z"
                    fill="var(--wave-soft)"
                />
                <path
                    d="M340 0H184C212 44 244 80 284 104C312 120 328 148 340 180V0Z"
                    fill="var(--wave-dark)"
                />
            </svg>
            <svg class="wave-bl" viewBox="0 0 460 190" fill="none">
                <path
                    d="M0 190H450C372 136 270 118 166 86C94 64 44 36 0 8V190Z"
                    fill="var(--wave-mid)"
                    fill-opacity="0.3"
                />
                <path
                    d="M0 190H320C246 154 166 138 92 110C48 94 22 74 0 54V190Z"
                    fill="var(--wave-dark)"
                />
            </svg>
            <svg class="wave-br" viewBox="0 0 480 200" fill="none">
                <path
                    d="M480 200H32C122 146 220 122 322 90C392 68 438 40 480 10V200Z"
                    fill="var(--wave-mid)"
                    fill-opacity="0.32"
                />
                <path
                    d="M480 200H174C250 162 326 142 396 112C436 96 462 76 480 54V200Z"
                    fill="var(--wave-dark)"
                />
            </svg>

            <!-- Subtle Left & Right Geometric Dot Grids -->
            <svg
                class="dots-side dots-left hidden md:block"
                viewBox="0 0 56 56"
                fill="none"
            >
                <circle cx="8" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="8" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="8" cy="48" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="48" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="48" r="4" fill="var(--brand-teal)" />
            </svg>
            <svg
                class="dots-side dots-right hidden md:block"
                viewBox="0 0 56 56"
                fill="none"
            >
                <circle cx="8" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="8" r="4" fill="var(--brand-teal)" />
                <circle cx="8" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="28" r="4" fill="var(--brand-teal)" />
                <circle cx="8" cy="48" r="4" fill="var(--brand-teal)" />
                <circle cx="28" cy="48" r="4" fill="var(--brand-teal)" />
                <circle cx="48" cy="48" r="4" fill="var(--brand-teal)" />
            </svg>
        </div>

        <!-- Fullscreen Content Shell -->
        <div
            class="relative z-10 mx-auto flex w-full max-w-6xl flex-1 flex-col justify-between gap-4 px-4 py-5 sm:px-8 sm:py-6"
        >
            <!-- Top Brand Bar -->
            <header class="flex items-center justify-between gap-3">
                <Link href="/" class="brand-pill">
                    <img
                        src="/images/logo-mark.png"
                        alt="Dijital Code"
                        class="brand-mark"
                    />
                    <span class="brand-name"> DIJITAL <span>CODE</span> </span>
                </Link>

                <button
                    type="button"
                    class="theme-pill"
                    :aria-label="
                        resolvedTheme === 'dark' ? 'Mode Terang' : 'Mode Gelap'
                    "
                    @click="toggleTheme"
                >
                    <Sun
                        v-if="resolvedTheme === 'dark'"
                        class="h-4 w-4"
                        aria-hidden="true"
                    />
                    <Moon v-else class="h-4 w-4" aria-hidden="true" />
                </button>
            </header>

            <!-- Centered Fullscreen Editorial Stage (Zero Boxed Card) -->
            <main
                class="mx-auto flex w-full max-w-3xl flex-1 flex-col items-center justify-center py-2 text-center"
            >
                <!-- Seamless Illustration Showcase -->
                <div class="w-full max-w-[660px]">
                    <Transition name="invite-fade" mode="out-in">
                        <img
                            v-if="!submitted"
                            key="verify"
                            src="/images/auth/invite-verify.jpg"
                            alt="Ilustrasi Verifikasi Undangan Dijital Code"
                            class="invite-art mx-auto w-full"
                            loading="eager"
                        />
                        <img
                            v-else
                            key="success"
                            src="/images/auth/invite-success.jpg"
                            alt="Ilustrasi Verifikasi Berhasil Dijital Code"
                            class="invite-art mx-auto w-full"
                            loading="eager"
                        />
                    </Transition>
                </div>

                <!-- Title Flanked by Golden Brand Spark Rays -->
                <div
                    class="mt-3 inline-flex items-center justify-center gap-3 sm:mt-4 sm:gap-4"
                >
                    <svg
                        class="h-7 w-7 shrink-0 sm:h-9 sm:w-9"
                        viewBox="0 0 36 36"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path
                            d="M28 11L10 6"
                            stroke="#FFC107"
                            stroke-width="4.5"
                            stroke-linecap="round"
                        />
                        <path
                            d="M28 24L11 27"
                            stroke="#FFC107"
                            stroke-width="4.5"
                            stroke-linecap="round"
                        />
                    </svg>

                    <h1 class="invite-title">
                        {{
                            submitted
                                ? 'Verifikasi Berhasil!'
                                : 'Verifikasi Undangan'
                        }}
                    </h1>

                    <svg
                        class="h-7 w-7 shrink-0 sm:h-9 sm:w-9"
                        viewBox="0 0 36 36"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path
                            d="M8 11L26 6"
                            stroke="#FFC107"
                            stroke-width="4.5"
                            stroke-linecap="round"
                        />
                        <path
                            d="M8 24L25 27"
                            stroke="#FFC107"
                            stroke-width="4.5"
                            stroke-linecap="round"
                        />
                    </svg>
                </div>

                <!-- Concise Account Context Chip -->
                <div class="identity-chip mt-3">
                    <span class="identity-avatar" aria-hidden="true">
                        {{ initials }}
                    </span>
                    <span class="identity-name">{{ name }}</span>
                    <span class="identity-dot" aria-hidden="true"
                        >&middot;</span
                    >
                    <span class="identity-email">{{ email }}</span>
                    <span v-if="roleLabel" class="identity-role">
                        {{ roleLabel }}
                    </span>
                </div>

                <!-- Crisp Description -->
                <p v-if="!submitted" class="invite-subtitle mt-3.5">
                    Silakan verifikasi undangan untuk bergabung ke workspace.
                    Setelah terverifikasi, masuk menggunakan kata sandi
                    sementara yang dikirim ke email Anda.
                </p>
                <p v-else class="invite-subtitle mt-3.5">
                    Undangan telah berhasil diverifikasi. Selamat bergabung di
                    workspace! Mengalihkan ke halaman masuk dalam
                    <strong class="font-mono tabular-nums"
                        >{{ countdown }} detik</strong
                    >...
                </p>

                <!-- Primary Tactile Dijital Code Gold Pill CTA -->
                <div
                    class="mt-6 flex w-full max-w-sm flex-col items-center justify-center gap-3 sm:max-w-none sm:flex-row"
                >
                    <button
                        v-if="!submitted"
                        type="button"
                        class="btn-gold w-full sm:w-auto"
                        :disabled="processing"
                        @click="handleVerify"
                    >
                        <Loader2
                            v-if="processing"
                            class="h-4.5 w-4.5 animate-spin"
                            aria-hidden="true"
                        />
                        <ShieldCheck
                            v-else
                            class="h-4.5 w-4.5"
                            aria-hidden="true"
                        />
                        <span>
                            {{
                                processing
                                    ? 'Memverifikasi Undangan...'
                                    : 'Verifikasi Undangan'
                            }}
                        </span>
                    </button>

                    <button
                        v-else
                        type="button"
                        class="btn-gold w-full sm:w-auto"
                        @click="goToLogin"
                    >
                        <Home class="h-4.5 w-4.5" aria-hidden="true" />
                        <span>Masuk ke Workspace</span>
                    </button>
                </div>

                <!-- Inline Error Feedback -->
                <div
                    v-if="errorMessage && !submitted"
                    role="alert"
                    class="mt-4 inline-flex max-w-md items-start gap-2 rounded-xl border border-[#FFC107]/60 bg-[#FFFDF2]/95 px-4 py-2.5 text-left text-xs font-medium text-[#7A5200] shadow-xs dark:border-[#FFC107]/35 dark:bg-[#1E1A0E]/95 dark:text-[#FFE082]"
                >
                    <AlertCircle
                        class="mt-0.5 h-4 w-4 shrink-0 text-[#C98E00] dark:text-[#FFD54F]"
                        aria-hidden="true"
                    />
                    <span>{{ errorMessage }}</span>
                </div>
            </main>

            <!-- Compact Centered Frosted Footer -->
            <footer class="flex items-center justify-center">
                <div class="footer-pill">
                    <span>&copy; {{ currentYear }} DigitalCode Taskflow</span>
                    <span class="opacity-45" aria-hidden="true">&bull;</span>
                    <span>Mengalami kendala? Hubungi administrator</span>
                </div>
            </footer>
        </div>

        <ToastContainer />
    </div>
</template>

<style scoped>
.invite-canvas {
    --bg-canvas: #e3fbf5;
    --text-heading: #0a4636;
    --text-body: #274c43;
    --text-muted: #4b6e64;
    --brand-teal: #47a389;
    --brand-gold: #ffc107;
    --brand-gold-hover: #ffca28;
    --brand-gold-ink: #0a2e24;
    --wave-dark: #0d7a5f;
    --wave-mid: #74d8c2;
    --wave-soft: #c6f4e9;
    --pill-bg: rgba(255, 255, 255, 0.78);
    --pill-border: rgba(13, 122, 95, 0.18);
    --pill-text: #0c5a46;

    background-color: var(--bg-canvas);
    color: var(--text-body);
}

.invite-canvas.is-dark {
    --bg-canvas: #080e10;
    --text-heading: #f1f6f5;
    --text-body: #a8b9c6;
    --text-muted: #7b8d9e;
    --brand-teal: #47a389;
    --brand-gold: #ffc107;
    --brand-gold-hover: #ffd54f;
    --brand-gold-ink: #081c16;
    --wave-dark: #0e3c30;
    --wave-mid: #165545;
    --wave-soft: #0f2621;
    --pill-bg: rgba(17, 28, 26, 0.82);
    --pill-border: rgba(71, 163, 137, 0.28);
    --pill-text: #86d9c0;

    background: radial-gradient(
        ellipse at 50% 34%,
        #0e241e 0%,
        #091112 56%,
        #070b0e 100%
    );
}

.wave-tl {
    position: absolute;
    top: -12px;
    left: -12px;
    width: clamp(160px, 21vw, 310px);
    height: auto;
}

.wave-tr {
    position: absolute;
    top: -12px;
    right: -12px;
    width: clamp(160px, 21vw, 310px);
    height: auto;
}

.wave-bl {
    position: absolute;
    bottom: -10px;
    left: -10px;
    width: clamp(190px, 26vw, 400px);
    height: auto;
}

.wave-br {
    position: absolute;
    bottom: -10px;
    right: -10px;
    width: clamp(190px, 26vw, 400px);
    height: auto;
}

.dots-side {
    position: absolute;
    top: 38%;
    width: 52px;
    height: 52px;
    opacity: 0.4;
}

.dots-left {
    left: clamp(24px, 5vw, 72px);
}

.dots-right {
    right: clamp(24px, 5vw, 72px);
}

.brand-pill {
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

.invite-canvas.is-dark .brand-mark {
    background: #141e22;
}

.brand-name {
    font-size: 0.9rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--text-heading);
    white-space: nowrap;
}

.brand-name span {
    color: var(--brand-teal);
}

.theme-pill {
    display: inline-grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 999px;
    background: var(--pill-bg);
    border: 1px solid var(--pill-border);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: var(--pill-text);
    cursor: pointer;
    transition:
        transform 0.15s ease,
        border-color 0.15s ease;
}

.theme-pill:hover {
    border-color: var(--brand-teal);
    transform: translateY(-1px);
}

.invite-art {
    max-height: 41dvh;
    object-fit: contain;
    display: block;
    user-select: none;
    -webkit-user-drag: none;
    -webkit-mask-image: radial-gradient(
        ellipse 95% 94% at 50% 50%,
        #000 84%,
        transparent 100%
    );
    mask-image: radial-gradient(
        ellipse 95% 94% at 50% 50%,
        #000 84%,
        transparent 100%
    );
}

.invite-canvas.is-dark .invite-art {
    -webkit-mask-image: none;
    mask-image: none;
    border-radius: 22px;
    box-shadow:
        0 28px 68px -18px rgba(0, 0, 0, 0.72),
        0 0 0 1px rgba(71, 163, 137, 0.28);
    filter: brightness(0.93) contrast(1.03);
}

.invite-title {
    font-size: clamp(1.85rem, 4vw, 3rem);
    font-weight: 900;
    line-height: 1.1;
    letter-spacing: -0.03em;
    color: var(--text-heading);
}

.identity-chip {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    max-width: 100%;
    padding: 0.375rem 0.85rem 0.375rem 0.45rem;
    border-radius: 999px;
    background: var(--pill-bg);
    border: 1px solid var(--pill-border);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    font-size: 0.8125rem;
}

.identity-avatar {
    display: inline-grid;
    place-items: center;
    width: 26px;
    height: 26px;
    border-radius: 999px;
    background: #0d7a5f;
    color: #ffffff;
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 0.68rem;
    font-weight: 800;
    flex-shrink: 0;
}

.invite-canvas.is-dark .identity-avatar {
    background: #47a389;
    color: #071a14;
}

.identity-name {
    font-weight: 700;
    color: var(--text-heading);
}

.identity-dot {
    opacity: 0.45;
}

.identity-email {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 0.75rem;
    color: var(--text-body);
    word-break: break-all;
}

.identity-role {
    padding: 0.15rem 0.55rem;
    border-radius: 999px;
    background: rgba(71, 163, 137, 0.16);
    border: 1px solid rgba(71, 163, 137, 0.32);
    color: var(--pill-text);
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
}

.invite-subtitle {
    font-size: clamp(0.9375rem, 1.3vw, 1.0625rem);
    line-height: 1.65;
    color: var(--text-body);
    max-width: 48ch;
}

.btn-gold {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    min-height: 50px;
    padding: 0.75rem 2rem;
    border-radius: 999px;
    background-color: var(--brand-gold);
    color: var(--brand-gold-ink);
    border: 2.5px solid #0a3c2e;
    box-shadow: 0 4px 0 #0a3c2e;
    font-size: 0.95rem;
    font-weight: 800;
    cursor: pointer;
    transition:
        transform 0.16s ease,
        background-color 0.16s ease,
        box-shadow 0.16s ease,
        opacity 0.16s ease;
}

.invite-canvas.is-dark .btn-gold {
    border-color: #b38600;
    box-shadow: 0 4px 0 #7a5b00;
}

.btn-gold:hover:not(:disabled) {
    background-color: var(--brand-gold-hover);
    transform: translateY(-2px);
    box-shadow: 0 6px 0 #0a3c2e;
}

.invite-canvas.is-dark .btn-gold:hover:not(:disabled) {
    box-shadow: 0 6px 0 #7a5b00;
}

.btn-gold:active:not(:disabled) {
    transform: translateY(2px);
    box-shadow: 0 1px 0 #0a3c2e;
}

.btn-gold:disabled {
    opacity: 0.75;
    cursor: wait;
}

.btn-gold:focus-visible {
    outline: 3px solid var(--brand-teal);
    outline-offset: 2px;
}

.footer-pill {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.4rem 0.65rem;
    padding: 0.35rem 0.9rem;
    border-radius: 999px;
    background: var(--pill-bg);
    border: 1px solid var(--pill-border);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    font-size: 0.74rem;
    color: var(--text-muted);
    text-align: center;
}

.invite-fade-enter-active,
.invite-fade-leave-active {
    transition:
        opacity 0.24s ease,
        transform 0.24s ease;
}

.invite-fade-enter-from {
    opacity: 0;
    transform: translateY(8px) scale(0.98);
}

.invite-fade-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.98);
}

@media (max-width: 640px) {
    .invite-art {
        max-height: 34dvh;
    }

    .identity-chip {
        border-radius: 14px;
        padding: 0.5rem 0.75rem;
    }
}
</style>
