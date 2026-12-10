<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import projectsRoute from '@/routes/projects';
import {
    Activity,
    ArrowUpRight,
    BarChart3,
    CheckCircle2,
    CheckSquare,
    Clock,
    Eye,
    FolderKanban,
    PauseCircle,
    Search,
    X,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface ReportProject {
    id: number;
    name: string;
    status: string;
    tasks_count: number;
    completed_tasks_count: number;
}

interface TaskCounts {
    todo?: number;
    in_progress?: number;
    review?: number;
    done?: number;
}

type TaskStageKey = 'todo' | 'in_progress' | 'review' | 'done';

const page = usePage();
const projects = computed(() => (page.props.projects as ReportProject[]) ?? []);
const taskCounts = computed(() => (page.props.task_counts as TaskCounts) ?? {});
const canViewProjects = computed(() => Boolean(page.props.can_view_projects));

const projectSearch = ref('');
const selectedStatusFilter = ref<string>('all');
const sortBy = ref<'progress' | 'tasks' | 'name'>('progress');
const hoveredStage = ref<TaskStageKey | null>(null);

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    active: 'Aktif',
    on_hold: 'Ditahan',
    completed: 'Selesai',
    archived: 'Arsip',
};

const projectStatusBadgeClasses: Record<string, string> = {
    active: 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    completed:
        'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    on_hold:
        'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]',
    draft: 'border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
    archived:
        'border-surface-200/90 bg-surface-100 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400',
};

const totalTasks = computed(() =>
    Object.values(taskCounts.value).reduce(
        (total, value) => total + (value ?? 0),
        0,
    ),
);

const totalCompleted = computed(() => taskCounts.value.done ?? 0);
const totalInProgress = computed(() => taskCounts.value.in_progress ?? 0);
const totalReview = computed(() => taskCounts.value.review ?? 0);
const totalTodo = computed(() => taskCounts.value.todo ?? 0);

const activeProjectsCount = computed(
    () =>
        projects.value.filter((project) => project.status === 'active').length,
);

const completedProjectsCount = computed(
    () =>
        projects.value.filter((project) => project.status === 'completed')
            .length,
);

const otherProjectsCount = computed(
    () =>
        projects.value.filter(
            (project) => !['active', 'completed'].includes(project.status),
        ).length,
);

const statusFilterTabs = computed<FilterTabItem[]>(() => [
    {
        value: 'all',
        label: 'Semua',
        icon: FolderKanban,
        count: projects.value.length,
    },
    {
        value: 'active',
        label: 'Aktif',
        icon: Activity,
        count: activeProjectsCount.value,
        tone: 'teal',
    },
    {
        value: 'completed',
        label: 'Selesai',
        icon: CheckCircle2,
        count: completedProjectsCount.value,
        tone: 'teal',
    },
    {
        value: 'other',
        label: 'Lainnya',
        icon: PauseCircle,
        count: otherProjectsCount.value,
        tone: 'gold',
    },
]);

const completionRate = computed(() =>
    totalTasks.value > 0
        ? Math.round((totalCompleted.value / totalTasks.value) * 100)
        : 0,
);

const inProgressRate = computed(() =>
    totalTasks.value > 0
        ? Math.round((totalInProgress.value / totalTasks.value) * 100)
        : 0,
);

function projectProgress(project: ReportProject): number {
    if (project.tasks_count === 0) {
        return 0;
    }

    return Math.round(
        (project.completed_tasks_count / project.tasks_count) * 100,
    );
}

const averageProjectProgress = computed(() => {
    const withTasks = projects.value.filter((p) => p.tasks_count > 0);
    if (withTasks.length === 0) {
        return 0;
    }

    return Math.round(
        withTasks.reduce(
            (total, project) => total + projectProgress(project),
            0,
        ) / withTasks.length,
    );
});

