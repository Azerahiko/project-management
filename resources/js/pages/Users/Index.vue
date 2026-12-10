<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { gsap } from 'gsap';
import users from '@/routes/users';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useUsers, type UserFilters } from '@/composables/useUsers';
import { useToast } from '@/composables/useToast';
import { prefersReducedMotion } from '@/lib/motion';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Dropdown from '@/components/ui/Dropdown.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ArrowUpRight,
    Briefcase,
    Check,
    CheckCircle2,
    Clock,
    Code2,
    Copy,
    Eye,
    Layers,
    LayoutGrid,
    List,
    Mail,
    MoreHorizontal,
    RefreshCw,
    Search,
    Shield,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserPlus,
    Users,
    X,
} from '@lucide/vue';
import type { User } from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success, error: toastError } = useToast();

const currentUser = computed(() => page.props.auth.user);
const isAdmin = computed(
    () => currentUser.value?.roles.includes('administrator') ?? false,
);
const canCreateUsers = computed(
    () => currentUser.value?.permissions.includes('users.create') ?? false,
);
const canViewDetails = computed(
    () => currentUser.value?.permissions.includes('users.view') ?? false,
);
const canManageRoles = computed(
    () => currentUser.value?.permissions.includes('roles.manage') ?? false,
);

function canDeleteUser(userItem: User): boolean {
    if (!currentUser.value) return false;
    if (!currentUser.value.permissions.includes('users.delete')) return false;
    if (currentUser.value.id === userItem.id) return false;
    if (userItem.roles?.includes('administrator') && !isAdmin.value)
        return false;
    return true;
}

function canResendInvitation(userItem: User): boolean {
    return (
        (isAdmin.value || canCreateUsers.value) &&
        Boolean(userItem.invitation_id) &&
        (userItem.invitation_status === 'pending' ||
            userItem.invitation_status === 'expired')
    );
}

// Role metadata (human-readable labels + restrained brand tones — never raw snake_case!)
interface RoleStyleMeta {
    label: string;
    shortLabel: string;
    badgeClass: string;
    topRailClass: string;
}

const ROLE_META: Record<string, RoleStyleMeta> = {
    administrator: {
        label: 'Administrator',
        shortLabel: 'Admin',
        badgeClass:
            'border-[#16332B]/25 bg-[#16332B] text-white dark:border-[#47A389]/45 dark:bg-[#47A389]/22 dark:text-[#8CE0C6]',
        topRailClass: 'bg-[#16332B] dark:bg-[#47A389]',
    },
    project_manager: {
        label: 'Project Manager',
        shortLabel: 'PM',
        badgeClass:
            'border-[#35836C]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#7AD4BA]',
        topRailClass: 'bg-[#35836C] dark:bg-[#58B499]',
    },
    developer: {
        label: 'Developer',
        shortLabel: 'Developer',
        badgeClass:
            'border-[#47A389]/30 bg-[#F2FAF7] text-[#226B56] dark:border-[#47A389]/30 dark:bg-[#47A389]/12 dark:text-[#7AD4BA]',
        topRailClass: 'bg-[#47A389]',
    },
    reviewer: {
        label: 'Reviewer',
        shortLabel: 'Reviewer',
        badgeClass:
            'border-[#E5A800]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]',
        topRailClass: 'bg-[#E0A300] dark:bg-[#FFC107]',
    },
    client: {
        label: 'Client',
        shortLabel: 'Client',
        badgeClass:
            'border-surface-200/95 bg-surface-100/80 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
        topRailClass: 'bg-surface-400 dark:bg-surface-600',
    },
};

function getRoleMeta(role: string): RoleStyleMeta {
    const key = role.toLowerCase().trim();
    if (ROLE_META[key]) return ROLE_META[key];
    const formatted = key
        .split(/[_\s-]+/)
        .filter(Boolean)
        .map((w) => w.charAt(0).toUpperCase() + w.slice(1))
        .join(' ');
    return {
        label: formatted || role,
        shortLabel: formatted || role,
        badgeClass:
            'border-surface-200/95 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
        topRailClass: 'bg-surface-300 dark:bg-surface-700',
    };
}

function primaryRoleMeta(userItem: User): RoleStyleMeta {
    const first = userItem.roles?.[0];
    return first ? getRoleMeta(first) : getRoleMeta('client');
}

// View & filter state
const viewMode = ref<'grid' | 'table'>('grid');
const search = ref('');
let searchTimeout: ReturnType<typeof setTimeout> | undefined;

const filters = reactive<UserFilters>({
    search: '',
    role: '',
    is_active: '',
    sort_by: 'created_at',
    sort_direction: 'desc',
    page: 1,
    per_page: 12,
});

const {
    users: userList,
    meta,
    loading,
    error,
    fetchUsers,
    deleteUser,
} = useUsers(filters);

const resendingInvitation = ref<number | null>(null);
const copiedEmailId = ref<number | null>(null);
let copyResetTimeout: ReturnType<typeof setTimeout> | undefined;

const deleteModalOpen = ref(false);
const userToDelete = ref<User | null>(null);

const roleFilterTabs: FilterTabItem[] = [
    { value: '', label: 'Semua', icon: Layers, tone: 'teal' },
    {
        value: 'administrator',
        label: 'Administrator',
        icon: Shield,
        tone: 'teal',
    },
    {
        value: 'project_manager',
        label: 'Project Manager',
        icon: Briefcase,
        tone: 'teal',
    },
    { value: 'developer', label: 'Developer', icon: Code2, tone: 'teal' },
    { value: 'reviewer', label: 'Reviewer', icon: Eye, tone: 'gold' },
    { value: 'client', label: 'Client', icon: Users, tone: 'neutral' },
];

const statusSegmentOptions = [
    { value: '', label: 'Semua' },
    { value: 'true', label: 'Aktif' },
    { value: 'false', label: 'Nonaktif' },
];

