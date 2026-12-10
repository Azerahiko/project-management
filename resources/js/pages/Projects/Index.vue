<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { usePage, Link } from '@inertiajs/vue3';
import projectsRoute from '@/routes/projects';
import AppLayout from '@/layouts/AppLayout.vue';
import { useProjects } from '@/composables/useProjects';
import { useToast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Modal from '@/components/ui/Modal.vue';
import Dropdown from '@/components/ui/Dropdown.vue';
import Avatar from '@/components/ui/Avatar.vue';
import FrostedFolderCard from '@/components/ui/FrostedFolderCard.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import {
    Archive,
    BadgeCheck,
    FileText,
    FolderKanban,
    Layers,
    PauseCircle,
    Plus,
    Search,
    LayoutGrid,
    List,
    MoreHorizontal,
    FolderOpen,
    PlusCircle,
    Pencil,
    Trash2,
    Calendar,
    AlertTriangle,
    RefreshCw,
    RotateCcw,
} from '@lucide/vue';
import type { Project, ProjectFilters } from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success } = useToast();

const search = ref('');
let searchTimeout: ReturnType<typeof setTimeout>;

const viewMode = ref<'grid' | 'list'>('grid');

const filters = reactive<ProjectFilters>({
    search: '',
    status: '',
    priority: '',
    owner_id: '',
    sort_by: 'created_at',
    sort_direction: 'desc',
    page: 1,
    per_page: 15,
});

const {
    projects: projectList,
    meta,
    loading,
    error,
    fetchProjects,
    deleteProject,
} = useProjects(filters);

const deleteModalOpen = ref(false);
const projectToDelete = ref<Project | null>(null);
const deleting = ref(false);

const canCreate = computed(() =>
    Boolean(page.props.auth.user?.permissions.includes('projects.create')),
);

const canViewTrashed = computed(() =>
    Boolean(page.props.auth.user?.permissions.includes('projects.delete')),
);

const canCreateTask = computed(() => {
    const perms = page.props.auth.user?.permissions ?? [];
    return Boolean(
        perms.includes('tasks.view') ||
        perms.includes('tasks.create') ||
        perms.includes('projects.create') ||
        perms.includes('projects.update'),
    );
});

const priorityOptions = [
    { value: '', label: 'Semua Prioritas' },
    { value: 'low', label: 'Rendah' },
    { value: 'medium', label: 'Sedang' },
    { value: 'high', label: 'Tinggi' },
    { value: 'critical', label: 'Kritis' },
];

const sortValue = ref('created_at:desc');

const sortOptions = [
    { value: 'created_at:desc', label: 'Terbaru' },
    { value: 'name:asc', label: 'Nama A–Z' },
    { value: 'end_date:asc', label: 'Deadline Terdekat' },
    { value: 'start_date:desc', label: 'Mulai Terbaru' },
];

const statusTabs: FilterTabItem[] = [
    { value: '', label: 'Semua', icon: Layers, tone: 'teal' },
    { value: 'active', label: 'Aktif', icon: FolderOpen, tone: 'teal' },
    { value: 'draft', label: 'Draft', icon: FileText, tone: 'neutral' },
    { value: 'on_hold', label: 'Ditahan', icon: PauseCircle, tone: 'gold' },
    { value: 'completed', label: 'Selesai', icon: BadgeCheck, tone: 'teal' },
    { value: 'archived', label: 'Arsip', icon: Archive, tone: 'neutral' },
];

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        filters.status !== '' ||
        filters.priority !== '' ||
        sortValue.value !== 'created_at:desc',
);

const today = new Date();
today.setHours(0, 0, 0, 0);

function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function getDeadlineMeta(
    project: Project,
): { label: string; isOverdue: boolean } | null {
    if (
        !project.end_date ||
        project.status === 'completed' ||
        project.status === 'archived'
    ) {
        return null;
    }

    const end = new Date(project.end_date);
    end.setHours(0, 0, 0, 0);

    const diffDays = Math.round((end.getTime() - today.getTime()) / 86_400_000);

    if (diffDays < 0) {
        return { label: `Lewat ${Math.abs(diffDays)} hari`, isOverdue: true };
    }
    if (diffDays === 0) {
        return { label: 'Hari ini', isOverdue: true };
    }
    if (diffDays <= 7) {
        return { label: `${diffDays} hari lagi`, isOverdue: false };
    }
    return { label: formatDate(project.end_date), isOverdue: false };
}

