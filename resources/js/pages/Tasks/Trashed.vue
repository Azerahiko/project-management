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
import penugasanRoute from '@/routes/penugasan';
import projectsRoute from '@/routes/projects';
import AppLayout from '@/layouts/AppLayout.vue';
import { useTrashedTasks } from '@/composables/useTrashedTasks';
import { getIcon } from '@/components/sidebar/icons';
import { useToast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Modal from '@/components/ui/Modal.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import {
    BadgeCheck,
    CirclePlay,
    FileSearch,
    Layers,
    ListTodo,
    Trash2,
} from '@lucide/vue';
import type { Task, TaskFilters, Project } from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success, error: toastError } = useToast();

const props = defineProps<{
    project?: Project;
}>();

const search = ref('');
let searchTimeout: ReturnType<typeof setTimeout>;

const filters = reactive<TaskFilters>({
    search: '',
    status: '',
    priority: '',
    assignee_id: '',
    project_id: props.project ? String(props.project.id) : '',
    sort_by: 'deleted_at',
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
    restoreTask,
    forceDeleteTask,
} = useTrashedTasks(props.project?.id ?? null, filters);

const restoreModalOpen = ref(false);
const taskToRestore = ref<Task | null>(null);
const restoring = ref(false);

const deleteModalOpen = ref(false);
const deleting = ref(false);

const sortValue = ref('deleted_at:desc');

const sortOptions = [
    { value: 'deleted_at:desc', label: 'Terbaru Dihapus' },
    { value: 'deleted_at:asc', label: 'Terlama Dihapus' },
    { value: 'due_date:asc', label: 'Deadline Terdekat' },
    { value: 'title:asc', label: 'Nama A–Z' },
];

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        filters.status !== '' ||
        filters.priority !== '' ||
        sortValue.value !== 'deleted_at:desc',
);

const statusTabs: FilterTabItem[] = [
    { value: '', label: 'Semua', icon: Layers, tone: 'teal' },
    {
        value: 'todo',
        label: 'Belum Dimulai',
        icon: ListTodo,
        tone: 'neutral',
    },
    {
        value: 'in_progress',
        label: 'Sedang Dikerjakan',
        icon: CirclePlay,
        tone: 'teal',
    },
    { value: 'review', label: 'Review', icon: FileSearch, tone: 'gold' },
    { value: 'done', label: 'Selesai', icon: BadgeCheck, tone: 'teal' },
];

function getTaskStatusBadgeClass(status: string | null | undefined): string {
    if (status === 'done') {
        return 'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]';
    }
    if (status === 'in_progress') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
    }
    if (status === 'review') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function getTaskPriorityBadgeClass(
    priority: string | null | undefined,
): string {
    if (priority === 'urgent' || priority === 'critical') {
        return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/35 dark:bg-rose-500/12 dark:text-rose-300';
    }
    if (priority === 'high') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    if (priority === 'medium') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function resolveAvatar(
    person?: { avatar_url?: string | null; avatar?: string | null } | null,
): string | null {
    return person?.avatar_url ?? person?.avatar ?? null;
}

function formatRelativeTime(dateString: string | null): string {
    if (!dateString) return 'Baru saja';
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMins / 60);
    const diffDays = Math.floor(diffHours / 24);

    if (diffMins < 1) return 'Baru saja';
    if (diffMins < 60) return `${diffMins}m lalu`;
    if (diffHours < 24) return `${diffHours}j lalu`;
    if (diffDays === 1) return 'Kemarin';
    if (diffDays < 30) return `${diffDays} hari lalu`;
    return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
}

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function setStatus(value: string): void {
    filters.status = value;
    filters.page = 1;
}

function setSort(value: string): void {
    const [sortBy, direction] = value.split(':');
    filters.sort_by = sortBy;
    filters.sort_direction = direction as 'asc' | 'desc';
    filters.page = 1;
}

