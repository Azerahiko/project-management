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
import tasksRoute from '@/routes/tasks';
import penugasanRoute from '@/routes/penugasan';
import projectsRoute from '@/routes/projects';
import AppLayout from '@/layouts/AppLayout.vue';
import { useTasks } from '@/composables/useTasks';
import { useToast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Modal from '@/components/ui/Modal.vue';
import Avatar from '@/components/ui/Avatar.vue';
import DeadlineBadge from '@/components/tasks/DeadlineBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    BadgeCheck,
    Calendar,
    CheckSquare,
    ChevronRight,
    CirclePlay,
    FileSearch,
    Flame,
    FolderKanban,
    Kanban,
    Layers,
    List,
    ListTodo,
    Minus,
    Plus,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    Trash2,
    User,
    X,
} from '@lucide/vue';
import type { Task, TaskFilters } from '@/types';

defineOptions({
    layout: AppLayout,
});

const props = defineProps<{ mode?: 'tasks' | 'penugasan' }>();

const isPenugasan = computed(() => props.mode === 'penugasan');

const { success } = useToast();

const page = usePage();
const initialSearch =
    new URL(page.url || '/tasks', 'http://localhost').searchParams
        .get('search')
        ?.trim() ?? '';

const search = ref(initialSearch);
let searchTimeout: ReturnType<typeof setTimeout>;

const viewMode = ref<'list' | 'board'>('list');

const filters = reactive<TaskFilters>({
    search: initialSearch,
    status: '',
    priority: '',
    assignee_id: '',
    project_id: '',
    sort_by: 'created_at',
    sort_direction: 'desc',
    page: 1,
    per_page: 15,
});

const {
    tasks: taskList,
    meta,
    loading,
    error,
    fetchTasks,
    deleteTask,
} = useTasks(filters);

const deleteModalOpen = ref(false);
const taskToDelete = ref<Task | null>(null);
const deletingTask = ref(false);

const priorityOptions = [
    { value: '', label: 'Semua Prioritas' },
    { value: 'low', label: 'Rendah' },
    { value: 'medium', label: 'Sedang' },
    { value: 'high', label: 'Tinggi' },
    { value: 'urgent', label: 'Mendesak' },
];

const sortValue = ref('created_at:desc');

const sortOptions = [
    { value: 'created_at:desc', label: 'Terbaru' },
    { value: 'due_date:asc', label: 'Tenggat Terdekat' },
    { value: 'title:asc', label: 'Judul A–Z' },
    { value: 'updated_at:desc', label: 'Terakhir Diperbarui' },
];

const statusTabs: FilterTabItem[] = [
    { value: '', label: 'Semua', icon: Layers, tone: 'teal' },
    { value: 'todo', label: 'Belum Mulai', icon: ListTodo, tone: 'neutral' },
    {
        value: 'in_progress',
        label: 'Sedang Proses',
        icon: CirclePlay,
        tone: 'teal',
    },
    { value: 'review', label: 'Peninjauan', icon: FileSearch, tone: 'gold' },
    { value: 'done', label: 'Selesai', icon: BadgeCheck, tone: 'teal' },
];

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        filters.status !== '' ||
        filters.priority !== '' ||
        sortValue.value !== 'created_at:desc',
);

// Grouping tasks for Summary Strip & Board View
const boardColumns = computed(() => [
    {
        status: 'todo',
        label: 'Belum Mulai',
        icon: ListTodo,
        iconClass: 'text-surface-500 dark:text-surface-400',
        topBarClass: 'bg-surface-400 dark:bg-surface-600',
        tasks: taskList.value.filter((t) => t.status === 'todo'),
    },
    {
        status: 'in_progress',
        label: 'Sedang Proses',
        icon: CirclePlay,
        iconClass: 'text-[#47A389]',
        topBarClass: 'bg-[#47A389]',
        tasks: taskList.value.filter((t) => t.status === 'in_progress'),
    },
    {
        status: 'review',
        label: 'Peninjauan',
        icon: FileSearch,
        iconClass: 'text-[#C98E00] dark:text-[#FFC107]',
        topBarClass: 'bg-[#FFC107]',
        tasks: taskList.value.filter((t) => t.status === 'review'),
    },
    {
        status: 'done',
        label: 'Selesai',
        icon: BadgeCheck,
        iconClass: 'text-[#2A6A58] dark:text-[#58B499]',
        topBarClass: 'bg-[#2A6A58] dark:bg-[#58B499]',
        tasks: taskList.value.filter((t) => t.status === 'done'),
    },
]);