function getProjectProgress(project: Project): number {
    const raw = (project as any).progress_percent;
    if (typeof raw === 'number') return raw;
    if (!project.tasks_count) return 0;
    return Math.round(
        (((project as any).completed_tasks_count || 0) / project.tasks_count) *
            100,
    );
}

function getPriorityBadgeClass(priority: string | null): string {
    if (priority === 'critical')
        return 'border-[#FFC107]/55 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFE082]';
    if (priority === 'high')
        return 'border-[#FFC107]/40 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/25 dark:bg-[#FFC107]/10 dark:text-[#FFD54F]';
    if (priority === 'medium')
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]';
    return 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400';
}

function getStatusBadgeClass(status: string | null): string {
    if (status === 'active')
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
    if (status === 'completed')
        return 'border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]';
    if (status === 'on_hold')
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    if (status === 'archived')
        return 'border-surface-200 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
    return 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400';
}

function canUpdateProject(project: Project): boolean {
    return Boolean(
        project.can_update &&
        page.props.auth.user?.permissions.includes('projects.update'),
    );
}

function canDeleteProject(project: Project): boolean {
    return Boolean(
        project.can_delete &&
        page.props.auth.user?.permissions.includes('projects.delete'),
    );
}

function setStatus(value: string): void {
    filters.status = value;
    filters.page = 1;
}

function resetFilters(): void {
    clearTimeout(searchTimeout);
    search.value = '';
    filters.search = '';
    filters.status = '';
    filters.priority = '';
    sortValue.value = 'created_at:desc';
    filters.page = 1;
}

function handlePageChange(pageNumber: number): void {
    filters.page = pageNumber;
}

function confirmDelete(project: Project): void {
    projectToDelete.value = project;
    deleteModalOpen.value = true;
}

async function executeDelete(): Promise<void> {
    if (!projectToDelete.value || deleting.value) return;

    deleting.value = true;
    try {
        const isLastItemOnPage = projectList.value.length === 1;
        const shouldGoBack = isLastItemOnPage && filters.page > 1;

        await deleteProject(projectToDelete.value.id);
        success('Proyek dihapus', 'Proyek telah berhasil dihapus.');
        deleteModalOpen.value = false;
        projectToDelete.value = null;

        if (shouldGoBack) {
            filters.page -= 1;
        } else {
            await fetchProjects();
        }
    } finally {
        deleting.value = false;
    }
}

onMounted(() => {
    fetchProjects();
});

onBeforeUnmount(() => {
    clearTimeout(searchTimeout);
});

watch(search, (value) => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        filters.search = value.trim();
        filters.page = 1;
    }, 300);
});

watch(sortValue, (value) => {
    const [sortBy, direction] = value.split(':');
    filters.sort_by = sortBy;
    filters.sort_direction = direction as 'asc' | 'desc';
    filters.page = 1;
});

