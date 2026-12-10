<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import roles from '@/routes/roles';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import { getIcon } from '@/components/sidebar/icons';
import {
    AlertCircle,
    Check,
    CheckCircle2,
    CircleDashed,
    Download,
    Grid3X3,
    Info,
    KeyRound,
    Layers,
    ListChecks,
    Lock,
    Minus,
    RotateCcw,
    Save,
    Search,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Users,
    X,
} from '@lucide/vue';
import { useToast } from '@/composables/useToast';
import type {
    PageProps as InertiaPageProps,
    PendingVisit,
} from '@inertiajs/core';

defineOptions({
    layout: AppLayout,
});

interface Role {
    id: number;
    name: string;
    label: string;
    permissions_count: number;
    users_count: number;
    is_system: boolean;
}

interface Permission {
    id: number;
    name: string;
}

interface GroupedPermission {
    [category: string]: Record<string, string>;
}

interface RolePermissions {
    [roleName: string]: string[];
}

interface Summary {
    roles_count: number;
    permissions_count: number;
    assignments_count: number;
    members_count: number;
}

interface PageProps extends InertiaPageProps {
    roles: Role[];
    permissions: Permission[];
    grouped_permissions: GroupedPermission;
    role_permissions: RolePermissions;
    summary: Summary;
}

type ViewMode = 'manage' | 'matrix';

const page = usePage<PageProps>();
const { success, error } = useToast();

const roleLabels: Record<string, string> = {
    administrator: 'Administrator',
    project_manager: 'Manajer Proyek',
    developer: 'Developer',
    reviewer: 'Reviewer',
    client: 'Klien',
};

const roleDescriptions: Record<string, string> = {
    administrator: 'Akses penuh dan kontrol sistem tertinggi',
    project_manager: 'Mengelola proyek, tugas, dan anggota tim',
    developer: 'Mengerjakan tugas dan berkolaborasi dalam proyek',
    reviewer: 'Meninjau hasil pekerjaan dan memberikan validasi',
    client: 'Akses terbatas untuk meninjau progres proyek',
};

const permissionLabels: Record<string, string> = {
    'dashboard.view': 'Lihat Dashboard',
    'notifications.view': 'Lihat Notifikasi',
    'projects.view': 'Lihat Proyek',
    'projects.create': 'Buat Proyek Baru',
    'projects.update': 'Ubah Detail Proyek',
    'projects.delete': 'Hapus Proyek',
    'projects.manage_members': 'Kelola Anggota Proyek',
    'tasks.view': 'Lihat Tugas',
    'tasks.create': 'Buat Tugas Baru',
    'tasks.update': 'Ubah Detail & Status Tugas',
    'tasks.delete': 'Hapus Tugas',
    'task-comments.create': 'Tambah Komentar Tugas',
    'task-comments.update': 'Ubah Komentar Tugas',
    'task-comments.delete': 'Hapus Komentar Tugas',
    'chat.view': 'Global Chat',
    'teams.view': 'Lihat Anggota Tim',
    'calendar.view': 'Lihat Jadwal & Kalender',
    'documents.view': 'Lihat & Kelola Dokumen',
    'reports.view': 'Lihat Laporan & KPI',
    'activity-log.view': 'Lihat Log Aktivitas',
    'users.view': 'Lihat Pengguna',
    'users.create': 'Buat Pengguna Baru',
    'users.update': 'Ubah Pengguna',
    'users.delete': 'Hapus Pengguna',
    'roles.manage': 'Kelola Role & Permission',
    'settings.view': 'Lihat Pengaturan',
};

const categoryLabels: Record<string, string> = {
    General: 'Umum & Beranda',
    Workspace: 'Ruang Kerja & Proyek',
    Monitoring: 'Pemantauan & Analitik',
    Administration: 'Administrasi Sistem',
};

const categoryMeta: Record<string, { icon: string }> = {
    General: { icon: 'LayoutGrid' },
    Workspace: { icon: 'FolderKanban' },
    Monitoring: { icon: 'Activity' },
    Administration: { icon: 'Settings' },
};

const viewMode = ref<ViewMode>('manage');

const viewModeTabs: FilterTabItem[] = [
    {
        value: 'manage',
        label: 'Kelola Role',
        icon: SlidersHorizontal,
        tone: 'teal',
    },
    {
        value: 'matrix',
        label: 'Matriks Izin',
        icon: Grid3X3,
        tone: 'teal',
    },
];

const permissionFilterTabs: FilterTabItem[] = [
    { value: 'all', label: 'Semua', icon: Layers, tone: 'teal' },
    { value: 'active', label: 'Aktif', icon: CheckCircle2, tone: 'teal' },
    {
        value: 'inactive',
        label: 'Nonaktif',
        icon: CircleDashed,
        tone: 'neutral',
    },
];

const firstEditableRole =
    page.props.roles.find((role) => role.name !== 'administrator')?.name ??
    page.props.roles[0]?.name ??
    null;

const selectedRole = ref<string | null>(firstEditableRole);
const rolePermissions = ref<Record<string, boolean>>({});
const originalPermissionNames = ref<string[]>([]);
const saving = ref(false);
const confirmSaveModal = ref(false);
const roleSearch = ref('');
const permissionSearch = ref('');
const permissionStateFilter = ref<'all' | 'active' | 'inactive'>('all');
const matrixSearch = ref('');
const matrixCategoryFilter = ref<string>('all');

const pendingRole = ref<string | null>(null);
const switchRoleModalOpen = ref(false);

const pendingNavigation = ref<PendingVisit | null>(null);
const leaveModalOpen = ref(false);
let allowNavigation = false;
let removeBeforeListener: (() => void) | null = null;

const summary = computed<Summary>(() => ({
    roles_count: page.props.summary?.roles_count ?? page.props.roles.length,
    permissions_count:
        page.props.summary?.permissions_count ?? page.props.permissions.length,
    assignments_count:
        page.props.summary?.assignments_count ??
        page.props.roles.reduce(
            (total, role) => total + role.permissions_count,
            0,
        ),
    members_count:
        page.props.summary?.members_count ??
        page.props.roles.reduce((total, role) => total + role.users_count, 0),
}));