const statStrip = computed(() => [
    {
        label: 'Total Tugas',
        value: totalTasks.value,
        hint: `${projects.value.length} proyek · ${totalTodo.value} belum mulai`,
        icon: CheckSquare,
        iconClass:
            'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    },
    {
        label: 'Tugas Selesai',
        value: totalCompleted.value,
        hint: `${completionRate.value}% dari seluruh tugas`,
        icon: CheckCircle2,
        iconClass:
            'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    },
    {
        label: 'Sedang Proses',
        value: totalInProgress.value,
        hint: `${inProgressRate.value}% dalam pengerjaan aktif`,
        icon: Clock,
        iconClass:
            'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    },
    {
        label: 'Menunggu Review',
        value: totalReview.value,
        hint:
            totalReview.value > 0
                ? 'Perlu verifikasi reviewer'
                : 'Semua tugas telah ditinjau',
        icon: Eye,
        iconClass:
            'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    },
]);

// Crisp SVG Donut Ring geometry (r=62, C=389.557)
const DONUT_RADIUS = 62;
const DONUT_CIRCUMFERENCE = 2 * Math.PI * DONUT_RADIUS;

const statusBreakdown = computed(() => {
    const total = totalTasks.value;
    const stages: {
        key: TaskStageKey;
        label: string;
        color: string;
    }[] = [
        { key: 'done', label: 'Selesai', color: '#2A6A58' },
        { key: 'in_progress', label: 'Sedang Proses', color: '#47A389' },
        { key: 'review', label: 'Peninjauan', color: '#FFC107' },
        { key: 'todo', label: 'Belum Mulai', color: '#CBD3DF' },
    ];

    const populated = stages.map((stage) => {
        const count = taskCounts.value[stage.key] ?? 0;
        return {
            ...stage,
            count,
            percent: total > 0 ? Math.round((count / total) * 100) : 0,
        };
    });

    const nonZeroCount = populated.filter((item) => item.count > 0).length;
    const gap = nonZeroCount > 1 ? 2.5 : 0;
    let cumulative = 0;

    return populated.map((item) => {
        const rawLength =
            total > 0 ? (item.count / total) * DONUT_CIRCUMFERENCE : 0;
        const dashLength = item.count > 0 ? Math.max(rawLength - gap, 2) : 0;
        const dashOffset = -cumulative;
        cumulative += rawLength;

        return {
            ...item,
            dashArray: `${dashLength} ${DONUT_CIRCUMFERENCE - dashLength}`,
            dashOffset,
        };
    });
});

const donutCenterReadout = computed(() => {
    if (hoveredStage.value) {
        const active = statusBreakdown.value.find(
            (stage) => stage.key === hoveredStage.value,
        );
        if (active) {
            return {
                primary: `${active.percent}%`,
                secondary: active.label,
                detail: `${active.count} dari ${totalTasks.value} tugas`,
            };
        }
    }

    return {
        primary: `${completionRate.value}%`,
        secondary: 'Tuntas',
        detail: `${totalCompleted.value} dari ${totalTasks.value} tugas selesai`,
    };
});

const projectStatusSummary = computed(() =>
    [
        {
            key: 'active',
            label: 'Aktif',
            dot: 'bg-[#47A389]',
            bar: 'bg-[#47A389]',
        },
        {
            key: 'completed',
            label: 'Selesai',
            dot: 'bg-[#2A6A58] dark:bg-[#58B499]',
            bar: 'bg-[#2A6A58] dark:bg-[#58B499]',
        },
        {
            key: 'on_hold',
            label: 'Ditahan',
            dot: 'bg-[#FFC107]',
            bar: 'bg-[#FFC107]',
        },
        {
            key: 'draft',
            label: 'Draft',
            dot: 'bg-surface-400',
            bar: 'bg-surface-400',
        },
        {
            key: 'archived',
            label: 'Arsip',
            dot: 'bg-surface-300 dark:bg-surface-600',
            bar: 'bg-surface-300 dark:bg-surface-600',
        },
    ].map((item) => {
        const count = projects.value.filter(
            (project) => project.status === item.key,
        ).length;

        return {
            ...item,
            count,
            percent:
                projects.value.length > 0
                    ? Math.round((count / projects.value.length) * 100)
                    : 0,
        };
    }),
);

const filteredProjects = computed(() => {
    let result = [...projects.value];

    if (selectedStatusFilter.value !== 'all') {
        if (selectedStatusFilter.value === 'other') {
            result = result.filter(
                (p) => !['active', 'completed'].includes(p.status),
            );
        } else {
            result = result.filter(
                (p) => p.status === selectedStatusFilter.value,
            );
        }
    }

    const query = projectSearch.value.trim().toLowerCase();
    if (query) {
        result = result.filter((p) => p.name.toLowerCase().includes(query));
    }

    result.sort((first, second) => {
        if (sortBy.value === 'progress') {
            return (
                projectProgress(second) - projectProgress(first) ||
                second.tasks_count - first.tasks_count
            );
        }
        if (sortBy.value === 'tasks') {
            return (
                second.tasks_count - first.tasks_count ||
                projectProgress(second) - projectProgress(first)
            );
        }
        return first.name.localeCompare(second.name);
    });

    return result;
});

function progressBarClass(project: ReportProject): string {
    if (project.status === 'on_hold') {
        return 'bg-[#FFC107]';
    }
    if (projectProgress(project) === 100) {
        return 'bg-[#2A6A58] dark:bg-[#58B499]';
    }
    return 'bg-[#47A389]';
}

function resetFilters(): void {
    projectSearch.value = '';
    selectedStatusFilter.value = 'all';
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Branded Page Header (Illustration preserved 100%) -->
        <PageHeader
            banner="analytics"
            eyebrow="ANALITIK & LAPORAN"
            title="Laporan Kinerja Proyek"
            description="Pantau kemajuan pengerjaan proyek, alokasi tugas, dan tingkat penyelesaian tim dalam satu ringkasan terukur."
            :icon="BarChart3"
        >
            <template v-if="canViewProjects" #actions>
                <Link
                    :href="projectsRoute.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-surface-300 hover:bg-surface-50 dark:border-surface-700 dark:bg-[#161D25] dark:text-surface-200 dark:hover:border-surface-600 dark:hover:bg-surface-800"
                >
                    <FolderKanban class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Daftar Semua Proyek</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. Aligned 4-Metric Strip (Identical height across all cells) -->
        <section
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-surface-200/90 bg-surface-200/75 shadow-card sm:grid-cols-4 dark:border-surface-800 dark:bg-surface-800"
            aria-label="Ringkasan metrik tugas"
        >
            <div
                v-for="stat in statStrip"
                :key="stat.label"
                class="flex flex-col justify-between bg-white px-3.5 py-3.5 sm:px-5 sm:py-4 dark:bg-[#11161C]"
            >
                <p
                    class="text-[10px] leading-tight font-bold tracking-[0.07em] text-surface-500 uppercase sm:text-[10.5px] sm:tracking-[0.09em] dark:text-surface-400"
                >
                    {{ stat.label }}
                </p>
                <div class="mt-2.5 flex items-end justify-between gap-2">
                    <p
                        class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums sm:text-[28px] dark:text-surface-50"
                    >
                        {{ stat.value }}
                    </p>
                    <span
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg"
                        :class="stat.iconClass"
                        aria-hidden="true"
                    >
                        <component :is="stat.icon" class="h-4 w-4" />
                    </span>
                </div>
                <p
                    class="mt-2 truncate text-[11px] text-surface-500 dark:text-surface-400"
                >
                    {{ stat.hint }}
                </p>
            </div>
        </section>

        <!-- 3. Single-Row Unified Toolbar (FilterTabs + Search + Sort) -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card lg:flex-row lg:items-center lg:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                v-model="selectedStatusFilter"
                :items="statusFilterTabs"
                aria-label="Filter status proyek"
            />

            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative w-full sm:w-56">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="projectSearch"
                        type="search"
                        placeholder="Cari nama proyek..."
                        aria-label="Cari nama proyek"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="projectSearch.length > 0"
                        type="button"
                        aria-label="Hapus pencarian proyek"
                        class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        @click="projectSearch = ''"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>

                <select
                    v-model="sortBy"
                    aria-label="Urutkan proyek"
                    class="h-9 rounded-lg border border-surface-200/90 bg-[#F6F8FA] px-3 text-xs font-medium text-surface-700 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:focus:border-[#47A389]"
                >
                    <option value="progress">Progres Tertinggi</option>
                    <option value="tasks">Tugas Terbanyak</option>
                    <option value="name">Nama (A–Z)</option>
                </select>
            </div>
        </section>

        <!-- 4. Main Content: Project Comparison (Left) + Analytical Summaries (Right) -->
        <div
            class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_350px] xl:items-start"
        >
            <!-- Left: Project Performance Table Card -->
            <section
                class="min-w-0 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <!-- Card Header -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-200/80 px-5 py-4 dark:border-surface-800"
                >
                    <div class="min-w-0">
                        <h2
                            class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                        >
                            Kinerja & Progres Proyek
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Perbandingan tingkat penyelesaian tugas pada setiap
                            proyek tim.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-300"
                        >
                            {{ filteredProjects.length }} proyek
                        </span>
                        <span
                            class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-2.5 py-1 font-mono text-[11px] font-semibold text-[#1D5E4C] tabular-nums dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            Rata-rata {{ averageProjectProgress }}%
                        </span>
                    </div>
                </div>

                <!-- Column Headers (Desktop Alignment Rail) -->
                <div
                    v-if="filteredProjects.length > 0"
                    class="hidden border-b border-surface-200/80 bg-surface-50/70 px-5 py-2.5 text-[10.5px] font-bold tracking-[0.08em] text-surface-500 uppercase sm:grid sm:grid-cols-[minmax(0,1fr)_110px_190px_28px] sm:items-center sm:gap-4 dark:border-surface-800 dark:bg-[#0D1117]/80 dark:text-surface-400"
                >
                    <span>Proyek & Status</span>
                    <span class="text-right">Tugas</span>
                    <span>Penyelesaian</span>
                    <span class="sr-only">Aksi</span>
                </div>

                <!-- Projects Comparison List -->
                <div
                    v-if="filteredProjects.length > 0"
                    class="divide-y divide-surface-100 dark:divide-surface-800/80"
                >
                    <component
                        :is="canViewProjects ? Link : 'div'"
                        v-for="project in filteredProjects"
                        :key="project.id"
                        :href="
                            canViewProjects
                                ? projectsRoute.show.url(project.id)
                                : undefined
                        "
                        class="group flex flex-col gap-3 px-4 py-4 transition-colors hover:bg-surface-50/80 sm:grid sm:grid-cols-[minmax(0,1fr)_110px_190px_28px] sm:items-center sm:gap-4 sm:px-5 dark:hover:bg-surface-800/30"
                    >
                        <!-- Col 1: Project Name & Status -->
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] transition group-hover:border-[#47A389]/45 dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                aria-hidden="true"
                            >
                                <FolderKanban class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-semibold text-surface-950 transition group-hover:text-[#2A6A58] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                                >
                                    {{ project.name }}
                                </p>
                                <div
                                    class="mt-1 flex flex-wrap items-center gap-2"
                                >
                                    <span
                                        class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10.5px] font-semibold"
                                        :class="
                                            projectStatusBadgeClasses[
                                                project.status
                                            ] ?? projectStatusBadgeClasses.draft
                                        "
                                    >
                                        {{
                                            statusLabels[project.status] ??
                                            project.status
                                        }}
                                    </span>
                                    <span
                                        class="font-mono text-[11px] text-surface-500 tabular-nums sm:hidden dark:text-surface-400"
                                    >
                                        {{ project.completed_tasks_count }}/{{
                                            project.tasks_count
                                        }}
                                        tugas
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Col 2: Task Ratio (Desktop) -->
                        <div class="hidden text-right sm:block">
                            <p
                                class="font-mono text-xs font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ project.completed_tasks_count }} /
                                {{ project.tasks_count }}
                            </p>
                            <p
                                class="mt-0.5 text-[10.5px] text-surface-500 dark:text-surface-400"
                            >
                                tugas tuntas
                            </p>
                        </div>

                        <!-- Col 3: Progress Bar & Percentage -->
                        <div class="flex items-center gap-3">
                            <div
                                class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="progressBarClass(project)"
                                    :style="{
                                        width: `${projectProgress(project)}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="w-10 shrink-0 text-right font-mono text-xs font-bold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ projectProgress(project) }}%
                            </span>
                        </div>

                        <!-- Col 4: Navigation Arrow -->
                        <span
                            v-if="canViewProjects"
                            class="hidden h-7 w-7 place-items-center rounded-md text-surface-400 transition group-hover:bg-[#F2FAF7] group-hover:text-[#1D5E4C] sm:grid dark:group-hover:bg-[#47A389]/15 dark:group-hover:text-[#7AD4BA]"
                            aria-hidden="true"
                        >
                            <ArrowUpRight class="h-4 w-4" />
                        </span>
                    </component>
                </div>

                <!-- Empty State -->
                <div v-else class="px-6 py-14 text-center">
                    <span
                        class="mx-auto grid h-11 w-11 place-items-center rounded-xl border border-surface-200/90 bg-surface-50 text-surface-400 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-500"
                    >
                        <FolderKanban class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <h3
                        class="mt-3 text-sm font-semibold text-surface-900 dark:text-surface-100"
                    >
                        Tidak ada proyek yang sesuai
                    </h3>
                    <p
                        class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                    >
                        Coba sesuaikan kata kunci pencarian atau ubah filter
                        status proyek.
                    </p>
                    <button
                        v-if="projectSearch || selectedStatusFilter !== 'all'"
                        type="button"
                        class="mt-4 inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                        @click="resetFilters"
                    >
                        Reset Filter
                    </button>
                </div>
            </section>

            <!-- Right: Analytical Breakdowns -->
            <aside class="space-y-5 xl:sticky xl:top-20">
                <!-- Task Distribution Card (Crisp Interactive SVG Donut) -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2
                                class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                            >
                                Distribusi Tugas
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                Komposisi status seluruh tugas ruang kerja.
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-[11px] font-semibold whitespace-nowrap text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-300"
                        >
                            {{ totalTasks }} total
                        </span>
                    </div>

                    <!-- Interactive SVG Ring -->
                    <div class="mt-5 flex flex-col items-center">
                        <div class="relative h-40 w-40">
                            <svg
                                viewBox="0 0 160 160"
                                class="h-full w-full -rotate-90"
                                role="img"
                                :aria-label="`Total ${totalTasks} tugas, ${completionRate}% selesai`"
                            >
                                <!-- Base Track -->
                                <circle
                                    cx="80"
                                    cy="80"
                                    :r="DONUT_RADIUS"
                                    fill="none"
                                    stroke-width="18"
                                    class="stroke-surface-100 dark:stroke-surface-800"
                                />
                                <!-- Stage Segments -->
                                <circle
                                    v-for="stage in statusBreakdown"
                                    v-show="stage.count > 0"
                                    :key="stage.key"
                                    cx="80"
                                    cy="80"
                                    :r="DONUT_RADIUS"
                                    fill="none"
                                    :stroke="stage.color"
                                    :stroke-width="
                                        hoveredStage === stage.key ? 21 : 18
                                    "
                                    :stroke-dasharray="stage.dashArray"
                                    :stroke-dashoffset="stage.dashOffset"
                                    stroke-linecap="butt"
                                    class="cursor-pointer transition-all duration-200"
                                    :class="
                                        hoveredStage &&
                                        hoveredStage !== stage.key
                                            ? 'opacity-30'
                                            : 'opacity-100'
                                    "
                                    @mouseenter="hoveredStage = stage.key"
                                    @mouseleave="hoveredStage = null"
                                />
                            </svg>

                            <div
                                class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center"
                            >
                                <p
                                    class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                >
                                    {{ donutCenterReadout.primary }}
                                </p>
                                <p
                                    class="mt-1 text-[10px] font-bold tracking-[0.08em] text-surface-500 uppercase dark:text-surface-400"
                                >
                                    {{ donutCenterReadout.secondary }}
                                </p>
                            </div>
                        </div>

                        <p
                            class="mt-3 text-xs font-medium text-surface-600 tabular-nums dark:text-surface-300"
                        >
                            {{ donutCenterReadout.detail }}
                        </p>
                    </div>

                    <!-- Interactive Stages Legend -->
                    <div
                        class="mt-5 space-y-1 border-t border-surface-200/80 pt-4 dark:border-surface-800"
                    >
                        <button
                            v-for="status in statusBreakdown"
                            :key="status.key"
                            type="button"
                            class="flex w-full items-center justify-between rounded-lg px-2 py-1.5 text-xs transition"
                            :class="
                                hoveredStage === status.key
                                    ? 'bg-surface-100/90 dark:bg-surface-800/80'
                                    : 'hover:bg-surface-50 dark:hover:bg-surface-800/40'
                            "
                            @mouseenter="hoveredStage = status.key"
                            @mouseleave="hoveredStage = null"
                            @focus="hoveredStage = status.key"
                            @blur="hoveredStage = null"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="h-2.5 w-2.5 shrink-0 rounded-full"
                                    :style="{ backgroundColor: status.color }"
                                />
                                <span
                                    class="truncate font-medium text-surface-700 dark:text-surface-200"
                                >
                                    {{ status.label }}
                                </span>
                            </div>
                            <div
                                class="flex items-center gap-2 font-mono tabular-nums"
                            >
                                <span
                                    class="font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{ status.count }}
                                </span>
                                <span
                                    class="w-9 text-right text-[11px] text-surface-500 dark:text-surface-400"
                                >
                                    {{ status.percent }}%
                                </span>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Project Status Summary Card (Zero orphan tiles) -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2
                                class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                            >
                                Sebaran Status Proyek
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                Ringkasan {{ projects.length }} proyek
                                terdaftar.
                            </p>
                        </div>
                        <span
                            class="rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-2 py-0.5 font-mono text-[11px] font-bold text-[#1D5E4C] tabular-nums dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            {{ averageProjectProgress }}%
                        </span>
                    </div>

                    <!-- Stacked Multi-Bar -->
                    <div
                        v-if="projects.length > 0"
                        class="mt-4 flex h-2 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            v-for="item in projectStatusSummary"
                            v-show="item.count > 0"
                            :key="item.key"
                            class="h-full transition-all"
                            :class="item.bar"
                            :style="{ width: `${item.percent}%` }"
                            :title="`${item.label}: ${item.count} (${item.percent}%)`"
                        />
                    </div>

                    <!-- Clean Aligned Breakdown List -->
                    <div class="mt-4 space-y-2.5">
                        <div
                            v-for="item in projectStatusSummary"
                            :key="item.key"
                            class="grid grid-cols-[96px_minmax(0,1fr)_56px] items-center gap-3 text-xs"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="h-2 w-2 shrink-0 rounded-full"
                                    :class="item.dot"
                                />
                                <span
                                    class="truncate font-medium text-surface-700 dark:text-surface-300"
                                >
                                    {{ item.label }}
                                </span>
                            </div>

                            <div
                                class="h-1.5 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="item.bar"
                                    :style="{ width: `${item.percent}%` }"
                                />
                            </div>

                            <div
                                class="flex items-baseline justify-end gap-1.5 font-mono tabular-nums"
                            >
                                <span
                                    class="font-semibold text-surface-900 dark:text-surface-100"
                                >
                                    {{ item.count }}
                                </span>
                                <span
                                    class="text-[10.5px] text-surface-500 dark:text-surface-400"
                                >
                                    {{ item.percent }}%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>