watch(
    () => [
        filters.search,
        filters.status,
        filters.priority,
        filters.owner_id,
        filters.sort_by,
        filters.sort_direction,
        filters.page,
    ],
    () => {
        fetchProjects();
    },
    { deep: true },
);
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-6">
        <!-- Header -->
        <PageHeader
            :icon="FolderKanban"
            eyebrow="Portofolio Proyek"
            title="Proyek Tim"
            description="Kelola inisiatif strategis, pantau progres pencapaian, dan alokasikan anggota tim secara terstruktur."
        >
            <template #actions>
                <Link
                    v-if="canViewTrashed"
                    href="/projects/trashed"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200 bg-white px-3 text-xs font-semibold text-surface-700 shadow-2xs transition hover:bg-surface-50 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300 dark:hover:bg-surface-800"
                >
                    <Trash2 class="h-3.5 w-3.5 text-surface-400" />
                    <span>Sampah</span>
                </Link>

                <Link
                    v-if="canCreate"
                    :href="projectsRoute.create.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-98 dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.5]" />
                    <span>Tambah Proyek</span>
                </Link>
            </template>
        </PageHeader>

        <!-- Filter & View Toolbar (Tactile Architectural Segmented Icon Tabs) -->
        <div
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <!-- Top Row: Segmented Status Tabs + Result Counter -->
            <div
                class="flex flex-col justify-between gap-2.5 border-b border-surface-200/80 px-3.5 py-2.5 sm:flex-row sm:items-center dark:border-surface-800"
            >
                <FilterTabs
                    :model-value="filters.status"
                    :items="statusTabs"
                    aria-label="Filter status proyek"
                    @update:model-value="setStatus"
                />

                <div
                    v-if="!error && (projectList.length > 0 || loading)"
                    class="flex shrink-0 items-center gap-3 text-xs text-surface-500 dark:text-surface-400"
                >
                    <span
                        v-if="loading"
                        class="inline-flex items-center gap-1.5 font-medium text-[#35836C] dark:text-[#58B499]"
                    >
                        <RefreshCw class="h-3.5 w-3.5 animate-spin" />
                        <span>Memperbarui...</span>
                    </span>
                    <span class="font-mono text-[11px] tabular-nums">
                        <strong
                            class="font-semibold text-surface-900 dark:text-surface-100"
                        >
                            {{ projectList.length }}
                        </strong>
                        dari {{ meta.total }} proyek
                    </span>
                </div>
            </div>

            <!-- Bottom Row: Search, Priority, Sort, View Switcher -->
            <div
                class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="relative w-full lg:max-w-md lg:flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                    />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari berdasarkan nama atau deskripsi proyek..."
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-surface-50/70 pr-4 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-36">
                        <Select
                            v-model="filters.priority"
                            :options="priorityOptions"
                            size="sm"
                        />
                    </div>

                    <div class="w-40">
                        <Select
                            v-model="sortValue"
                            :options="sortOptions"
                            size="sm"
                        />
                    </div>

                    <!-- Segmented View Switcher (Folder Grid vs List) -->
                    <div
                        class="inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                    >
                        <button
                            type="button"
                            class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition-all"
                            :class="
                                viewMode === 'grid'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            title="Tampilan Folder Grid"
                            @click="viewMode = 'grid'"
                        >
                            <LayoutGrid
                                class="h-3.5 w-3.5"
                                :class="
                                    viewMode === 'grid' ? 'text-[#47A389]' : ''
                                "
                            />
                            <span>Folder</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition-all"
                            :class="
                                viewMode === 'list'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            title="Tampilan Tabel Daftar"
                            @click="viewMode = 'list'"
                        >
                            <List
                                class="h-3.5 w-3.5"
                                :class="
                                    viewMode === 'list' ? 'text-[#47A389]' : ''
                                "
                            />
                            <span>Daftar</span>
                        </button>
                    </div>

                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-[#2A6A58] transition hover:bg-surface-100 dark:text-[#7AD4BA] dark:hover:bg-surface-800"
                        @click="resetFilters"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Error Alert (Brand Gold — No Red) -->
        <div
            v-if="error"
            class="flex items-center justify-between rounded-xl border border-[#FFC107]/50 bg-[#FFFDF2] p-4 text-xs text-[#6E4A00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
        >
            <div class="flex items-center gap-2">
                <AlertTriangle
                    class="h-4 w-4 text-[#C98E00] dark:text-[#FFC107]"
                />
                <span>{{ error }}</span>
            </div>
            <button
                type="button"
                class="rounded-lg border border-surface-200 bg-white px-2.5 py-1 text-xs font-semibold text-surface-800 shadow-2xs dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100"
                @click="fetchProjects"
            >
                Coba lagi
            </button>
        </div>

        <!-- GRID VIEW (Sculpted Frosted Folder Cards) -->
        <div
            v-if="viewMode === 'grid' && projectList.length > 0"
            class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3"
        >
            <article
                v-for="(project, idx) in projectList"
                :key="project.id"
                class="relative focus-within:z-30 hover:z-20"
            >
                <FrostedFolderCard
                    :variant="
                        project.status === 'completed' ||
                        project.status === 'archived'
                            ? 'archive'
                            : 'files'
                    "
                    :tone-index="idx"
                    min-height-class="min-h-[282px]"
                >
                    <!-- Tucked Sheet Preview -->
                    <template #sheet>
                        <div
                            class="flex items-center justify-between gap-2 text-[10px]"
                        >
                            <span
                                class="truncate font-semibold text-surface-500 dark:text-surface-400"
                            >
                                {{
                                    (project as any).completed_tasks_count ?? 0
                                }}/{{ project.tasks_count ?? 0 }} tugas
                            </span>
                            <span
                                class="shrink-0 font-mono font-bold text-[#2A6A58] tabular-nums dark:text-[#7AD4BA]"
                            >
                                {{ getProjectProgress(project) }}%
                            </span>
                        </div>
                        <div class="mt-1.5 space-y-1">
                            <span
                                class="block h-1 w-4/5 rounded-full bg-surface-200/80 dark:bg-surface-700"
                            />
                            <span
                                class="block h-1 w-2/3 rounded-full bg-surface-100 dark:bg-surface-800"
                            />
                        </div>
                    </template>

                    <!-- Left Curved Folder Tab Label -->
                    <template #tab>
                        <span
                            class="inline-flex items-center gap-1.5 truncate text-[11px] font-bold tracking-tight text-surface-800 dark:text-surface-100"
                        >
                            <span
                                class="h-1.5 w-1.5 shrink-0 rounded-[2px]"
                                :class="
                                    project.status === 'on_hold'
                                        ? 'bg-[#FFC107]'
                                        : project.status === 'archived' ||
                                            project.status === 'draft'
                                          ? 'bg-surface-400'
                                          : 'bg-[#47A389]'
                                "
                            />
                            <span class="truncate">{{
                                project.status_label
                            }}</span>
                        </span>
                    </template>

                    <!-- Top Right Priority Tag -->
                    <template #top-right>
                        <span
                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                            :class="getPriorityBadgeClass(project.priority)"
                        >
                            {{ project.priority_label }}
                        </span>
                    </template>

                    <!-- Main Pocket Body -->
                    <div>
                        <Link
                            :href="
                                projectsRoute.show.url({ project: project.id })
                            "
                            class="line-clamp-1 block text-[15px] font-bold tracking-tight text-surface-950 transition-colors hover:text-[#2A6A58] dark:text-white dark:hover:text-[#7AD4BA]"
                        >
                            {{ project.name }}
                        </Link>
                        <p
                            class="mt-1 line-clamp-2 min-h-[2.3rem] text-xs leading-relaxed text-surface-600 dark:text-surface-300"
                        >
                            {{
                                project.description ||
                                'Tidak ada ringkasan deskripsi untuk proyek ini.'
                            }}
                        </p>

                        <!-- Progress Bar -->
                        <div class="mt-3.5 space-y-1.5">
                            <div
                                class="flex items-center justify-between text-[10.5px] text-surface-500 dark:text-surface-400"
                            >
                                <span>Progres Tugas</span>
                                <span
                                    class="font-mono font-bold text-surface-900 tabular-nums dark:text-surface-100"
                                >
                                    {{ getProjectProgress(project) }}%
                                </span>
                            </div>
                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-surface-900/10 dark:bg-white/10"
                            >
                                <div
                                    class="h-full rounded-full bg-[#47A389] transition-all duration-300"
                                    :style="{
                                        width: `${getProjectProgress(project)}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Footer Left: Avatars + Deadline -->
                    <template #footer-left>
                        <div class="flex items-center gap-2.5">
                            <div
                                class="flex shrink-0 items-center -space-x-1.5"
                            >
                                <template
                                    v-if="
                                        project.members &&
                                        project.members.length > 0
                                    "
                                >
                                    <div
                                        v-for="developer in project.members.slice(
                                            0,
                                            3,
                                        )"
                                        :key="developer.id"
                                        class="relative inline-block rounded-full ring-2 ring-white dark:ring-[#0D1319]"
                                        :title="developer.user?.name"
                                    >
                                        <Avatar
                                            :initials="developer.user?.initials"
                                            :src="developer.user?.avatar"
                                            :alt="developer.user?.name"
                                            size="xs"
                                        />
                                    </div>
                                    <span
                                        v-if="project.members.length > 3"
                                        class="pl-2 font-mono text-[10px] font-semibold text-surface-500 dark:text-surface-400"
                                    >
                                        +{{ project.members.length - 3 }}
                                    </span>
                                </template>
                                <div
                                    v-else-if="project.owner"
                                    class="relative inline-block rounded-full ring-2 ring-white dark:ring-[#0D1319]"
                                    :title="project.owner.name"
                                >
                                    <Avatar
                                        :initials="project.owner.initials"
                                        :src="project.owner.avatar"
                                        :alt="project.owner.name"
                                        size="xs"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="getDeadlineMeta(project)"
                                class="flex min-w-0 items-center gap-1 text-[10.5px]"
                            >
                                <Calendar
                                    class="h-3 w-3 shrink-0"
                                    :class="
                                        getDeadlineMeta(project)!.isOverdue
                                            ? 'text-[#C98E00] dark:text-[#FFC107]'
                                            : 'text-surface-400'
                                    "
                                />
                                <span
                                    class="truncate"
                                    :class="
                                        getDeadlineMeta(project)!.isOverdue
                                            ? 'font-bold text-[#8A5D00] dark:text-[#FFD54F]'
                                            : 'font-medium text-surface-500 dark:text-surface-400'
                                    "
                                >
                                    {{ getDeadlineMeta(project)!.label }}
                                </span>
                            </div>
                        </div>
                    </template>

                    <!-- Footer Right: Sculpted Action Dropdown Tile (Unclipped Layer) -->
                    <template #footer-right>
                        <Dropdown align="right" bare>
                            <template #trigger="{ open }">
                                <button
                                    type="button"
                                    class="grid h-8.5 w-8.5 place-items-center rounded-xl bg-[#122620] text-white shadow-xs transition hover:bg-[#47A389] dark:bg-white/12 dark:text-white dark:hover:bg-[#47A389] dark:hover:text-[#071A14]"
                                    :aria-expanded="open"
                                    title="Menu Proyek"
                                    aria-label="Menu Proyek"
                                >
                                    <MoreHorizontal class="h-4 w-4" />
                                </button>
                            </template>
                            <div class="w-48 py-1">
                                <Link
                                    :href="
                                        projectsRoute.show.url({
                                            project: project.id,
                                        })
                                    "
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-xs text-surface-700 hover:bg-surface-100 dark:text-surface-300 dark:hover:bg-surface-800"
                                >
                                    <FolderOpen
                                        class="h-3.5 w-3.5 text-[#35836C] dark:text-[#58B499]"
                                    />
                                    <span>Buka Proyek</span>
                                </Link>
                                <Link
                                    v-if="canCreateTask"
                                    :href="`/penugasan/create?project_id=${project.id}`"
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-xs text-surface-700 hover:bg-surface-100 dark:text-surface-300 dark:hover:bg-surface-800"
                                >
                                    <PlusCircle
                                        class="h-3.5 w-3.5 text-[#47A389]"
                                    />
                                    <span>Tambah Tugas</span>
                                </Link>
                                <Link
                                    v-if="canUpdateProject(project)"
                                    :href="
                                        projectsRoute.edit.url({
                                            project: project.id,
                                        })
                                    "
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-xs text-surface-700 hover:bg-surface-100 dark:text-surface-300 dark:hover:bg-surface-800"
                                >
                                    <Pencil
                                        class="h-3.5 w-3.5 text-surface-500"
                                    />
                                    <span>Edit</span>
                                </Link>
                                <div
                                    class="my-1 border-t border-surface-100 dark:border-surface-800"
                                />
                                <button
                                    v-if="canDeleteProject(project)"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-xs text-surface-700 hover:bg-[#FFFDF2] hover:text-[#7A5200] dark:text-surface-300 dark:hover:bg-[#FFC107]/12 dark:hover:text-[#FFD54F]"
                                    @click="confirmDelete(project)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </Dropdown>
                    </template>
                </FrostedFolderCard>
            </article>
        </div>

        <!-- LIST / TABLE VIEW (Linear High-Density Mode) -->
        <div
            v-else-if="viewMode === 'list' && projectList.length > 0"
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-surface-100 bg-surface-50/70 text-[10px] tracking-wider text-surface-500 uppercase dark:border-surface-800 dark:bg-surface-900/80 dark:text-surface-400"
                    >
                        <tr>
                            <th class="py-3 pr-3 pl-4 font-semibold">
                                Nama Proyek
                            </th>
                            <th class="px-3 py-3 font-semibold">Status</th>
                            <th class="px-3 py-3 font-semibold">Prioritas</th>
                            <th class="px-3 py-3 font-semibold">Progres</th>
                            <th class="px-3 py-3 font-semibold">Tim</th>
                            <th class="px-3 py-3 font-semibold">Tenggat</th>
                            <th class="py-3 pr-4 pl-3 text-right font-semibold">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        class="divide-y divide-surface-100 dark:divide-surface-800/60"
                    >
                        <tr
                            v-for="project in projectList"
                            :key="project.id"
                            class="group transition-colors hover:bg-surface-50/80 dark:hover:bg-surface-800/40"
                        >
                            <td class="py-3 pr-3 pl-4">
                                <Link
                                    :href="
                                        projectsRoute.show.url({
                                            project: project.id,
                                        })
                                    "
                                    class="block font-semibold text-surface-900 transition-colors hover:text-primary-600 dark:text-surface-100 dark:hover:text-primary-400"
                                >
                                    {{ project.name }}
                                </Link>
                                <span
                                    class="line-clamp-1 text-[11px] text-surface-400"
                                >
                                    {{
                                        project.description ||
                                        'Tidak ada deskripsi'
                                    }}
                                </span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="getStatusBadgeClass(project.status)"
                                >
                                    {{ project.status_label }}
                                </span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        getPriorityBadgeClass(project.priority)
                                    "
                                >
                                    {{ project.priority_label }}
                                </span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="h-1.5 w-16 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                    >
                                        <div
                                            class="h-full bg-[#47A389]"
                                            :style="{
                                                width: `${getProjectProgress(project)}%`,
                                            }"
                                        />
                                    </div>
                                    <span
                                        class="font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:text-surface-300"
                                    >
                                        {{ getProjectProgress(project) }}%
                                    </span>
                                </div>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="flex items-center -space-x-1.5">
                                    <template
                                        v-if="
                                            project.members &&
                                            project.members.length > 0
                                        "
                                    >
                                        <div
                                            v-for="developer in project.members.slice(
                                                0,
                                                3,
                                            )"
                                            :key="developer.id"
                                            class="relative inline-block rounded-full ring-1 ring-white dark:ring-surface-900"
                                            :title="developer.user?.name"
                                        >
                                            <Avatar
                                                :initials="
                                                    developer.user?.initials
                                                "
                                                :src="developer.user?.avatar"
                                                :alt="developer.user?.name"
                                                size="sm"
                                            />
                                        </div>
                                    </template>
                                </div>
                            </td>
                            <td
                                class="px-3 py-3 whitespace-nowrap text-surface-500"
                            >
                                {{ formatDate(project.end_date) }}
                            </td>
                            <td
                                class="py-3 pr-4 pl-3 text-right whitespace-nowrap"
                            >
                                <Link
                                    :href="
                                        projectsRoute.show.url({
                                            project: project.id,
                                        })
                                    "
                                    class="inline-flex items-center gap-1 text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400"
                                >
                                    <span>Buka</span>
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-else-if="!loading && !error"
            class="rounded-xl border border-dashed border-surface-300 bg-white px-6 py-16 text-center dark:border-surface-700 dark:bg-[#11161C]/60"
        >
            <FolderKanban class="mx-auto h-10 w-10 text-surface-400" />
            <h2
                class="mt-3 text-base font-bold text-surface-900 dark:text-surface-100"
            >
                {{
                    hasActiveFilters
                        ? 'Proyek tidak ditemukan'
                        : 'Belum ada proyek dibuat'
                }}
            </h2>
            <p class="mx-auto mt-1 max-w-sm text-xs text-surface-500">
                {{
                    hasActiveFilters
                        ? 'Coba ubah filter pencarian untuk menemukan proyek yang dicari.'
                        : 'Buat proyek pertama Anda untuk mulai mengelola alur kerja tim.'
                }}
            </p>
            <button
                v-if="hasActiveFilters"
                type="button"
                class="mt-4 rounded-lg bg-surface-100 px-3 py-1.5 text-xs font-semibold text-surface-700 dark:bg-surface-800 dark:text-surface-300"
                @click="resetFilters"
            >
                Reset Filter
            </button>
        </div>

        <!-- Pagination -->
        <div v-if="meta.total > 0" class="pt-2">
            <Pagination
                :current-page="meta.current_page"
                :last-page="meta.last_page"
                :from="meta.from"
                :to="meta.to"
                :total="meta.total"
                @change="handlePageChange"
            />
        </div>

        <!-- Delete confirmation modal -->
        <Modal
            :open="deleteModalOpen"
            title="Hapus Proyek"
            @close="deleteModalOpen = false"
        >
            <div class="space-y-3">
                <p class="text-xs text-surface-600 dark:text-surface-300">
                    Apakah Anda yakin ingin menghapus proyek
                    <strong class="font-bold text-surface-900 dark:text-white">
                        "{{ projectToDelete?.name }}" </strong
                    >? Data proyek ini akan dipindahkan ke tempat sampah.
                </p>
                <div class="flex justify-end gap-2 pt-3">
                    <Button
                        variant="secondary"
                        size="sm"
                        @click="deleteModalOpen = false"
                    >
                        Batal
                    </Button>
                    <Button
                        variant="destructive"
                        size="sm"
                        :loading="deleting"
                        @click="executeDelete"
                    >
                        Hapus Proyek
                    </Button>
                </div>
            </div>
        </Modal>
    </div>
</template>
