<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import users from '@/routes/users';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { Copy, KeyRound, RefreshCw, ShieldCheck, UserPlus } from '@lucide/vue';
import { useToast } from '@/composables/useToast';

defineOptions({
    layout: AppLayout,
});

const { success, error: toastError } = useToast();

const roleOptions = [
    { value: 'project_manager', label: 'Project Manager' },
    { value: 'developer', label: 'Developer' },
    { value: 'reviewer', label: 'Reviewer' },
    { value: 'client', label: 'Client' },
];

const form = reactive({
    name: '',
    email: '',
    role: 'developer' as string,
    is_active: true,
    temporary_password: '',
});

const errors = ref<Record<string, string[]>>({});
const formSubmitting = ref(false);
const passwordGenerating = ref(false);

const selectedRoleLabel = computed(
    () => roleOptions.find((r) => r.value === form.role)?.label ?? form.role,
);

function setErrors(err: Record<string, string[]>): void {
    errors.value = err;
}

function clearError(field: string): void {
    if (errors.value[field]) {
        delete errors.value[field];
    }
}

async function generateTemporaryPassword(
    isRegeneration = false,
): Promise<void> {
    if (passwordGenerating.value) return;

    passwordGenerating.value = true;
    clearError('temporary_password');

    try {
        const response = await api.post<{ temporary_password: string }>(
            '/users/generate-temporary-password',
        );
        form.temporary_password = response.data.temporary_password;

        if (isRegeneration) {
            success(
                'Password diperbarui',
                'Kata sandi sementara baru telah dibuat.',
            );
        }
    } catch (err: any) {
        if (err.response?.data?.errors) {
            setErrors(err.response.data.errors);
        } else {
            toastError(
                'Gagal membuat password',
                'Silakan coba beberapa saat lagi.',
            );
        }
    } finally {
        passwordGenerating.value = false;
    }
}

async function copyTemporaryPassword(): Promise<void> {
    if (!form.temporary_password) return;
    try {
        await navigator.clipboard.writeText(form.temporary_password);
        success(
            'Tersalin',
            'Kata sandi sementara berhasil disalin ke clipboard.',
        );
    } catch {
        toastError(
            'Gagal menyalin',
            'Silakan pilih dan salin kata sandi secara manual.',
        );
    }
}

async function handleSubmit(): Promise<void> {
    if (!form.temporary_password) {
        toastError(
            'Password sementara kosong',
            'Buat kata sandi sementara terlebih dahulu sebelum menyimpan.',
        );
        return;
    }

    formSubmitting.value = true;
    errors.value = {};

    try {
        await api.post('/users', form);
        success(
            'Pengguna dibuat',
            'Pengguna baru telah ditambahkan dan email undangan telah dikirim.',
        );
        setTimeout(() => {
            router.visit(users.index.url());
        }, 1400);
    } catch (err: any) {
        if (err.response?.data?.errors) {
            setErrors(err.response.data.errors);
        } else if (err.response?.data?.message) {
            errors.value = { form: [err.response.data.message] };
        }
    } finally {
        formSubmitting.value = false;
    }
}