const sortOptions = [
    { value: 'created_at:desc', label: 'Terbaru' },
    { value: 'created_at:asc', label: 'Terlama' },
    { value: 'name:asc', label: 'Nama A–Z' },
    { value: 'name:desc', label: 'Nama Z–A' },
    { value: 'email:asc', label: 'Email A–Z' },
];

const sortValue = computed({
    get: () => `${filters.sort_by}:${filters.sort_direction}`,
    set: (val: string) => {
        const [field, dir] = val.split(':');
        filters.sort_by = field || 'created_at';
        filters.sort_direction = (dir as 'asc' | 'desc') || 'desc';
        filters.page = 1;
    },
});

const hasActiveFilters = computed(
    () =>
        Boolean(search.value.trim()) ||
        filters.role !== '' ||
        filters.is_active !== '',
);

function resetAllFilters(): void {
    search.value = '';
    filters.search = '';
    filters.role = '';
    filters.is_active = '';
    filters.page = 1;
}

function handleRoleChange(val: string): void {
    filters.role = val;
    filters.page = 1;
}

function setStatusFilter(val: string): void {
    filters.is_active = val;
    filters.page = 1;
}

function toggleTableSort(field: 'name' | 'email' | 'created_at'): void {
    if (filters.sort_by === field) {
        filters.sort_direction =
            filters.sort_direction === 'asc' ? 'desc' : 'asc';
    } else {
        filters.sort_by = field;
        filters.sort_direction = field === 'created_at' ? 'desc' : 'asc';
    }
    filters.page = 1;
}

function handlePageChange(pageNum: number): void {
    filters.page = pageNum;
}

// Accurate KPI telemetry derived from current loaded dataset + total meta
const totalRegistered = computed(
    () => meta.value.total || userList.value.length,
);
const pageCount = computed(() => userList.value.length);

const activeUsersCount = computed(
    () => userList.value.filter((u) => u.is_active).length,
);
const inactiveUsersCount = computed(
    () => pageCount.value - activeUsersCount.value,
);
const activeRatePct = computed(() =>
    pageCount.value > 0
        ? Math.round((activeUsersCount.value / pageCount.value) * 100)
        : 0,
);

const twoFactorCount = computed(
    () => userList.value.filter((u) => u.two_factor_enabled).length,
);

const adminPmCount = computed(
    () =>
        userList.value.filter((u) =>
            u.roles?.some((r) =>
                ['administrator', 'project_manager'].includes(r),
            ),
        ).length,
);
const reviewerCount = computed(
    () => userList.value.filter((u) => u.roles?.includes('reviewer')).length,
);
const managementTotalCount = computed(
    () => adminPmCount.value + reviewerCount.value,
);
const managementPct = computed(() =>
    pageCount.value > 0
        ? Math.round((managementTotalCount.value / pageCount.value) * 100)
        : 0,
);

const developerCount = computed(
    () => userList.value.filter((u) => u.roles?.includes('developer')).length,
);
const clientCount = computed(
    () => userList.value.filter((u) => u.roles?.includes('client')).length,
);
const pendingInvitationsCount = computed(
    () =>
        userList.value.filter(
            (u) =>
                u.invitation_status === 'pending' ||
                u.invitation_status === 'expired',
        ).length,
);

// Actions
async function handleResendInvitation(userItem: User): Promise<void> {
    if (!userItem.invitation_id) return;
    resendingInvitation.value = userItem.id;
    try {
        await api.post(`/invitations/${userItem.invitation_id}/resend`);
        success(
            'Undangan Terkirim',
            'Undangan telah dikirim ulang ke email pengguna.',
        );
        await fetchUsers();
    } catch (err: any) {
        toastError(
            err.response?.data?.errors?.form?.[0] ||
                err.response?.data?.message ||
                'Gagal mengirim ulang undangan.',
        );
    } finally {
        resendingInvitation.value = null;
    }
}

function confirmDelete(userItem: User): void {
    userToDelete.value = userItem;
    deleteModalOpen.value = true;
}

async function executeDelete(): Promise<void> {
    if (!userToDelete.value) return;

    try {
        await deleteUser(userToDelete.value.id);
        deleteModalOpen.value = false;
        userToDelete.value = null;
        await fetchUsers();
        success('Pengguna berhasil dihapus');
    } catch {
        // Error handled by api interceptor
    }
}

function copyEmail(userItem: User): void {
    navigator.clipboard.writeText(userItem.email);
    copiedEmailId.value = userItem.id;
    clearTimeout(copyResetTimeout);
    copyResetTimeout = setTimeout(() => {
        copiedEmailId.value = null;
    }, 1800);
    success(`Email ${userItem.email} disalin ke papan klip`);
}

function formatDate(dateString: string | null | undefined): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function hasExtraBadges(userItem: User): boolean {
    return Boolean(
        !userItem.email_verified_at ||
        userItem.invitation_status === 'pending' ||
        userItem.invitation_status === 'expired' ||
        userItem.two_factor_enabled ||
        (userItem.email_verified_at && !userItem.is_onboarded),
    );
}

// Restrained entrance motion
const rootRef = ref<HTMLElement | null>(null);
let gsapCtx: gsap.Context | null = null;

onMounted(() => {
    fetchUsers();

    if (rootRef.value && !prefersReducedMotion()) {
        gsapCtx = gsap.context(() => {
            gsap.from('.users-stagger', {
                y: 8,
                opacity: 0,
                duration: 0.3,
                stagger: 0.04,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
            });
        }, rootRef.value);
    }
});

onBeforeUnmount(() => {
    clearTimeout(searchTimeout);
    clearTimeout(copyResetTimeout);
    gsapCtx?.revert();
    gsapCtx = null;
});

watch(search, (value) => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        filters.search = value;
        filters.page = 1;
    }, 300);
});

