<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import projectRoutes from '@/routes/projects';
import taskRoutes from '@/routes/tasks';
import {
    Archive,
    ArrowUpRight,
    CheckCircle2,
    Clock,
    FileCheck2,
    Files,
    FolderKanban,
    FolderOpen,
    LayoutGrid,
    List,
    Search,
    X,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface ProjectNote {
    id: number;
    name: string;
    description: string | null;
    status: string;
    status_label: string;
    tasks_count: number;
    completed_tasks_count?: number;
    progress_percent?: number;
    updated_at: string | null;
}

interface DocumentStats {
    total_projects: number;
    documented_projects: number;
    active_documented: number;
    archived_documented: number;
    total_tasks: number;
    completed_tasks: number;
    documentation_rate: number;
}

interface RecentlyUpdatedItem {
    id: number;
    name: string;
    tasks_count: number;
    updated_at: string | null;
}

type LibrarySection = 'all' | 'active' | 'archived';
type ViewMode = 'grid' | 'list';
type SortOption = 'name' | 'updated' | 'progress';

const page = usePage();
const projectNotes = computed(
    () => (page.props.project_notes as ProjectNote[]) ?? [],
);
const docStats = computed(
    () => page.props.document_stats as DocumentStats | undefined,
);
const recentlyUpdatedList = computed(
    () =>
        (page.props.recently_updated as RecentlyUpdatedItem[] | undefined) ??
        [],
);
const canViewProjects = computed(() => Boolean(page.props.can_view_projects));

const search = ref('');
const activeSection = ref<LibrarySection>('all');
const viewMode = ref<ViewMode>('grid');
const sort = ref<SortOption>('name');

const statusColors: Record<string, string> = {
    draft: 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
    active: 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    on_hold:
        'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]',
    completed:
        'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    archived:
        'border-surface-200/90 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
};

const statusAccentRail: Record<string, string> = {
    active: 'bg-[#47A389]',
    completed: 'bg-[#2A6A58] dark:bg-[#58B499]',
    on_hold: 'bg-[#FFC107]',
    draft: 'bg-surface-300 dark:bg-surface-600',
    archived: 'bg-surface-300 dark:bg-surface-600',
};

const statusIconSurface: Record<string, string> = {
    active: 'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    completed:
        'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    on_hold:
        'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    draft: 'border border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
    archived:
        'border border-surface-200/90 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
};

function isArchived(note: ProjectNote): boolean {
    return note.status === 'completed' || note.status === 'archived';
}

function statusClass(status: string): string {
    return statusColors[status] ?? statusColors.draft;
}

function accentRailClass(status: string): string {
    return statusAccentRail[status] ?? statusAccentRail.draft;
}

function iconSurfaceClass(status: string): string {
    return statusIconSurface[status] ?? statusIconSurface.draft;
}

function progressBarClass(note: ProjectNote): string {
    if (note.status === 'on_hold') return 'bg-[#FFC107]';
    if ((note.progress_percent ?? 0) === 100) {
        return 'bg-[#2A6A58] dark:bg-[#58B499]';
    }
    return 'bg-[#47A389]';
}

function sortNotes(notes: ProjectNote[]): ProjectNote[] {
    return [...notes].sort((first, second) => {
        if (sort.value === 'updated') {
            return (
                new Date(second.updated_at ?? 0).getTime() -
                new Date(first.updated_at ?? 0).getTime()
            );
        }
        if (sort.value === 'progress') {
            return (
                (second.progress_percent ?? 0) -
                    (first.progress_percent ?? 0) ||
                second.tasks_count - first.tasks_count
            );
        }

        return first.name.localeCompare(second.name);
    });
}

const counts = computed(() => ({
    all: projectNotes.value.length,
    active: projectNotes.value.filter((note) => !isArchived(note)).length,
    archived: projectNotes.value.filter((note) => isArchived(note)).length,
}));

const totalTasks = computed(
    () =>
        docStats.value?.total_tasks ??
        projectNotes.value.reduce((total, note) => total + note.tasks_count, 0),
);

const completedTasks = computed(
    () =>
        docStats.value?.completed_tasks ??
        projectNotes.value.reduce(
            (total, note) => total + (note.completed_tasks_count ?? 0),
            0,
        ),
);

const taskCompletionRate = computed(() =>
    totalTasks.value > 0
        ? Math.round((completedTasks.value / totalTasks.value) * 100)
        : 0,
);

const averageTasksPerDoc = computed(() =>
    counts.value.all > 0
        ? (totalTasks.value / counts.value.all).toFixed(1)
        : '0',
);

const documentationRate = computed(() => {
    if (docStats.value?.documentation_rate !== undefined) {
        return docStats.value.documentation_rate;
    }
    return counts.value.all > 0 ? 100 : 0;
});

const sectionTabs = computed<FilterTabItem[]>(() => [
    {
        value: 'all',
        label: 'Semua Berkas',
        icon: Files,
        count: counts.value.all,
    },
    {
        value: 'active',
        label: 'Proyek Berjalan',
        icon: FolderOpen,
        count: counts.value.active,
        tone: 'teal',
    },
    {
        value: 'archived',
        label: 'Selesai & Arsip',
        icon: Archive,
        count: counts.value.archived,
        tone: 'gold',
    },
]);

const summaryStrip = computed(() => [
    {
        label: 'Total Berkas',
        value: String(counts.value.all),
        hint: `Dari ${docStats.value?.total_projects ?? counts.value.all} proyek terakses`,
        icon: Files,
        iconClass:
            'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    },
    {
        label: 'Proyek Berjalan',
        value: String(counts.value.active),
        hint: 'Dokumentasi aktif',
        icon: FolderOpen,
        iconClass:
            'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    },
    {
        label: 'Selesai & Arsip',
        value: String(counts.value.archived),
        hint: 'Referensi proyek tuntas',
        icon: Archive,
        iconClass:
            'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    },
    {
        label: 'Kelengkapan Catatan',
        value: `${documentationRate.value}%`,
        hint: `${totalTasks.value} tugas terhubung`,
        icon: FileCheck2,
        iconClass:
            'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    },
]);

const filteredNotes = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return projectNotes.value.filter((note) => {
        const matchesSearch =
            !keyword ||
            note.name.toLowerCase().includes(keyword) ||
            (note.description ?? '').toLowerCase().includes(keyword);
        const matchesSection =
            activeSection.value === 'all' ||
            (activeSection.value === 'archived'
                ? isArchived(note)
                : !isArchived(note));

        return matchesSearch && matchesSection;
    });
});

const groups = computed(() => {
    const active = sortNotes(
        filteredNotes.value.filter((note) => !isArchived(note)),
    );
    const archived = sortNotes(
        filteredNotes.value.filter((note) => isArchived(note)),
    );

    const result: {
        key: 'active' | 'archived';
        label: string;
        description: string;
        icon: typeof FolderKanban;
        items: ProjectNote[];
    }[] = [];

    if (active.length > 0) {
        result.push({
            key: 'active',
            label: 'Proyek Berjalan',
            description:
                'Dokumentasi proyek dalam tahap pengerjaan aktif, perencanaan, atau peninjauan.',
            icon: FolderKanban,
            items: active,
        });
    }

    if (archived.length > 0) {
        result.push({
            key: 'archived',
            label: 'Selesai & Arsip',
            description:
                'Catatan proyek yang telah selesai atau disimpan sebagai arsip referensi.',
            icon: Archive,
            items: archived,
        });
    }

    return result;
});

function formatRelativeTime(value: string | null): string {
    if (!value) return 'Baru saja';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Baru saja';

    const diffMs = Math.max(0, Date.now() - date.getTime());
    const diffMinutes = Math.floor(diffMs / 60_000);
    const diffHours = Math.floor(diffMinutes / 60);
    const diffDays = Math.floor(diffHours / 24);

    if (diffMinutes < 1) return 'Baru saja';
    if (diffMinutes < 60) return `${diffMinutes} mnt lalu`;
    if (diffHours < 24) return `${diffHours} jam lalu`;
    if (diffDays === 1) return 'Kemarin';
    if (diffDays < 30) return `${diffDays} hari lalu`;

    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Branded Page Header (Illustration preserved 100%) -->
        <PageHeader
            :icon="FolderOpen"
            banner="analytics"
            eyebrow="ARSIP & DOKUMENTASI"
            title="Berkas Dokumen"
            description="Dokumentasi catatan, ringkasan lingkup, dan konteks proyek yang tersusun rapi untuk referensi cepat tim."
        >
            <template #actions>
                <Link
                    :href="taskRoutes.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-surface-300 hover:bg-surface-50 dark:border-surface-700 dark:bg-[#161D25] dark:text-surface-200 dark:hover:border-surface-600 dark:hover:bg-surface-800"
                >
                    <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Daftar Tugas</span>
                </Link>
                <Link
                    :href="projectRoutes.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <FolderKanban class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Semua Proyek</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. Aligned 4-Metric Strip (Single source of truth, zero duplication) -->
        <section
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-surface-200/90 bg-surface-200/75 shadow-card sm:grid-cols-4 dark:border-surface-800 dark:bg-surface-800"
            aria-label="Ringkasan dokumen proyek"
        >
            <div
                v-for="card in summaryStrip"
                :key="card.label"
                class="flex flex-col justify-between bg-white px-3.5 py-3.5 sm:px-5 sm:py-4 dark:bg-[#11161C]"
            >
                <p
                    class="text-[10px] leading-tight font-bold tracking-[0.07em] text-surface-500 uppercase sm:text-[10.5px] sm:tracking-[0.09em] dark:text-surface-400"
                >
                    {{ card.label }}
                </p>
                <div class="mt-2.5 flex items-end justify-between gap-2">
                    <p
                        class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums sm:text-[28px] dark:text-surface-50"
                    >
                        {{ card.value }}
                    </p>
                    <span
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg"
                        :class="card.iconClass"
                        aria-hidden="true"
                    >
                        <component :is="card.icon" class="h-4 w-4" />
                    </span>
                </div>
                <p
                    class="mt-2 truncate text-[11px] text-surface-500 dark:text-surface-400"
                >
                    {{ card.hint }}
                </p>
            </div>
        </section>

        <!-- 3. Single-Row Unified Toolbar (FilterTabs + Search + Sort + View Mode) -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card xl:flex-row xl:items-center xl:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                :model-value="activeSection"
                :items="sectionTabs"
                aria-label="Filter bagian perpustakaan dokumen"
                @change="(val) => (activeSection = val as LibrarySection)"
            />

            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative min-w-0 flex-1 sm:w-56 xl:w-60">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari judul atau catatan..."
                        aria-label="Cari berkas atau catatan proyek"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="search.length > 0"
                        type="button"
                        aria-label="Hapus pencarian"
                        class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        @click="search = ''"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <select
                        v-model="sort"
                        aria-label="Urutkan berkas"
                        class="h-9 flex-1 rounded-lg border border-surface-200/90 bg-[#F6F8FA] px-3 text-xs font-medium text-surface-700 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden sm:flex-none dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:focus:border-[#47A389]"
                    >
                        <option value="name">Nama (A–Z)</option>
                        <option value="updated">Terbaru Diperbarui</option>
                        <option value="progress">Progres Tertinggi</option>
                    </select>

                    <div
                        class="inline-flex h-9 shrink-0 items-center rounded-lg border border-surface-200/90 bg-[#F6F8FA] p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                        role="group"
                        aria-label="Mode tampilan berkas"
                    >
                        <button
                            type="button"
                            class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition"
                            :class="
                                viewMode === 'grid'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            aria-label="Tampilan kartu"
                            :aria-pressed="viewMode === 'grid'"
                            @click="viewMode = 'grid'"
                        >
                            <LayoutGrid
                                class="h-3.5 w-3.5"
                                :class="
                                    viewMode === 'grid' ? 'text-[#47A389]' : ''
                                "
                                aria-hidden="true"
                            />
                            <span>Kartu</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition"
                            :class="
                                viewMode === 'list'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            aria-label="Tampilan daftar"
                            :aria-pressed="viewMode === 'list'"
                            @click="viewMode = 'list'"
                        >
                            <List
                                class="h-3.5 w-3.5"
                                :class="
                                    viewMode === 'list' ? 'text-[#47A389]' : ''
                                "
                                aria-hidden="true"
                            />
                            <span>Daftar</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Main Content Grid: Document Library (Left) + Useful Context Rail (Right) -->
        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_310px]">
            <!-- Left: Document Library -->
            <section class="min-w-0 space-y-6">
                <div
                    v-for="group in groups"
                    :key="group.key"
                    class="space-y-3.5"
                >
                    <!-- Section Group Header -->
                    <div
                        class="flex items-center justify-between gap-3 border-b border-surface-200/80 pb-3 dark:border-surface-800"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border"
                                :class="
                                    group.key === 'archived'
                                        ? 'border-surface-200/90 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                                        : 'border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                "
                                aria-hidden="true"
                            >
                                <component :is="group.icon" class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <h2
                                    class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{ group.label }}
                                </h2>
                                <p
                                    class="truncate text-[11px] text-surface-500 dark:text-surface-400"
                                >
                                    {{ group.description }}
                                </p>
                            </div>
                        </div>
                        <span
                            class="shrink-0 rounded-md border border-surface-200/90 bg-white px-2.5 py-1 font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#11161C] dark:text-surface-300"
                        >
                            {{ group.items.length }} berkas
                        </span>
                    </div>

                    <!-- Grid View: Crisp Architectural High-Contrast Document Cards -->
                    <div
                        v-if="viewMode === 'grid'"
                        class="grid items-stretch gap-4 sm:grid-cols-2"
                    >
                        <component
                            :is="canViewProjects ? Link : 'article'"
                            v-for="note in group.items"
                            :key="note.id"
                            :href="
                                canViewProjects
                                    ? projectRoutes.show.url({
                                          project: note.id,
                                      })
                                    : undefined
                            "
                            class="group relative flex flex-col overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-[#47A389]/45 hover:shadow-md focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#47A389] dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/50"
                        >
                            <!-- Crisp 3px Top Status Accent Bar -->
                            <div
                                class="h-[3px] w-full shrink-0"
                                :class="accentRailClass(note.status)"
                                aria-hidden="true"
                            />

                            <div class="flex flex-1 flex-col p-4 sm:p-5">
                                <!-- Top Row: Icon + Status Pill + Timestamp -->
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg"
                                            :class="
                                                iconSurfaceClass(note.status)
                                            "
                                            aria-hidden="true"
                                        >
                                            <FolderOpen class="h-4 w-4" />
                                        </span>
                                        <span
                                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10.5px] font-semibold"
                                            :class="statusClass(note.status)"
                                        >
                                            {{ note.status_label }}
                                        </span>
                                    </div>

                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        <Clock
                                            class="h-3 w-3 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            formatRelativeTime(note.updated_at)
                                        }}</span>
                                    </span>
                                </div>

                                <!-- Title & Description -->
                                <div class="mt-3.5 flex-1">
                                    <h3
                                        class="line-clamp-1 text-[15px] font-semibold tracking-tight text-surface-950 transition-colors group-hover:text-[#1D5E4C] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                                    >
                                        {{ note.name }}
                                    </h3>
                                    <p
                                        class="mt-1.5 line-clamp-2 min-h-[2.4rem] text-xs leading-relaxed text-surface-600 dark:text-surface-400"
                                    >
                                        {{
                                            note.description ||
                                            'Tidak ada deskripsi tambahan untuk berkas proyek ini.'
                                        }}
                                    </p>
                                </div>

                                <!-- Task Progress Block -->
                                <div class="mt-4 space-y-1.5">
                                    <div
                                        class="flex items-center justify-between text-[11px]"
                                    >
                                        <span
                                            class="font-medium text-surface-500 dark:text-surface-400"
                                        >
                                            Penyelesaian tugas
                                        </span>
                                        <span
                                            class="font-mono font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                                        >
                                            {{
                                                note.completed_tasks_count ?? 0
                                            }}/{{ note.tasks_count }} ·
                                            {{ note.progress_percent ?? 0 }}%
                                        </span>
                                    </div>
                                    <div
                                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                    >
                                        <div
                                            class="h-full rounded-full transition-all duration-300"
                                            :class="progressBarClass(note)"
                                            :style="{
                                                width: `${note.progress_percent ?? 0}%`,
                                            }"
                                        />
                                    </div>
                                </div>

                                <!-- Footer Action Strip -->
                                <div
                                    class="mt-4 flex items-center justify-between border-t border-surface-100 pt-3 dark:border-surface-800/80"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 text-[11px] font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        <CheckCircle2
                                            class="h-3.5 w-3.5 text-[#47A389]"
                                            aria-hidden="true"
                                        />
                                        <span class="font-mono tabular-nums">
                                            {{ note.tasks_count }} tugas terkait
                                        </span>
                                    </span>

                                    <span
                                        v-if="canViewProjects"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-[#1D5E4C] transition group-hover:text-[#2A6A58] dark:text-[#7AD4BA] dark:group-hover:text-[#9BE0CB]"
                                    >
                                        <span>Buka</span>
                                        <ArrowUpRight
                                            class="h-3.5 w-3.5 transition-transform duration-150 group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </div>
                            </div>
                        </component>
                    </div>

                    <!-- List View: Column-Aligned Table Rows -->
                    <div
                        v-else
                        class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                    >
                        <div
                            class="hidden border-b border-surface-200/80 bg-surface-50/70 px-4 py-2.5 text-[10.5px] font-bold tracking-[0.08em] text-surface-500 uppercase sm:grid sm:grid-cols-[minmax(0,1fr)_160px_110px_28px] sm:items-center sm:gap-4 dark:border-surface-800 dark:bg-[#0D1117]/80 dark:text-surface-400"
                        >
                            <span>Berkas Proyek</span>
                            <span>Progres Tugas</span>
                            <span class="text-right">Diperbarui</span>
                            <span class="sr-only">Buka</span>
                        </div>

                        <div
                            class="divide-y divide-surface-100 dark:divide-surface-800/80"
                        >
                            <component
                                :is="canViewProjects ? Link : 'div'"
                                v-for="note in group.items"
                                :key="note.id"
                                :href="
                                    canViewProjects
                                        ? projectRoutes.show.url({
                                              project: note.id,
                                          })
                                        : undefined
                                "
                                class="group flex flex-col gap-3 px-4 py-3.5 transition hover:bg-surface-50/70 sm:grid sm:grid-cols-[minmax(0,1fr)_160px_110px_28px] sm:items-center sm:gap-4 dark:hover:bg-surface-800/30"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="grid h-9 w-9 shrink-0 place-items-center rounded-lg"
                                        :class="iconSurfaceClass(note.status)"
                                        aria-hidden="true"
                                    >
                                        <FolderOpen class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <p
                                                class="truncate text-sm font-semibold text-surface-950 transition group-hover:text-[#1D5E4C] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                                            >
                                                {{ note.name }}
                                            </p>
                                            <span
                                                class="shrink-0 rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                                :class="
                                                    statusClass(note.status)
                                                "
                                            >
                                                {{ note.status_label }}
                                            </span>
                                        </div>
                                        <p
                                            class="mt-0.5 line-clamp-1 text-xs text-surface-500 dark:text-surface-400"
                                        >
                                            {{ note.description }}
                                        </p>
                                    </div>
                                </div>

                                <div class="space-y-1">
                                    <div
                                        class="flex items-center justify-between font-mono text-[11px] tabular-nums"
                                    >
                                        <span
                                            class="text-surface-600 dark:text-surface-300"
                                        >
                                            {{
                                                note.completed_tasks_count ?? 0
                                            }}/{{ note.tasks_count }} tugas
                                        </span>
                                        <span
                                            class="font-bold text-surface-900 dark:text-surface-100"
                                        >
                                            {{ note.progress_percent ?? 0 }}%
                                        </span>
                                    </div>
                                    <div
                                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                    >
                                        <div
                                            class="h-full rounded-full"
                                            :class="progressBarClass(note)"
                                            :style="{
                                                width: `${note.progress_percent ?? 0}%`,
                                            }"
                                        />
                                    </div>
                                </div>

                                <p
                                    class="font-mono text-[11px] text-surface-500 tabular-nums sm:text-right dark:text-surface-400"
                                >
                                    {{ formatRelativeTime(note.updated_at) }}
                                </p>

                                <span
                                    v-if="canViewProjects"
                                    class="hidden h-7 w-7 place-items-center rounded-md text-surface-400 transition group-hover:bg-[#F2FAF7] group-hover:text-[#1D5E4C] sm:grid dark:group-hover:bg-[#47A389]/15 dark:group-hover:text-[#7AD4BA]"
                                    aria-hidden="true"
                                >
                                    <ArrowUpRight class="h-4 w-4" />
                                </span>
                            </component>
                        </div>
                    </div>
                </div>

                <!-- Empty State -->
                <EmptyState
                    v-if="groups.length === 0"
                    icon="FileText"
                    title="Belum ada berkas yang cocok"
                    :description="
                        search
                            ? 'Tidak ada berkas atau catatan proyek yang sesuai dengan kata kunci Anda.'
                            : 'Belum ada catatan berkas pada kategori ini. Berkas akan muncul otomatis saat proyek memiliki deskripsi.'
                    "
                >
                    <button
                        v-if="search"
                        type="button"
                        class="mt-5 inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-white px-4 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                        @click="search = ''"
                    >
                        Hapus pencarian
                    </button>
                    <button
                        v-else-if="activeSection !== 'all'"
                        type="button"
                        class="mt-5 inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-white px-4 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                        @click="activeSection = 'all'"
                    >
                        Lihat semua berkas
                    </button>
                </EmptyState>
            </section>

            <!-- Right Rail: Non-Duplicated Useful Context -->
            <aside class="space-y-5 xl:sticky xl:top-20">
                <!-- Recently Updated Quick-Jump -->
                <div
                    v-if="recentlyUpdatedList.length > 0"
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2
                                class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                            >
                                Baru Diperbarui
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                Akses cepat berkas dengan pembaruan terakhir.
                            </p>
                        </div>
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-400"
                            aria-hidden="true"
                        >
                            <Clock class="h-4 w-4" />
                        </span>
                    </div>

                    <div
                        class="mt-4 divide-y divide-surface-100 dark:divide-surface-800/80"
                    >
                        <component
                            :is="canViewProjects ? Link : 'div'"
                            v-for="item in recentlyUpdatedList"
                            :key="item.id"
                            :href="
                                canViewProjects
                                    ? projectRoutes.show.url({
                                          project: item.id,
                                      })
                                    : undefined
                            "
                            class="group flex items-center justify-between gap-3 py-2.5 text-xs transition first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate font-semibold text-surface-800 transition group-hover:text-[#1D5E4C] dark:text-surface-100 dark:group-hover:text-[#7AD4BA]"
                                >
                                    {{ item.name }}
                                </p>
                                <p
                                    class="mt-0.5 font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                                >
                                    {{ item.tasks_count }} tugas ·
                                    {{ formatRelativeTime(item.updated_at) }}
                                </p>
                            </div>
                            <ArrowUpRight
                                v-if="canViewProjects"
                                class="h-3.5 w-3.5 shrink-0 text-surface-400 transition group-hover:text-[#1D5E4C] dark:group-hover:text-[#7AD4BA]"
                                aria-hidden="true"
                            />
                        </component>
                    </div>
                </div>

                <!-- Linked Tasks Completion Summary -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <h2
                        class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                    >
                        Ringkasan Tugas Terkait
                    </h2>
                    <p
                        class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                    >
                        Akumulasi progres tugas pada seluruh proyek yang
                        terdokumentasi.
                    </p>

                    <div class="mt-4 space-y-3.5">
                        <div>
                            <div
                                class="flex items-center justify-between text-xs"
                            >
                                <span
                                    class="text-surface-600 dark:text-surface-300"
                                >
                                    Tugas terselesaikan
                                </span>
                                <span
                                    class="font-mono font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                >
                                    {{ taskCompletionRate }}%
                                </span>
                            </div>
                            <div
                                class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full bg-[#47A389] transition-all duration-500"
                                    :style="{
                                        width: `${taskCompletionRate}%`,
                                    }"
                                />
                            </div>
                        </div>

                        <div
                            class="grid grid-cols-2 gap-2.5 border-t border-surface-100 pt-3.5 dark:border-surface-800/80"
                        >
                            <div
                                class="rounded-lg border border-surface-200/80 bg-surface-50/70 p-2.5 dark:border-surface-800 dark:bg-[#0D1117]"
                            >
                                <p
                                    class="text-[10px] font-bold tracking-[0.07em] text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Tuntas
                                </p>
                                <p
                                    class="mt-1 font-mono text-base font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                >
                                    {{ completedTasks }}/{{ totalTasks }}
                                </p>
                            </div>
                            <div
                                class="rounded-lg border border-surface-200/80 bg-surface-50/70 p-2.5 dark:border-surface-800 dark:bg-[#0D1117]"
                            >
                                <p
                                    class="text-[10px] font-bold tracking-[0.07em] text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Rata-rata
                                </p>
                                <p
                                    class="mt-1 font-mono text-base font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                >
                                    {{ averageTasksPerDoc }}
                                    <span
                                        class="font-sans text-[10px] font-medium text-surface-500"
                                    >
                                        /berkas
                                    </span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>
