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
import { getIcon } from '@/components/sidebar/icons';
import { useToast } from '@/composables/useToast';
import { useHttp } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Modal from '@/components/ui/Modal.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { Trash2 } from '@lucide/vue';
import type { Project, ProjectFilters } from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success, error: toastError } = useToast();

const search = ref('');
let searchTimeout: ReturnType<typeof setTimeout>;

const filters = reactive<ProjectFilters>({
    search: '',
    status: '',
    priority: '',
    owner_id: '',
    sort_by: 'deleted_at',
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
} = useProjects(filters, true);

const restoreModalOpen = ref(false);
const projectToRestore = ref<Project | null>(null);
const restoring = ref(false);

const canRestore = computed(() =>
    Boolean(page.props.auth.user?.permissions.includes('projects.delete')),
);

const sortValue = ref('deleted_at:desc');

const sortOptions = [
    { value: 'deleted_at:desc', label: 'Terbaru Dihapus' },
    { value: 'deleted_at:asc', label: 'Terlama Dihapus' },
    { value: 'name:asc', label: 'Nama A–Z' },
];

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        filters.status !== '' ||
        filters.priority !== '' ||
        sortValue.value !== 'deleted_at:desc',
);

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

function getPriorityBadgeClass(priority: string | null | undefined): string {
    if (priority === 'critical') {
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

function canUpdateProject(project: Project): boolean {
    return Boolean(
        project.can_update &&
        page.props.auth.user?.permissions.includes('projects.delete'),
    );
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

function confirmRestore(project: Project): void {
    projectToRestore.value = project;
    restoreModalOpen.value = true;
}

async function executeRestore(): Promise<void> {
    if (!projectToRestore.value || restoring.value) {
        return;
    }

    restoring.value = true;

    try {
        const { post } = useHttp();
        await post(`/api/projects/${projectToRestore.value.id}/restore`);

        success('Proyek dipulihkan', 'Proyek telah berhasil dipulihkan.');
        restoreModalOpen.value = false;
        projectToRestore.value = null;
        await fetchProjects();
    } catch {
        toastError(
            'Gagal memulihkan proyek',
            'Proyek gagal dipulihkan. Silakan coba lagi.',
        );
    } finally {
        restoring.value = false;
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
            eyebrow="TEMPAT SAMPAH PROYEK"
            title="Proyek yang Dihapus"
            description="Kelola proyek yang dihapus secara tidak sengaja. Pulihkan atau biarkan mereka dihapus permanen."
            :icon="Trash2"
            tone="gold"
            :back-href="projectsRoute.index.url()"
            back-label="Kembali ke Proyek"
        >
            <template v-if="!loading" #actions>
                <span
                    class="inline-flex items-center gap-1.5 rounded-lg border border-[#FFC107]/40 bg-[#FFFDF2] px-3 py-1.5 font-mono text-xs font-semibold text-[#8A5D00] tabular-nums dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                >
                    <Trash2
                        class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFD54F]"
                    />
                    {{ meta.total }} proyek dihapus
                </span>
            </template>
        </PageHeader>

        <!-- Filters -->
        <section
            class="rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card sm:p-4 dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
                <div class="relative min-w-0 flex-1">
                    <span
                        class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-surface-400 dark:text-surface-500"
                    >
                        <component :is="getIcon('Search')" class="h-4 w-4" />
                    </span>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari proyek yang dihapus..."
                        class="input !pl-10"
                    />
                </div>

                <div
                    class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:items-center"
                >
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
                        Gagal memuat daftar proyek
                    </p>
                    <p
                        class="mt-0.5 text-xs text-rose-700/90 dark:text-rose-300/90"
                    >
                        {{ error }}
                    </p>
                </div>
            </div>
            <Button variant="secondary" size="sm" @click="fetchProjects">
                <component :is="getIcon('RefreshCw')" class="h-3.5 w-3.5" />
                Coba lagi
            </Button>
        </div>

        <!-- Result summary -->
        <div
            v-if="!error && (projectList.length > 0 || loading)"
            class="flex items-center justify-between gap-2"
        >
            <p
                class="text-sm font-medium text-surface-600 tabular-nums dark:text-surface-300"
            >
                <template v-if="loading && projectList.length === 0">
                    Memuat daftar proyek...
                </template>
                <template v-else>
                    Menampilkan
                    <span
                        class="font-bold text-surface-950 dark:text-surface-50"
                    >
                        {{ projectList.length }}
                    </span>
                    dari
                    <span
                        class="font-bold text-surface-950 dark:text-surface-50"
                    >
                        {{ meta.total }}
                    </span>
                    proyek
                </template>
            </p>
            <span
                v-if="loading && projectList.length > 0"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#2A6A58] dark:text-[#7AD4BA]"
            >
                <span
                    class="h-3 w-3 animate-spin rounded-full border-2 border-[#47A389] border-t-transparent dark:border-[#7AD4BA] dark:border-t-transparent"
                />
                Memuat
            </span>
        </div>

        <!-- Skeleton -->
        <div
            v-if="loading && projectList.length === 0"
            class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
            aria-hidden="true"
        >
            <div
                v-for="index in 6"
                :key="index"
                class="animate-pulse rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div class="flex gap-2">
                    <div
                        class="h-5 w-16 rounded-md bg-surface-100 dark:bg-surface-800"
                    />
                    <div
                        class="h-5 w-14 rounded-md bg-surface-100 dark:bg-surface-800"
                    />
                </div>
                <div
                    class="mt-5 h-4 w-3/4 rounded-md bg-surface-100 dark:bg-surface-800"
                />
                <div
                    class="mt-2 h-3 w-full rounded-md bg-surface-100 dark:bg-surface-800"
                />
                <div
                    class="mt-1.5 h-3 w-4/5 rounded-md bg-surface-100 dark:bg-surface-800"
                />
            </div>
        </div>

        <!-- Project grid -->
        <div
            v-else-if="projectList.length > 0"
            class="grid grid-cols-1 gap-4 transition-opacity md:grid-cols-2 xl:grid-cols-3"
            :class="loading ? 'opacity-60' : ''"
            :aria-busy="loading"
        >
            <article
                v-for="project in projectList"
                :key="project.id"
                class="group flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-surface-300 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-surface-700"
            >
                <div class="space-y-3">
                    <!-- Top Bar: Status, Priority & Deleted Time -->
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-300"
                            >
                                Terhapus
                            </span>
                            <span
                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                :class="getPriorityBadgeClass(project.priority)"
                            >
                                {{ project.priority_label }}
                            </span>
                        </div>

                        <span
                            class="shrink-0 font-mono text-[11px] font-medium text-surface-400 tabular-nums dark:text-surface-500"
                        >
                            {{ formatRelativeTime(project.deleted_at) }}
                        </span>
                    </div>

                    <!-- Project Title & Description -->
                    <div>
                        <h2
                            class="line-clamp-1 text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            {{ project.name }}
                        </h2>
                        <p
                            class="mt-1.5 line-clamp-2 min-h-[2.5rem] text-xs leading-relaxed text-surface-600 dark:text-surface-400"
                        >
                            {{
                                project.description ||
                                'Tidak ada deskripsi tambahan untuk proyek ini.'
                            }}
                        </p>
                    </div>

                    <!-- Metadata Strip -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-200/70 bg-surface-50/70 px-3 py-2 text-[11px] text-surface-600 tabular-nums dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-400"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <component
                                :is="getIcon('FileText')"
                                class="h-3.5 w-3.5 text-surface-400"
                            />
                            <strong
                                class="font-mono font-semibold text-surface-800 dark:text-surface-200"
                            >
                                {{ project.tasks_count ?? 0 }}
                            </strong>
                            tugas
                        </span>
                        <span>
                            Dihapus
                            <strong
                                class="font-semibold text-surface-800 dark:text-surface-200"
                            >
                                {{ formatDate(project.deleted_at) }}
                            </strong>
                        </span>
                    </div>
                </div>

                <!-- Footer: Avatar Stack & Restore Action -->
                <div
                    class="mt-4 flex items-center justify-between gap-2 border-t border-surface-100 pt-3.5 dark:border-surface-800"
                >
                    <div class="flex items-center -space-x-2">
                        <template
                            v-if="project.members && project.members.length > 0"
                        >
                            <div
                                v-for="developer in project.members.slice(0, 3)"
                                :key="developer.id"
                                class="relative inline-block rounded-full ring-2 ring-white dark:ring-[#11161C]"
                                :title="developer.user?.name"
                            >
                                <Avatar
                                    :initials="developer.user?.initials"
                                    :src="resolveAvatar(developer.user)"
                                    :alt="developer.user?.name"
                                    size="sm"
                                />
                            </div>
                        </template>
                        <div
                            v-else-if="project.owner"
                            class="relative inline-block rounded-full ring-2 ring-white dark:ring-[#11161C]"
                            :title="project.owner.name"
                        >
                            <Avatar
                                :initials="project.owner.initials"
                                :src="resolveAvatar(project.owner)"
                                :alt="project.owner.name"
                                size="sm"
                            />
                        </div>
                        <span
                            v-if="project.members && project.members.length > 3"
                            class="ml-2.5 font-mono text-xs font-semibold text-surface-500 tabular-nums dark:text-surface-400"
                        >
                            +{{ project.members.length - 3 }}
                        </span>
                    </div>

                    <button
                        v-if="canUpdateProject(project)"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-[#47A389]/40 bg-[#F2FAF7] px-3 py-1.5 text-xs font-semibold text-[#1D5E4C] transition hover:border-[#47A389] hover:bg-[#EAF6F2] active:scale-98 dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/25"
                        :aria-label="`Pulihkan proyek ${project.name}`"
                        title="Pulihkan proyek"
                        @click="confirmRestore(project)"
                    >
                        <component
                            :is="getIcon('RotateCcw')"
                            class="h-3.5 w-3.5"
                        />
                        <span>Pulihkan</span>
                    </button>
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
                        ? 'Proyek tidak ditemukan'
                        : 'Tidak ada proyek yang dihapus'
                }}
            </h2>
            <p
                class="mx-auto mt-2 max-w-md text-sm leading-6 text-surface-500 dark:text-surface-400"
            >
                {{
                    hasActiveFilters
                        ? 'Coba ubah kata kunci atau filter yang dipilih untuk menemukan proyek yang dicari.'
                        : 'Proyek yang dihapus akan muncul di sini. Klik tombol pulihkan untuk mengembalikan proyek.'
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
                <Link :href="projectsRoute.index.url()" class="btn btn-primary">
                    <component :is="getIcon('ArrowLeft')" class="h-4 w-4" />
                    Kembali ke Proyek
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
        title="Pulihkan Proyek"
        @close="restoreModalOpen = false"
    >
        <p class="text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin memulihkan proyek
            <strong class="text-surface-900 dark:text-surface-100">{{
                projectToRestore?.name
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Proyek akan kembali ke daftar proyek aktif beserta semua anggotanya.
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
</template>
