<script setup lang="ts">
import { ref, computed, nextTick } from 'vue';
import { useForm, Link, Head } from '@inertiajs/vue3';
import AuthLayout from '@/layouts/AuthLayout.vue';

defineOptions({ layout: AuthLayout });

const recovery = ref(false);

const form = useForm({
    code: '',
    recovery_code: '',
});

const codeInput = ref<HTMLInputElement | null>(null);
const recoveryInput = ref<HTMLInputElement | null>(null);

function toggleRecovery(): void {
    recovery.value = !recovery.value;
    form.clearErrors();
    form.code = '';
    form.recovery_code = '';

    nextTick(() => {
        if (recovery.value) {
            recoveryInput.value?.focus();
        } else {
            codeInput.value?.focus();
        }
    });
}

function handleSubmit(): void {
    form.post('/two-factor-challenge', {
        onFinish: () => {
            form.code = '';
            form.recovery_code = '';
        },
    });
}

const errorMessage = computed(() => {
    const errs = form.errors as Record<string, string | undefined>;
    return errs.code ?? errs.recovery_code ?? null;
});
</script>

<template>
    <Head title="Verifikasi Dua Faktor - Dijital Code" />

    <div class="auth-enter-card w-full max-w-[424px]">
        <div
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
                <!-- Logo & Shield Accent -->
                <div class="auth-stagger-1 flex items-center justify-between">
                    <img
                        src="/images/logo.png"
                        alt="Dijital Code"
                        class="h-8 w-auto max-w-[190px] object-contain sm:h-8.5"
                    />
                    <span
                        class="flex h-9 w-9 items-center justify-center rounded-xl border border-[#47a389]/20 bg-[#edf7f4] text-[#47a389]"
                    >
                        <svg
                            class="h-4.5 w-4.5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                            />
                        </svg>
                    </span>
                </div>

                <!-- Heading & Description -->
                <div class="auth-stagger-2 mt-5">
                    <h1
                        class="font-sans text-[22px] leading-tight font-bold tracking-tight text-[#122620] sm:text-[24px]"
                    >
                        Verifikasi Dua Faktor
                    </h1>
                    <p
                        class="mt-1.5 text-[13px] leading-relaxed font-medium text-[#5a746c]"
                    >
                        <template v-if="!recovery">
                            Konfirmasikan akses ke akun Anda dengan memasukkan
                            kode autentikasi dari aplikasi authenticator Anda.
                        </template>
                        <template v-else>
                            Konfirmasikan akses ke akun Anda dengan memasukkan
                            salah satu kode pemulihan darurat Anda.
                        </template>
                    </p>
                </div>

                <!-- Hairline Accent Divider -->
                <div
                    class="mt-5 h-px w-full bg-gradient-to-r from-[#47a389]/25 via-[#47a389]/10 to-transparent"
                    aria-hidden="true"
                />

                <div
                    v-if="errorMessage"
                    role="alert"
                    class="auth-error-shake mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"
                >
                    {{ errorMessage }}
                </div>

                <form
                    @submit.prevent="handleSubmit"
                    :class="errorMessage ? 'mt-4' : 'mt-5'"
                    class="space-y-4"
                >
                    <div v-if="!recovery" class="auth-stagger-3">
                        <label
                            for="code"
                            class="mb-1.5 block font-mono text-[11px] font-semibold tracking-wider text-[#24433a] uppercase"
                        >
                            Kode Autentikasi
                        </label>
                        <input
                            id="code"
                            ref="codeInput"
                            v-model="form.code"
                            type="text"
                            inputmode="numeric"
                            autofocus
                            autocomplete="one-time-code"
                            placeholder="000000"
                            maxlength="6"
                            class="block h-12 w-full rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-4 text-center font-mono text-2xl tracking-[0.35em] text-[#122620] transition-all duration-150 placeholder:text-[#a8bfb7] hover:border-[#47a389]/55 focus:border-[#47a389] focus:bg-[#ffffff] focus:ring-4 focus:ring-[#47a389]/14 focus:outline-none"
                        />
                    </div>

                    <div v-else class="auth-stagger-3">
                        <label
                            for="recovery_code"
                            class="mb-1.5 block font-mono text-[11px] font-semibold tracking-wider text-[#24433a] uppercase"
                        >
                            Kode Pemulihan
                        </label>
                        <input
                            id="recovery_code"
                            ref="recoveryInput"
                            v-model="form.recovery_code"
                            type="text"
                            autocomplete="one-time-code"
                            placeholder="xxxx-xxxx-xxxx"
                            class="block h-12 w-full rounded-xl border border-[#d6e7e1] bg-[#f7fbf9] px-4 text-center font-mono text-base tracking-wider text-[#122620] transition-all duration-150 placeholder:text-[#8ea8a0] hover:border-[#47a389]/55 focus:border-[#47a389] focus:bg-[#ffffff] focus:ring-4 focus:ring-[#47a389]/14 focus:outline-none"
                        />
                    </div>

                    <div class="auth-stagger-4 pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn auth-btn-brand auth-btn-sheen h-11 w-full rounded-xl text-sm font-semibold tracking-wide"
                        >
                            {{ form.processing ? 'Memverifikasi...' : 'Masuk' }}
                        </button>
                    </div>

                    <div
                        class="auth-stagger-5 flex flex-col gap-2.5 border-t border-[#47a389]/12 pt-4 text-xs"
                    >
                        <button
                            type="button"
                            class="w-fit font-semibold text-[#2f7a65] transition-colors hover:text-[#235c4c] hover:underline"
                            @click="toggleRecovery"
                        >
                            <template v-if="!recovery">
                                Gunakan kode pemulihan darurat
                            </template>
                            <template v-else>
                                Gunakan kode autentikasi
                            </template>
                        </button>

                        <Link
                            href="/login"
                            class="inline-flex w-fit items-center gap-1.5 font-semibold text-[#5a746c] transition-colors hover:text-[#24433a]"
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
                            <span>Kembali ke halaman masuk</span>
                        </Link>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
