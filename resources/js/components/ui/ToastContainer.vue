<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { ArrowRight, X } from '@lucide/vue';
import { useTheme } from '@/composables/useTheme';
import { useToast, type Toast, type ToastType } from '@/composables/useToast';

const { toasts, dismiss, pause, resume } = useToast();
const { resolvedTheme } = useTheme();

const isMobile = ref(false);
const hoveredId = ref<number | null>(null);

interface ToastThemeMeta {
    illustration: string;
    illustrationAlt: string;
    cardClass: string;
    dividerClass: string;
    titleClass: string;
    actionClass: string;
    barClass: string;
    waveLightBack: string;
    waveLightFront: string;
    waveDarkBack: string;
    waveDarkFront: string;
    glowClass: string;
    sparkColor: string;
}

const themes: Record<ToastType, ToastThemeMeta> = {
    success: {
        illustration: '/images/toasts/toast-success.webp',
        illustrationAlt: 'Ilustrasi notifikasi berhasil Dijital Code',
        cardClass: 'toast-card--success',
        dividerClass: 'toast-divider--success',
        titleClass: 'toast-title--success',
        actionClass: 'toast-action--success',
        barClass: 'bg-[#10B981]',
        waveLightBack: '#D1FAE5',
        waveLightFront: '#5EEAD4',
        waveDarkBack: 'rgba(16, 185, 129, 0.14)',
        waveDarkFront: 'rgba(45, 212, 191, 0.2)',
        glowClass: 'toast-glow--success',
        sparkColor: '#FFC107',
    },
    error: {
        illustration: '/images/toasts/toast-error.webp',
        illustrationAlt: 'Ilustrasi notifikasi gagal Dijital Code',
        cardClass: 'toast-card--error',
        dividerClass: 'toast-divider--error',
        titleClass: 'toast-title--error',
        actionClass: 'toast-action--error',
        barClass: 'bg-[#E11D48]',
        waveLightBack: '#FFE4E6',
        waveLightFront: '#FDA4AF',
        waveDarkBack: 'rgba(225, 29, 72, 0.14)',
        waveDarkFront: 'rgba(251, 113, 133, 0.2)',
        glowClass: 'toast-glow--error',
        sparkColor: '#FB7185',
    },
    warning: {
        illustration: '/images/toasts/toast-warning.webp',
        illustrationAlt: 'Ilustrasi notifikasi peringatan Dijital Code',
        cardClass: 'toast-card--warning',
        dividerClass: 'toast-divider--warning',
        titleClass: 'toast-title--warning',
        actionClass: 'toast-action--warning',
        barClass: 'bg-[#F59E0B]',
        waveLightBack: '#FEF3C7',
        waveLightFront: '#FCD34D',
        waveDarkBack: 'rgba(245, 158, 11, 0.14)',
        waveDarkFront: 'rgba(252, 211, 77, 0.2)',
        glowClass: 'toast-glow--warning',
        sparkColor: '#FFC107',
    },
    info: {
        illustration: '/images/toasts/toast-info.webp',
        illustrationAlt: 'Ilustrasi notifikasi informasi Dijital Code',
        cardClass: 'toast-card--info',
        dividerClass: 'toast-divider--info',
        titleClass: 'toast-title--info',
        actionClass: 'toast-action--info',
        barClass: 'bg-[#0891B2]',
        waveLightBack: '#CFFAFE',
        waveLightFront: '#67E8F9',
        waveDarkBack: 'rgba(8, 145, 178, 0.16)',
        waveDarkFront: 'rgba(103, 232, 249, 0.2)',
        glowClass: 'toast-glow--info',
        sparkColor: '#FFC107',
    },
};

const isDark = computed(() => resolvedTheme.value === 'dark');

function themeFor(type: Toast['type']): ToastThemeMeta {
    return themes[type] ?? themes.info;
}

function checkMobile(): void {
    isMobile.value = window.innerWidth < 640;
}

function onEnter(id: number): void {
    hoveredId.value = id;
    pause(id);
}

function onLeave(id: number): void {
    if (hoveredId.value === id) {
        hoveredId.value = null;
        resume(id);
    }
}

function handleAction(toast: Toast): void {
    toast.action?.onClick();
    dismiss(toast.id);
}