const systemRolesCount = computed(
    () => page.props.roles.filter((role) => role.is_system).length,
);

const totalPermissionCount = computed(() => page.props.permissions.length);

const matrixCategories = computed(() =>
    Object.keys(page.props.grouped_permissions),
);

const statStrip = computed(() => [
    {
        label: 'Total Role',
        value: summary.value.roles_count,
        hint: `${systemRolesCount.value} role sistem dikunci`,
        icon: ShieldCheck,
        iconClass:
            'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    },
    {
        label: 'Jenis Permission',
        value: summary.value.permissions_count,
        hint: `Dalam ${matrixCategories.value.length} kategori izin`,
        icon: KeyRound,
        iconClass:
            'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    },
    {
        label: 'Total Penugasan',
        value: summary.value.assignments_count,
        hint: 'Pasangan role & izin aktif',
        icon: ListChecks,
        iconClass:
            'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    },
    {
        label: 'Anggota per Role',
        value: summary.value.members_count,
        hint: 'Akumulasi akun terdaftar',
        icon: Users,
        iconClass:
            'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    },
]);

const enabledPermissionNames = computed(() =>
    Object.entries(rolePermissions.value)
        .filter(([, checked]) => checked)
        .map(([name]) => name)
        .sort(),
);

const hasUnsavedChanges = computed(
    () =>
        JSON.stringify(enabledPermissionNames.value) !==
        JSON.stringify(originalPermissionNames.value),
);

const currentRole = computed(() => {
    if (!selectedRole.value) return null;

    return (
        page.props.roles.find((role) => role.name === selectedRole.value) ??
        null
    );
});

const isAdministratorSelected = computed(
    () => selectedRole.value === 'administrator',
);

const activePermissionCount = computed(
    () => enabledPermissionNames.value.length,
);

const permissionProgress = computed(() =>
    totalPermissionCount.value > 0
        ? Math.round(
              (activePermissionCount.value / totalPermissionCount.value) * 100,
          )
        : 0,
);

const filteredRoles = computed(() => {
    const query = roleSearch.value.trim().toLowerCase();

    if (!query) {
        return page.props.roles;
    }

    return page.props.roles.filter(
        (role) =>
            roleLabel(role).toLowerCase().includes(query) ||
            role.name.toLowerCase().includes(query),
    );
});

const groupedPermissionsWithState = computed(() => {
    if (!selectedRole.value) return {};

    const result: Record<
        string,
        {
            permissions: { name: string; label: string; checked: boolean }[];
            activeCount: number;
            totalCount: number;
        }
    > = {};

    const query = permissionSearch.value.trim().toLowerCase();

    for (const [category, permissions] of Object.entries(
        page.props.grouped_permissions,
    )) {
        const categoryPermissions = Object.entries(permissions).map(
            ([name, label]) => ({
                name,
                label: permissionLabel(name, label),
                checked: getPermission(name),
            }),
        );

        const activeCount = categoryPermissions.filter((p) => p.checked).length;
        const totalCount = categoryPermissions.length;

        let visible = categoryPermissions;

        if (query) {
            visible = visible.filter(
                (p) =>
                    p.label.toLowerCase().includes(query) ||
                    p.name.toLowerCase().includes(query),
            );
        }

        if (permissionStateFilter.value === 'active') {
            visible = visible.filter((p) => p.checked);
        } else if (permissionStateFilter.value === 'inactive') {
            visible = visible.filter((p) => !p.checked);
        }

        if (visible.length === 0) {
            continue;
        }

        result[category] = {
            permissions: visible,
            activeCount,
            totalCount,
        };
    }

    return result;
});

const permissionGroupEntries = computed(() =>
    Object.entries(groupedPermissionsWithState.value),
);

const hasVisiblePermissions = computed(
    () => permissionGroupEntries.value.length > 0,
);

const matrixGroups = computed(() => {
    const query = matrixSearch.value.trim().toLowerCase();

    return Object.entries(page.props.grouped_permissions)
        .filter(
            ([category]) =>
                matrixCategoryFilter.value === 'all' ||
                matrixCategoryFilter.value === category,
        )
        .map(([category, permissions]) => ({
            category,
            permissions: Object.entries(permissions)
                .map(([name, label]) => ({
                    name,
                    label: permissionLabel(name, label),
                }))
                .filter(
                    (permission) =>
                        !query ||
                        permission.label.toLowerCase().includes(query) ||
                        permission.name.toLowerCase().includes(query),
                ),
        }))
        .filter((group) => group.permissions.length > 0);
});

const matrixCellCount = computed(() =>
    matrixGroups.value.reduce(
        (total, group) => total + group.permissions.length,
        0,
    ),
);

function getPermission(name: string): boolean {
    return rolePermissions.value[name] ?? false;
}

function roleLabel(role: Role | null | undefined): string {
    if (!role) return '';

    return roleLabels[role.name] ?? role.label ?? role.name;
}

function roleDescription(role: Role | null | undefined): string {
    if (!role) return '';

    return roleDescriptions[role.name] ?? 'Peran pengguna ruang kerja';
}

function permissionLabel(name: string, fallback?: string): string {
    return permissionLabels[name] ?? fallback ?? formatPermissionName(name);
}

function categoryLabel(category: string): string {
    return categoryLabels[category] ?? category;
}

function categoryIcon(category: string): string {
    return categoryMeta[category]?.icon ?? 'LayoutGrid';
}

function formatPermissionName(name: string): string {
    return name
        .split('.')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function roleInitials(label: string): string {
    const parts = label.trim().split(/\s+/);

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return parts
        .slice(0, 2)
        .map((part) => part.charAt(0))
        .join('')
        .toUpperCase();
}

function roleHasPermission(roleName: string, permissionName: string): boolean {
    return (
        page.props.role_permissions[roleName]?.includes(permissionName) ?? false
    );
}

function initializePermissions(roleName: string): void {
    const permissions = page.props.role_permissions[roleName] ?? [];
    const state: Record<string, boolean> = {};

    for (const permission of permissions) {
        state[permission] = true;
    }

    rolePermissions.value = state;
    originalPermissionNames.value = [...permissions].sort();
}

function applyRoleSelection(roleName: string): void {
    selectedRole.value = roleName;
    permissionSearch.value = '';
    permissionStateFilter.value = 'all';
    initializePermissions(roleName);
}

function selectRole(roleName: string): void {
    if (roleName === selectedRole.value) {
        return;
    }

    if (hasUnsavedChanges.value) {
        pendingRole.value = roleName;
        switchRoleModalOpen.value = true;
        return;
    }

    applyRoleSelection(roleName);
}

function confirmRoleSwitch(): void {
    const roleName = pendingRole.value;
    switchRoleModalOpen.value = false;
    pendingRole.value = null;

    if (roleName) {
        applyRoleSelection(roleName);
    }
}

function togglePermission(permissionName: string): void {
    if (isAdministratorSelected.value || saving.value) return;

    rolePermissions.value = {
        ...rolePermissions.value,
        [permissionName]: !rolePermissions.value[permissionName],
    };
}

function categoryAllSelected(category: string): boolean {
    const permissions = Object.keys(
        page.props.grouped_permissions[category] ?? {},
    );

    return permissions.every((permission) => getPermission(permission));
}

function toggleCategory(category: string): void {
    if (isAdministratorSelected.value || saving.value) return;

    const permissions = Object.keys(
        page.props.grouped_permissions[category] ?? {},
    );
    const allSelected = categoryAllSelected(category);
    const newPermissions = { ...rolePermissions.value };

    for (const permission of permissions) {
        newPermissions[permission] = !allSelected;
    }

    rolePermissions.value = newPermissions;
}

function resetChanges(): void {
    if (!selectedRole.value) return;

    rolePermissions.value = {};
    for (const permission of originalPermissionNames.value) {
        rolePermissions.value[permission] = true;
    }
}

function openConfirmSave(): void {
    confirmSaveModal.value = true;
}

function saveChanges(): void {
    if (!selectedRole.value || !currentRole.value) return;

    saving.value = true;
    confirmSaveModal.value = false;

    router.put(
        roles.permissions.update.url({ role: currentRole.value.id }),
        { permissions: enabledPermissionNames.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                originalPermissionNames.value = [
                    ...enabledPermissionNames.value,
                ];
                success(
                    'Hak Akses Diperbarui',
                    `Permission role ${roleLabel(currentRole.value)} berhasil disimpan.`,
                );
            },
            onError: (errors) => {
                error(
                    'Gagal Menyimpan',
                    errors.permissions?.[0] ||
                        'Perubahan hak akses tidak dapat disimpan.',
                );
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function switchView(mode: ViewMode): void {
    viewMode.value = mode;

    if (mode === 'matrix') {
        matrixSearch.value = '';
        matrixCategoryFilter.value = 'all';
    }
}

function openRoleFromMatrix(roleName: string): void {
    selectRole(roleName);
    if (!hasUnsavedChanges.value || roleName === selectedRole.value) {
        viewMode.value = 'manage';
    }
}

function exportMatrix(): void {
    const header = [
        'Permission',
        'Kode',
        ...page.props.roles.map((role) => roleLabel(role)),
    ];
    const rows: string[][] = [header];

    for (const [category, permissions] of Object.entries(
        page.props.grouped_permissions,
    )) {
        rows.push([
            `— ${categoryLabel(category)} —`,
            '',
            ...page.props.roles.map(() => ''),
        ]);

        for (const [name, label] of Object.entries(permissions)) {
            rows.push([
                permissionLabel(name, label),
                name,
                ...page.props.roles.map((role) =>
                    roleHasPermission(role.name, name) ? 'Ya' : 'Tidak',
                ),
            ]);
        }
    }

    const csv = rows
        .map((row) =>
            row
                .map((cell) => `"${String(cell).replaceAll('"', '""')}"`)
                .join(','),
        )
        .join('\n');

    const blob = new Blob([`\uFEFF${csv}`], {
        type: 'text/csv;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = `matriks-permission-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);

    success('Matriks Diekspor', 'File CSV berhasil diunduh.');
}

function handleBeforeUnload(event: BeforeUnloadEvent): void {
    if (!hasUnsavedChanges.value) return;

    event.preventDefault();
    event.returnValue = '';
}

function confirmLeaveNavigation(): void {
    const visit = pendingNavigation.value;

    allowNavigation = true;
    leaveModalOpen.value = false;

    if (!visit) {
        allowNavigation = false;
        return;
    }

    router.visit(visit.url, {
        method: visit.method,
        data: visit.data,
        headers: visit.headers,
        preserveScroll: visit.preserveScroll,
        preserveState: visit.preserveState,
        only: visit.only,
        except: visit.except,
        reset: visit.reset,
        onFinish: () => {
            allowNavigation = false;
            pendingNavigation.value = null;
        },
    });
}

if (selectedRole.value) {
    initializePermissions(selectedRole.value);
}

onMounted(() => {
    window.addEventListener('beforeunload', handleBeforeUnload);
    removeBeforeListener = router.on('before', (event) => {
        if (!hasUnsavedChanges.value || saving.value || allowNavigation) {
            return;
        }

        event.preventDefault();
        pendingNavigation.value = event.detail.visit;
        leaveModalOpen.value = true;

        return false;
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload);
    removeBeforeListener?.();
});
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-20">
        <!-- 1. Branded Page Header (Illustration preserved 100%, real action only) -->
        <PageHeader
            banner="workspace"
            eyebrow="OTORISASI & PERAN"
            title="Role & Hak Akses"
            description="Tinjau dan atur permission setiap peran. Perubahan izin langsung berlaku untuk seluruh anggota pada peran terkait."
            :icon="ShieldCheck"
            tone="teal"
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-surface-300 hover:bg-surface-50 active:scale-[0.98] dark:border-surface-700 dark:bg-[#161D25] dark:text-surface-200 dark:hover:border-surface-600 dark:hover:bg-surface-800"
                    @click="exportMatrix"
                >
                    <Download class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Ekspor Matriks CSV</span>
                </button>
            </template>
        </PageHeader>

        <!-- 2. Aligned 4-Metric Strip (Single source of truth) -->
        <section
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-surface-200/90 bg-surface-200/75 shadow-card sm:grid-cols-4 dark:border-surface-800 dark:bg-surface-800"
            aria-label="Ringkasan peran dan hak akses"
        >
            <div
                v-for="item in statStrip"
                :key="item.label"
                class="flex flex-col justify-between bg-white px-3.5 py-3.5 sm:px-5 sm:py-4 dark:bg-[#11161C]"
            >
                <p
                    class="text-[10px] leading-tight font-bold tracking-[0.07em] text-surface-500 uppercase sm:text-[10.5px] sm:tracking-[0.09em] dark:text-surface-400"
                >
                    {{ item.label }}
                </p>
                <div class="mt-2.5 flex items-end justify-between gap-2">
                    <p
                        class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums sm:text-[28px] dark:text-surface-50"
                    >
                        {{ item.value }}
                    </p>
                    <span
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg"
                        :class="item.iconClass"
                        aria-hidden="true"
                    >
                        <component :is="item.icon" class="h-4 w-4" />
                    </span>
                </div>
                <p
                    class="mt-2 truncate text-[11px] text-surface-500 dark:text-surface-400"
                >
                    {{ item.hint }}
                </p>
            </div>
        </section>

        <!-- 3. Single-Row Mode & Context Toolbar -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card lg:flex-row lg:items-center lg:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                :model-value="viewMode"
                :items="viewModeTabs"
                aria-label="Mode tampilan hak akses"
                @update:model-value="(val) => switchView(val as ViewMode)"
            />

            <!-- Manage mode status cue -->
            <div
                v-if="viewMode === 'manage'"
                class="flex flex-wrap items-center gap-2"
            >
                <span
                    v-if="hasUnsavedChanges"
                    class="inline-flex items-center gap-1.5 rounded-md border border-[#FFC107]/50 bg-[#FFFDF2] px-2.5 py-1 text-[11px] font-semibold text-[#8A5D00] dark:border-[#FFC107]/35 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                >
                    <AlertCircle
                        class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFD54F]"
                        aria-hidden="true"
                    />
                    <span>Perubahan belum disimpan</span>
                </span>
                <span
                    v-else-if="currentRole"
                    class="font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                >
                    Aktif: {{ roleLabel(currentRole) }} ({{
                        activePermissionCount
                    }}/{{ totalPermissionCount }} izin)
                </span>
            </div>

            <!-- Matrix mode inline search + category filter -->
            <div v-else class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative w-full sm:w-56">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="matrixSearch"
                        type="search"
                        placeholder="Cari nama atau kode izin..."
                        aria-label="Cari permission pada matriks"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="matrixSearch.length > 0"
                        type="button"
                        aria-label="Hapus pencarian matriks"
                        class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        @click="matrixSearch = ''"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>

                <select
                    v-model="matrixCategoryFilter"
                    aria-label="Filter kategori permission"
                    class="h-9 rounded-lg border border-surface-200/90 bg-[#F6F8FA] px-3 text-xs font-medium text-surface-700 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:focus:border-[#47A389]"
                >
                    <option value="all">Semua Kategori</option>
                    <option
                        v-for="category in matrixCategories"
                        :key="category"
                        :value="category"
                    >
                        {{ categoryLabel(category) }}
                    </option>
                </select>
            </div>
        </section>

        <!-- 4A. MANAGE VIEW -->
        <div v-if="viewMode === 'manage'" class="space-y-4">
            <!-- Mobile Role Switcher -->
            <div
                class="no-scrollbar flex items-center gap-2 overflow-x-auto pb-1 lg:hidden"
            >
                <button
                    v-for="role in page.props.roles"
                    :key="`mobile-${role.id}`"
                    type="button"
                    class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition"
                    :class="
                        selectedRole === role.name
                            ? 'border-[#35836C] bg-[#35836C] text-white shadow-2xs dark:border-[#47A389] dark:bg-[#47A389] dark:text-[#071A14]'
                            : 'border-surface-200/90 bg-white text-surface-700 hover:border-surface-300 hover:bg-surface-50 dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-300 dark:hover:bg-surface-800'
                    "
                    @click="selectRole(role.name)"
                >
                    <span>{{ roleLabel(role) }}</span>
                    <span
                        class="rounded-md px-1.5 py-0.5 font-mono text-[10px] font-bold tabular-nums"
                        :class="
                            selectedRole === role.name
                                ? 'bg-white/20 text-white dark:bg-[#071A14]/20 dark:text-[#071A14]'
                                : 'bg-surface-100 text-surface-600 dark:bg-surface-800 dark:text-surface-300'
                        "
                    >
                        {{ role.permissions_count }}/{{ totalPermissionCount }}
                    </span>
                </button>
            </div>

            <div
                class="grid gap-5 lg:grid-cols-[296px_minmax(0,1fr)] lg:items-start"
            >
                <!-- Left Rail: Role Directory -->
                <aside class="hidden space-y-4 lg:sticky lg:top-20 lg:block">
                    <div
                        class="rounded-xl border border-surface-200/90 bg-white p-4 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p
                                class="text-[10.5px] font-bold tracking-[0.09em] text-surface-500 uppercase dark:text-surface-400"
                            >
                                Daftar Role
                            </p>
                            <span
                                class="font-mono text-[11px] font-semibold text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                {{ filteredRoles.length }} role
                            </span>
                        </div>

                        <div class="relative mt-3">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                                aria-hidden="true"
                            />
                            <input
                                v-model="roleSearch"
                                type="search"
                                placeholder="Cari role..."
                                aria-label="Cari daftar role"
                                class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                            />
                            <button
                                v-if="roleSearch.length > 0"
                                type="button"
                                aria-label="Hapus pencarian role"
                                class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                                @click="roleSearch = ''"
                            >
                                <X class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="mt-3 space-y-1">
                            <button
                                v-for="role in filteredRoles"
                                :key="role.id"
                                type="button"
                                class="flex w-full items-center gap-3 rounded-lg border px-2.5 py-2.5 text-left transition"
                                :class="
                                    selectedRole === role.name
                                        ? 'border-[#47A389]/55 bg-[#F2FAF7] ring-1 ring-[#47A389]/15 dark:border-[#47A389]/55 dark:bg-[#47A389]/12'
                                        : 'border-transparent hover:border-surface-200/90 hover:bg-surface-50 dark:hover:border-surface-800 dark:hover:bg-surface-800/40'
                                "
                                @click="selectRole(role.name)"
                            >
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg font-mono text-[11px] font-bold transition-colors"
                                    :class="
                                        selectedRole === role.name
                                            ? 'bg-[#35836C] text-white dark:bg-[#47A389] dark:text-[#071A14]'
                                            : 'border border-surface-200/80 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200'
                                    "
                                >
                                    {{ roleInitials(roleLabel(role)) }}
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5">
                                        <p
                                            class="truncate text-xs font-semibold"
                                            :class="
                                                selectedRole === role.name
                                                    ? 'text-surface-950 dark:text-surface-50'
                                                    : 'text-surface-800 dark:text-surface-200'
                                            "
                                        >
                                            {{ roleLabel(role) }}
                                        </p>
                                        <Lock
                                            v-if="role.is_system"
                                            class="h-3 w-3 shrink-0 text-[#C98E00] dark:text-[#FFD54F]"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <p
                                        class="mt-0.5 truncate font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        {{ role.users_count }} anggota
                                    </p>
                                </div>

                                <span
                                    class="shrink-0 rounded-md border px-1.5 py-0.5 font-mono text-[10px] font-bold tabular-nums"
                                    :class="
                                        selectedRole === role.name
                                            ? 'border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/20 dark:text-[#7AD4BA]'
                                            : 'border-surface-200/80 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400'
                                    "
                                >
                                    {{ role.permissions_count }}/{{
                                        totalPermissionCount
                                    }}
                                </span>
                            </button>

                            <p
                                v-if="filteredRoles.length === 0"
                                class="py-6 text-center text-xs text-surface-500 dark:text-surface-400"
                            >
                                Tidak ada role yang sesuai.
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex items-start gap-2.5 rounded-xl border border-[#47A389]/25 bg-[#F2FAF7] px-4 py-3.5 dark:border-[#47A389]/30 dark:bg-[#47A389]/10"
                    >
                        <Info
                            class="mt-0.5 h-4 w-4 shrink-0 text-[#1D5E4C] dark:text-[#7AD4BA]"
                            aria-hidden="true"
                        />
                        <p
                            class="text-[11px] leading-relaxed text-[#2A6A58] dark:text-[#86D9C0]"
                        >
                            Perubahan permission langsung berlaku untuk seluruh
                            anggota pada role tersebut setelah disimpan.
                        </p>
                    </div>
                </aside>

                <!-- Right Panel: Permission Editor -->
                <section class="min-w-0">
                    <div
                        v-if="!selectedRole"
                        class="rounded-xl border border-surface-200/90 bg-white p-12 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                    >
                        <Shield
                            class="mx-auto h-10 w-10 text-surface-300 dark:text-surface-600"
                            aria-hidden="true"
                        />
                        <h3
                            class="mt-3 text-sm font-semibold text-surface-900 dark:text-surface-100"
                        >
                            Pilih Role untuk Memulai
                        </h3>
                        <p
                            class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Pilih salah satu role di sebelah kiri untuk meninjau
                            dan menyesuaikan hak akses.
                        </p>
                    </div>

                    <div
                        v-else
                        class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                    >
                        <!-- Selected Role Header -->
                        <div
                            class="border-b border-surface-200/80 px-5 py-4 sm:px-6 sm:py-5 dark:border-surface-800"
                        >
                            <div
                                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
                            >
                                <div class="flex items-start gap-3.5">
                                    <span
                                        class="grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-[#47A389]/30 bg-[#F2FAF7] font-mono text-sm font-bold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                    >
                                        {{
                                            roleInitials(roleLabel(currentRole))
                                        }}
                                    </span>

                                    <div class="min-w-0">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <h2
                                                class="text-base font-semibold tracking-tight text-surface-950 sm:text-lg dark:text-surface-50"
                                            >
                                                {{ roleLabel(currentRole) }}
                                            </h2>
                                            <span
                                                v-if="isAdministratorSelected"
                                                class="inline-flex items-center gap-1 rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-2 py-0.5 text-[10px] font-bold text-[#8A5D00] dark:border-[#FFC107]/35 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                                            >
                                                <Lock
                                                    class="h-3 w-3"
                                                    aria-hidden="true"
                                                />
                                                Role Sistem
                                            </span>
                                            <span
                                                class="inline-flex items-center gap-1 rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-[10.5px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-300"
                                            >
                                                <Users
                                                    class="h-3 w-3"
                                                    aria-hidden="true"
                                                />
                                                {{
                                                    currentRole?.users_count ??
                                                    0
                                                }}
                                                anggota
                                            </span>
                                        </div>

                                        <p
                                            class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                                        >
                                            {{ roleDescription(currentRole) }}
                                            <span
                                                class="mx-1 text-surface-300 dark:text-surface-600"
                                                >·</span
                                            >
                                            <code
                                                class="font-mono text-[11px] text-surface-500 dark:text-surface-400"
                                                >{{ selectedRole }}</code
                                            >
                                        </p>

                                        <div
                                            class="mt-3 flex items-center gap-3"
                                        >
                                            <div
                                                class="h-1.5 w-36 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                            >
                                                <div
                                                    class="h-full rounded-full bg-[#47A389] transition-all duration-300 dark:bg-[#58B499]"
                                                    :style="{
                                                        width: `${permissionProgress}%`,
                                                    }"
                                                />
                                            </div>
                                            <span
                                                class="font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                                            >
                                                <strong
                                                    class="font-semibold text-surface-900 dark:text-surface-100"
                                                    >{{
                                                        activePermissionCount
                                                    }}/{{
                                                        totalPermissionCount
                                                    }}</strong
                                                >
                                                izin aktif ({{
                                                    permissionProgress
                                                }}%)
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div
                                    v-if="!isAdministratorSelected"
                                    class="flex shrink-0 items-center gap-2"
                                >
                                    <span
                                        v-if="!hasUnsavedChanges"
                                        class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-surface-50 px-3 text-xs font-semibold text-surface-600 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300"
                                    >
                                        <Check
                                            class="h-3.5 w-3.5 text-[#35836C] dark:text-[#7AD4BA]"
                                            aria-hidden="true"
                                        />
                                        <span>Tersimpan</span>
                                    </span>
                                    <template v-else>
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            @click="resetChanges"
                                        >
                                            <RotateCcw
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                            Reset
                                        </Button>
                                        <Button
                                            variant="primary"
                                            size="sm"
                                            :loading="saving"
                                            @click="openConfirmSave"
                                        >
                                            <Save
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                            Simpan
                                        </Button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Permission Search & Filter Bar -->
                        <div
                            class="flex flex-col gap-3 border-b border-surface-200/80 bg-surface-50/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-surface-800 dark:bg-[#0D1117]/40"
                        >
                            <div class="relative w-full sm:max-w-xs">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="permissionSearch"
                                    type="search"
                                    placeholder="Cari nama atau kode permission..."
                                    aria-label="Cari permission"
                                    class="h-9 w-full rounded-lg border border-surface-200/90 bg-white pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                                />
                                <button
                                    v-if="permissionSearch.length > 0"
                                    type="button"
                                    aria-label="Hapus pencarian permission"
                                    class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                                    @click="permissionSearch = ''"
                                >
                                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>

                            <FilterTabs
                                :model-value="permissionStateFilter"
                                :items="permissionFilterTabs"
                                aria-label="Filter status permission"
                                @update:model-value="
                                    (val) => {
                                        permissionStateFilter = val as
                                            'all' | 'active' | 'inactive';
                                    }
                                "
                            />
                        </div>

                        <!-- Locked System Role Notice -->
                        <div
                            v-if="isAdministratorSelected"
                            class="mx-4 mt-4 flex items-start gap-3 rounded-xl border border-[#FFC107]/45 bg-[#FFFDF2] p-4 sm:mx-6 sm:mt-5 dark:border-[#FFC107]/30 dark:bg-[#1E1A0E]"
                        >
                            <span
                                class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#FFC107]/40 bg-[#FFF8DF] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]"
                                aria-hidden="true"
                            >
                                <Lock class="h-4 w-4" />
                            </span>
                            <div>
                                <p
                                    class="text-xs font-bold text-[#7A5200] dark:text-[#FFE082]"
                                >
                                    Role Administrator Dikunci
                                </p>
                                <p
                                    class="mt-0.5 text-xs leading-relaxed text-[#8A5D00] dark:text-[#FFD54F]"
                                >
                                    Hak akses Administrator dipertahankan penuh
                                    pada level sistem agar ruang kerja selalu
                                    dapat dikelola tanpa risiko kehilangan
                                    akses.
                                </p>
                            </div>
                        </div>

                        <!-- Category Cards Grid -->
                        <div
                            v-if="hasVisiblePermissions"
                            class="grid grid-cols-1 gap-4 p-4 sm:p-6 xl:grid-cols-2"
                        >
                            <div
                                v-for="[
                                    category,
                                    group,
                                ] in permissionGroupEntries"
                                :key="category"
                                class="flex flex-col overflow-hidden rounded-xl border border-surface-200/90 bg-white dark:border-surface-800 dark:bg-[#11161C]"
                            >
                                <div
                                    class="flex items-center justify-between gap-3 border-b border-surface-100 bg-surface-50/70 px-4 py-3 dark:border-surface-800/80 dark:bg-[#0D1117]/70"
                                >
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="grid h-7 w-7 place-items-center rounded-lg border border-surface-200/80 bg-white text-[#35836C] shadow-2xs dark:border-surface-700 dark:bg-surface-800 dark:text-[#7AD4BA]"
                                            aria-hidden="true"
                                        >
                                            <component
                                                :is="
                                                    getIcon(
                                                        categoryIcon(category),
                                                    )
                                                "
                                                class="h-3.5 w-3.5"
                                            />
                                        </span>
                                        <div>
                                            <h3
                                                class="text-xs font-semibold text-surface-950 dark:text-surface-50"
                                            >
                                                {{ categoryLabel(category) }}
                                            </h3>
                                            <p
                                                class="font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                                            >
                                                {{ group.activeCount }}/{{
                                                    group.totalCount
                                                }}
                                                aktif
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        :disabled="
                                            isAdministratorSelected || saving
                                        "
                                        class="rounded-md border border-surface-200/90 bg-white px-2.5 py-1 text-[11px] font-semibold text-surface-700 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] disabled:cursor-not-allowed disabled:opacity-40 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                                        @click="toggleCategory(category)"
                                    >
                                        {{
                                            categoryAllSelected(category)
                                                ? 'Kosongkan'
                                                : 'Pilih Semua'
                                        }}
                                    </button>
                                </div>

                                <div
                                    class="divide-y divide-surface-100 dark:divide-surface-800/60"
                                >
                                    <label
                                        v-for="permission in group.permissions"
                                        :key="permission.name"
                                        class="flex items-center gap-3 px-4 py-2.5 transition-colors"
                                        :class="[
                                            isAdministratorSelected
                                                ? 'cursor-not-allowed opacity-80'
                                                : 'cursor-pointer hover:bg-surface-50/70 dark:hover:bg-surface-800/30',
                                            permission.checked
                                                ? 'bg-[#F2FAF7]/65 dark:bg-[#47A389]/8'
                                                : '',
                                        ]"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="permission.checked"
                                            :disabled="
                                                isAdministratorSelected ||
                                                saving
                                            "
                                            class="h-4 w-4 rounded border-surface-300 accent-[#35836C] focus:ring-2 focus:ring-[#47A389]/25 disabled:cursor-not-allowed dark:border-surface-600 dark:bg-surface-800 dark:accent-[#47A389]"
                                            @change="
                                                togglePermission(
                                                    permission.name,
                                                )
                                            "
                                        />

                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="truncate text-xs"
                                                :class="
                                                    permission.checked
                                                        ? 'font-semibold text-surface-950 dark:text-surface-50'
                                                        : 'font-medium text-surface-600 dark:text-surface-400'
                                                "
                                            >
                                                {{ permission.label }}
                                            </p>
                                            <p
                                                class="font-mono text-[10px] text-surface-500 dark:text-surface-400"
                                            >
                                                {{ permission.name }}
                                            </p>
                                        </div>

                                        <span
                                            v-if="permission.checked"
                                            class="h-2 w-2 shrink-0 rounded-full bg-[#47A389]"
                                            aria-hidden="true"
                                        />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Empty Filter Result -->
                        <div v-else class="px-6 py-12 text-center">
                            <Search
                                class="mx-auto h-8 w-8 text-surface-300 dark:text-surface-600"
                                aria-hidden="true"
                            />
                            <h4
                                class="mt-2.5 text-sm font-semibold text-surface-900 dark:text-surface-100"
                            >
                                Tidak Ada Permission yang Sesuai
                            </h4>
                            <p
                                class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                            >
                                Bersihkan kolom pencarian atau ubah filter
                                status aktif/nonaktif.
                            </p>
                            <button
                                type="button"
                                class="mt-3.5 inline-flex h-8 items-center rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                                @click="
                                    permissionSearch = '';
                                    permissionStateFilter = 'all';
                                "
                            >
                                Reset Filter
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- 4B. MATRIX VIEW -->
        <section
            v-else
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200/80 px-5 py-4 dark:border-surface-800"
            >
                <div>
                    <h2
                        class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                    >
                        Matriks Permission per Role
                    </h2>
                    <p
                        class="mt-0.5 text-xs text-surface-500 tabular-nums dark:text-surface-400"
                    >
                        {{ matrixCellCount }} permission pada
                        {{ page.props.roles.length }} role. Klik header role
                        untuk mengelola izinnya.
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-left">
                    <thead>
                        <tr
                            class="border-b border-surface-200/80 bg-surface-50/80 dark:border-surface-800 dark:bg-[#0D1117]/80"
                        >
                            <th
                                class="sticky left-0 z-10 min-w-[260px] border-r border-surface-200/80 bg-surface-50/95 px-4 py-3 text-[10.5px] font-bold tracking-[0.08em] text-surface-500 uppercase backdrop-blur dark:border-surface-800 dark:bg-[#0D1117]/95 dark:text-surface-400"
                            >
                                Permission
                            </th>
                            <th
                                v-for="role in page.props.roles"
                                :key="role.id"
                                class="min-w-[126px] px-3 py-3 text-center"
                            >
                                <button
                                    type="button"
                                    class="group mx-auto flex w-full flex-col items-center gap-1 rounded-lg px-2 py-1.5 transition hover:bg-white dark:hover:bg-surface-800"
                                    :title="`Kelola role ${roleLabel(role)}`"
                                    @click="openRoleFromMatrix(role.name)"
                                >
                                    <span
                                        class="grid h-7 w-7 place-items-center rounded-lg border font-mono text-[10px] font-bold"
                                        :class="
                                            role.is_system
                                                ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]'
                                                : 'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                        "
                                    >
                                        {{ roleInitials(roleLabel(role)) }}
                                    </span>
                                    <span
                                        class="max-w-[116px] truncate text-[11px] font-semibold text-surface-900 group-hover:text-[#1D5E4C] dark:text-surface-100 dark:group-hover:text-[#7AD4BA]"
                                    >
                                        {{ roleLabel(role) }}
                                    </span>
                                    <span
                                        class="font-mono text-[10px] text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        {{ role.users_count }} org ·
                                        {{ role.permissions_count }} izin
                                    </span>
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="group in matrixGroups"
                            :key="group.category"
                        >
                            <tr
                                class="border-b border-surface-200/80 bg-surface-50/50 dark:border-surface-800 dark:bg-[#0D1117]/40"
                            >
                                <td
                                    :colspan="page.props.roles.length + 1"
                                    class="sticky left-0 px-4 py-2"
                                >
                                    <div
                                        class="flex items-center gap-2 text-[10px] font-bold tracking-[0.09em] text-surface-500 uppercase dark:text-surface-400"
                                    >
                                        <component
                                            :is="
                                                getIcon(
                                                    categoryIcon(
                                                        group.category,
                                                    ),
                                                )
                                            "
                                            class="h-3.5 w-3.5 text-[#35836C] dark:text-[#7AD4BA]"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            categoryLabel(group.category)
                                        }}</span>
                                    </div>
                                </td>
                            </tr>
                            <tr
                                v-for="permission in group.permissions"
                                :key="permission.name"
                                class="border-b border-surface-100 transition-colors hover:bg-surface-50/70 dark:border-surface-800/70 dark:hover:bg-surface-800/30"
                            >
                                <td
                                    class="sticky left-0 border-r border-surface-200/70 bg-white px-4 py-2.5 dark:border-surface-800 dark:bg-[#11161C]"
                                >
                                    <p
                                        class="text-xs font-medium text-surface-900 dark:text-surface-100"
                                    >
                                        {{ permission.label }}
                                    </p>
                                    <p
                                        class="font-mono text-[10px] text-surface-500 dark:text-surface-400"
                                    >
                                        {{ permission.name }}
                                    </p>
                                </td>
                                <td
                                    v-for="role in page.props.roles"
                                    :key="`${role.id}-${permission.name}`"
                                    class="px-3 py-2.5 text-center"
                                >
                                    <button
                                        type="button"
                                        class="mx-auto grid h-7 w-7 place-items-center rounded-md border transition"
                                        :class="
                                            roleHasPermission(
                                                role.name,
                                                permission.name,
                                            )
                                                ? 'border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] hover:border-[#47A389] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]'
                                                : 'border-surface-200/80 bg-surface-50 text-surface-400 hover:border-surface-300 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-600'
                                        "
                                        :title="`${roleLabel(role)} — ${permission.label}: ${roleHasPermission(role.name, permission.name) ? 'Aktif' : 'Nonaktif'}`"
                                        @click="openRoleFromMatrix(role.name)"
                                    >
                                        <Check
                                            v-if="
                                                roleHasPermission(
                                                    role.name,
                                                    permission.name,
                                                )
                                            "
                                            class="h-3.5 w-3.5 stroke-[2.5]"
                                            aria-hidden="true"
                                        />
                                        <Minus
                                            v-else
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div
                v-if="matrixGroups.length === 0"
                class="px-6 py-12 text-center"
            >
                <Search
                    class="mx-auto h-8 w-8 text-surface-300 dark:text-surface-600"
                    aria-hidden="true"
                />
                <h4
                    class="mt-2.5 text-sm font-semibold text-surface-900 dark:text-surface-100"
                >
                    Tidak Ada Permission yang Cocok
                </h4>
                <p class="mt-1 text-xs text-surface-500 dark:text-surface-400">
                    Ubah kata kunci pencarian atau pilih kategori lain.
                </p>
                <button
                    type="button"
                    class="mt-3.5 inline-flex h-8 items-center rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                    @click="
                        matrixSearch = '';
                        matrixCategoryFilter = 'all';
                    "
                >
                    Reset Filter
                </button>
            </div>

            <div
                class="flex flex-wrap items-center gap-4 border-t border-surface-200/80 px-5 py-3 text-[11px] text-surface-500 dark:border-surface-800 dark:text-surface-400"
            >
                <span class="inline-flex items-center gap-1.5">
                    <span
                        class="grid h-4 w-4 place-items-center rounded border border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]"
                    >
                        <Check
                            class="h-2.5 w-2.5 stroke-[3]"
                            aria-hidden="true"
                        />
                    </span>
                    Permission aktif
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span
                        class="grid h-4 w-4 place-items-center rounded border border-surface-200/80 bg-surface-50 text-surface-400 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-500"
                    >
                        <Minus class="h-2.5 w-2.5" aria-hidden="true" />
                    </span>
                    Tidak diberikan
                </span>
            </div>
        </section>

        <!-- Sticky Unsaved Changes Bar -->
        <div
            v-if="
                viewMode === 'manage' &&
                selectedRole &&
                hasUnsavedChanges &&
                !isAdministratorSelected
            "
            class="fixed inset-x-0 bottom-4 z-40 mx-auto max-w-lg px-4"
        >
            <div
                class="flex items-center justify-between gap-3 rounded-xl border border-surface-200/90 bg-white/95 p-3.5 shadow-floating backdrop-blur-md dark:border-surface-700 dark:bg-[#11161C]/95"
            >
                <div class="min-w-0">
                    <p
                        class="truncate text-xs font-bold text-surface-900 dark:text-surface-100"
                    >
                        Perubahan Belum Disimpan
                    </p>
                    <p
                        class="truncate text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        Role: {{ roleLabel(currentRole) }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="ghost" size="sm" @click="resetChanges">
                        Batal
                    </Button>
                    <Button
                        variant="primary"
                        size="sm"
                        :loading="saving"
                        @click="openConfirmSave"
                    >
                        <Save class="h-3.5 w-3.5" aria-hidden="true" />
                        Simpan
                    </Button>
                </div>
            </div>
        </div>

        <!-- Save Confirmation Modal -->
        <Modal
            :open="confirmSaveModal"
            title="Konfirmasi Perubahan Hak Akses"
            size="sm"
            @close="confirmSaveModal = false"
        >
            <p
                class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Simpan perubahan permission untuk role
                <strong
                    class="font-semibold text-surface-900 dark:text-surface-100"
                    >{{ roleLabel(currentRole) }}</strong
                >?
            </p>
            <div
                class="mt-3 grid grid-cols-2 gap-2 rounded-lg border border-surface-200/80 bg-surface-50/70 p-3 text-xs dark:border-surface-800 dark:bg-[#0D1117]"
            >
                <div>
                    <p class="text-surface-500 dark:text-surface-400">
                        Sebelumnya
                    </p>
                    <p
                        class="mt-0.5 font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                    >
                        {{ originalPermissionNames.length }} permission
                    </p>
                </div>
                <div>
                    <p class="text-surface-500 dark:text-surface-400">
                        Setelah disimpan
                    </p>
                    <p
                        class="mt-0.5 font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                    >
                        {{ activePermissionCount }} permission
                    </p>
                </div>
            </div>
            <p class="mt-3 text-[11px] text-surface-500 dark:text-surface-400">
                Perubahan langsung berlaku untuk
                {{ currentRole?.users_count ?? 0 }} anggota dengan role ini.
            </p>

            <template #footer>
                <Button
                    variant="secondary"
                    size="sm"
                    @click="confirmSaveModal = false"
                >
                    Batal
                </Button>
                <Button
                    variant="primary"
                    size="sm"
                    :loading="saving"
                    @click="saveChanges"
                >
                    Ya, Simpan Perubahan
                </Button>
            </template>
        </Modal>

        <!-- Unsaved Role Switch Confirmation Modal -->
        <Modal
            :open="switchRoleModalOpen"
            title="Tinggalkan Perubahan?"
            size="sm"
            @close="
                switchRoleModalOpen = false;
                pendingRole = null;
            "
        >
            <p
                class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Anda memiliki perubahan permission yang belum disimpan untuk
                role
                <strong
                    class="font-semibold text-surface-900 dark:text-surface-100"
                    >{{ roleLabel(currentRole) }}</strong
                >. Beralih ke role lain akan membuang perubahan tersebut.
            </p>

            <template #footer>
                <Button
                    variant="secondary"
                    size="sm"
                    @click="
                        switchRoleModalOpen = false;
                        pendingRole = null;
                    "
                >
                    Tetap di Sini
                </Button>
                <Button
                    variant="destructive"
                    size="sm"
                    @click="confirmRoleSwitch"
                >
                    Buang & Pindah
                </Button>
            </template>
        </Modal>

        <!-- Unsaved Navigation Confirmation Modal -->
        <Modal
            :open="leaveModalOpen"
            title="Perubahan Belum Disimpan"
            size="sm"
            @close="
                leaveModalOpen = false;
                pendingNavigation = null;
            "
        >
            <p
                class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Anda akan meninggalkan halaman ini. Perubahan permission yang
                belum disimpan akan hilang jika Anda melanjutkan.
            </p>

            <template #footer>
                <Button
                    variant="secondary"
                    size="sm"
                    @click="
                        leaveModalOpen = false;
                        pendingNavigation = null;
                    "
                >
                    Tetap di Halaman
                </Button>
                <Button
                    variant="destructive"
                    size="sm"
                    @click="confirmLeaveNavigation"
                >
                    Buang & Tinggalkan
                </Button>
            </template>
        </Modal>
    </div>
</template>
