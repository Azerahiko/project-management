<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import users from '@/routes/users';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import {
    Calendar,
    CheckCircle2,
    MailCheck,
    Pencil,
    Shield,
    ShieldCheck,
    UserCheck,
    X,
} from '@lucide/vue';
import { useToast } from '@/composables/useToast';
import type { User } from '@/types';

defineOptions({
    layout: AppLayout,
});

const { success, error: toastError } = useToast();

const page = usePage();
const userData = ref<User>({ ...(page.props.user as User) });

const roleOptions = [
    { value: 'administrator', label: 'Administrator' },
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
});

const originalData = reactive({
    name: '',
    email: '',
    role: 'developer' as string,
    is_active: true,
});

const errors = ref<Record<string, string[]>>({});
const processing = ref(false);
const isAdmin = computed(
    () => page.props.auth.user?.roles.includes('administrator') ?? false,
);
const canUpdateUser = computed(
    () => page.props.auth.user?.permissions.includes('users.update') ?? false,
);
const isEditing = ref(false);

const resolvedAvatar = computed(
    () => userData.value.avatar_url ?? userData.value.avatar ?? null,
);

function syncFormFromUser(u: User): void {
    const primaryRole = u.roles[0] || 'developer';
    form.name = u.name;
    form.email = u.email;
    form.role = primaryRole;
    form.is_active = u.is_active;

    originalData.name = u.name;
    originalData.email = u.email;
    originalData.role = primaryRole;
    originalData.is_active = u.is_active;
}

onMounted(() => syncFormFromUser(userData.value));

function setErrors(err: Record<string, string[]>): void {
    errors.value = err;
}

function clearError(field: string): void {
    if (errors.value[field]) {
        delete errors.value[field];
    }
}

const isDirty = computed(
    () =>
        form.name !== originalData.name ||
        form.email !== originalData.email ||
        form.role !== originalData.role ||
        form.is_active !== originalData.is_active,
);

function toggleEditMode(): void {
    if (isEditing.value) {
        form.name = originalData.name;
        form.email = originalData.email;
        form.role = originalData.role;
        form.is_active = originalData.is_active;
        errors.value = {};
    }
    isEditing.value = !isEditing.value;
}

async function handleSubmit(): Promise<void> {
    if (!isDirty.value) {
        isEditing.value = false;
        return;
    }

    processing.value = true;
    errors.value = {};

    try {
        const payload = {
            name: form.name,
            email: form.email,
            role: form.role,
            is_active: form.is_active,
        };

        const { data: response } = await api.put<{ data?: User }>(
            `/users/${userData.value.id}`,
            payload,
        );

        if (response?.data) {
            userData.value = { ...userData.value, ...response.data };
        } else {
            userData.value = {
                ...userData.value,
                name: form.name,
                email: form.email,
                roles: [form.role],
                is_active: form.is_active,
            };
        }

        syncFormFromUser(userData.value);
        success('Pengguna diperbarui', 'Perubahan profil pengguna disimpan.');
        isEditing.value = false;
    } catch (err: any) {
        if (err.response?.data?.errors) {
            setErrors(err.response.data.errors);
        } else if (err.response?.data?.message) {
            toastError('Gagal memperbarui pengguna', err.response.data.message);
        }
    } finally {
        processing.value = false;
    }
}

function formatDate(dateString: string | null | undefined): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function getRoleLabel(role: string): string {
    const found = roleOptions.find((r) => r.value === role);
    return found?.label || role;
}