onMounted(async () => {
    await generateTemporaryPassword();
});
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader
            eyebrow="PENGGUNA BARU"
            title="Tambah Pengguna Baru"
            description="Buat akun tim baru. Tautan verifikasi undangan akan dikirim otomatis ke email pengguna."
            :icon="UserPlus"
            tone="teal"
            banner="workspace"
            :back-href="users.index.url()"
            back-label="Kembali ke Daftar Pengguna"
        />

        <form
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]"
            @submit.prevent="handleSubmit"
        >
            <!-- Left: Form Cards -->
            <div class="min-w-0 space-y-6">
                <!-- Section 1: Informasi Pengguna -->
                <section
                    class="space-y-5 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Informasi Pengguna
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Identitas, alamat email aktif, dan peran akses di
                            workspace.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Input
                            v-model="form.name"
                            label="Nama Lengkap"
                            placeholder="Masukkan nama lengkap"
                            required
                            :error="errors.name?.[0]"
                            autocomplete="name"
                            @input="clearError('name')"
                        />

                        <Input
                            v-model="form.email"
                            type="email"
                            label="Alamat Email"
                            placeholder="nama@perusahaan.com"
                            required
                            :error="errors.email?.[0]"
                            autocomplete="email"
                            @input="clearError('email')"
                        />
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Select
                            v-model="form.role"
                            :options="roleOptions"
                            label="Peran"
                            required
                            :error="errors.role?.[0]"
                            @change="clearError('role')"
                        />

                        <div class="flex flex-col justify-end">
                            <label
                                for="is_active"
                                class="flex h-[42px] cursor-pointer items-center gap-2.5 rounded-lg border border-surface-200/90 bg-surface-50/70 px-3.5 transition hover:border-[#47A389]/50 dark:border-surface-800 dark:bg-[#0D1117]"
                            >
                                <input
                                    id="is_active"
                                    v-model="form.is_active"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-surface-300 text-[#35836C] focus:ring-[#47A389]"
                                />
                                <span
                                    class="text-sm font-medium text-surface-700 dark:text-surface-200"
                                >
                                    Aktifkan akun pengguna
                                </span>
                            </label>
                        </div>
                    </div>
                </section>

                <!-- Section 2: Password Sementara -->
                <section
                    class="space-y-4 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="flex items-start gap-2.5 border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            <KeyRound class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                            >
                                Kata Sandi Sementara
                            </h2>
                            <p
                                class="mt-0.5 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                            >
                                Dibuat otomatis oleh server (20 karakter acak).
                                Pengguna wajib menggantinya saat login pertama.
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-2.5 sm:flex-row sm:items-center"
                    >
                        <input
                            type="text"
                            readonly
                            :value="form.temporary_password"
                            class="input min-w-0 flex-1 font-mono text-xs tracking-wider select-all sm:text-sm"
                            placeholder="Membuat kata sandi..."
                            aria-label="Kata sandi sementara"
                        />
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                :disabled="!form.temporary_password"
                                @click="copyTemporaryPassword"
                            >
                                <Copy class="h-3.5 w-3.5" />
                                Salin
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                :disabled="passwordGenerating"
                                @click="generateTemporaryPassword(true)"
                            >
                                <RefreshCw
                                    class="h-3.5 w-3.5"
                                    :class="
                                        passwordGenerating ? 'animate-spin' : ''
                                    "
                                />
                                {{
                                    passwordGenerating
                                        ? 'Membuat...'
                                        : 'Buat Ulang'
                                }}
                            </Button>
                        </div>
                    </div>

                    <p
                        v-if="!form.temporary_password && !passwordGenerating"
                        class="text-xs font-medium text-rose-600 dark:text-rose-400"
                    >
                        Kata sandi gagal dibuat.
                        <button
                            type="button"
                            class="font-semibold underline"
                            @click="generateTemporaryPassword()"
                        >
                            Coba lagi
                        </button>
                    </p>

                    <p
                        v-if="errors.temporary_password?.[0]"
                        class="text-xs font-medium text-rose-600 dark:text-rose-400"
                        role="alert"
                    >
                        {{ errors.temporary_password[0] }}
                    </p>
                </section>

                <!-- Form Error -->
                <div
                    v-if="errors.form"
                    class="rounded-xl border border-rose-200 bg-rose-50/90 p-4 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                    role="alert"
                >
                    {{ errors.form[0] }}
                </div>

                <!-- Actions -->
                <div
                    class="flex flex-wrap items-center justify-end gap-2.5 border-t border-surface-200/80 pt-4 dark:border-surface-800"
                >
                    <Link :href="users.index.url()" class="btn btn-secondary">
                        Batal
                    </Link>
                    <Button
                        type="submit"
                        variant="primary"
                        :loading="formSubmitting"
                        :disabled="
                            !form.temporary_password || passwordGenerating
                        "
                    >
                        <UserPlus class="h-4 w-4" />
                        Buat Pengguna & Kirim Undangan
                    </Button>
                </div>
            </div>

            <!-- Right: Sticky Onboarding Flow Guide -->
            <aside class="space-y-4 lg:sticky lg:top-20">
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-center gap-2">
                        <ShieldCheck
                            class="h-4 w-4 text-[#35836C] dark:text-[#7AD4BA]"
                        />
                        <h3
                            class="text-xs font-bold tracking-wider text-surface-700 uppercase dark:text-surface-200"
                        >
                            Alur Aktivasi Otomatis
                        </h3>
                    </div>

                    <ol
                        class="mt-3.5 space-y-2.5 text-xs leading-relaxed text-surface-600 dark:text-surface-300"
                    >
                        <li class="flex gap-2">
                            <span
                                class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-[#F2FAF7] font-mono text-[11px] font-bold text-[#1D5E4C] dark:bg-[#47A389]/18 dark:text-[#7AD4BA]"
                            >
                                1
                            </span>
                            <span>
                                Email undangan & kata sandi sementara dikirim
                                otomatis ke alamat email pengguna.
                            </span>
                        </li>
                        <li class="flex gap-2">
                            <span
                                class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-[#F2FAF7] font-mono text-[11px] font-bold text-[#1D5E4C] dark:bg-[#47A389]/18 dark:text-[#7AD4BA]"
                            >
                                2
                            </span>
                            <span>
                                Pengguna membuka tautan aktivasi dan masuk
                                dengan kata sandi sementara.
                            </span>
                        </li>
                        <li class="flex gap-2">
                            <span
                                class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-[#F2FAF7] font-mono text-[11px] font-bold text-[#1D5E4C] dark:bg-[#47A389]/18 dark:text-[#7AD4BA]"
                            >
                                3
                            </span>
                            <span>
                                Sistem mewajibkan penggantian kata sandi &
                                aktivasi 2FA sebelum masuk ke workspace.
                            </span>
                        </li>
                    </ol>

                    <div
                        class="mt-4 border-t border-surface-100 pt-3.5 text-xs dark:border-surface-800/90"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="text-surface-500 dark:text-surface-400"
                            >
                                Peran Terpilih
                            </span>
                            <span
                                class="font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ selectedRoleLabel }}
                            </span>
                        </div>
                        <div
                            class="mt-1.5 flex items-center justify-between gap-2"
                        >
                            <span
                                class="text-surface-500 dark:text-surface-400"
                            >
                                Status Awal
                            </span>
                            <span
                                class="font-semibold"
                                :class="
                                    form.is_active
                                        ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                        : 'text-surface-500'
                                "
                            >
                                {{ form.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                    </div>
                </div>
            </aside>
        </form>
    </div>
</template>