watch(
    () => [
        filters.search,
        filters.role,
        filters.is_active,
        filters.sort_by,
        filters.sort_direction,
        filters.page,
    ],
    () => {
        fetchUsers();
    },
    { deep: true },
);
</script>

<template>
    <div ref="rootRef" class="mx-auto max-w-7xl space-y-5 pb-8">
        <!-- 1. Executive Editorial Page Header -->
        <PageHeader
            eyebrow="Direktori & Otorisasi"
            title="Anggota & Peran"
            :icon="Users"
            banner="workspace"
            tone="teal"
        >
            <template #description>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span>
                        Kelola akses akun, otorisasi peran, dan keamanan tim
                        ruang kerja.
                    </span>
                    <template v-if="totalRegistered > 0">
                        <span class="text-surface-300 dark:text-surface-700"
                            >·</span
                        >
                        <span
                            class="font-medium text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{ totalRegistered }} pengguna terdaftar
                        </span>
                    </template>
                    <template v-if="pendingInvitationsCount > 0">
                        <span class="text-surface-300 dark:text-surface-700"
                            >·</span
                        >
                        <span
                            class="font-semibold text-[#8A5D00] tabular-nums dark:text-[#FFD54F]"
                        >
                            {{ pendingInvitationsCount }} menunggu aktivasi
                        </span>
                    </template>
                </span>
            </template>

            <template v-if="canCreateUsers || canManageRoles" #actions>
                <Link
                    v-if="canManageRoles"
                    href="/roles/permissions"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:bg-[#142621] dark:hover:text-[#7AD4BA]"
                >
                    <Shield
                        class="h-3.5 w-3.5 text-[#47A389]"
                        aria-hidden="true"
                    />
                    <span>Role &amp; Izin</span>
                </Link>

                <Link
                    v-if="canCreateUsers"
                    :href="users.create.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <UserPlus
                        class="h-3.5 w-3.5 stroke-[2.25]"
                        aria-hidden="true"
                    />
                    <span>Tambah Pengguna</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. Precision 4-Column KPI Metric Cards -->
        <section
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            aria-label="Ringkasan direktori pengguna"
        >
            <!-- KPI 1: Total Pengguna -->
            <button
                type="button"
                class="users-stagger group flex cursor-pointer flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 text-left shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#47A389]/50 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
                @click="resetAllFilters"
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Total Pengguna
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] transition-colors group-hover:bg-[#35836C] group-hover:text-white dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                        aria-hidden="true"
                    >
                        <Users class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ totalRegistered }}
                    </span>
                    <span
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        {{ pageCount }} tampil di halaman ini
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>Rasio akun aktif</span>
                        <span
                            class="font-mono font-semibold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                        >
                            {{ activeRatePct }}%
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full bg-[#47A389] transition-all duration-500"
                            :style="{ width: `${activeRatePct}%` }"
                        />
                    </div>
                </div>
            </button>

            <!-- KPI 2: Pengguna Aktif & Keamanan 2FA -->
            <button
                type="button"
                class="users-stagger group flex cursor-pointer flex-col justify-between rounded-xl border bg-white p-5 text-left shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#47A389]/50 hover:shadow-panel dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
                :class="
                    filters.is_active === 'true'
                        ? 'border-[#47A389] ring-1 ring-[#47A389]/30'
                        : 'border-surface-200/90 dark:border-surface-800'
                "
                @click="
                    setStatusFilter(filters.is_active === 'true' ? '' : 'true')
                "
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Akun Aktif
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                        aria-hidden="true"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ activeUsersCount }}
                    </span>
                    <span
                        class="rounded-md border px-1.5 py-0.5 text-[10px] font-bold"
                        :class="
                            inactiveUsersCount === 0
                                ? 'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                : 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                        "
                    >
                        {{
                            inactiveUsersCount === 0
                                ? 'Semua Aktif'
                                : `${inactiveUsersCount} nonaktif`
                        }}
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span class="inline-flex items-center gap-1">
                            <ShieldCheck
                                class="h-3 w-3 text-[#47A389]"
                                aria-hidden="true"
                            />
                            Keamanan 2FA
                        </span>
                        <span
                            class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{ twoFactorCount }}/{{ pageCount }} akun
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full bg-[#35836C] transition-all duration-500 dark:bg-[#58B499]"
                            :style="{
                                width: `${pageCount > 0 ? Math.round((twoFactorCount / pageCount) * 100) : 0}%`,
                            }"
                        />
                    </div>
                </div>
            </button>

            <!-- KPI 3: Manajemen & Reviewer -->
            <div
                class="users-stagger flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Manajemen &amp; Reviewer
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-800 dark:bg-surface-800/80 dark:text-surface-300"
                        aria-hidden="true"
                    >
                        <Shield class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ managementTotalCount }}
                    </span>
                    <span
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        {{ adminPmCount }} pengelola · {{ reviewerCount }}
                        reviewer
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>Porsi otorisasi</span>
                        <span
                            class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{ managementPct }}%
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full bg-[#16332B] transition-all duration-500 dark:bg-[#47A389]"
                            :style="{ width: `${managementPct}%` }"
                        />
                    </div>
                </div>
            </div>

            <!-- KPI 4: Developer & Client / Undangan Pending -->
            <div
                class="users-stagger relative flex flex-col justify-between overflow-hidden rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <span
                    v-if="pendingInvitationsCount > 0"
                    class="pointer-events-none absolute inset-y-0 left-0 w-[3px] bg-[#E0A300] dark:bg-[#FFC107]"
                    aria-hidden="true"
                />

                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        {{
                            pendingInvitationsCount > 0
                                ? 'Menunggu Aktivasi'
                                : 'Developer & Client'
                        }}
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border"
                        :class="
                            pendingInvitationsCount > 0
                                ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#9A6B00] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]'
                                : 'border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]'
                        "
                        aria-hidden="true"
                    >
                        <Clock
                            v-if="pendingInvitationsCount > 0"
                            class="h-4 w-4"
                        />
                        <Code2 v-else class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight tabular-nums"
                        :class="
                            pendingInvitationsCount > 0
                                ? 'text-[#8A5D00] dark:text-[#FFD54F]'
                                : 'text-surface-950 dark:text-surface-50'
                        "
                    >
                        {{
                            pendingInvitationsCount > 0
                                ? pendingInvitationsCount
                                : developerCount + clientCount
                        }}
                    </span>
                    <span
                        v-if="pendingInvitationsCount > 0"
                        class="rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-1.5 py-0.5 text-[10px] font-bold text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/16 dark:text-[#FFE082]"
                    >
                        Undangan
                    </span>
                    <span
                        v-else
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        {{ developerCount }} dev · {{ clientCount }} client
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>Komposisi tim</span>
                        <span
                            class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{ developerCount }} dev · {{ clientCount }} client
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="
                                pendingInvitationsCount > 0
                                    ? 'bg-[#E0A300] dark:bg-[#FFC107]'
                                    : 'bg-[#47A389]'
                            "
                            :style="{
                                width: `${pageCount > 0 ? Math.round(((developerCount + clientCount) / pageCount) * 100) : 0}%`,
                            }"
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- 3. Unified Role Tabs, Search, Status Segment & View Controls -->
        <section
            class="users-stagger space-y-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            aria-label="Filter dan pencarian pengguna"
        >
            <!-- Row 1: Role FilterTabs + Active Reset -->
            <div
                class="flex flex-wrap items-center justify-between gap-2.5 border-b border-surface-100 pb-3 dark:border-surface-800"
            >
                <FilterTabs
                    :model-value="filters.role"
                    :items="roleFilterTabs"
                    aria-label="Filter peran pengguna"
                    @update:model-value="handleRoleChange"
                />

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="inline-flex h-8 cursor-pointer items-center gap-1 rounded-lg border border-surface-200/90 bg-surface-50 px-2.5 text-[11.5px] font-semibold text-surface-600 transition hover:border-[#47A389]/50 hover:bg-white hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300 dark:hover:text-[#7AD4BA]"
                    @click="resetAllFilters"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Reset Filter</span>
                </button>
            </div>

            <!-- Row 2: Search + Status Segmented Toggle + Sort + Grid/Table Switcher -->
            <div
                class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between"
            >
                <!-- Search Field -->
                <div class="relative flex-1 lg:max-w-md">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari nama anggota atau alamat email..."
                        aria-label="Cari nama anggota atau alamat email"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-surface-50/75 pr-8 pl-8.5 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 cursor-pointer place-items-center rounded text-surface-400 transition hover:bg-surface-200/70 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        aria-label="Hapus kata kunci pencarian"
                        @click="search = ''"
                    >
                        <X class="h-3 w-3" aria-hidden="true" />
                    </button>
                </div>

                <!-- Right Controls Group -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Status Segmented Switcher -->
                    <div
                        class="inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                        role="group"
                        aria-label="Filter status akun"
                    >
                        <button
                            v-for="opt in statusSegmentOptions"
                            :key="opt.value || 'all'"
                            type="button"
                            class="h-full cursor-pointer rounded-md px-2.5 text-xs font-semibold transition"
                            :aria-pressed="filters.is_active === opt.value"
                            :class="
                                filters.is_active === opt.value
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="setStatusFilter(opt.value)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <!-- Compact Sort Selector -->
                    <select
                        v-model="sortValue"
                        aria-label="Urutkan daftar pengguna"
                        class="h-9 cursor-pointer rounded-lg border border-surface-200/90 bg-surface-50/75 px-3 text-xs font-semibold text-surface-700 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:focus:border-[#47A389]"
                    >
                        <option
                            v-for="opt in sortOptions"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>

                    <!-- Grid / Table Switcher -->
                    <div
                        class="inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                        role="group"
                        aria-label="Mode tampilan daftar"
                    >
                        <button
                            type="button"
                            class="grid h-full w-8 cursor-pointer place-items-center rounded-md transition"
                            :aria-pressed="viewMode === 'grid'"
                            aria-label="Tampilan Kartu"
                            title="Tampilan Kartu"
                            :class="
                                viewMode === 'grid'
                                    ? 'bg-white text-[#2A6A58] shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-[#7AD4BA] dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="viewMode = 'grid'"
                        >
                            <LayoutGrid
                                class="h-3.5 w-3.5"
                                aria-hidden="true"
                            />
                        </button>
                        <button
                            type="button"
                            class="grid h-full w-8 cursor-pointer place-items-center rounded-md transition"
                            :aria-pressed="viewMode === 'table'"
                            aria-label="Tampilan Tabel"
                            title="Tampilan Tabel"
                            :class="
                                viewMode === 'table'
                                    ? 'bg-white text-[#2A6A58] shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-[#7AD4BA] dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="viewMode = 'table'"
                        >
                            <List class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Error State -->
        <div
            v-if="error"
            class="flex items-center justify-between gap-3 rounded-xl border border-[#FFC107]/50 bg-[#FFFDF2] px-4 py-3 text-xs font-medium text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
            role="alert"
        >
            <span class="flex items-center gap-2">
                <AlertTriangle class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span>{{ error }}</span>
            </span>
            <button
                type="button"
                class="inline-flex cursor-pointer items-center gap-1 rounded-md border border-[#FFC107]/45 bg-white/80 px-2.5 py-1 text-[11px] font-semibold text-[#7A5200] transition hover:bg-white dark:bg-[#2B2412] dark:text-[#FFE082]"
                @click="fetchUsers"
            >
                <RefreshCw class="h-3 w-3" aria-hidden="true" />
                <span>Coba Lagi</span>
            </button>
        </div>

        <!-- Architectural Skeleton Shimmer Loader (Zero circular spinner!) -->
        <div
            v-if="loading && userList.length === 0"
            aria-busy="true"
            aria-label="Memuat daftar pengguna"
        >
            <div
                v-if="viewMode === 'grid'"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <div
                    v-for="n in 8"
                    :key="`sk-card-${n}`"
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-center justify-between">
                        <div
                            class="h-10 w-10 animate-pulse rounded-lg bg-surface-200/80 dark:bg-surface-800"
                        />
                        <div
                            class="h-5 w-20 animate-pulse rounded-md bg-surface-100 dark:bg-surface-800/80"
                        />
                    </div>
                    <div
                        class="mt-4 h-4 w-3/4 animate-pulse rounded bg-surface-200/80 dark:bg-surface-800"
                    />
                    <div
                        class="mt-2 h-3 w-5/6 animate-pulse rounded bg-surface-100 dark:bg-surface-800/70"
                    />
                    <div
                        class="mt-5 flex items-center justify-between border-t border-surface-100 pt-3 dark:border-surface-800"
                    >
                        <div
                            class="h-3 w-16 animate-pulse rounded bg-surface-100 dark:bg-surface-800/70"
                        />
                        <div
                            class="h-3 w-12 animate-pulse rounded bg-surface-100 dark:bg-surface-800/70"
                        />
                    </div>
                </div>
            </div>
            <div
                v-else
                class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:divide-surface-800 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    v-for="n in 6"
                    :key="`sk-row-${n}`"
                    class="flex items-center justify-between gap-4 px-5 py-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="h-9 w-9 animate-pulse rounded-lg bg-surface-200/80 dark:bg-surface-800"
                        />
                        <div class="space-y-1.5">
                            <div
                                class="h-3.5 w-32 animate-pulse rounded bg-surface-200/80 dark:bg-surface-800"
                            />
                            <div
                                class="h-2.5 w-44 animate-pulse rounded bg-surface-100 dark:bg-surface-800/70"
                            />
                        </div>
                    </div>
                    <div
                        class="h-5 w-24 animate-pulse rounded bg-surface-100 dark:bg-surface-800/70"
                    />
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-else-if="userList.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-surface-200/90 bg-white px-6 py-14 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <span
                class="grid h-12 w-12 place-items-center rounded-xl border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
            >
                <Users class="h-5 w-5" aria-hidden="true" />
            </span>
            <h2
                class="mt-4 text-sm font-bold tracking-tight text-surface-950 dark:text-surface-50"
            >
                Pengguna Tidak Ditemukan
            </h2>
            <p
                class="mt-1 max-w-sm text-xs text-surface-500 dark:text-surface-400"
            >
                Tidak ada akun yang cocok dengan kata kunci atau filter peran
                dan status yang sedang aktif.
            </p>
            <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="inline-flex h-8.5 cursor-pointer items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                    @click="resetAllFilters"
                >
                    Reset Filter
                </button>
                <Link
                    v-if="canCreateUsers"
                    :href="users.create.url()"
                    class="inline-flex h-8.5 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14]"
                >
                    <UserPlus class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Tambah Pengguna</span>
                </Link>
            </div>
        </div>

        <!-- 4A. GRID VIEW: Editorial Architectural Member Cards -->
        <section
            v-else-if="viewMode === 'grid'"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            :class="{ 'opacity-65 transition-opacity': loading }"
            aria-label="Daftar kartu pengguna"
        >
            <article
                v-for="userItem in userList"
                :key="userItem.id"
                class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#47A389]/45 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
            >
                <!-- Subtle 3px Top Role Accent Rail -->
                <span
                    class="pointer-events-none absolute inset-x-0 top-0 h-[3px]"
                    :class="primaryRoleMeta(userItem).topRailClass"
                    aria-hidden="true"
                />

                <div class="p-4.5 pt-5">
                    <!-- Top Row: Avatar + Formatted Role Pill + Menu -->
                    <div class="flex items-start justify-between gap-2.5">
                        <div class="relative shrink-0">
                            <Avatar
                                :initials="userItem.initials"
                                :src="userItem.avatar_url || userItem.avatar"
                                :alt="userItem.name"
                                size="md"
                            />
                            <span
                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full ring-2 ring-white dark:ring-[#11161C]"
                                :class="
                                    userItem.is_active
                                        ? 'bg-[#47A389]'
                                        : 'bg-surface-400 dark:bg-surface-600'
                                "
                                :title="
                                    userItem.is_active
                                        ? 'Akun Aktif'
                                        : 'Akun Nonaktif'
                                "
                                aria-hidden="true"
                            />
                        </div>

                        <div class="flex min-w-0 items-center gap-1">
                            <span
                                v-for="role in userItem.roles.slice(0, 1)"
                                :key="`top-role-${role}`"
                                class="inline-flex max-w-[132px] items-center truncate rounded-md border px-2 py-0.5 text-[10.5px] font-semibold"
                                :class="getRoleMeta(role).badgeClass"
                            >
                                {{ getRoleMeta(role).label }}
                            </span>
                            <span
                                v-if="userItem.roles.length > 1"
                                class="rounded-md border border-surface-200 bg-surface-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                                :title="
                                    userItem.roles
                                        .map((r) => getRoleMeta(r).label)
                                        .join(', ')
                                "
                            >
                                +{{ userItem.roles.length - 1 }}
                            </span>

                            <Dropdown
                                v-if="
                                    canViewDetails ||
                                    canResendInvitation(userItem) ||
                                    canDeleteUser(userItem)
                                "
                                align="right"
                                triggerClass="grid h-7 w-7 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                            >
                                <template #trigger>
                                    <MoreHorizontal
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">
                                        Menu aksi {{ userItem.name }}
                                    </span>
                                </template>

                                <Link
                                    v-if="canViewDetails"
                                    :href="
                                        users.show.url({ user: userItem.id })
                                    "
                                    class="dropdown-item flex items-center gap-2 px-3 py-2 text-xs font-medium text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-800"
                                >
                                    <Eye
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>Lihat Detail Profil</span>
                                </Link>

                                <button
                                    type="button"
                                    class="dropdown-item flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-xs font-medium text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-800"
                                    @click="copyEmail(userItem)"
                                >
                                    <Copy
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>Salin Email</span>
                                </button>

                                <button
                                    v-if="canResendInvitation(userItem)"
                                    type="button"
                                    class="dropdown-item flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-xs font-semibold text-[#1D5E4C] hover:bg-[#F2FAF7] dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                                    :disabled="
                                        resendingInvitation === userItem.id
                                    "
                                    @click="handleResendInvitation(userItem)"
                                >
                                    <Mail
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {{
                                            resendingInvitation === userItem.id
                                                ? 'Mengirim...'
                                                : 'Kirim Ulang Undangan'
                                        }}
                                    </span>
                                </button>

                                <template v-if="canDeleteUser(userItem)">
                                    <div class="dropdown-divider" />
                                    <button
                                        type="button"
                                        class="dropdown-item flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-xs font-semibold text-[#8A5D00] hover:bg-[#FFFDF2] hover:text-[#6E4A00] dark:text-[#FFD54F] dark:hover:bg-[#1E1A0E]"
                                        @click="confirmDelete(userItem)"
                                    >
                                        <Trash2
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        <span>Hapus Pengguna</span>
                                    </button>
                                </template>
                            </Dropdown>
                        </div>
                    </div>

                    <!-- Identity Block: Clickable Name + One-Click Copy Email -->
                    <div class="mt-3.5">
                        <div class="flex items-center gap-1.5">
                            <Link
                                v-if="canViewDetails"
                                :href="users.show.url({ user: userItem.id })"
                                class="truncate text-sm font-bold text-surface-950 transition-colors hover:text-[#1D5E4C] dark:text-surface-50 dark:hover:text-[#7AD4BA]"
                                :title="userItem.name"
                            >
                                {{ userItem.name }}
                            </Link>
                            <h2
                                v-else
                                class="truncate text-sm font-bold text-surface-950 dark:text-surface-50"
                                :title="userItem.name"
                            >
                                {{ userItem.name }}
                            </h2>

                            <span
                                v-if="currentUser?.id === userItem.id"
                                class="shrink-0 rounded bg-[#EAF6F2] px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-[#1D5E4C] dark:bg-[#47A389]/20 dark:text-[#86D9C0]"
                            >
                                Anda
                            </span>
                        </div>

                        <button
                            type="button"
                            class="group/mail mt-1 inline-flex max-w-full cursor-pointer items-center gap-1.5 text-[11.5px] text-surface-500 transition hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100"
                            :title="`Salin ${userItem.email}`"
                            @click="copyEmail(userItem)"
                        >
                            <Check
                                v-if="copiedEmailId === userItem.id"
                                class="h-3 w-3 shrink-0 text-[#47A389]"
                                aria-hidden="true"
                            />
                            <Mail
                                v-else
                                class="h-3 w-3 shrink-0 text-surface-400 transition group-hover/mail:text-[#47A389]"
                                aria-hidden="true"
                            />
                            <span class="truncate">
                                {{
                                    copiedEmailId === userItem.id
                                        ? 'Email tersalin'
                                        : userItem.email
                                }}
                            </span>
                        </button>
                    </div>

                    <!-- Security & Onboarding Chips (Rendered cleanly when applicable) -->
                    <div
                        v-if="hasExtraBadges(userItem)"
                        class="mt-3 flex flex-wrap gap-1.5"
                    >
                        <span
                            v-if="userItem.two_factor_enabled"
                            class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-1.5 py-0.5 text-[10px] font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            <ShieldCheck class="h-3 w-3" aria-hidden="true" />
                            <span>2FA Aktif</span>
                        </span>
                        <span
                            v-if="!userItem.email_verified_at"
                            class="inline-flex items-center gap-1 rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-1.5 py-0.5 text-[10px] font-semibold text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                        >
                            <AlertTriangle class="h-3 w-3" aria-hidden="true" />
                            <span>Belum Verifikasi</span>
                        </span>
                        <span
                            v-if="userItem.invitation_status === 'pending'"
                            class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/35 bg-[#F2FAF7] px-1.5 py-0.5 text-[10px] font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                        >
                            <Clock class="h-3 w-3" aria-hidden="true" />
                            <span>Undangan Pending</span>
                        </span>
                        <span
                            v-else-if="userItem.invitation_status === 'expired'"
                            class="inline-flex items-center gap-1 rounded-md border border-dashed border-[#E0A300] bg-[#FFF8DF] px-1.5 py-0.5 text-[10px] font-semibold text-[#7A5200] dark:border-[#FFC107]/45 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
                        >
                            <AlertTriangle class="h-3 w-3" aria-hidden="true" />
                            <span>Kedaluwarsa</span>
                        </span>
                        <span
                            v-if="
                                userItem.email_verified_at &&
                                !userItem.is_onboarded
                            "
                            class="inline-flex items-center gap-1 rounded-md border border-surface-200 bg-surface-100 px-1.5 py-0.5 text-[10px] font-semibold text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                        >
                            <UserCheck class="h-3 w-3" aria-hidden="true" />
                            <span>Onboarding</span>
                        </span>
                    </div>
                </div>

                <!-- Clean Anchored Card Footer -->
                <div
                    class="mt-auto flex items-center justify-between gap-2 border-t border-surface-100 bg-surface-50/55 px-4.5 py-2.5 text-[11px] dark:border-surface-800/80 dark:bg-[#0D1218]/60"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 font-medium"
                            :class="
                                userItem.is_active
                                    ? 'text-surface-700 dark:text-surface-300'
                                    : 'text-surface-400 dark:text-surface-500'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    userItem.is_active
                                        ? 'bg-[#47A389]'
                                        : 'bg-surface-400 dark:bg-surface-600'
                                "
                                aria-hidden="true"
                            />
                            <span>{{
                                userItem.is_active ? 'Aktif' : 'Nonaktif'
                            }}</span>
                        </span>
                        <span
                            class="text-surface-300 dark:text-surface-700"
                            aria-hidden="true"
                            >·</span
                        >
                        <span
                            class="font-mono text-[10.5px] text-surface-400 tabular-nums dark:text-surface-500"
                            :title="`Bergabung ${formatDate(userItem.created_at)}`"
                        >
                            {{ formatDate(userItem.created_at) }}
                        </span>
                    </div>

                    <!-- Direct Contextual CTA -->
                    <button
                        v-if="canResendInvitation(userItem)"
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-0.5 font-semibold text-[#1D5E4C] transition hover:bg-[#EAF6F2] disabled:opacity-50 dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                        :disabled="resendingInvitation === userItem.id"
                        @click="handleResendInvitation(userItem)"
                    >
                        <RefreshCw
                            class="h-3 w-3"
                            :class="
                                resendingInvitation === userItem.id
                                    ? 'animate-spin'
                                    : ''
                            "
                            aria-hidden="true"
                        />
                        <span>
                            {{
                                resendingInvitation === userItem.id
                                    ? 'Mengirim'
                                    : 'Kirim Ulang'
                            }}
                        </span>
                    </button>
                    <Link
                        v-else-if="canViewDetails"
                        :href="users.show.url({ user: userItem.id })"
                        class="inline-flex items-center gap-0.5 font-semibold text-surface-500 transition group-hover:text-[#1D5E4C] dark:text-surface-400 dark:group-hover:text-[#7AD4BA]"
                    >
                        <span>Detail</span>
                        <ArrowUpRight class="h-3 w-3" aria-hidden="true" />
                    </Link>
                </div>
            </article>
        </section>

        <!-- 4B. TABLE VIEW: Sortable Precision Enterprise Table -->
        <section
            v-else
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            :class="{ 'opacity-65 transition-opacity': loading }"
            aria-label="Tabel direktori pengguna"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-surface-200/80 bg-surface-50/80 font-mono text-[10.5px] font-bold tracking-[0.06em] text-surface-500 uppercase dark:border-surface-800 dark:bg-[#0D1117]/80 dark:text-surface-400"
                    >
                        <tr>
                            <th class="px-5 py-3">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1 transition hover:text-surface-900 dark:hover:text-white"
                                    @click="toggleTableSort('name')"
                                >
                                    <span>Pengguna</span>
                                    <ArrowUp
                                        v-if="
                                            filters.sort_by === 'name' &&
                                            filters.sort_direction === 'asc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            filters.sort_by === 'name' &&
                                            filters.sort_direction === 'desc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="h-3 w-3 opacity-45"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th class="px-5 py-3">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1 transition hover:text-surface-900 dark:hover:text-white"
                                    @click="toggleTableSort('email')"
                                >
                                    <span>Email</span>
                                    <ArrowUp
                                        v-if="
                                            filters.sort_by === 'email' &&
                                            filters.sort_direction === 'asc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            filters.sort_by === 'email' &&
                                            filters.sort_direction === 'desc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="h-3 w-3 opacity-45"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th class="px-5 py-3">Peran</th>
                            <th class="px-5 py-3">Status &amp; Keamanan</th>
                            <th class="px-5 py-3">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1 transition hover:text-surface-900 dark:hover:text-white"
                                    @click="toggleTableSort('created_at')"
                                >
                                    <span>Bergabung</span>
                                    <ArrowUp
                                        v-if="
                                            filters.sort_by === 'created_at' &&
                                            filters.sort_direction === 'asc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            filters.sort_by === 'created_at' &&
                                            filters.sort_direction === 'desc'
                                        "
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="h-3 w-3 opacity-45"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>

                    <tbody
                        class="divide-y divide-surface-100 dark:divide-surface-800/80"
                    >
                        <tr
                            v-for="userItem in userList"
                            :key="userItem.id"
                            class="group transition-colors hover:bg-surface-50/80 dark:hover:bg-surface-800/25"
                        >
                            <!-- Pengguna -->
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <div class="relative shrink-0">
                                        <Avatar
                                            :initials="userItem.initials"
                                            :src="
                                                userItem.avatar_url ||
                                                userItem.avatar
                                            "
                                            :alt="userItem.name"
                                            size="sm"
                                        />
                                        <span
                                            class="absolute -right-0.5 -bottom-0.5 h-2 w-2 rounded-full ring-2 ring-white dark:ring-[#11161C]"
                                            :class="
                                                userItem.is_active
                                                    ? 'bg-[#47A389]'
                                                    : 'bg-surface-400'
                                            "
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <Link
                                                v-if="canViewDetails"
                                                :href="
                                                    users.show.url({
                                                        user: userItem.id,
                                                    })
                                                "
                                                class="truncate font-semibold text-surface-950 transition hover:text-[#1D5E4C] dark:text-surface-50 dark:hover:text-[#7AD4BA]"
                                            >
                                                {{ userItem.name }}
                                            </Link>
                                            <span
                                                v-else
                                                class="truncate font-semibold text-surface-950 dark:text-surface-50"
                                            >
                                                {{ userItem.name }}
                                            </span>
                                            <span
                                                v-if="
                                                    currentUser?.id ===
                                                    userItem.id
                                                "
                                                class="rounded bg-[#EAF6F2] px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-[#1D5E4C] dark:bg-[#47A389]/20 dark:text-[#86D9C0]"
                                            >
                                                Anda
                                            </span>
                                        </div>
                                        <p
                                            class="font-mono text-[10.5px] text-surface-400 tabular-nums dark:text-surface-500"
                                        >
                                            ID #{{ userItem.id }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- Email with tactile copy button -->
                            <td class="px-5 py-3.5">
                                <button
                                    type="button"
                                    class="group/email inline-flex cursor-pointer items-center gap-1.5 text-surface-600 transition hover:text-surface-950 dark:text-surface-300 dark:hover:text-white"
                                    :title="`Salin ${userItem.email}`"
                                    @click="copyEmail(userItem)"
                                >
                                    <span>{{ userItem.email }}</span>
                                    <Check
                                        v-if="copiedEmailId === userItem.id"
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <Copy
                                        v-else
                                        class="h-3 w-3 opacity-0 transition group-hover/email:opacity-75"
                                        aria-hidden="true"
                                    />
                                </button>
                            </td>

                            <!-- Formatted Roles -->
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="role in userItem.roles"
                                        :key="`tbl-role-${role}`"
                                        class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10.5px] font-semibold"
                                        :class="getRoleMeta(role).badgeClass"
                                    >
                                        {{ getRoleMeta(role).label }}
                                    </span>
                                </div>
                            </td>

                            <!-- Unified Indonesian Status & Security -->
                            <td class="px-5 py-3.5">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 font-medium"
                                        :class="
                                            userItem.is_active
                                                ? 'text-surface-800 dark:text-surface-200'
                                                : 'text-surface-400 dark:text-surface-500'
                                        "
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full"
                                            :class="
                                                userItem.is_active
                                                    ? 'bg-[#47A389]'
                                                    : 'bg-surface-400'
                                            "
                                            aria-hidden="true"
                                        />
                                        {{
                                            userItem.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'
                                        }}
                                    </span>

                                    <span
                                        v-if="userItem.two_factor_enabled"
                                        class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-1.5 py-0.5 text-[10px] font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                    >
                                        <ShieldCheck
                                            class="h-2.5 w-2.5"
                                            aria-hidden="true"
                                        />
                                        2FA
                                    </span>
                                    <span
                                        v-if="!userItem.email_verified_at"
                                        class="inline-flex items-center rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-1.5 py-0.5 text-[10px] font-semibold text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                                    >
                                        Belum Verifikasi
                                    </span>
                                    <span
                                        v-if="
                                            userItem.invitation_status ===
                                            'pending'
                                        "
                                        class="inline-flex items-center rounded-md border border-[#47A389]/35 bg-[#F2FAF7] px-1.5 py-0.5 text-[10px] font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                                    >
                                        Undangan Pending
                                    </span>
                                    <span
                                        v-else-if="
                                            userItem.invitation_status ===
                                            'expired'
                                        "
                                        class="inline-flex items-center rounded-md border border-dashed border-[#E0A300] bg-[#FFF8DF] px-1.5 py-0.5 text-[10px] font-semibold text-[#7A5200] dark:border-[#FFC107]/45 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
                                    >
                                        Kedaluwarsa
                                    </span>
                                </div>
                            </td>

                            <!-- Joined Date -->
                            <td
                                class="px-5 py-3.5 font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                {{ formatDate(userItem.created_at) }}
                            </td>

                            <!-- Actions -->
                            <td class="px-5 py-3.5 text-right">
                                <div
                                    class="inline-flex items-center justify-end gap-1"
                                >
                                    <Link
                                        v-if="canViewDetails"
                                        :href="
                                            users.show.url({
                                                user: userItem.id,
                                            })
                                        "
                                        class="inline-flex h-7 items-center gap-1 rounded-md border border-surface-200/90 bg-white px-2 text-[11px] font-semibold text-surface-600 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300 dark:hover:text-[#7AD4BA]"
                                    >
                                        <span>Detail</span>
                                        <ArrowUpRight
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                    </Link>

                                    <Dropdown
                                        v-if="
                                            canResendInvitation(userItem) ||
                                            canDeleteUser(userItem)
                                        "
                                        align="right"
                                        triggerClass="grid h-7 w-7 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-white"
                                    >
                                        <template #trigger>
                                            <MoreHorizontal
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only">
                                                Aksi lainnya {{ userItem.name }}
                                            </span>
                                        </template>

                                        <button
                                            v-if="canResendInvitation(userItem)"
                                            type="button"
                                            class="dropdown-item flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-xs font-semibold text-[#1D5E4C] hover:bg-[#F2FAF7] dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                                            :disabled="
                                                resendingInvitation ===
                                                userItem.id
                                            "
                                            @click="
                                                handleResendInvitation(userItem)
                                            "
                                        >
                                            <Mail
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                {{
                                                    resendingInvitation ===
                                                    userItem.id
                                                        ? 'Mengirim...'
                                                        : 'Kirim Ulang Undangan'
                                                }}
                                            </span>
                                        </button>

                                        <button
                                            v-if="canDeleteUser(userItem)"
                                            type="button"
                                            class="dropdown-item flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-xs font-semibold text-[#8A5D00] hover:bg-[#FFFDF2] hover:text-[#6E4A00] dark:text-[#FFD54F] dark:hover:bg-[#1E1A0E]"
                                            @click="confirmDelete(userItem)"
                                        >
                                            <Trash2
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                            <span>Hapus Pengguna</span>
                                        </button>
                                    </Dropdown>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 5. Pagination -->
        <Pagination
            :current-page="meta.current_page"
            :last-page="meta.last_page"
            :from="meta.from"
            :to="meta.to"
            :total="meta.total"
            @change="handlePageChange"
        />
    </div>

    <!-- Delete Confirmation Modal -->
    <Modal
        :open="deleteModalOpen"
        title="Hapus Pengguna"
        @close="deleteModalOpen = false"
    >
        <p class="text-xs text-surface-600 sm:text-sm dark:text-surface-300">
            Apakah Anda yakin ingin menghapus pengguna
            <strong class="text-surface-900 dark:text-surface-100">{{
                userToDelete?.name
            }}</strong>
            ({{ userToDelete?.email }})?
        </p>
        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
            Tindakan ini tidak dapat dibatalkan.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="loading"
                @click="executeDelete"
            >
                Hapus
            </Button>
        </template>
    </Modal>
</template>