const invitationMeta = computed(() => {
    const status = userData.value.invitation_status;
    if (status === 'accepted') {
        return {
            label: 'Diterima',
            dotClass: 'bg-[#47A389]',
            textClass: 'text-[#1D5E4C] dark:text-[#7AD4BA]',
        };
    }
    if (status === 'pending') {
        return {
            label: 'Menunggu Aktivasi',
            dotClass: 'bg-[#FFC107]',
            textClass: 'text-[#8A5D00] dark:text-[#FFD54F]',
        };
    }
    if (status === 'expired') {
        return {
            label: 'Kedaluwarsa',
            dotClass: 'bg-rose-500',
            textClass: 'text-rose-600 dark:text-rose-400',
        };
    }
    return {
        label: 'Tidak Ada Undangan',
        dotClass: 'bg-surface-400',
        textClass: 'text-surface-500 dark:text-surface-400',
    };
});

const isOnboarded = computed(() =>
    Boolean(
        userData.value.is_onboarded || userData.value.onboarding_completed_at,
    ),
);
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <!-- Header with Dijital Code Illustration -->
        <PageHeader
            eyebrow="DETAIL PENGGUNA"
            :title="userData.name"
            :description="`Kelola profil, peran akses, dan status keamanan akun ${userData.email}.`"
            :icon="UserCheck"
            tone="teal"
            banner="workspace"
            :back-href="users.index.url()"
            back-label="Kembali ke Daftar Pengguna"
        >
            <template #title-extra>
                <span
                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="
                        userData.is_active
                            ? 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                            : 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                    "
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="
                            userData.is_active
                                ? 'bg-[#47A389]'
                                : 'bg-surface-400'
                        "
                    />
                    {{ userData.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </template>

            <template v-if="canUpdateUser" #actions>
                <Button
                    :variant="isEditing ? 'secondary' : 'primary'"
                    size="sm"
                    :disabled="processing"
                    @click="toggleEditMode"
                >
                    <X v-if="isEditing" class="h-3.5 w-3.5" />
                    <Pencil v-else class="h-3.5 w-3.5" />
                    {{ isEditing ? 'Batal Edit' : 'Edit Pengguna' }}
                </Button>
            </template>
        </PageHeader>

        <!-- 2-Column Profile Workspace -->
        <div
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]"
        >
            <!-- Left Column: Identity Card & Account Details / Edit Form -->
            <div class="min-w-0 space-y-6">
                <section
                    class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <!-- Identity Strip -->
                    <div
                        class="flex flex-col gap-4 border-b border-surface-100 p-5 sm:flex-row sm:items-center sm:p-6 dark:border-surface-800/90"
                    >
                        <div class="relative w-fit shrink-0">
                            <Avatar
                                :src="resolvedAvatar"
                                :initials="userData.initials"
                                :alt="userData.name"
                                size="lg"
                                class="ring-2 ring-[#47A389]/25"
                            />
                            <span
                                class="absolute -right-0.5 -bottom-0.5 h-3.5 w-3.5 rounded-full ring-3 ring-white dark:ring-[#11161C]"
                                :class="
                                    userData.is_active
                                        ? 'bg-[#47A389]'
                                        : 'bg-surface-400'
                                "
                                :title="
                                    userData.is_active
                                        ? 'Pengguna Aktif'
                                        : 'Nonaktif'
                                "
                            />
                        </div>

                        <div class="min-w-0 flex-1">
                            <h2
                                class="truncate text-lg font-bold tracking-tight text-surface-950 dark:text-surface-50"
                            >
                                {{ userData.name }}
                            </h2>
                            <p
                                class="mt-0.5 truncate text-xs text-surface-500 sm:text-sm dark:text-surface-400"
                            >
                                {{ userData.email }}
                            </p>
                            <div class="mt-2.5 flex flex-wrap gap-1.5">
                                <span
                                    v-for="role in userData.roles"
                                    :key="role"
                                    class="inline-flex items-center rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-2.5 py-0.5 text-xs font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                >
                                    {{ getRoleLabel(role) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Account Information: Clean Read View vs Edit Form (Zero Double Labels) -->
                    <form
                        class="space-y-5 p-5 sm:p-6"
                        @submit.prevent="handleSubmit"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h3
                                class="text-sm font-bold tracking-tight text-surface-950 sm:text-base dark:text-surface-50"
                            >
                                Informasi Akun
                            </h3>
                            <span
                                v-if="isEditing"
                                class="rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-2 py-0.5 text-[11px] font-semibold text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]"
                            >
                                Mode Ubah
                            </span>
                        </div>

                        <!-- Read Mode -->
                        <dl
                            v-if="!isEditing"
                            class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                        >
                            <div
                                class="rounded-xl border border-surface-200/75 bg-surface-50/50 p-3.5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                            >
                                <dt
                                    class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Nama Lengkap
                                </dt>
                                <dd
                                    class="mt-1 text-sm font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{ userData.name }}
                                </dd>
                            </div>

                            <div
                                class="rounded-xl border border-surface-200/75 bg-surface-50/50 p-3.5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                            >
                                <dt
                                    class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Alamat Email
                                </dt>
                                <dd
                                    class="mt-1 truncate text-sm font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{ userData.email }}
                                </dd>
                            </div>

                            <div
                                class="rounded-xl border border-surface-200/75 bg-surface-50/50 p-3.5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                            >
                                <dt
                                    class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Peran Sistem
                                </dt>
                                <dd
                                    class="mt-1 text-sm font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{
                                        getRoleLabel(
                                            userData.roles[0] || 'developer',
                                        )
                                    }}
                                </dd>
                            </div>

                            <div
                                class="rounded-xl border border-surface-200/75 bg-surface-50/50 p-3.5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                            >
                                <dt
                                    class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Status Akun
                                </dt>
                                <dd
                                    class="mt-1 flex items-center gap-2 text-sm font-semibold"
                                    :class="
                                        userData.is_active
                                            ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                            : 'text-surface-500 dark:text-surface-400'
                                    "
                                >
                                    <span
                                        class="h-2 w-2 rounded-full"
                                        :class="
                                            userData.is_active
                                                ? 'bg-[#47A389]'
                                                : 'bg-surface-400'
                                        "
                                    />
                                    {{
                                        userData.is_active
                                            ? 'Aktif'
                                            : 'Nonaktif'
                                    }}
                                </dd>
                            </div>
                        </dl>

                        <!-- Edit Mode -->
                        <div v-else class="space-y-4">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                                    placeholder="Masukkan alamat email"
                                    required
                                    :error="errors.email?.[0]"
                                    autocomplete="email"
                                    @input="clearError('email')"
                                />
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <Select
                                        v-model="form.role"
                                        :options="roleOptions"
                                        label="Peran Sistem"
                                        required
                                        :disabled="!isAdmin"
                                        :error="errors.role?.[0]"
                                        @change="clearError('role')"
                                    />
                                    <p
                                        v-if="!isAdmin"
                                        class="mt-1.5 text-xs text-surface-500 dark:text-surface-400"
                                    >
                                        Hanya Administrator yang dapat mengubah
                                        peran.
                                    </p>
                                </div>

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
                                            Akun pengguna aktif
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div
                                v-if="errors.form"
                                class="rounded-xl border border-rose-200 bg-rose-50/90 p-3.5 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                                role="alert"
                            >
                                {{ errors.form[0] }}
                            </div>

                            <div
                                class="flex flex-wrap items-center justify-end gap-2.5 border-t border-surface-100 pt-4 dark:border-surface-800/90"
                            >
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    :disabled="processing"
                                    @click="toggleEditMode"
                                >
                                    Batal Edit
                                </Button>
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="sm"
                                    :loading="processing"
                                    :disabled="!isDirty"
                                >
                                    Simpan Perubahan
                                </Button>
                            </div>
                        </div>
                    </form>
                </section>

                <!-- Security Note -->
                <div
                    class="rounded-xl border border-[#47A389]/30 bg-[#F2FAF7]/80 p-4 text-xs leading-relaxed text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/10 dark:text-[#86D9C0]"
                >
                    <div class="flex items-center gap-2 font-bold">
                        <Shield class="h-4 w-4 shrink-0" />
                        <span>Catatan Keamanan Akun</span>
                    </div>
                    <ul class="mt-2 list-inside list-disc space-y-1">
                        <li>
                            Kata sandi tidak dapat diubah langsung oleh admin
                            melalui halaman ini.
                        </li>
                        <li>
                            Pengguna dapat memperbarui kata sandi melalui
                            halaman Pengaturan atau alur Lupa Kata Sandi.
                        </li>
                        <li>
                            Autentikasi dua faktor (2FA TOTP) diwajibkan saat
                            proses onboarding akun baru.
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Right Column: Security, Activation & Audit Metadata (Deduplicated) -->
            <aside class="space-y-4 lg:sticky lg:top-20">
                <section
                    class="divide-y divide-surface-100 rounded-xl border border-surface-200/90 bg-white shadow-card dark:divide-surface-800/90 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="p-4">
                        <h3
                            class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                        >
                            Status Keamanan & Aktivasi
                        </h3>
                    </div>

                    <div class="space-y-3.5 p-4 text-xs">
                        <!-- Email Verified -->
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-surface-500 dark:text-surface-400"
                            >
                                <MailCheck class="h-3.5 w-3.5" />
                                Verifikasi Email
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold"
                                :class="
                                    userData.email_verified_at
                                        ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                        : 'text-surface-500 dark:text-surface-400'
                                "
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="
                                        userData.email_verified_at
                                            ? 'bg-[#47A389]'
                                            : 'bg-surface-400'
                                    "
                                />
                                {{
                                    userData.email_verified_at
                                        ? 'Terverifikasi'
                                        : 'Belum'
                                }}
                            </span>
                        </div>

                        <!-- 2FA Status -->
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-surface-500 dark:text-surface-400"
                            >
                                <ShieldCheck class="h-3.5 w-3.5" />
                                Autentikasi 2FA
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold"
                                :class="
                                    userData.two_factor_enabled
                                        ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                        : 'text-surface-500 dark:text-surface-400'
                                "
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="
                                        userData.two_factor_enabled
                                            ? 'bg-[#47A389]'
                                            : 'bg-surface-400'
                                    "
                                />
                                {{
                                    userData.two_factor_enabled
                                        ? 'Aktif'
                                        : 'Nonaktif'
                                }}
                            </span>
                        </div>

                        <!-- Onboarding Status (Single, Deduplicated) -->
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-surface-500 dark:text-surface-400"
                            >
                                <CheckCircle2 class="h-3.5 w-3.5" />
                                Onboarding
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold"
                                :class="
                                    isOnboarded
                                        ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                        : 'text-[#8A5D00] dark:text-[#FFD54F]'
                                "
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="
                                        isOnboarded
                                            ? 'bg-[#47A389]'
                                            : 'bg-[#FFC107]'
                                    "
                                />
                                {{ isOnboarded ? 'Selesai' : 'Belum Selesai' }}
                            </span>
                        </div>

                        <!-- Invitation Status (Single, Deduplicated, Localized) -->
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="text-surface-500 dark:text-surface-400"
                            >
                                Status Undangan
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold"
                                :class="invitationMeta.textClass"
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="invitationMeta.dotClass"
                                />
                                {{ invitationMeta.label }}
                            </span>
                        </div>
                    </div>

                    <div class="space-y-3 p-4 text-xs">
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-surface-500 dark:text-surface-400"
                            >
                                <Calendar class="h-3.5 w-3.5" />
                                Terdaftar
                            </span>
                            <span
                                class="font-medium text-surface-800 tabular-nums dark:text-surface-200"
                            >
                                {{ formatDate(userData.created_at) }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="text-surface-500 dark:text-surface-400"
                            >
                                Diperbarui
                            </span>
                            <span
                                class="font-medium text-surface-800 tabular-nums dark:text-surface-200"
                            >
                                {{ formatDate(userData.updated_at) }}
                            </span>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