const containerClass = computed(() =>
    isMobile.value
        ? 'bottom-3 left-3 right-3'
        : 'top-4 right-4 sm:w-[416px] sm:max-w-[calc(100vw-2rem)]',
);

onMounted(() => {
    checkMobile();
    window.addEventListener('resize', checkMobile);

    // Preload compact WebP toast illustrations so first pop-up renders without flash
    for (const meta of Object.values(themes)) {
        const img = new Image();
        img.src = meta.illustration;
    }
});

onUnmounted(() => {
    window.removeEventListener('resize', checkMobile);
});
</script>

<template>
    <Teleport to="body">
        <div
            class="toast-viewport pointer-events-none fixed z-[100]"
            :class="[containerClass, { 'is-dark': isDark }]"
            aria-live="polite"
            aria-label="Notifikasi"
        >
            <TransitionGroup
                :name="isMobile ? 'toast-pop-mobile' : 'toast-pop'"
                tag="div"
                class="flex flex-col gap-3"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    :data-toast-id="toast.id"
                    :data-toast-type="toast.type"
                    class="toast-shell pointer-events-auto relative w-full"
                    :role="
                        toast.type === 'error' || toast.type === 'warning'
                            ? 'alert'
                            : 'status'
                    "
                    @mouseenter="onEnter(toast.id)"
                    @mouseleave="onLeave(toast.id)"
                >
                    <!-- Signature Dijital Code Corner Spark Accents (Desktop) -->
                    <svg
                        class="toast-sparks pointer-events-none absolute -top-1.5 -left-2 z-20 hidden h-5 w-5 sm:block"
                        viewBox="0 0 28 28"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path
                            d="M11 3L14.5 11.5"
                            :stroke="themeFor(toast.type).sparkColor"
                            stroke-width="3.2"
                            stroke-linecap="round"
                        />
                        <path
                            d="M3 13L11 15.5"
                            :stroke="themeFor(toast.type).sparkColor"
                            stroke-width="3.2"
                            stroke-linecap="round"
                        />
                    </svg>

                    <!-- Main Illustrated Pill Card -->
                    <div
                        class="toast-card relative flex min-h-[86px] w-full items-stretch overflow-hidden rounded-[20px] sm:min-h-[96px]"
                        :class="themeFor(toast.type).cardClass"
                    >
                        <!-- Left: Anchored Dijital Code Character Stage -->
                        <div
                            class="relative flex w-[104px] shrink-0 items-end justify-center self-stretch pt-2 pl-1.5 sm:w-[126px] sm:pt-2 sm:pl-2"
                        >
                            <div
                                class="toast-glow pointer-events-none absolute inset-x-2 bottom-0 h-[76%] rounded-full blur-md"
                                :class="themeFor(toast.type).glowClass"
                                aria-hidden="true"
                            />
                            <img
                                :src="themeFor(toast.type).illustration"
                                :alt="themeFor(toast.type).illustrationAlt"
                                width="448"
                                height="320"
                                decoding="async"
                                class="toast-artwork pointer-events-none relative z-10 block h-auto max-h-[92px] w-full object-contain object-bottom select-none sm:max-h-[104px]"
                            />
                        </div>

                        <!-- Vertical Semantic Hairline Divider -->
                        <div
                            class="my-3.5 w-[1.5px] shrink-0 self-stretch rounded-full"
                            :class="themeFor(toast.type).dividerClass"
                            aria-hidden="true"
                        />

                        <!-- Right: Typography & Action Zone -->
                        <div
                            class="relative z-10 flex min-w-0 flex-1 flex-col justify-center py-3 pr-9 pl-3 sm:py-3.5 sm:pr-10 sm:pl-4"
                        >
                            <p
                                class="toast-title text-[14.5px] leading-[1.24] font-extrabold tracking-[-0.015em] break-words sm:text-[15.5px]"
                                :class="themeFor(toast.type).titleClass"
                            >
                                {{ toast.title }}
                            </p>

                            <p
                                v-if="toast.message"
                                class="toast-message mt-1 text-[12px] leading-[1.42] font-medium break-words sm:text-[12.5px]"
                            >
                                {{ toast.message }}
                            </p>

                            <button
                                v-if="toast.action"
                                type="button"
                                class="toast-action mt-2 inline-flex w-fit items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold transition-colors"
                                :class="themeFor(toast.type).actionClass"
                                @click="handleAction(toast)"
                            >
                                <span>{{ toast.action.label }}</span>
                                <ArrowRight
                                    class="h-3 w-3 shrink-0"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>

                        <!-- Bottom-Right Layered Organic Brand Wave -->
                        <svg
                            class="pointer-events-none absolute right-0 bottom-0 z-0 h-[56px] w-[144px]"
                            viewBox="0 0 144 56"
                            fill="none"
                            preserveAspectRatio="none"
                            aria-hidden="true"
                        >
                            <path
                                d="M144 14C122 22 114 40 88 45C66 49 52 53 32 56H144V14Z"
                                :fill="
                                    isDark
                                        ? themeFor(toast.type).waveDarkBack
                                        : themeFor(toast.type).waveLightBack
                                "
                            />
                            <path
                                d="M144 28C128 33 118 45 96 49C78 52 68 54 56 56H144V28Z"
                                :fill="
                                    isDark
                                        ? themeFor(toast.type).waveDarkFront
                                        : themeFor(toast.type).waveLightFront
                                "
                                :fill-opacity="isDark ? '0.9' : '0.78'"
                            />
                        </svg>

                        <!-- Top-Right Dismiss Button -->
                        <button
                            type="button"
                            class="toast-close absolute top-2 right-2 z-20 grid h-7 w-7 place-items-center rounded-full transition-colors"
                            aria-label="Tutup notifikasi"
                            @click="dismiss(toast.id)"
                        >
                            <X class="h-4 w-4 stroke-[2.25]" />
                        </button>

                        <!-- Hover-Pausing Live Progress Accent Bar -->
                        <div
                            v-if="toast.duration && toast.duration > 0"
                            class="toast-progress-track pointer-events-none absolute inset-x-0 bottom-0 z-20 h-[3px]"
                            aria-hidden="true"
                        >
                            <div
                                class="toast-progress h-full rounded-r-full"
                                :class="themeFor(toast.type).barClass"
                                :style="{
                                    animationDuration: `${toast.duration}ms`,
                                    animationPlayState:
                                        hoveredId === toast.id
                                            ? 'paused'
                                            : 'running',
                                }"
                            />
                        </div>
                    </div>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<style scoped>