function resetFilters(): void {
    clearTimeout(searchTimeout);
    search.value = '';
    filters.search = '';
    filters.status = '';
    filters.priority = '';
    sortValue.value = 'deleted_at:desc';
    filters.page = 1;
}

function handlePageChange(pageNumber: number): void {
    filters.page = pageNumber;
}

function confirmRestore(task: Task): void {
    taskToRestore.value = task;
    restoreModalOpen.value = true;
}

function confirmForceDelete(task: Task): void {
    taskToRestore.value = task;
    deleteModalOpen.value = true;
}

async function executeRestore(): Promise<void> {
    if (!taskToRestore.value || restoring.value) {
        return;
    }

    restoring.value = true;

    try {
        await restoreTask(taskToRestore.value.id);

        success('Tugas dipulihkan', 'Tugas telah berhasil dipulihkan.');
        restoreModalOpen.value = false;
        taskToRestore.value = null;
        await fetchTasks();
    } catch {
        toastError(
            'Gagal memulihkan tugas',
            'Tugas gagal dipulihkan. Silakan coba lagi.',
        );
    } finally {
        restoring.value = false;
    }
}

async function executeForceDelete(): Promise<void> {
    if (!taskToRestore.value || deleting.value) {
        return;
    }

    deleting.value = true;

    try {
        await forceDeleteTask(taskToRestore.value.id);

        success(
            'Tugas dihapus permanen',
            'Tugas telah dihapus permanen dan tidak dapat dipulihkan.',
        );
        deleteModalOpen.value = false;
        taskToRestore.value = null;
        await fetchTasks();
    } catch {
        toastError(
            'Gagal menghapus tugas permanen',
            'Terjadi kesalahan saat menghapus tugas. Silakan coba lagi.',
        );
    } finally {
        deleting.value = false;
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
    <div class="mx-auto max-w-7xl space-y-6">
        <!-- Header -->
        <PageHeader
            eyebrow="TEMPAT SAMPAH TUGAS"
            title="Tugas yang Dihapus"
            :icon="Trash2"
            tone="gold"
            :back-href="
                project
                    ? projectsRoute.show.url({ project: project.id })
                    : penugasanRoute.index.url()
            "
            :back-label="project ? 'Kembali ke Proyek' : 'Kembali ke Penugasan'"
        >
            <template #description>
                <template v-if="project">
                    Kelola tugas yang dihapus dari proyek "{{ project.name }}".
                    Pulihkan atau biarkan mereka dihapus permanen.
                </template>
                <template v-else>
                    Kelola seluruh tugas yang dihapus di workspace. Pulihkan
                    atau hapus permanen.
                </template>
            </template>

            <template v-if="!loading" #actions>
                <span
                    class="inline-flex items-center gap-1.5 rounded-lg border border-[#FFC107]/40 bg-[#FFFDF2] px-3 py-1.5 font-mono text-xs font-semibold text-[#8A5D00] tabular-nums dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                >
                    <Trash2
                        class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFD54F]"
                    />
                    {{ meta.total }} tugas dihapus
                </span>
            </template>
        </PageHeader>

        <!-- Filters -->
        <section
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <!-- Top Row: Status Filter Tabs -->
            <div
                class="border-b border-surface-200/80 px-3.5 py-3 dark:border-surface-800"
            >
                <FilterTabs
                    :model-value="filters.status"
                    :items="statusTabs"
                    aria-label="Filter status tugas yang dihapus"
                    @update:model-value="setStatus"
                />
            </div>

            <!-- Bottom Row: Search, Priority, Sort, Reset -->
            <div class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center">
                <div class="relative min-w-0 flex-1">
                    <span
                        class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-surface-400 dark:text-surface-500"
                    >
                        <component :is="getIcon('Search')" class="h-4 w-4" />
                    </span>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari tugas yang dihapus..."
                        class="input !pl-10"
                    />
                </div>

                <div
                    class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:items-center"
                >
                    <Select
                        v-model="filters.priority"
                        :options="[
                            { value: '', label: 'Semua Prioritas' },
                            { value: 'low', label: 'Rendah' },
                            { value: 'medium', label: 'Sedang' },
                            { value: 'high', label: 'Tinggi' },
                            { value: 'urgent', label: 'Mendesak' },
                        ]"
                        class="w-full lg:w-44"
                    />
                    <Select
                        v-model="sortValue"
                        :options="sortOptions"
                        class="w-full lg:w-52"
                    />
                </div>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="self-start rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#2A6A58] transition-colors hover:bg-surface-100 lg:self-auto dark:text-[#7AD4BA] dark:hover:bg-surface-800"
                    @click="resetFilters"
                >
                    Reset
                </button>
            </div>
        </section>

        <!-- Error -->
        <div
            v-if="error"
            class="flex flex-col items-start gap-3 rounded-xl border border-rose-200 bg-rose-50/90 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-rose-500/30 dark:bg-rose-500/10"
            role="alert"
        >
            <div class="flex items-start gap-3">
                <span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-300"
                >
                    <component :is="getIcon('AlertTriangle')" class="h-4 w-4" />
                </span>
                <div>
                    <p
                        class="text-sm font-bold text-rose-800 dark:text-rose-200"
                    >
                        Gagal memuat daftar tugas
                    </p>
                    <p
                        class="mt-0.5 text-xs text-rose-700/90 dark:text-rose-300/90"
                    >
                        {{ error }}
                    </p>
                </div>
            </div>
            <Button variant="secondary" size="sm" @click="fetchTasks">
                <component :is="getIcon('RefreshCw')" class="h-3.5 w-3.5" />
                Coba lagi
            </Button>
        </div>

        <!-- Result summary -->
        <div
            v-if="!error && (taskList.length > 0 || loading)"
            class="flex items-center justify-between gap-2"
        >
            <p
                class="text-sm font-medium text-surface-600 tabular-nums dark:text-surface-300"
            >
                <template v-if="loading && taskList.length === 0">
                    Memuat daftar tugas...
                </template>
                <template v-else>
                    Menampilkan
                    <span
                        class="font-bold text-surface-950 dark:text-surface-50"
                    >
                        {{ taskList.length }}
                    </span>
                    dari
                    <span
                        class="font-bold text-surface-950 dark:text-surface-50"
                    >
                        {{ meta.total }}
                    </span>
                    tugas
                </template>
            </p>
            <span
                v-if="loading && taskList.length > 0"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#2A6A58] dark:text-[#7AD4BA]"
            >
                <span
                    class="h-3 w-3 animate-spin rounded-full border-2 border-[#47A389] border-t-transparent dark:border-[#7AD4BA] dark:border-t-transparent"
                />
                Memuat
            </span>
        </div>

        <!-- Skeleton (Matches vertical list layout to prevent layout shift) -->
        <div
            v-if="loading && taskList.length === 0"
            class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:divide-surface-800 dark:border-surface-800 dark:bg-[#11161C]"
            aria-hidden="true"
        >
            <div
                v-for="index in 5"
                :key="index"
                class="flex animate-pulse items-start justify-between gap-4 px-4 py-4 sm:px-5"
            >
                <div class="min-w-0 flex-1 space-y-2.5">
                    <div class="flex items-center gap-2">
                        <div
                            class="h-4 w-48 rounded-md bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-5 w-16 rounded-md bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-5 w-14 rounded-md bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                    <div
                        class="h-3 w-2/3 rounded-md bg-surface-100 dark:bg-surface-800"
                    />
                    <div class="flex gap-3">
                        <div
                            class="h-3 w-28 rounded-md bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-3 w-24 rounded-md bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </div>
                <div class="flex shrink-0 gap-2">
                    <div
                        class="h-9 w-9 rounded-lg bg-surface-100 dark:bg-surface-800"
                    />
                    <div
                        class="h-9 w-9 rounded-lg bg-surface-100 dark:bg-surface-800"
                    />
                </div>
            </div>
        </div>

        <!-- Task list -->
        <div
            v-else-if="taskList.length > 0"
            class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:divide-surface-800 dark:border-surface-800 dark:bg-[#11161C]"
            :class="loading ? 'opacity-60' : ''"
            :aria-busy="loading"
        >
            <article
                v-for="task in taskList"
                :key="task.id"
                class="px-4 py-4 transition-colors hover:bg-surface-50/70 sm:px-5 dark:hover:bg-surface-800/40"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3
                                class="font-semibold text-surface-950 dark:text-surface-50"
                            >
                                {{ task.title }}
                            </h3>

                            <span
                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                :class="getTaskStatusBadgeClass(task.status)"
                            >
                                {{ task.status_label }}
                            </span>

                            <span
                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                :class="
                                    getTaskPriorityBadgeClass(task.priority)
                                "
                            >
                                {{ task.priority_label }}
                            </span>

                            <span
                                class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-300"
                            >
                                Terhapus
                            </span>
                        </div>

                        <p
                            v-if="task.description"
                            class="mt-1.5 line-clamp-2 text-sm text-surface-600 dark:text-surface-400"
                        >
                            {{ task.description }}
                        </p>

                        <div
                            class="mt-2.5 flex flex-wrap items-center gap-3 text-xs text-surface-500 tabular-nums dark:text-surface-400"
                        >
                            <div class="flex items-center gap-1">
                                <component
                                    :is="getIcon('Calendar')"
                                    class="h-3.5 w-3.5"
                                />
                                <span
                                    >Dihapus:
                                    {{ formatDate(task.deleted_at) }}</span
                                >
                            </div>

                            <div
                                v-if="task.due_date"
                                class="flex items-center gap-1"
                            >
                                <component
                                    :is="getIcon('Clock')"
                                    class="h-3.5 w-3.5"
                                />
                                <span
                                    :class="
                                        task.due_date &&
                                        new Date(task.due_date).setHours(
                                            0,
                                            0,
                                            0,
                                            0,
                                        ) < new Date().setHours(0, 0, 0, 0) &&
                                        task.status !== 'done'
                                            ? 'font-semibold text-rose-600 dark:text-rose-400'
                                            : ''
                                    "
                                >
                                    Deadline: {{ formatDate(task.due_date) }}
                                </span>
                            </div>

                            <div
                                v-if="task.start_date"
                                class="flex items-center gap-1"
                            >
                                <component
                                    :is="getIcon('Play')"
                                    class="h-3.5 w-3.5"
                                />
                                <span
                                    >Mulai:
                                    {{ formatDate(task.start_date) }}</span
                                >
                            </div>

                            <div
                                v-if="task.assignee"
                                class="flex items-center gap-1"
                            >
                                <Avatar
                                    :initials="task.assignee.initials"
                                    :src="resolveAvatar(task.assignee)"
                                    :alt="task.assignee.name"
                                    size="xs"
                                />
                                <span>{{ task.assignee.name }}</span>
                            </div>

                            <div class="flex items-center gap-1">
                                <component
                                    :is="getIcon('User')"
                                    class="h-3.5 w-3.5"
                                />
                                <span>{{ task.creator?.name }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Restore & Permanent Delete Actions -->
                    <div
                        class="flex shrink-0 items-center gap-2 self-end sm:self-center"
                    >
                        <button
                            v-if="task.can_restore"
                            type="button"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#47A389]/40 bg-[#F2FAF7] px-3 text-xs font-semibold text-[#1D5E4C] shadow-2xs transition hover:border-[#47A389] hover:bg-[#EAF6F2] active:scale-98 dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/25"
                            @click="confirmRestore(task)"
                            :aria-label="`Pulihkan tugas ${task.title}`"
                            title="Pulihkan tugas"
                        >
                            <component
                                :is="getIcon('RotateCcw')"
                                class="h-3.5 w-3.5"
                            />
                            <span>Pulihkan</span>
                        </button>
                        <button
                            v-if="task.can_delete"
                            type="button"
                            class="grid h-9 w-9 place-items-center rounded-lg border border-rose-200 bg-rose-50/80 text-rose-600 shadow-2xs transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-700 active:scale-95 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-400 dark:hover:bg-rose-500/20 dark:hover:text-rose-300"
                            @click="confirmForceDelete(task)"
                            :aria-label="`Hapus permanen tugas ${task.title}`"
                            title="Hapus permanen tugas"
                        >
                            <component
                                :is="getIcon('Trash2')"
                                class="h-4 w-4"
                            />
                        </button>
                    </div>
                </div>
            </article>
        </div>

        <!-- Empty state -->
        <div
            v-else-if="!loading && !error"
            class="rounded-xl border border-dashed border-surface-300 bg-white px-6 py-16 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div
                class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl border border-[#FFC107]/40 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/25 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
            >
                <component :is="getIcon('Trash2')" class="h-6 w-6" />
            </div>
            <h2
                class="mt-4 text-lg font-bold text-surface-950 dark:text-surface-50"
            >
                {{
                    hasActiveFilters
                        ? 'Tugas tidak ditemukan'
                        : 'Tidak ada tugas yang dihapus'
                }}
            </h2>
            <p
                class="mx-auto mt-2 max-w-md text-sm leading-6 text-surface-500 dark:text-surface-400"
            >
                {{
                    hasActiveFilters
                        ? 'Coba ubah kata kunci atau filter yang dipilih untuk menemukan tugas yang dicari.'
                        : 'Tugas yang dihapus akan muncul di sini. Klik tombol pulihkan untuk mengembalikan tugas.'
                }}
            </p>
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="btn btn-secondary"
                    @click="resetFilters"
                >
                    <component :is="getIcon('RefreshCw')" class="h-4 w-4" />
                    Reset Filter
                </button>
                <Link
                    :href="
                        project
                            ? projectsRoute.show.url({ project: project.id })
                            : penugasanRoute.index.url()
                    "
                    class="btn btn-primary"
                >
                    <component :is="getIcon('ArrowLeft')" class="h-4 w-4" />
                    {{ project ? 'Kembali ke Proyek' : 'Kembali ke Penugasan' }}
                </Link>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="meta.total > 0"
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <Pagination
                :current-page="meta.current_page"
                :last-page="meta.last_page"
                :from="meta.from"
                :to="meta.to"
                :total="meta.total"
                @change="handlePageChange"
            />
        </div>
    </div>

    <!-- Restore Confirmation Modal -->
    <Modal
        :open="restoreModalOpen"
        title="Pulihkan Tugas"
        @close="restoreModalOpen = false"
    >
        <p class="text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin memulihkan tugas
            <strong class="text-surface-900 dark:text-surface-100">{{
                taskToRestore?.title
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Tugas akan kembali ke daftar tugas proyek beserta status dan
            assignee-nya.
        </p>

        <template #footer>
            <Button variant="secondary" @click="restoreModalOpen = false">
                Batal
            </Button>
            <Button
                variant="primary"
                @click="executeRestore"
                :loading="restoring"
            >
                <component :is="getIcon('RotateCcw')" class="h-4 w-4" />
                Pulihkan
            </Button>
        </template>
    </Modal>

    <!-- Permanent Delete Confirmation Modal -->
    <Modal
        :open="deleteModalOpen"
        title="Hapus Permanen Tugas"
        @close="deleteModalOpen = false"
    >
        <p class="text-sm text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus tugas ini secara permanen? Aksi
            ini
            <strong class="font-semibold text-rose-600 dark:text-rose-400"
                >tidak dapat dipulihkan</strong
            >.
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Tugas ini akan dihapus permanen dari database dan tidak bisa
            dikembalikan melalui antarmuka ini.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="deleting"
                @click="executeForceDelete"
            >
                <component :is="getIcon('Trash2')" class="h-4 w-4" />
                Hapus Permanen
            </Button>
        </template>
    </Modal>
</template>