function getStatusVisual(status: string): {
    label: string;
    icon: typeof ListTodo;
    frameClass: string;
} {
    if (status === 'done') {
        return {
            label: 'Selesai',
            icon: BadgeCheck,
            frameClass:
                'border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]',
        };
    }
    if (status === 'in_progress') {
        return {
            label: 'Sedang Proses',
            icon: CirclePlay,
            frameClass:
                'border-[#47A389]/35 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/35 dark:bg-[#47A389]/14 dark:text-[#58B499]',
        };
    }
    if (status === 'review') {
        return {
            label: 'Peninjauan',
            icon: FileSearch,
            frameClass:
                'border-[#FFC107]/45 bg-[#FFFDF2] text-[#9A6B00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]',
        };
    }
    return {
        label: 'Belum Mulai',
        icon: ListTodo,
        frameClass:
            'border-surface-200/90 bg-surface-50 text-surface-500 dark:border-surface-700/80 dark:bg-surface-800/70 dark:text-surface-300',
    };
}

function getPriorityMeta(priority: string | null): {
    label: string;
    icon: typeof Flame;
    iconClass: string;
    textClass: string;
} {
    if (priority === 'urgent') {
        return {
            label: 'Mendesak',
            icon: Flame,
            iconClass: 'text-[#C98E00] dark:text-[#FFC107]',
            textClass: 'font-bold text-surface-950 dark:text-white',
        };
    }
    if (priority === 'high') {
        return {
            label: 'Tinggi',
            icon: ArrowUp,
            iconClass: 'text-[#C98E00] dark:text-[#FFC107]',
            textClass: 'font-semibold text-surface-800 dark:text-surface-100',
        };
    }
    if (priority === 'medium') {
        return {
            label: 'Sedang',
            icon: Minus,
            iconClass: 'text-[#47A389]',
            textClass: 'font-medium text-surface-700 dark:text-surface-200',
        };
    }
    return {
        label: 'Rendah',
        icon: ArrowDown,
        iconClass: 'text-surface-400 dark:text-surface-500',
        textClass: 'font-medium text-surface-500 dark:text-surface-400',
    };
}

function getReviewMeta(reviewStatus: string): {
    label: string;
    icon: typeof ShieldCheck;
    class: string;
} {
    if (reviewStatus === 'approved') {
        return {
            label: 'Disetujui',
            icon: ShieldCheck,
            class: 'border-[#47A389]/35 bg-[#F4FBF8] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/12 dark:text-[#7AD4BA]',
        };
    }
    if (reviewStatus === 'revision') {
        return {
            label: 'Revisi',
            icon: RotateCcw,
            class: 'border-[#FFC107]/50 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/10 dark:text-[#FFD54F]',
        };
    }
    return {
        label: 'Ditolak',
        icon: AlertTriangle,
        class: 'border-[#FFC107]/55 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]',
    };
}

function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
    });
}