/* ============================================================================
 * Dijital Code Illustrated Pop-up Notification Card (Light & Dark Tokens)
 * ========================================================================== */
.toast-card {
    background-color: #ffffff;
    border: 1px solid rgba(15, 41, 34, 0.08);
    box-shadow:
        0 18px 38px -12px rgba(10, 48, 39, 0.18),
        0 6px 16px -6px rgba(10, 48, 39, 0.09),
        inset 0 -1px 0 rgba(255, 255, 255, 0.8);
}

.toast-card--success {
    border-color: rgba(16, 185, 129, 0.28);
    box-shadow:
        0 18px 38px -12px rgba(6, 95, 70, 0.18),
        0 6px 16px -6px rgba(6, 95, 70, 0.08);
}

.toast-card--error {
    border-color: rgba(225, 29, 72, 0.24);
    box-shadow:
        0 18px 38px -12px rgba(136, 19, 55, 0.16),
        0 6px 16px -6px rgba(136, 19, 55, 0.08);
}

.toast-card--warning {
    border-color: rgba(245, 158, 11, 0.3);
    box-shadow:
        0 18px 38px -12px rgba(146, 64, 14, 0.16),
        0 6px 16px -6px rgba(146, 64, 14, 0.08);
}

.toast-card--info {
    border-color: rgba(8, 145, 178, 0.26);
    box-shadow:
        0 18px 38px -12px rgba(14, 116, 144, 0.16),
        0 6px 16px -6px rgba(14, 116, 144, 0.08);
}

/* Soft semantic radial backing behind character */
.toast-glow--success {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(167, 243, 208, 0.42),
        transparent 72%
    );
}
.toast-glow--error {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(254, 205, 211, 0.42),
        transparent 72%
    );
}
.toast-glow--warning {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(254, 240, 138, 0.44),
        transparent 72%
    );
}
.toast-glow--info {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(165, 243, 252, 0.42),
        transparent 72%
    );
}

/* Vertical divider matching reference */
.toast-divider--success {
    background-color: #bcefe6;
}
.toast-divider--error {
    background-color: #fecdd3;
}
.toast-divider--warning {
    background-color: #fde68a;
}
.toast-divider--info {
    background-color: #bae6fd;
}

