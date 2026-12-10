<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { useForm, usePage, Link, Head } from '@inertiajs/vue3';
import { store as loginStore } from '@/routes/login';
import password from '@/routes/password';
import { useToast } from '@/composables/useToast';
import AuthLayout from '@/layouts/AuthLayout.vue';

defineOptions({ layout: AuthLayout });

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);
const page = usePage();
const toast = useToast();

onMounted(() => {
    const flash = page.props.flash as unknown as
        | {
              success?: string | null;
              error?: string | null;
              status?: string | null;
          }
        | undefined;

    if (flash?.success) {
        toast.success('Berhasil!', flash.success);
    } else if (flash?.status) {
        toast.success('Berhasil!', flash.status);
    }

    if (flash?.error) {
        toast.error('Gagal!', flash.error);
    }
});

function handleSubmit(): void {
    form.post(loginStore.url(), {
        onFinish: () => {
            form.password = '';
        },
    });
}

const errorMessage = computed(() => {
    const errs = form.errors as Record<string, string | undefined>;
    return errs.form ?? errs.email ?? errs.password ?? null;
});
</script>

<template>
    <Head title="Log In - Dijital Code" />

    <div class="auth-enter-card w-full max-w-[424px]">
        <!-- Sculptural White Brand Card (#FFFFFF + #47A389 + #FFC107) -->
        <div
            class="auth-card relative w-full overflow-hidden rounded-[24px] border border-[#47a389]/18 bg-[#ffffff] shadow-[0_28px_70px_-18px_rgba(32,90,74,0.22),0_10px_28px_-12px_rgba(32,90,74,0.1)]"
        >
            <!-- Dual-Tone Brand Crown Accent (#47A389 + #FFC107) -->
            <div class="flex h-1.5 w-full" aria-hidden="true">
                <span class="flex-1 bg-[#47a389]" />
                <span class="w-24 bg-[#ffc107]" />
            </div>

            <!-- Subtle Decorative Corner Geometry inside Card -->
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
                <!-- Brand Logo & Heading -->
                <div class="auth-stagger-1 flex items-center justify-between">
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

                <div class="auth-stagger-2 mt-5">
                    <h1
                        class="font-sans text-[22px] leading-tight font-bold tracking-tight text-[#122620] sm:text-[24px]"
                    >
                        Log in to your account
                    </h1>
                    <p class="mt-1 text-[13px] font-medium text-[#5a746c]">
                        Task Flow &amp; Project Management
                    </p>
                </div>

                <!-- Hairline Accent Divider -->
                <div
                    class="mt-5 h-px w-full bg-gradient-to-r from-[#47a389]/25 via-[#47a389]/10 to-transparent"
                    aria-hidden="true"
                />

                <!-- Error Notification Alert -->
                <div
                    v-if="errorMessage"
                    class="auth-error-shake mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"
                    role="alert"
                >
                    {{ errorMessage }}
                </div>

                <!-- Form -->
                <form
                    :class="errorMessage ? 'mt-4' : 'mt-5'"
                    @submit.prevent="handleSubmit"
                >
                    <div class="space-y-4">
                        <!-- Email Address Field -->
                        <div class="auth-stagger-3">
                            <label
                                for="login-email"
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-[#24433a]"
                            >
                                Email address
                            </label>
                            <div
                                class="group flex h-11 items-center rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-3.5 transition-all duration-150 focus-within:border-[#47a389] focus-within:bg-[#ffffff] focus-within:ring-4 focus-within:ring-[#47a389]/14 hover:border-[#47a389]/55"
                                :class="{
                                    'border-rose-400 bg-rose-50/40 ring-2 ring-rose-400/20':
                                        form.errors.email,
                                }"
                            >
                                <!-- Mail Icon -->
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
                                    id="login-email"
                                    v-model="form.email"
                                    type="email"
                                    placeholder="Enter your email"
                                    required
                                    autocomplete="email"
                                    :aria-invalid="!!form.errors.email"
                                    class="min-w-0 flex-1 bg-transparent px-3 text-sm font-normal text-[#122620] outline-none placeholder:text-[#8ea8a0]"
                                />
                            </div>
                        </div>

                        <!-- Password Field -->
                        <div class="auth-stagger-4">
                            <div
                                class="mb-1.5 flex items-center justify-between gap-2"
                            >
                                <label
                                    for="login-password"
                                    class="block text-xs font-semibold tracking-wide text-[#24433a]"
                                >
                                    Password
                                </label>
                                <Link
                                    :href="password.request.url()"
                                    class="text-xs font-semibold text-[#2f7a65] transition-colors hover:text-[#235c4c] hover:underline"
                                >
                                    Forgot your password?
                                </Link>
                            </div>
                            <div
                                class="group flex h-11 items-center rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-3.5 transition-all duration-150 focus-within:border-[#47a389] focus-within:bg-[#ffffff] focus-within:ring-4 focus-within:ring-[#47a389]/14 hover:border-[#47a389]/55"
                                :class="{
                                    'border-rose-400 bg-rose-50/40 ring-2 ring-rose-400/20':
                                        form.errors.password,
                                }"
                            >
                                <!-- Lock Icon -->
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
                                    id="login-password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Enter your password"
                                    required
                                    autocomplete="current-password"
                                    :aria-invalid="!!form.errors.password"
                                    class="min-w-0 flex-1 bg-transparent px-3 text-sm font-normal text-[#122620] outline-none placeholder:text-[#8ea8a0]"
                                />
                                <!-- Password Eye Toggle -->
                                <button
                                    type="button"
                                    class="rounded-lg p-1.5 text-[#7d9b92] transition-colors hover:bg-[#edf7f4] hover:text-[#388972]"
                                    :aria-label="
                                        showPassword
                                            ? 'Hide password'
                                            : 'Show password'
                                    "
                                    :aria-pressed="showPassword"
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

                        <!-- Remember Me -->
                        <div class="auth-stagger-5 pt-0.5">
                            <label
                                class="inline-flex cursor-pointer items-center gap-2.5 select-none"
                            >
                                <input
                                    v-model="form.remember"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-[#c6ded6] text-[#47a389] accent-[#47a389] focus:ring-[#47a389]/30"
                                />
                                <span
                                    class="text-xs font-medium text-[#4e6960]"
                                >
                                    Remember me
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Submit Button (#47A389 Brand Emerald-Teal + Tactile Sheen) -->
                    <div class="auth-stagger-6 mt-5">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn auth-btn-brand auth-btn-sheen group h-11 w-full rounded-xl text-sm font-semibold tracking-wide"
                        >
                            <!-- Loading spinner -->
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

                            <!-- Label with arrow -->
                            <span v-else class="flex items-center gap-2">
                                <span>Log in</span>
                                <svg
                                    class="h-4 w-4 transition-transform duration-150 group-hover:translate-x-1"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M5 12h14" />
                                    <path d="m12 5 7 7-7 7" />
                                </svg>
                            </span>
                        </button>
                    </div>
                </form>

                <!-- Minimal Footer Sign-off -->
                <div
                    class="mt-6 flex items-center justify-between border-t border-[#47a389]/12 pt-4 text-[11px] font-medium text-[#5a746c]"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <svg
                            class="h-3.5 w-3.5 text-[#47a389]"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"
                            />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                        <span>Protected Access</span>
                    </span>
                    <span
                        class="font-mono text-[10px] tracking-wider uppercase"
                    >
                        Dijital Code
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
