<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useForm, Link, Head } from '@inertiajs/vue3';
import passwordRoutes from '@/routes/password';
import { login } from '@/routes';
import AuthLayout from '@/layouts/AuthLayout.vue';
import gsap from 'gsap';
import { prefersReducedMotion } from '@/lib/motion';

defineOptions({ layout: AuthLayout });

const props = defineProps<{
    email: string;
    token: string;
}>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const showPassword = ref(false);
const cardRef = ref<HTMLElement | null>(null);
const logoRef = ref<HTMLElement | null>(null);
const titleRef = ref<HTMLElement | null>(null);
const formFieldsRef = ref<HTMLElement | null>(null);
const submitBtnRef = ref<HTMLElement | null>(null);

let entranceTimeline: gsap.core.Timeline | null = null;

function handleSubmit(): void {
    form.post(passwordRoutes.update.url(), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
}

const errorMessage = computed(() => {
    const errs = form.errors as Record<string, string | undefined>;
    return errs.form ?? errs.email ?? errs.password ?? errs.token ?? null;
});

onMounted(() => {
    if (prefersReducedMotion()) return;

    const tl = gsap.timeline({ defaults: { ease: 'power2.out' } });
    entranceTimeline = tl;

    if (cardRef.value) {
        tl.from(cardRef.value, {
            y: 12,
            opacity: 0,
            duration: 0.35,
        });
    }

    if (logoRef.value) {
        tl.from(
            logoRef.value,
            {
                y: -6,
                opacity: 0,
                duration: 0.3,
            },
            '-=0.45',
        );
    }

    const elementsToStagger = [
        titleRef.value,
        formFieldsRef.value,
        submitBtnRef.value,
    ].filter(Boolean);

    if (elementsToStagger.length > 0) {
        tl.from(
            elementsToStagger,
            {
                y: 6,
                opacity: 0,
                stagger: 0.05,
                duration: 0.3,
            },
            '-=0.3',
        );
    }
});

onUnmounted(() => {
    entranceTimeline?.kill();
});
</script>

<template>
    <Head title="Reset Password - Dijital Code" />

    <div class="w-full max-w-[424px]">
        <div
            ref="cardRef"
            class="auth-card relative w-full overflow-hidden rounded-[24px] border border-[#47a389]/18 bg-[#ffffff] shadow-[0_28px_70px_-18px_rgba(32,90,74,0.22),0_10px_28px_-12px_rgba(32,90,74,0.1)]"
        >
            <!-- Dual-Tone Brand Crown Accent (#47A389 + #FFC107) -->
            <div class="flex h-1.5 w-full" aria-hidden="true">
                <span class="flex-1 bg-[#47a389]" />
                <span class="w-24 bg-[#ffc107]" />
            </div>

            <!-- Subtle Decorative Corner Geometry -->
            <svg
                class="pointer-events-none absolute top-1.5 right-0 h-28 w-28 opacity-[0.06]"
                viewBox="0 0 112 112"
                fill="none"
                aria-hidden="true"
            >
                <circle
                    cx="92"
                    cy="20"
                    r="52"
                    stroke="#47a389"
                    stroke-width="2"
                />
                <circle
                    cx="92"
                    cy="20"
                    r="30"
                    stroke="#47a389"
                    stroke-width="1.5"
                    stroke-dasharray="4 4"
                />
            </svg>

            <div class="relative px-7 pt-7 pb-6 sm:px-8 sm:pt-8 sm:pb-7">
                <!-- Logo -->
                <div ref="logoRef" class="flex items-center justify-between">
                    <img
                        src="/images/logo.png"
                        alt="Dijital Code"
                        class="h-8 w-auto max-w-[190px] object-contain sm:h-8.5"
                    />
                    <span
                        class="h-2.5 w-2.5 rounded-full bg-[#ffc107] ring-4 ring-[#ffc107]/20"
                        aria-hidden="true"
                    />
                </div>

                <!-- Title & Subtitle Header -->
                <div ref="titleRef" class="mt-5">
                    <h1
                        class="font-sans text-[22px] leading-tight font-bold tracking-tight text-[#122620] sm:text-[24px]"
                    >
                        Reset password
                    </h1>
                    <p class="mt-1 text-[13px] font-medium text-[#5a746c]">
                        Enter your new password below.
                    </p>
                </div>

                <!-- Hairline Accent Divider -->
                <div
                    class="mt-5 h-px w-full bg-gradient-to-r from-[#47a389]/25 via-[#47a389]/10 to-transparent"
                    aria-hidden="true"
                />

                <div
                    v-if="errorMessage"
                    class="auth-error-shake mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"
                    role="alert"
                >
                    {{ errorMessage }}
                </div>

                <form
                    :class="errorMessage ? 'mt-4' : 'mt-5'"
                    @submit.prevent="handleSubmit"
                >
                    <div ref="formFieldsRef" class="space-y-3.5">
                        <div>
                            <label
                                for="reset-email"
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-[#24433a]"
                            >
                                Email address
                            </label>
                            <div
                                class="flex h-11 items-center rounded-xl border border-[#d6e7e1]/80 bg-[#f0f7f4] px-3.5 opacity-85"
                            >
                                <svg
                                    class="h-4.5 w-4.5 shrink-0 text-[#7d9b92]"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect
                                        width="20"
                                        height="16"
                                        x="2"
                                        y="4"
                                        rx="2.5"
                                    />
                                    <path
                                        d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"
                                    />
                                </svg>
                                <input
                                    id="reset-email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    autocomplete="email"
                                    readonly
                                    class="min-w-0 flex-1 bg-transparent px-3 text-sm font-normal text-[#4e6960] outline-none"
                                />
                            </div>
                        </div>

                        <div>
                            <label
                                for="reset-password"
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-[#24433a]"
                            >
                                New password
                            </label>
                            <div
                                class="group flex h-11 items-center rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-3.5 transition-all duration-150 focus-within:border-[#47a389] focus-within:bg-[#ffffff] focus-within:ring-4 focus-within:ring-[#47a389]/14 hover:border-[#47a389]/55"
                                :class="{
                                    'border-rose-400 bg-rose-50/40 ring-2 ring-rose-400/20':
                                        form.errors.password,
                                }"
                            >
                                <svg
                                    class="h-4.5 w-4.5 shrink-0 text-[#7d9b92] transition-all duration-150 group-focus-within:scale-105 group-focus-within:text-[#47a389]"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect
                                        width="18"
                                        height="11"
                                        x="3"
                                        y="11"
                                        rx="2.5"
                                        ry="2.5"
                                    />
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                </svg>
                                <input
                                    id="reset-password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Enter new password"
                                    required
                                    autocomplete="new-password"
                                    class="min-w-0 flex-1 bg-transparent px-3 text-sm font-normal text-[#122620] outline-none placeholder:text-[#8ea8a0]"
                                />
                                <button
                                    type="button"
                                    class="rounded-lg p-1.5 text-[#7d9b92] transition-colors hover:bg-[#edf7f4] hover:text-[#388972]"
                                    :aria-label="
                                        showPassword
                                            ? 'Hide password'
                                            : 'Show password'
                                    "
                                    @click="showPassword = !showPassword"
                                >
                                    <svg
                                        v-if="!showPassword"
                                        class="h-4.5 w-4.5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path
                                            d="M3 10c2 3 5.2 4.5 9 4.5S19 13 21 10"
                                        />
                                        <path
                                            d="m6 13.5-1.5 2M10 15.2l-.6 2.3M14 15.2l.6 2.3M18 13.5l1.5 2"
                                        />
                                    </svg>
                                    <svg
                                        v-else
                                        class="h-4.5 w-4.5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path
                                            d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z"
                                        />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label
                                for="reset-password-confirmation"
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-[#24433a]"
                            >
                                Confirm password
                            </label>
                            <div
                                class="group flex h-11 items-center rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-3.5 transition-all duration-150 focus-within:border-[#47a389] focus-within:bg-[#ffffff] focus-within:ring-4 focus-within:ring-[#47a389]/14 hover:border-[#47a389]/55"
                            >
                                <svg
                                    class="h-4.5 w-4.5 shrink-0 text-[#7d9b92] transition-all duration-150 group-focus-within:scale-105 group-focus-within:text-[#47a389]"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect
                                        width="18"
                                        height="11"
                                        x="3"
                                        y="11"
                                        rx="2.5"
                                        ry="2.5"
                                    />
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                </svg>
                                <input
                                    id="reset-password-confirmation"
                                    v-model="form.password_confirmation"
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Confirm new password"
                                    required
                                    autocomplete="new-password"
                                    class="min-w-0 flex-1 bg-transparent px-3 text-sm font-normal text-[#122620] outline-none placeholder:text-[#8ea8a0]"
                                />
                            </div>
                        </div>
                    </div>

                    <div ref="submitBtnRef" class="mt-5">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn auth-btn-brand auth-btn-sheen h-11 w-full rounded-xl text-sm font-semibold tracking-wide"
                        >
                            <svg
                                v-if="form.processing"
                                class="h-4.5 w-4.5 animate-spin text-white"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle
                                    class="opacity-25"
                                    cx="12"
                                    cy="12"
                                    r="10"
                                    stroke="currentColor"
                                    stroke-width="4"
                                />
                                <path
                                    class="opacity-75"
                                    fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                                />
                            </svg>
                            <span v-else>Reset password</span>
                        </button>
                    </div>
                </form>

                <div
                    class="mt-6 flex items-center justify-between border-t border-[#47a389]/12 pt-4"
                >
                    <Link
                        :href="login.url()"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#2f7a65] transition-colors hover:text-[#235c4c]"
                    >
                        <svg
                            class="h-3.5 w-3.5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                        <span>Back to log in</span>
                    </Link>
                    <span
                        class="font-mono text-[10px] tracking-wider text-[#5a746c] uppercase"
                    >
                        Dijital Code
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