/* Semantic titles */
.toast-title--success {
    color: #056d52;
}
.toast-title--error {
    color: #be123c;
}
.toast-title--warning {
    color: #b45309;
}
.toast-title--info {
    color: #0e7490;
}

/* Body copy */
.toast-message {
    color: #4a5e6a;
}

/* Action pill buttons */
.toast-action--success {
    background-color: #ecfdf5;
    color: #046c4e;
    border: 1px solid rgba(16, 185, 129, 0.25);
}
.toast-action--success:hover {
    background-color: #d1fae5;
}

.toast-action--error {
    background-color: #fff1f2;
    color: #be123c;
    border: 1px solid rgba(225, 29, 72, 0.24);
}
.toast-action--error:hover {
    background-color: #ffe4e6;
}

.toast-action--warning {
    background-color: #fffbeb;
    color: #b45309;
    border: 1px solid rgba(245, 158, 11, 0.28);
}
.toast-action--warning:hover {
    background-color: #fef3c7;
}

.toast-action--info {
    background-color: #ecfeff;
    color: #0e7490;
    border: 1px solid rgba(8, 145, 178, 0.26);
}
.toast-action--info:hover {
    background-color: #cffafe;
}

/* Close button */
.toast-close {
    color: #6b7c87;
}
.toast-close:hover {
    background-color: rgba(15, 41, 34, 0.06);
    color: #163029;
}

.toast-progress-track {
    background-color: rgba(15, 41, 34, 0.05);
}

/* ============================================================================
 * Dark Mode (Reactive .is-dark class — guaranteed reliable under Vite + Vue)
 * ========================================================================== */
.toast-viewport.is-dark .toast-card {
    background-color: #111c19;
    box-shadow:
        0 22px 44px -12px rgba(0, 0, 0, 0.65),
        0 8px 18px -6px rgba(0, 0, 0, 0.45),
        inset 0 1px 0 rgba(255, 255, 255, 0.06);
}

.toast-viewport.is-dark .toast-card--success {
    border-color: rgba(52, 211, 153, 0.28);
}
.toast-viewport.is-dark .toast-card--error {
    border-color: rgba(251, 113, 133, 0.28);
}
.toast-viewport.is-dark .toast-card--warning {
    border-color: rgba(251, 191, 36, 0.28);
}
.toast-viewport.is-dark .toast-card--info {
    border-color: rgba(56, 189, 248, 0.28);
}

.toast-viewport.is-dark .toast-glow--success {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(16, 185, 129, 0.22),
        transparent 72%
    );
}
.toast-viewport.is-dark .toast-glow--error {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(225, 29, 72, 0.2),
        transparent 72%
    );
}
.toast-viewport.is-dark .toast-glow--warning {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(245, 158, 11, 0.2),
        transparent 72%
    );
}
.toast-viewport.is-dark .toast-glow--info {
    background: radial-gradient(
        circle at 50% 65%,
        rgba(8, 145, 178, 0.22),
        transparent 72%
    );
}

.toast-viewport.is-dark .toast-divider--success {
    background-color: rgba(52, 211, 153, 0.24);
}
.toast-viewport.is-dark .toast-divider--error {
    background-color: rgba(251, 113, 133, 0.24);
}
.toast-viewport.is-dark .toast-divider--warning {
    background-color: rgba(251, 191, 36, 0.24);
}
.toast-viewport.is-dark .toast-divider--info {
    background-color: rgba(56, 189, 248, 0.24);
}

.toast-viewport.is-dark .toast-title--success {
    color: #5eead4;
}
.toast-viewport.is-dark .toast-title--error {
    color: #fda4af;
}
.toast-viewport.is-dark .toast-title--warning {
    color: #fcd34d;
}
.toast-viewport.is-dark .toast-title--info {
    color: #67e8f9;
}

.toast-viewport.is-dark .toast-message {
    color: #a9beb7;
}

.toast-viewport.is-dark .toast-action--success {
    background-color: rgba(16, 185, 129, 0.16);
    color: #6ee7b7;
    border-color: rgba(52, 211, 153, 0.28);
}
.toast-viewport.is-dark .toast-action--success:hover {
    background-color: rgba(16, 185, 129, 0.26);
}