function toggleSummaryStatus(value: string): void {
    filters.status = filters.status === value ? '' : value;
    filters.page = 1;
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

function confirmDelete(task: Task): void {
    if (!isPenugasan.value) return;

    taskToDelete.value = task;
    deleteModalOpen.value = true;
}

async function executeDelete(): Promise<void> {
    if (!isPenugasan.value || !taskToDelete.value || deletingTask.value) return;

    deletingTask.value = true;
    try {
        const isLastItemOnPage = taskList.value.length === 1;
        const shouldGoBack = isLastItemOnPage && filters.page > 1;

        await deleteTask(taskToDelete.value.id);
        success('Tugas dihapus', 'Tugas telah berhasil dihapus.');
        deleteModalOpen.value = false;
        taskToDelete.value = null;

        if (shouldGoBack) {
            filters.page -= 1;
        } else {
            await fetchTasks();
        }
    } finally {
        deletingTask.value = false;
    }
}

onMounted(() => {
    fetchTasks();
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
        filters.assignee_id,
        filters.project_id,
        filters.sort_by,
        filters.sort_direction,
        filters.page,
    ],
    () => {
        fetchTasks();
    },
    { deep: true },
);
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5">
        <!-- ============================================================== -->
        <!-- 1. EXECUTIVE EDITORIAL PAGE HEADER                              -->
        <!-- ============================================================== -->
        <PageHeader
            :icon="CheckSquare"
            :eyebrow="
                isPenugasan ? 'Delegasi & Penugasan' : 'Ruang Kerja Tugas'
            "
            :title="isPenugasan ? 'Penugasan Tim' : 'Tugas Saya'"
            :description="
                isPenugasan
                    ? 'Buat, delegasikan, dan pantau perkembangan tugas tim secara terstruktur.'
                    : 'Kelola progres pengerjaan, prioritas, pelaksana, dan tenggat tugas Anda.'
            "
        >
            <template v-if="isPenugasan" #actions>
                <Link
                    :href="penugasanRoute.trashed.url()"
                    class="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-surface-300 hover:bg-surface-50 hover:text-surface-950 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-surface-700 dark:hover:bg-surface-800/70"
                >
                    <Trash2 class="h-3.5 w-3.5 text-surface-400" />
                    <span>Sampah</span>
                </Link>

                <Link
                    :href="penugasanRoute.create.url()"
                    class="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-98 dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.5]" />
                    <span>Penugasan Baru</span>
                </Link>
            </template>
        </PageHeader>

        <!-- ============================================================== -->
        <!-- 2. UNIFIED 4-STATUS SUMMARY STRIP (SINGLE ARCHITECTURAL PANEL)  -->
        <!-- ============================================================== -->
        <section
            class="grid grid-cols-2 divide-y divide-surface-200/80 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card sm:grid-cols-4 sm:divide-x sm:divide-y-0 dark:divide-surface-800 dark:border-surface-800 dark:bg-[#11161C]"
        >
            <button
                v-for="col in boardColumns"
                :key="`summary-${col.status}`"
                type="button"
                class="group relative flex flex-col justify-between p-4 text-left transition-colors hover:bg-surface-50/90 focus-visible:bg-surface-50 focus-visible:outline-hidden dark:hover:bg-surface-800/40 dark:focus-visible:bg-surface-800/50"
                :class="
                    filters.status === col.status
                        ? 'bg-surface-50/90 dark:bg-surface-800/45'
                        : ''
                "
                @click="toggleSummaryStatus(col.status)"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="truncate text-xs font-semibold text-surface-600 dark:text-surface-300"
                    >
                        {{ col.label }}
                    </span>
                    <component
                        :is="col.icon"
                        class="h-4 w-4 shrink-0 stroke-[2.1]"
                        :class="col.iconClass"
                    />
                </div>

                <div class="mt-2.5 flex items-baseline gap-1.5">
                    <span
                        class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums dark:text-white"
                    >
                        {{ col.tasks.length }}
                    </span>
                    <span class="text-[11px] font-medium text-surface-400">
                        tugas
                    </span>
                </div>

                <!-- Precision 2px bottom indicator when active -->
                <span
                    class="absolute inset-x-0 bottom-0 h-[2px] transition-opacity"
                    :class="[
                        col.topBarClass,
                        filters.status === col.status
                            ? 'opacity-100'
                            : 'opacity-0 group-hover:opacity-40',
                    ]"
                />
            </button>
        </section>

        <!-- ============================================================== -->
        <!-- 3. CLEAN WORKSPACE TOOLBAR (UNDERLINE TABS + FILTERS)           -->
        <!-- ============================================================== -->
        <section
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <!-- Top Row: Tactile Segmented Status Tabs + Result Counter -->
            <div
                class="flex flex-col justify-between gap-2.5 border-b border-surface-200/80 px-3.5 py-2.5 sm:flex-row sm:items-center dark:border-surface-800"
            >
                <FilterTabs
                    :model-value="filters.status"
                    :items="statusTabs"
                    aria-label="Filter status tugas"
                    @update:model-value="setStatus"
                />

                <div
                    v-if="!error && (taskList.length > 0 || loading)"
                    class="flex shrink-0 items-center gap-3 text-xs text-surface-500 dark:text-surface-400"
                >
                    <span
                        v-if="loading"
                        class="inline-flex items-center gap-1.5 font-medium text-[#35836C] dark:text-[#58B499]"
                    >
                        <RefreshCw class="h-3.5 w-3.5 animate-spin" />
                        <span>Memuat...</span>
                    </span>
                    <span class="font-mono text-[11px] tabular-nums">
                        <strong
                            class="font-semibold text-surface-900 dark:text-surface-100"
                        >
                            {{ taskList.length }}
                        </strong>
                        dari {{ meta.total }} tugas
                    </span>
                </div>
            </div>

            <!-- Bottom Row: Search, Priority, Sort, Segmented View Toggle -->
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
                        placeholder="Cari tugas berdasarkan judul atau deskripsi..."
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-surface-50/70 pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-surface-400 hover:bg-surface-100 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-white"
                        aria-label="Hapus pencarian"
                        @click="search = ''"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div
                    class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center"
                >
                    <div class="w-full sm:w-38">
                        <Select
                            v-model="filters.priority"
                            :options="priorityOptions"
                            size="sm"
                        />
                    </div>

                    <div class="w-full sm:w-44">
                        <Select
                            v-model="sortValue"
                            :options="sortOptions"
                            size="sm"
                        />
                    </div>

                    <!-- Refined Neutral Segmented Toggle -->
                    <div
                        class="col-span-2 inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 sm:col-span-1 dark:border-surface-800 dark:bg-[#0D1117]"
                    >
                        <button
                            type="button"
                            class="inline-flex h-full flex-1 items-center justify-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition-all sm:flex-initial"
                            :class="
                                viewMode === 'list'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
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
                        <button
                            type="button"
                            class="inline-flex h-full flex-1 items-center justify-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition-all sm:flex-initial"
                            :class="
                                viewMode === 'board'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="viewMode = 'board'"
                        >
                            <Kanban
                                class="h-3.5 w-3.5"
                                :class="
                                    viewMode === 'board' ? 'text-[#47A389]' : ''
                                "
                            />
                            <span>Papan</span>
                        </button>
                    </div>

                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="col-span-2 inline-flex h-9 items-center justify-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-[#2A6A58] transition hover:bg-surface-100 sm:col-span-1 dark:text-[#7AD4BA] dark:hover:bg-surface-800"
                        @click="resetFilters"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- ============================================================== -->
        <!-- 4. ERROR BANNER (CLEAN RESTRAINED BRAND ACCENT)                 -->
        <!-- ============================================================== -->
        <div
            v-if="error"
            class="flex flex-col items-start justify-between gap-3 rounded-xl border border-[#FFC107]/50 bg-[#FFFDF2] p-4 text-xs text-[#6E4A00] sm:flex-row sm:items-center dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
            role="alert"
        >
            <div class="flex items-center gap-2.5">
                <AlertTriangle
                    class="h-4 w-4 shrink-0 text-[#C98E00] dark:text-[#FFC107]"
                />
                <span class="font-medium">{{ error }}</span>
            </div>
            <button
                type="button"
                class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-surface-200 bg-white px-3 text-xs font-semibold text-surface-800 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100"
                @click="fetchTasks"
            >
                <RefreshCw class="h-3.5 w-3.5" />
                <span>Coba lagi</span>
            </button>
        </div>

        <!-- ============================================================== -->
        <!-- 5. LOADING SKELETON                                             -->
        <!-- ============================================================== -->
        <div
            v-if="loading && taskList.length === 0"
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            aria-hidden="true"
        >
            <div
                class="h-9 border-b border-surface-200/80 bg-surface-50/90 dark:border-surface-800 dark:bg-[#0D1117]/80"
            />
            <div class="divide-y divide-surface-100 dark:divide-surface-800/80">
                <div
                    v-for="n in 6"
                    :key="n"
                    class="flex animate-pulse items-center justify-between gap-4 px-5 py-3.5"
                >
                    <div class="flex flex-1 items-center gap-3">
                        <div
                            class="h-4 w-4 rounded bg-surface-200/80 dark:bg-surface-800"
                        />
                        <div
                            class="h-3.5 w-10 rounded bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-3.5 w-2/5 rounded bg-surface-200/80 dark:bg-surface-800"
                        />
                    </div>
                    <div class="hidden items-center gap-6 lg:flex">
                        <div
                            class="h-3.5 w-24 rounded bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-3.5 w-16 rounded bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-3.5 w-24 rounded bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- 6. CLEAN EXECUTIVE DATA TABLE LIST VIEW (LINEAR / STRIPE STYLE) -->
        <!-- ============================================================== -->
        <section
            v-else-if="viewMode === 'list' && taskList.length > 0"
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card transition-opacity dark:border-surface-800 dark:bg-[#11161C]"
            :class="loading ? 'opacity-65' : ''"
            :aria-busy="loading"
        >
            <!-- Clean Neutral Table Header (Desktop xl+) -->
            <div
                class="hidden grid-cols-[minmax(0,1fr)_168px_112px_156px_172px_68px] items-center gap-4 border-b border-surface-200/90 bg-surface-50/90 px-5 py-2.5 text-[11px] font-semibold tracking-wider text-surface-500 uppercase xl:grid dark:border-surface-800 dark:bg-[#0D1117]/80 dark:text-surface-400"
            >
                <span>Tugas</span>
                <span>Proyek</span>
                <span>Prioritas</span>
                <span>Pelaksana</span>
                <span>Tenggat</span>
                <span class="text-right">Aksi</span>
            </div>

            <!-- Rows -->
            <div class="divide-y divide-surface-100 dark:divide-surface-800/80">
                <article
                    v-for="task in taskList"
                    :key="task.id"
                    class="group flex flex-col gap-3 px-4 py-3.5 transition-colors hover:bg-surface-50/90 sm:px-5 xl:grid xl:grid-cols-[minmax(0,1fr)_168px_112px_156px_172px_68px] xl:items-center xl:gap-4 dark:hover:bg-surface-800/35"
                >
                    <!-- Col 1: Crisp Status Icon Tile + Mono ID + Title + Review + Description -->
                    <div class="flex min-w-0 items-start gap-3 xl:items-center">
                        <span
                            class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg border xl:mt-0"
                            :class="getStatusVisual(task.status).frameClass"
                            :title="getStatusVisual(task.status).label"
                        >
                            <component
                                :is="getStatusVisual(task.status).icon"
                                class="h-3.5 w-3.5 stroke-[2.1]"
                            />
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="shrink-0 font-mono text-xs font-medium text-surface-400 tabular-nums dark:text-surface-500"
                                >
                                    #{{ task.id }}
                                </span>
                                <Link
                                    :href="
                                        tasksRoute.show.url({ task: task.id })
                                    "
                                    class="truncate text-[13.5px] font-semibold text-surface-950 transition-colors group-hover:text-[#2A6A58] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                                >
                                    {{ task.title }}
                                </Link>
                                <span
                                    v-if="task.review_status"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        getReviewMeta(task.review_status).class
                                    "
                                >
                                    <component
                                        :is="
                                            getReviewMeta(task.review_status)
                                                .icon
                                        "
                                        class="h-3 w-3"
                                    />
                                    {{
                                        getReviewMeta(task.review_status).label
                                    }}
                                </span>
                            </div>

                            <p
                                v-if="task.description"
                                class="mt-0.5 line-clamp-1 text-xs text-surface-500 dark:text-surface-400"
                            >
                                {{ task.description }}
                            </p>
                        </div>
                    </div>

                    <!-- Responsive Metadata Grid (becomes xl:contents on desktop) -->
                    <div
                        class="grid grid-cols-1 gap-2.5 border-t border-surface-100 pt-2.5 pl-10 sm:grid-cols-2 xl:contents xl:border-0 xl:pt-0 xl:pl-0 dark:border-surface-800/70"
                    >
                        <!-- Col 2: Project (Icon + Crisp Name) -->
                        <div class="flex min-w-0 items-center gap-2">
                            <FolderKanban
                                class="h-3.5 w-3.5 shrink-0 text-[#47A389]"
                            />
                            <Link
                                v-if="task.project"
                                :href="
                                    projectsRoute.show.url({
                                        project: task.project.id,
                                    })
                                "
                                class="truncate text-xs font-medium text-surface-700 transition-colors hover:text-[#2A6A58] dark:text-surface-300 dark:hover:text-[#7AD4BA]"
                            >
                                {{ task.project.name }}
                            </Link>
                            <span
                                v-else
                                class="text-xs text-surface-400 dark:text-surface-500"
                            >
                                Tanpa proyek
                            </span>
                        </div>

                        <!-- Col 3: Priority (Pure Icon + Crisp Typographic Hierarchy — No Box/Pill) -->
                        <div class="flex items-center gap-1.5">
                            <component
                                :is="getPriorityMeta(task.priority).icon"
                                class="h-3.5 w-3.5 shrink-0 stroke-[2.2]"
                                :class="
                                    getPriorityMeta(task.priority).iconClass
                                "
                            />
                            <span
                                class="text-xs"
                                :class="
                                    getPriorityMeta(task.priority).textClass
                                "
                            >
                                {{ getPriorityMeta(task.priority).label }}
                            </span>
                        </div>

                        <!-- Col 4: Assignee Avatar + Name -->
                        <div class="flex min-w-0 items-center gap-2">
                            <template v-if="task.assignee">
                                <Avatar
                                    :initials="task.assignee.initials"
                                    :src="task.assignee.avatar"
                                    :alt="task.assignee.name"
                                    size="xs"
                                    class="shrink-0"
                                />
                                <span
                                    class="truncate text-xs font-medium text-surface-800 dark:text-surface-200"
                                    :title="task.assignee.name"
                                >
                                    {{ task.assignee.name }}
                                </span>
                            </template>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 text-xs text-surface-400 dark:text-surface-500"
                            >
                                <User class="h-3.5 w-3.5" />
                                <span>Belum diisi</span>
                            </span>
                        </div>

                        <!-- Col 5: Clean Deadline Indicator -->
                        <div class="flex items-center">
                            <DeadlineBadge
                                :due-date="task.due_date"
                                :status="task.status"
                                :is-overdue="task.is_overdue"
                                size="xs"
                            />
                        </div>

                        <!-- Col 6: Understated Crisp Icon Actions -->
                        <div
                            class="flex items-center justify-end gap-1 sm:col-span-2 xl:col-span-1"
                        >
                            <button
                                v-if="isPenugasan && task.can_delete"
                                type="button"
                                class="grid h-7.5 w-7.5 place-items-center rounded-lg text-surface-400 transition hover:bg-surface-100 hover:text-[#9A6B00] dark:hover:bg-surface-800 dark:hover:text-[#FFD54F]"
                                title="Hapus Tugas"
                                aria-label="Hapus Tugas"
                                @click.stop="confirmDelete(task)"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>

                            <Link
                                :href="tasksRoute.show.url({ task: task.id })"
                                class="grid h-7.5 w-7.5 place-items-center rounded-lg text-surface-400 transition hover:bg-surface-100 hover:text-[#2A6A58] dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
                                title="Detail Tugas"
                                aria-label="Detail Tugas"
                            >
                                <ChevronRight class="h-4 w-4" />
                            </Link>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <!-- ============================================================== -->
        <!-- 7. CLEAN EXECUTIVE 4-COLUMN KANBAN BOARD VIEW                   -->
        <!-- ============================================================== -->
        <section
            v-else-if="viewMode === 'board' && taskList.length > 0"
            class="grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-4"
            :class="loading ? 'opacity-65' : ''"
            :aria-busy="loading"
        >
            <div
                v-for="col in boardColumns"
                :key="col.status"
                class="overflow-hidden rounded-xl border border-surface-200/90 bg-surface-50/75 dark:border-surface-800 dark:bg-[#0D1117]/80"
            >
                <!-- Subtle 2px Top Status Accent Hairline -->
                <div class="h-[2px] w-full" :class="col.topBarClass" />

                <!-- Clean Neutral Column Header -->
                <div
                    class="flex items-center justify-between border-b border-surface-200/80 px-3.5 py-3 dark:border-surface-800"
                >
                    <div class="flex items-center gap-2">
                        <component
                            :is="col.icon"
                            class="h-4 w-4 shrink-0 stroke-[2.1]"
                            :class="col.iconClass"
                        />
                        <h2
                            class="text-xs font-bold tracking-wide text-surface-800 dark:text-surface-100"
                        >
                            {{ col.label }}
                        </h2>
                    </div>
                    <span
                        class="min-w-[22px] rounded-md border border-surface-200/90 bg-white px-1.5 py-0.5 text-center font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-300"
                    >
                        {{ col.tasks.length }}
                    </span>
                </div>

                <!-- Column Cards -->
                <div class="space-y-2.5 p-3">
                    <article
                        v-for="task in col.tasks"
                        :key="task.id"
                        class="group rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card transition-all duration-150 hover:-translate-y-0.5 hover:border-[#47A389]/55 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
                    >
                        <!-- Card Top: Mono ID + Icon Priority + Delete -->
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="font-mono text-[11px] font-medium text-surface-400 tabular-nums"
                            >
                                #{{ task.id }}
                            </span>

                            <div class="flex items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1 text-[11px]"
                                    :class="
                                        getPriorityMeta(task.priority).textClass
                                    "
                                >
                                    <component
                                        :is="
                                            getPriorityMeta(task.priority).icon
                                        "
                                        class="h-3 w-3 stroke-[2.2]"
                                        :class="
                                            getPriorityMeta(task.priority)
                                                .iconClass
                                        "
                                    />
                                    {{ getPriorityMeta(task.priority).label }}
                                </span>

                                <button
                                    v-if="isPenugasan && task.can_delete"
                                    type="button"
                                    class="grid h-6 w-6 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-[#9A6B00] dark:hover:bg-surface-800 dark:hover:text-[#FFD54F]"
                                    title="Hapus Tugas"
                                    aria-label="Hapus Tugas"
                                    @click.stop="confirmDelete(task)"
                                >
                                    <Trash2 class="h-3 w-3" />
                                </button>
                            </div>
                        </div>

                        <!-- Card Title & Description -->
                        <Link
                            :href="tasksRoute.show.url({ task: task.id })"
                            class="mt-2.5 line-clamp-2 block text-[13.5px] leading-snug font-semibold text-surface-950 transition-colors group-hover:text-[#2A6A58] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                        >
                            {{ task.title }}
                        </Link>

                        <p
                            v-if="task.description"
                            class="mt-1 line-clamp-2 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                        >
                            {{ task.description }}
                        </p>

                        <!-- Project + Review Status -->
                        <div
                            v-if="task.project || task.review_status"
                            class="mt-2.5 flex flex-wrap items-center justify-between gap-2"
                        >
                            <span
                                v-if="task.project"
                                class="inline-flex max-w-full items-center gap-1.5 truncate text-[11px] font-medium text-surface-600 dark:text-surface-400"
                            >
                                <FolderKanban
                                    class="h-3.5 w-3.5 shrink-0 text-[#47A389]"
                                />
                                <span class="truncate">{{
                                    task.project.name
                                }}</span>
                            </span>

                            <span
                                v-if="task.review_status"
                                class="inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                :class="getReviewMeta(task.review_status).class"
                            >
                                <component
                                    :is="getReviewMeta(task.review_status).icon"
                                    class="h-3 w-3"
                                />
                                {{ getReviewMeta(task.review_status).label }}
                            </span>
                        </div>

                        <!-- Card Footer: Assignee + Due Date -->
                        <div
                            class="mt-3 flex items-center justify-between gap-2 border-t border-surface-100 pt-2.5 dark:border-surface-800/80"
                        >
                            <div
                                v-if="task.assignee"
                                class="flex min-w-0 items-center gap-1.5"
                                :title="task.assignee.name"
                            >
                                <Avatar
                                    :initials="task.assignee.initials"
                                    :src="task.assignee.avatar"
                                    :alt="task.assignee.name"
                                    size="xs"
                                    class="shrink-0"
                                />
                                <span
                                    class="truncate text-[11px] font-medium text-surface-700 dark:text-surface-300"
                                >
                                    {{ task.assignee.name }}
                                </span>
                            </div>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 text-[11px] text-surface-400 dark:text-surface-500"
                            >
                                <User class="h-3 w-3" />
                                <span>Belum diisi</span>
                            </span>

                            <span
                                class="inline-flex shrink-0 items-center gap-1 font-mono text-[11px] font-medium text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                <Calendar class="h-3 w-3 text-surface-400" />
                                {{ formatDate(task.due_date) }}
                            </span>
                        </div>
                    </article>

                    <div
                        v-if="col.tasks.length === 0"
                        class="rounded-xl border border-dashed border-surface-200/90 bg-white/60 px-4 py-8 text-center text-xs text-surface-400 dark:border-surface-800 dark:bg-[#11161C]/50 dark:text-surface-500"
                    >
                        Belum ada tugas
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================== -->
        <!-- 8. EMPTY STATE                                                  -->
        <!-- ============================================================== -->
        <div
            v-else-if="!loading && !error"
            class="rounded-xl border border-dashed border-surface-300 bg-white px-6 py-16 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <span
                class="mx-auto grid h-12 w-12 place-items-center rounded-xl border border-surface-200/90 bg-surface-50 text-[#35836C] dark:border-surface-800 dark:bg-surface-900 dark:text-[#58B499]"
            >
                <CheckSquare class="h-6 w-6" />
            </span>
            <h2
                class="mt-4 text-base font-bold text-surface-950 dark:text-white"
            >
                {{
                    hasActiveFilters
                        ? 'Tugas tidak ditemukan'
                        : 'Belum ada tugas dibuat'
                }}
            </h2>
            <p
                class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-surface-500 dark:text-surface-400"
            >
                {{
                    hasActiveFilters
                        ? 'Sesuaikan kata kunci atau filter status untuk menemukan tugas yang Anda cari.'
                        : 'Buat tugas baru untuk mulai mengatur alur kerja dan delegasi tim.'
                }}
            </p>
            <div class="mt-5 flex items-center justify-center gap-2.5">
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-800 dark:bg-surface-900 dark:text-surface-200"
                    @click="resetFilters"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    <span>Reset Filter</span>
                </button>
                <Link
                    v-else-if="isPenugasan"
                    :href="penugasanRoute.create.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14]"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.5]" />
                    <span>Penugasan Baru</span>
                </Link>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- 9. PAGINATION                                                   -->
        <!-- ============================================================== -->
        <div v-if="meta.total > 0 && viewMode === 'list'" class="pt-1">
            <Pagination
                :current-page="meta.current_page"
                :last-page="meta.last_page"
                :from="meta.from"
                :to="meta.to"
                :total="meta.total"
                @change="handlePageChange"
            />
        </div>

        <!-- ============================================================== -->
        <!-- 10. DELETE CONFIRMATION MODAL                                   -->
        <!-- ============================================================== -->
        <Modal
            v-if="isPenugasan"
            :open="deleteModalOpen"
            title="Hapus Tugas"
            @close="deleteModalOpen = false"
        >
            <div class="space-y-3">
                <p class="text-xs text-surface-600 dark:text-surface-300">
                    Apakah Anda yakin ingin menghapus tugas
                    <strong class="font-bold text-surface-950 dark:text-white">
                        "{{ taskToDelete?.title }}" </strong
                    >? Tugas masih dapat dipulihkan dari halaman Sampah.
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
                        :loading="deletingTask"
                        @click="executeDelete"
                    >
                        Hapus
                    </Button>
                </div>
            </div>
        </Modal>
    </div>
</template>