.toast-viewport.is-dark .toast-action--error {
    background-color: rgba(225, 29, 72, 0.16);
    color: #fda4af;
    border-color: rgba(251, 113, 133, 0.28);
}
.toast-viewport.is-dark .toast-action--error:hover {
    background-color: rgba(225, 29, 72, 0.26);
}

.toast-viewport.is-dark .toast-action--warning {
    background-color: rgba(245, 158, 11, 0.16);
    color: #fcd34d;
    border-color: rgba(251, 191, 36, 0.28);
}
.toast-viewport.is-dark .toast-action--warning:hover {
    background-color: rgba(245, 158, 11, 0.26);
}

.toast-viewport.is-dark .toast-action--info {
    background-color: rgba(8, 145, 178, 0.18);
    color: #67e8f9;
    border-color: rgba(56, 189, 248, 0.28);
}
.toast-viewport.is-dark .toast-action--info:hover {
    background-color: rgba(8, 145, 178, 0.28);
}

.toast-viewport.is-dark .toast-close {
    color: #8ba39b;
}
.toast-viewport.is-dark .toast-close:hover {
    background-color: rgba(255, 255, 255, 0.08);
    color: #ecfdf5;
}

.toast-viewport.is-dark .toast-progress-track {
    background-color: rgba(255, 255, 255, 0.07);
}

/* ============================================================================
 * Purposeful Non-Flickering Motion (animation-principles: snappy ease-out enter,
 * quick ease-in exit, smooth stack move, secondary mascot/spark follow-through)
 * ========================================================================== */
.toast-pop-enter-active {
    transition:
        transform 340ms cubic-bezier(0.16, 1, 0.3, 1),
        opacity 260ms cubic-bezier(0.16, 1, 0.3, 1);
}
.toast-pop-leave-active {
    transition:
        transform 220ms cubic-bezier(0.7, 0, 0.84, 0),
        opacity 180ms cubic-bezier(0.7, 0, 0.84, 0);
}
.toast-pop-move {
    transition: transform 280ms cubic-bezier(0.65, 0, 0.35, 1);
}
.toast-pop-enter-from {
    opacity: 0;
    transform: translate3d(28px, -4px, 0) scale(0.96);
}
.toast-pop-leave-to {
    opacity: 0;
    transform: translate3d(24px, 0, 0) scale(0.97);
}

.toast-pop-mobile-enter-active {
    transition:
        transform 320ms cubic-bezier(0.16, 1, 0.3, 1),
        opacity 240ms cubic-bezier(0.16, 1, 0.3, 1);
}
.toast-pop-mobile-leave-active {
    transition:
        transform 200ms cubic-bezier(0.7, 0, 0.84, 0),
        opacity 170ms cubic-bezier(0.7, 0, 0.84, 0);
}
.toast-pop-mobile-move {
    transition: transform 260ms cubic-bezier(0.65, 0, 0.35, 1);
}
.toast-pop-mobile-enter-from {
    opacity: 0;
    transform: translate3d(0, 18px, 0) scale(0.96);
}
.toast-pop-mobile-leave-to {
    opacity: 0;
    transform: translate3d(0, 14px, 0) scale(0.97);
}

/* Secondary follow-through on mascot artwork & corner spark rays */
@keyframes toast-artwork-settle {
    0% {
        opacity: 0.4;
        transform: translate3d(0, 8px, 0) scale(0.94);
    }
    100% {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@keyframes toast-spark-pop {
    0% {
        opacity: 0;
        transform: scale(0.5) rotate(-10deg);
    }
    70% {
        opacity: 1;
        transform: scale(1.08) rotate(2deg);
    }
    100% {
        opacity: 0.95;
        transform: scale(1) rotate(0deg);
    }
}

.toast-artwork {
    animation: toast-artwork-settle 380ms cubic-bezier(0.16, 1, 0.3, 1) 40ms
        both;
}

.toast-sparks {
    animation: toast-spark-pop 420ms cubic-bezier(0.34, 1.56, 0.64, 1) 80ms both;
}

@media (prefers-reduced-motion: reduce) {
    .toast-pop-enter-active,
    .toast-pop-leave-active,
    .toast-pop-move,
    .toast-pop-mobile-enter-active,
    .toast-pop-mobile-leave-active,
    .toast-pop-mobile-move {
        transition-duration: 0.01ms !important;
    }

    .toast-artwork,
    .toast-sparks {
        animation: none !important;
    }
}
</style>
