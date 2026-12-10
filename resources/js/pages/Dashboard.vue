<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage, Link } from '@inertiajs/vue3';
import { gsap } from 'gsap';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { prefersReducedMotion } from '@/lib/motion';
import {
    Activity,
    AlertCircle,
    ArrowUpRight,
    Calendar,
    CalendarDays,
    CheckCircle2,
    CheckSquare,
    ChevronLeft,
    ChevronRight,
    Clock,
    FolderKanban,
    GanttChartSquare,
    LayoutDashboard,
    Plus,
    TrendingUp,
    Users,
} from '@lucide/vue';
import projects from '@/routes/projects';
import tasks from '@/routes/tasks';
import type {
    DashboardStats,
    UpcomingDeadline,
    RecentActivity,
    ProjectProgress,
    TaskStatus,
} from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const userTimezone = computed(
    () => (page.props.userTimezone as string | undefined) || undefined,
);

const canViewTasks = computed(() =>
    (user.value?.permissions ?? []).includes('tasks.view'),
);
const canCreateTasks = computed(() =>
    (user.value?.permissions ?? []).includes('tasks.create'),
);
const canViewCalendar = computed(() =>
    (user.value?.permissions ?? []).includes('calendar.view'),
);
const canViewReports = computed(() =>
    (user.value?.permissions ?? []).includes('reports.view'),
);

const stats = computed(() => page.props.stats as DashboardStats | undefined);
const tasksByStatus = computed(
    () =>
        page.props.tasks_by_status as
            | Partial<Record<TaskStatus, number>>
            | undefined,
);
const upcomingDeadlines = computed(
    () =>
        (page.props.upcoming_deadlines as UpcomingDeadline[] | undefined) ?? [],
);
const recentActivities = computed(
    () => (page.props.recent_activities as RecentActivity[] | undefined) ?? [],
);
const projectProgress = computed(
    () => (page.props.project_progress as ProjectProgress[] | undefined) ?? [],
);

interface FocusMetrics {
    on_time_rate: number;
    urgent_tasks_count: number;
    review_tasks_count: number;
    due_this_week_count: number;
    completed_tasks_count: number;
    total_tasks_count: number;
    completion_rate: number;
    my_tasks_count: number;
    overdue_count: number;
}

const focusMetrics = computed<FocusMetrics>(() => {
    const raw = page.props.focus_metrics as FocusMetrics | undefined;
    if (raw) return raw;
    return {
        on_time_rate: 100,
        urgent_tasks_count: 0,
        review_tasks_count: 0,
        due_this_week_count: 0,
        completed_tasks_count: 0,
        total_tasks_count: 0,
        completion_rate: 0,
        my_tasks_count: stats.value?.my_tasks_count ?? 0,
        overdue_count: stats.value?.overdue_count ?? 0,
    };
});

// Timezone-safe current date & greeting
function getTodayDate(tz?: string): Date {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: tz,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(new Date());
        const get = (type: string): number =>
            Number(parts.find((p) => p.type === type)?.value);
        const y = get('year');
        const m = get('month');
        const d = get('day');
        if (y && m && d) return new Date(y, m - 1, d);
    } catch {
        // Fallback to local clock
    }
    const local = new Date();
    return new Date(local.getFullYear(), local.getMonth(), local.getDate());
}

const today = computed(() => getTodayDate(userTimezone.value));

const greetingTime = computed(() => {
    let hour = new Date().getHours();
    try {
        hour = Number(
            new Intl.DateTimeFormat('en-GB', {
                timeZone: userTimezone.value,
                hour: '2-digit',
                hour12: false,
            }).format(new Date()),
        );
    } catch {
        // fallback already set
    }

    if (hour < 11) return 'Selamat Pagi';
    if (hour < 15) return 'Selamat Siang';
    if (hour < 18) return 'Selamat Sore';
    return 'Selamat Malam';
});

const todayEyebrow = computed(() =>
    today.value.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);

// Pipeline distribution & mathematically honest KPI derivations
const todoCount = computed(() => tasksByStatus.value?.todo ?? 0);
const inProgressCount = computed(() => tasksByStatus.value?.in_progress ?? 0);
const reviewCount = computed(() => tasksByStatus.value?.review ?? 0);
const doneCount = computed(() => tasksByStatus.value?.done ?? 0);
const totalTasks = computed(
    () =>
        todoCount.value +
        inProgressCount.value +
        reviewCount.value +
        doneCount.value,
);

const todoPct = computed(() =>
    totalTasks.value
        ? Math.round((todoCount.value / totalTasks.value) * 100)
        : 0,
);
const inProgressPct = computed(() =>
    totalTasks.value
        ? Math.round((inProgressCount.value / totalTasks.value) * 100)
        : 0,
);
const reviewPct = computed(() =>
    totalTasks.value
        ? Math.round((reviewCount.value / totalTasks.value) * 100)
        : 0,
);
const donePct = computed(() =>
    totalTasks.value
        ? Math.round((doneCount.value / totalTasks.value) * 100)
        : 0,
);

const activeTasksCount = computed(() => stats.value?.active_tasks_count ?? 0);
const overdueCount = computed(() => stats.value?.overdue_count ?? 0);
const myTasksCount = computed(() => stats.value?.my_tasks_count ?? 0);

const myTasksSharePct = computed(() =>
    activeTasksCount.value > 0
        ? Math.min(
              100,
              Math.round((myTasksCount.value / activeTasksCount.value) * 100),
          )
        : 0,
);

const onTimeTasksCount = computed(() =>
    Math.max(0, activeTasksCount.value - overdueCount.value),
);

const overdueSharePct = computed(() =>
    activeTasksCount.value > 0
        ? Math.min(
              100,
              Math.round((overdueCount.value / activeTasksCount.value) * 100),
          )
        : 0,
);

// Interactive Pipeline Donut Chart
const hoveredStageKey = ref<string | null>(null);

interface PipelineStage {
    key: string;
    label: string;
    count: number;
    pct: number;
    strokeClass: string;
    dotClass: string;
    barClass: string;
}

const pipelineStages = computed<PipelineStage[]>(() => [
    {
        key: 'done',
        label: 'Selesai',
        count: doneCount.value,
        pct: donePct.value,
        strokeClass: 'stroke-[#2F7A65] dark:stroke-[#58B499]',
        dotClass: 'bg-[#2F7A65] dark:bg-[#58B499]',
        barClass: 'bg-[#2F7A65] dark:bg-[#58B499]',
    },
    {
        key: 'in_progress',
        label: 'Sedang Proses',
        count: inProgressCount.value,
        pct: inProgressPct.value,
        strokeClass: 'stroke-[#47A389]',
        dotClass: 'bg-[#47A389]',
        barClass: 'bg-[#47A389]',
    },
    {
        key: 'review',
        label: 'Peninjauan',
        count: reviewCount.value,
        pct: reviewPct.value,
        strokeClass: 'stroke-[#E5A800] dark:stroke-[#FFC107]',
        dotClass: 'bg-[#E5A800] dark:bg-[#FFC107]',
        barClass: 'bg-[#E5A800] dark:bg-[#FFC107]',
    },
    {
        key: 'todo',
        label: 'Belum Mulai',
        count: todoCount.value,
        pct: todoPct.value,
        strokeClass: 'stroke-surface-300 dark:stroke-surface-600',
        dotClass: 'bg-surface-300 dark:bg-surface-600',
        barClass: 'bg-surface-300 dark:bg-surface-600',
    },
]);

const DONUT_RADIUS = 50;
const DONUT_CIRCUMFERENCE = 2 * Math.PI * DONUT_RADIUS;

const donutSegments = computed(() => {
    if (totalTasks.value === 0) return [];
    const nonZero = pipelineStages.value.filter((s) => s.count > 0);
    const gapPx = nonZero.length > 1 ? 3 : 0;
    let cumulativeFraction = 0;

    return nonZero.map((stage) => {
        const fraction = stage.count / totalTasks.value;
        const rawLength = fraction * DONUT_CIRCUMFERENCE;
        const dashLength = Math.max(2, rawLength - gapPx);
        const dashOffset = -cumulativeFraction * DONUT_CIRCUMFERENCE;
        cumulativeFraction += fraction;

        return {
            ...stage,
            dashArray: `${dashLength.toFixed(2)} ${(DONUT_CIRCUMFERENCE - dashLength).toFixed(2)}`,
            dashOffset: dashOffset.toFixed(2),
        };
    });
});

const activeStageReadout = computed(() => {
    if (!hoveredStageKey.value) return null;
    return (
        pipelineStages.value.find((s) => s.key === hoveredStageKey.value) ??
        null
    );
});

// Master-detail project selection (synced with comparative project progress bars!)
const visibleProjects = computed(() => projectProgress.value.slice(0, 5));
const selectedProjectId = ref<number | null>(null);

watch(
    visibleProjects,
    (list) => {
        if (list.length === 0) {
            selectedProjectId.value = null;
            return;
        }
        if (!list.some((p) => p.id === selectedProjectId.value)) {
            selectedProjectId.value = list[0].id;
        }
    },
    { immediate: true },
);

const selectedProject = computed(
    () =>
        visibleProjects.value.find((p) => p.id === selectedProjectId.value) ??
        visibleProjects.value[0] ??
        null,
);

function projectInitials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
}

// Interactive Mini Calendar
const calendarCursor = ref(
    new Date(today.value.getFullYear(), today.value.getMonth(), 1),
);
const selectedDateKey = ref<string | null>(null);

function toDateKey(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

const todayKey = computed(() => toDateKey(today.value));

const isViewingCurrentMonth = computed(
    () =>
        calendarCursor.value.getFullYear() === today.value.getFullYear() &&
        calendarCursor.value.getMonth() === today.value.getMonth(),
);

function shiftCalendarMonth(delta: number): void {
    calendarCursor.value = new Date(
        calendarCursor.value.getFullYear(),
        calendarCursor.value.getMonth() + delta,
        1,
    );
}

function resetCalendarToToday(): void {
    calendarCursor.value = new Date(
        today.value.getFullYear(),
        today.value.getMonth(),
        1,
    );
    selectedDateKey.value = todayKey.value;
}

const calendarMonthLabel = computed(() =>
    calendarCursor.value.toLocaleDateString('id-ID', {
        month: 'long',
        year: 'numeric',
    }),
);

const weekdayHeaders = ['SN', 'SL', 'RB', 'KM', 'JM', 'SB', 'MG'];

const deadlinesByDate = computed(() => {
    const map = new Map<string, UpcomingDeadline[]>();
    for (const item of upcomingDeadlines.value) {
        if (!item.due_date) continue;
        const key = item.due_date.slice(0, 10);
        const list = map.get(key) ?? [];
        list.push(item);
        map.set(key, list);
    }
    return map;
});

const calendarDays = computed(() => {
    const year = calendarCursor.value.getFullYear();
    const month = calendarCursor.value.getMonth();
    const firstDay = new Date(year, month, 1);
    const startOffset = (firstDay.getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const totalCells = Math.ceil((startOffset + daysInMonth) / 7) * 7;

    const cells: Array<{
        key: string;
        day: number;
        inMonth: boolean;
        isToday: boolean;
        tasks: UpcomingDeadline[];
        hasOverdue: boolean;
    }> = [];

    for (let i = 0; i < totalCells; i++) {
        const d = new Date(year, month, i - startOffset + 1);
        const key = toDateKey(d);
        const dayTasks = deadlinesByDate.value.get(key) ?? [];
        cells.push({
            key,
            day: d.getDate(),
            inMonth: d.getMonth() === month,
            isToday: key === todayKey.value,
            tasks: dayTasks,
            hasOverdue: dayTasks.some(
                (t) =>
                    t.deadline_urgency === 'overdue' ||
                    t.deadline_urgency === 'critical',
            ),
        });
    }

    return cells;
});

const selectedDateTasks = computed(() => {
    if (!selectedDateKey.value) return [];
    return deadlinesByDate.value.get(selectedDateKey.value) ?? [];
});

const selectedDateLabel = computed(() => {
    if (!selectedDateKey.value) return '';
    const [y, m, d] = selectedDateKey.value.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
});

function toggleCalendarDate(key: string): void {
    selectedDateKey.value = selectedDateKey.value === key ? null : key;
}

// Feed switcher (Tenggat vs Aktivitas)
const feedTab = ref<'deadlines' | 'activities'>(
    canViewTasks.value && upcomingDeadlines.value.length > 0
        ? 'deadlines'
        : recentActivities.value.length > 0
          ? 'activities'
          : canViewTasks.value
            ? 'deadlines'
            : 'activities',
);

function formatRelative(dateStr: string): string {
    try {
        const d = new Date(dateStr);
        const diffMs = Date.now() - d.getTime();
        const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
        if (diffDays === 0) return 'Hari ini';
        if (diffDays === 1) return 'Kemarin';
        if (diffDays > 1 && diffDays < 7) return `${diffDays} hr lalu`;
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
        });
    } catch {
        return dateStr;
    }
}

function formatShortDate(dateStr: string | null | undefined): string {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
        });
    } catch {
        return dateStr;
    }
}

function formatProjectDateRange(
    start?: string | null,
    end?: string | null,
): string | null {
    if (!start && !end) return null;
    if (start && end) {
        return `${formatShortDate(start)} – ${formatShortDate(end)}`;
    }
    return formatShortDate(start ?? end);
}

function getUrgencyMeta(urgency: string): {
    label: string;
    dotClass: string;
    badgeClass: string;
} {
    if (urgency === 'overdue') {
        return {
            label: 'Terlambat',
            dotClass: 'bg-[#E0A300] dark:bg-[#FFC107]',
            badgeClass:
                'border-[#FFC107]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFE082]',
        };
    }
    if (urgency === 'critical') {
        return {
            label: 'Hari Ini',
            dotClass: 'bg-[#FFC107]',
            badgeClass:
                'border-[#FFC107]/45 bg-[#FFF9E6] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]',
        };
    }
    if (urgency === 'warning') {
        return {
            label: 'Segera',
            dotClass: 'bg-[#FFD54F]',
            badgeClass:
                'border-[#FFC107]/35 bg-[#FFFBEF] text-[#8A6100] dark:border-[#FFC107]/25 dark:bg-[#FFC107]/12 dark:text-[#FFE082]',
        };
    }
    return {
        label: 'Terjadwal',
        dotClass: 'bg-[#47A389]',
        badgeClass:
            'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    };
}

// Restrained choreographed entrance stagger (respects prefers-reduced-motion)
const dashboardRootRef = ref<HTMLElement | null>(null);
let gsapCtx: gsap.Context | null = null;

onMounted(() => {
    if (!dashboardRootRef.value || prefersReducedMotion()) return;
    gsapCtx = gsap.context(() => {
        gsap.from('.dash-stagger', {
            y: 10,
            opacity: 0,
            duration: 0.34,
            stagger: 0.045,
            ease: 'power2.out',
            clearProps: 'transform,opacity',
        });
    }, dashboardRootRef.value);
});

onBeforeUnmount(() => {
    gsapCtx?.revert();
    gsapCtx = null;
});
</script>

<template>
    <div ref="dashboardRootRef" class="mx-auto max-w-7xl space-y-5 pb-6">
        <!-- ============================================================== -->
        <!-- 1. EXECUTIVE EDITORIAL PAGE HEADER                              -->
        <!-- ============================================================== -->
        <PageHeader
            :icon="LayoutDashboard"
            banner="analytics"
            :eyebrow="`Ringkasan Eksekutif · ${todayEyebrow}`"
            :title="`${greetingTime}, ${user?.name ?? ''}`"
        >
            <template #description>
                <template v-if="canViewTasks">
                    Saat ini terdapat
                    <strong
                        class="font-semibold text-surface-800 dark:text-surface-200"
                    >
                        {{ activeTasksCount }} tugas berjalan
                    </strong>
                    di
                    <strong
                        class="font-semibold text-surface-800 dark:text-surface-200"
                    >
                        {{ stats?.projects_count ?? 0 }} proyek aktif
                    </strong>
                    <template v-if="overdueCount > 0">
                        dengan
                        <strong
                            class="font-semibold text-[#8A5D00] dark:text-[#FFD54F]"
                        >
                            {{ overdueCount }} tugas melewati tenggat
                        </strong>
                        yang perlu ditindaklanjuti.
                    </template>
                    <template v-else>
                        dengan seluruh tenggat dalam kendali tim.
                    </template>
                </template>
                <template v-else>
                    Ringkasan
                    <strong
                        class="font-semibold text-surface-800 dark:text-surface-200"
                    >
                        {{ stats?.projects_count ?? 0 }} proyek aktif
                    </strong>
                    bersama
                    <strong
                        class="font-semibold text-surface-800 dark:text-surface-200"
                    >
                        {{ stats?.team_members_count ?? 0 }} anggota tim
                    </strong>
                    di ruang kerja Anda.
                </template>
            </template>

            <template #actions>
                <Link
                    href="/timeline"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:bg-[#142621] dark:hover:text-[#7AD4BA]"
                >
                    <GanttChartSquare
                        class="h-3.5 w-3.5 text-[#47A389]"
                        aria-hidden="true"
                    />
                    <span>Linimasa</span>
                </Link>

                <Link
                    v-if="canViewReports"
                    href="/reports"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:bg-[#142621] dark:hover:text-[#7AD4BA]"
                >
                    <FolderKanban
                        class="h-3.5 w-3.5 text-[#47A389]"
                        aria-hidden="true"
                    />
                    <span>Laporan KPI</span>
                </Link>

                <Link
                    v-if="canCreateTasks"
                    :href="tasks.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.5]" aria-hidden="true" />
                    <span>Buat Tugas</span>
                </Link>
            </template>
        </PageHeader>

        <!-- ============================================================== -->
        <!-- 2. ROW 1: PRECISION 4-COLUMN KPI METRIC CARDS                   -->
        <!-- ============================================================== -->
        <section
            class="grid grid-cols-1 gap-4 sm:grid-cols-2"
            :class="canViewTasks ? 'xl:grid-cols-4' : 'xl:grid-cols-2'"
            aria-label="Indikator kinerja utama"
        >
            <!-- KPI 1: Proyek Aktif -->
            <Link
                :href="projects.index.url()"
                class="dash-stagger group flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#47A389]/50 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Proyek Aktif
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] transition-colors group-hover:bg-[#35836C] group-hover:text-white dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA] dark:group-hover:bg-[#47A389] dark:group-hover:text-[#081A15]"
                        aria-hidden="true"
                    >
                        <FolderKanban class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ stats?.projects_count ?? 0 }}
                    </span>
                    <span
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        dari {{ projectProgress.length }} dipantau
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>Rata-rata tuntas</span>
                        <span
                            class="font-mono font-semibold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                        >
                            {{ focusMetrics.completion_rate }}%
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full bg-[#47A389] transition-all duration-500"
                            :style="{
                                width: `${focusMetrics.completion_rate}%`,
                            }"
                        />
                    </div>
                </div>
            </Link>

            <!-- KPI 2: Tugas Saya (Honest personal ratio + team context) -->
            <Link
                v-if="canViewTasks"
                :href="tasks.index.url()"
                class="dash-stagger group flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#47A389]/50 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45"
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Tugas Saya
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-surface-50 text-surface-600 transition-colors group-hover:border-[#47A389]/40 group-hover:bg-[#F2FAF7] group-hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-surface-800/80 dark:text-surface-300 dark:group-hover:bg-[#47A389]/20 dark:group-hover:text-[#7AD4BA]"
                        aria-hidden="true"
                    >
                        <CheckSquare class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ myTasksCount }}
                    </span>
                    <span
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        / {{ activeTasksCount }} tugas tim aktif
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>Beban saya · {{ myTasksSharePct }}%</span>
                        <span
                            class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{ inProgressCount }} sedang proses
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full bg-[#35836C] transition-all duration-500 dark:bg-[#58B499]"
                            :style="{ width: `${myTasksSharePct}%` }"
                        />
                    </div>
                </div>
            </Link>

            <!-- KPI 3: Ketepatan Jadwal / Anggota Tim -->
            <component
                :is="canViewTasks ? Link : 'div'"
                :href="canViewTasks ? '/timeline' : undefined"
                class="dash-stagger group flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 dark:border-surface-800 dark:bg-[#11161C]"
                :class="
                    canViewTasks
                        ? 'hover:-translate-y-0.5 hover:border-[#47A389]/50 hover:shadow-panel dark:hover:border-[#47A389]/45'
                        : ''
                "
            >
                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        {{ canViewTasks ? 'Ketepatan Jadwal' : 'Anggota Tim' }}
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                        aria-hidden="true"
                    >
                        <TrendingUp v-if="canViewTasks" class="h-4 w-4" />
                        <Users v-else class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{
                            canViewTasks
                                ? `${focusMetrics.on_time_rate}%`
                                : (stats?.team_members_count ?? 0)
                        }}
                    </span>
                    <span
                        v-if="canViewTasks"
                        class="rounded-md border px-1.5 py-0.5 text-[10px] font-bold"
                        :class="
                            focusMetrics.on_time_rate >= 80
                                ? 'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                : 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]'
                        "
                    >
                        {{
                            focusMetrics.on_time_rate >= 80
                                ? 'Sehat'
                                : 'Perlu Pantau'
                        }}
                    </span>
                    <span
                        v-else
                        class="text-xs font-medium text-surface-400 dark:text-surface-500"
                    >
                        kolaborator aktif
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span>{{
                            canViewTasks ? 'Sesuai tenggat' : 'Proyek dikelola'
                        }}</span>
                        <span
                            class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                        >
                            {{
                                canViewTasks
                                    ? `${onTimeTasksCount}/${activeTasksCount} aktif`
                                    : `${stats?.projects_count ?? 0} proyek`
                            }}
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="
                                !canViewTasks || focusMetrics.on_time_rate >= 80
                                    ? 'bg-[#47A389]'
                                    : 'bg-[#E5A800]'
                            "
                            :style="{
                                width: `${canViewTasks ? focusMetrics.on_time_rate : 100}%`,
                            }"
                        />
                    </div>
                </div>
            </component>

            <!-- KPI 4: Perlu Tindakan (Restrained architectural amber rail, honest proportion) -->
            <Link
                v-if="canViewTasks"
                :href="tasks.index.url()"
                class="dash-stagger group relative flex flex-col justify-between overflow-hidden rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-[#E5A800]/65 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#FFC107]/45"
            >
                <!-- Subtle 3px left semantic rail instead of garish full yellow outline -->
                <span
                    v-if="overdueCount > 0"
                    class="pointer-events-none absolute inset-y-0 left-0 w-[3px] bg-[#E0A300] dark:bg-[#FFC107]"
                    aria-hidden="true"
                />

                <div class="flex items-center justify-between gap-3">
                    <span
                        class="text-xs font-semibold text-surface-500 dark:text-surface-400"
                    >
                        Perlu Tindakan
                    </span>
                    <span
                        class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border"
                        :class="
                            overdueCount > 0
                                ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#9A6B00] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]'
                                : 'border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]'
                        "
                        aria-hidden="true"
                    >
                        <AlertCircle v-if="overdueCount > 0" class="h-4 w-4" />
                        <CheckCircle2 v-else class="h-4 w-4" />
                    </span>
                </div>

                <div class="mt-3.5 flex items-baseline gap-2">
                    <span
                        class="font-mono text-[28px] leading-none font-bold tracking-tight tabular-nums"
                        :class="
                            overdueCount > 0
                                ? 'text-[#8A5D00] dark:text-[#FFD54F]'
                                : 'text-surface-950 dark:text-surface-50'
                        "
                    >
                        {{ overdueCount }}
                    </span>
                    <span
                        v-if="overdueCount > 0"
                        class="rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-1.5 py-0.5 text-[10px] font-bold text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/16 dark:text-[#FFE082]"
                    >
                        Lewat Tenggat
                    </span>
                    <span
                        v-else
                        class="text-xs font-semibold text-[#1D5E4C] dark:text-[#7AD4BA]"
                    >
                        Terkendali
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div
                        class="flex items-center justify-between text-[11px] text-surface-500 dark:text-surface-400"
                    >
                        <span
                            >Pekan ini:
                            <strong
                                class="font-mono font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                                >{{ focusMetrics.due_this_week_count }}</strong
                            ></span
                        >
                        <span class="font-mono tabular-nums">
                            {{ focusMetrics.review_tasks_count }} tinjauan
                        </span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="
                                overdueCount > 0
                                    ? 'bg-[#E0A300] dark:bg-[#FFC107]'
                                    : 'bg-[#47A389]'
                            "
                            :style="{
                                width: `${overdueCount > 0 ? overdueSharePct : 100}%`,
                            }"
                        />
                    </div>
                </div>
            </Link>
        </section>

        <!-- ============================================================== -->
        <!-- 3. ROW 2: TRUTHFUL ANALYTICS (8) + INTERACTIVE CALENDAR (4)     -->
        <!-- ============================================================== -->
        <section class="grid grid-cols-1 items-stretch gap-5 lg:grid-cols-12">
            <!-- Left 8 cols: Unified Analytics Card (Zero double-boxing!) -->
            <div
                class="dash-stagger flex flex-col overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card lg:col-span-8 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <!-- Header -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-100 px-5 py-4 dark:border-surface-800"
                >
                    <div>
                        <h2
                            class="text-sm font-bold text-surface-950 dark:text-surface-50"
                        >
                            Progres Proyek &amp; Distribusi Pipeline
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Perbandingan capaian setiap proyek aktif dan
                            komposisi status tugas saat ini.
                        </p>
                    </div>
                    <Link
                        :href="
                            canViewTasks
                                ? tasks.index.url()
                                : projects.index.url()
                        "
                        class="inline-flex items-center gap-1 rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] px-3 py-1.5 text-xs font-semibold text-[#1D5E4C] transition hover:bg-[#35836C] hover:text-white dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA] dark:hover:bg-[#47A389] dark:hover:text-[#081A15]"
                    >
                        <span>{{
                            canViewTasks ? 'Papan Tugas' : 'Daftar Proyek'
                        }}</span>
                        <ArrowUpRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>

                <!-- Hairline-Divided 2-Zone Body (Clean single-surface editorial layout) -->
                <div
                    class="grid flex-1 grid-cols-1 divide-y divide-surface-100 md:grid-cols-12 md:divide-x md:divide-y-0 dark:divide-surface-800"
                >
                    <!-- Zone A (7 cols): Comparative Project Progress Bars (Replaces flat line chart!) -->
                    <div
                        class="flex flex-col justify-between p-5"
                        :class="
                            canViewTasks ? 'md:col-span-7' : 'md:col-span-12'
                        "
                    >
                        <div>
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <span
                                    class="font-mono text-[10.5px] font-bold tracking-[0.08em] text-surface-400 uppercase dark:text-surface-500"
                                >
                                    Capaian per Proyek
                                </span>
                                <span
                                    class="font-mono text-xs text-surface-500 tabular-nums dark:text-surface-400"
                                >
                                    Rata-rata
                                    <strong
                                        class="font-bold text-[#1D5E4C] dark:text-[#7AD4BA]"
                                    >
                                        {{ focusMetrics.completion_rate }}%
                                    </strong>
                                    ({{ doneCount }}/{{ totalTasks }})
                                </span>
                            </div>

                            <!-- Comparative Horizontal Bullet Bars -->
                            <div
                                v-if="visibleProjects.length > 0"
                                class="mt-4 space-y-3.5"
                            >
                                <button
                                    v-for="proj in visibleProjects"
                                    :key="`comp-${proj.id}`"
                                    type="button"
                                    class="group -mx-2 block w-full cursor-pointer rounded-lg p-2 text-left transition-colors"
                                    :class="
                                        selectedProject?.id === proj.id
                                            ? 'bg-[#F2FAF7]/85 dark:bg-[#47A389]/[0.10]'
                                            : 'hover:bg-surface-50 dark:hover:bg-surface-800/35'
                                    "
                                    @click="selectedProjectId = proj.id"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3"
                                    >
                                        <div
                                            class="flex min-w-0 items-center gap-2"
                                        >
                                            <span
                                                class="grid h-6 w-6 shrink-0 place-items-center rounded-md border font-mono text-[9.5px] font-bold"
                                                :class="
                                                    selectedProject?.id ===
                                                    proj.id
                                                        ? 'border-[#47A389]/40 bg-[#47A389] text-white dark:text-[#071A14]'
                                                        : 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                                                "
                                                aria-hidden="true"
                                            >
                                                {{ projectInitials(proj.name) }}
                                            </span>
                                            <span
                                                class="truncate text-xs font-semibold text-surface-900 transition-colors group-hover:text-[#1D5E4C] dark:text-surface-100 dark:group-hover:text-[#7AD4BA]"
                                                :title="proj.name"
                                            >
                                                {{ proj.name }}
                                            </span>
                                        </div>

                                        <div
                                            class="flex shrink-0 items-baseline gap-2 font-mono tabular-nums"
                                        >
                                            <span
                                                class="text-[10.5px] text-surface-400 dark:text-surface-500"
                                            >
                                                {{
                                                    proj.completed_tasks_count
                                                }}/{{ proj.tasks_count }}
                                            </span>
                                            <span
                                                class="w-9 text-right text-xs font-bold text-surface-900 dark:text-surface-50"
                                            >
                                                {{ proj.progress_percent }}%
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Bullet Track with subtle 25% / 50% / 75% benchmark ticks -->
                                    <div
                                        class="relative mt-2 h-2 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                    >
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-1/4 w-px bg-white/80 dark:bg-[#11161C]/70"
                                            aria-hidden="true"
                                        />
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-1/2 w-px bg-white/80 dark:bg-[#11161C]/70"
                                            aria-hidden="true"
                                        />
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-3/4 w-px bg-white/80 dark:bg-[#11161C]/70"
                                            aria-hidden="true"
                                        />
                                        <div
                                            class="h-full rounded-full transition-all duration-500"
                                            :class="
                                                selectedProject?.id === proj.id
                                                    ? 'bg-[#35836C] dark:bg-[#58B499]'
                                                    : 'bg-[#47A389]/80 dark:bg-[#47A389]/75'
                                            "
                                            :style="{
                                                width: `${Math.max(proj.progress_percent > 0 ? 3 : 0, proj.progress_percent)}%`,
                                            }"
                                        />
                                    </div>
                                </button>
                            </div>

                            <!-- Empty state when no active projects -->
                            <div
                                v-else
                                class="mt-6 flex flex-col items-center justify-center rounded-lg border border-dashed border-surface-200 px-4 py-8 text-center dark:border-surface-800"
                            >
                                <FolderKanban
                                    class="h-6 w-6 text-surface-300 dark:text-surface-600"
                                    aria-hidden="true"
                                />
                                <p
                                    class="mt-2 text-xs font-semibold text-surface-700 dark:text-surface-300"
                                >
                                    Belum ada proyek aktif untuk dibandingkan
                                </p>
                            </div>
                        </div>

                        <!-- Scale Benchmark Footer -->
                        <div
                            v-if="visibleProjects.length > 0"
                            class="mt-4 flex items-center justify-between border-t border-surface-100 pt-3 font-mono text-[10px] text-surface-400 dark:border-surface-800/80 dark:text-surface-500"
                        >
                            <span>0%</span>
                            <span>25%</span>
                            <span>50%</span>
                            <span>75%</span>
                            <span>100%</span>
                        </div>
                    </div>

                    <!-- Zone B (5 cols): Interactive SVG Donut Ring + Pipeline Legend -->
                    <div
                        v-if="canViewTasks"
                        class="flex flex-col justify-between bg-surface-50/40 p-5 md:col-span-5 dark:bg-[#0D1218]/65"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="font-mono text-[10.5px] font-bold tracking-[0.08em] text-surface-400 uppercase dark:text-surface-500"
                            >
                                Distribusi Status
                            </span>
                            <span
                                class="font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:text-surface-300"
                            >
                                {{ totalTasks }} tugas
                            </span>
                        </div>

                        <!-- Interactive Donut Ring -->
                        <div
                            class="my-4 flex items-center justify-center"
                            @mouseleave="hoveredStageKey = null"
                        >
                            <div class="relative h-[132px] w-[132px]">
                                <svg
                                    viewBox="0 0 128 128"
                                    class="h-full w-full -rotate-90"
                                    role="img"
                                    :aria-label="`Distribusi ${totalTasks} tugas: ${doneCount} selesai, ${inProgressCount} sedang proses, ${reviewCount} peninjauan, ${todoCount} belum mulai`"
                                >
                                    <!-- Base track ring -->
                                    <circle
                                        cx="64"
                                        cy="64"
                                        :r="DONUT_RADIUS"
                                        fill="none"
                                        stroke-width="11"
                                        class="stroke-surface-200/75 dark:stroke-surface-800"
                                    />

                                    <!-- Status Segments -->
                                    <circle
                                        v-for="seg in donutSegments"
                                        :key="seg.key"
                                        cx="64"
                                        cy="64"
                                        :r="DONUT_RADIUS"
                                        fill="none"
                                        :stroke-width="
                                            hoveredStageKey === seg.key
                                                ? 14
                                                : 11
                                        "
                                        :stroke-dasharray="seg.dashArray"
                                        :stroke-dashoffset="seg.dashOffset"
                                        stroke-linecap="butt"
                                        class="cursor-pointer transition-all duration-200"
                                        :class="seg.strokeClass"
                                        :style="{
                                            opacity:
                                                hoveredStageKey &&
                                                hoveredStageKey !== seg.key
                                                    ? 0.35
                                                    : 1,
                                        }"
                                        @mouseenter="hoveredStageKey = seg.key"
                                    >
                                        <title>
                                            {{ seg.label }}:
                                            {{ seg.count }} tugas ({{
                                                seg.pct
                                            }}%)
                                        </title>
                                    </circle>
                                </svg>

                                <!-- Centered Dynamic Readout -->
                                <div
                                    class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center"
                                >
                                    <template v-if="activeStageReadout">
                                        <span
                                            class="font-mono text-xl leading-none font-bold text-surface-950 tabular-nums dark:text-white"
                                        >
                                            {{ activeStageReadout.pct }}%
                                        </span>
                                        <span
                                            class="mt-1 max-w-[82px] truncate text-[10px] font-semibold text-surface-500 dark:text-surface-400"
                                        >
                                            {{ activeStageReadout.label }}
                                        </span>
                                    </template>
                                    <template v-else>
                                        <span
                                            class="font-mono text-xl leading-none font-bold text-surface-950 tabular-nums dark:text-white"
                                        >
                                            {{ totalTasks }}
                                        </span>
                                        <span
                                            class="mt-1 font-mono text-[9.5px] font-semibold tracking-wider text-surface-400 uppercase dark:text-surface-500"
                                        >
                                            Total Tugas
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Compact Interactive Legend Rows -->
                        <div class="space-y-1">
                            <button
                                v-for="stage in pipelineStages"
                                :key="`leg-${stage.key}`"
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between rounded-md px-2 py-1 text-xs transition-colors"
                                :class="
                                    hoveredStageKey === stage.key
                                        ? 'bg-white shadow-2xs dark:bg-surface-800/80'
                                        : 'hover:bg-white/70 dark:hover:bg-surface-800/40'
                                "
                                @mouseenter="hoveredStageKey = stage.key"
                                @mouseleave="hoveredStageKey = null"
                                @focus="hoveredStageKey = stage.key"
                                @blur="hoveredStageKey = null"
                            >
                                <span class="flex items-center gap-2">
                                    <span
                                        class="h-2 w-2 rounded-[2px]"
                                        :class="stage.dotClass"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="font-medium text-surface-700 dark:text-surface-300"
                                    >
                                        {{ stage.label }}
                                    </span>
                                </span>
                                <span
                                    class="flex items-baseline gap-1.5 font-mono tabular-nums"
                                >
                                    <span
                                        class="font-bold text-surface-900 dark:text-surface-100"
                                    >
                                        {{ stage.count }}
                                    </span>
                                    <span
                                        class="w-8 text-right text-[10px] text-surface-400"
                                    >
                                        {{ stage.pct }}%
                                    </span>
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right 4 cols: Interactive Mini Calendar -->
            <div
                class="dash-stagger flex flex-col justify-between overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card lg:col-span-4 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div class="p-5 pb-3">
                    <!-- Minimalist Editorial Month Header -->
                    <div
                        class="flex items-center justify-between border-b border-surface-100 pb-3.5 dark:border-surface-800"
                    >
                        <div class="flex items-center gap-2">
                            <h2
                                class="text-sm font-bold text-surface-950 capitalize dark:text-surface-50"
                            >
                                {{ calendarMonthLabel }}
                            </h2>
                        </div>

                        <div class="flex items-center gap-1">
                            <button
                                v-if="!isViewingCurrentMonth"
                                type="button"
                                class="mr-1 cursor-pointer rounded-md border border-surface-200/90 bg-surface-50 px-2 py-1 text-[10.5px] font-semibold text-surface-600 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-surface-900 dark:text-surface-300"
                                @click="resetCalendarToToday"
                            >
                                Hari ini
                            </button>
                            <button
                                type="button"
                                class="grid h-7 w-7 cursor-pointer place-items-center rounded-lg border border-surface-200/80 text-surface-500 transition hover:border-[#47A389]/50 hover:bg-[#F2FAF7] hover:text-[#1D5E4C] dark:border-surface-800 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                                aria-label="Bulan sebelumnya"
                                @click="shiftCalendarMonth(-1)"
                            >
                                <ChevronLeft
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                class="grid h-7 w-7 cursor-pointer place-items-center rounded-lg border border-surface-200/80 text-surface-500 transition hover:border-[#47A389]/50 hover:bg-[#F2FAF7] hover:text-[#1D5E4C] dark:border-surface-800 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                                aria-label="Bulan berikutnya"
                                @click="shiftCalendarMonth(1)"
                            >
                                <ChevronRight
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Weekday Row -->
                    <div
                        class="mt-3 grid grid-cols-7 text-center font-mono text-[10px] font-semibold tracking-wider text-surface-400 dark:text-surface-500"
                    >
                        <span v-for="day in weekdayHeaders" :key="day">
                            {{ day }}
                        </span>
                    </div>

                    <!-- Interactive Day Grid -->
                    <div class="mt-1.5 grid grid-cols-7 gap-y-0.5 text-center">
                        <button
                            v-for="cell in calendarDays"
                            :key="cell.key"
                            type="button"
                            class="group relative flex cursor-pointer flex-col items-center justify-center rounded-lg py-1 transition-colors focus-visible:ring-2 focus-visible:ring-[#47A389] focus-visible:outline-hidden"
                            :class="
                                selectedDateKey === cell.key && !cell.isToday
                                    ? 'bg-[#F2FAF7] ring-1 ring-[#47A389]/55 dark:bg-[#47A389]/18 dark:ring-[#47A389]/50'
                                    : 'hover:bg-surface-50 dark:hover:bg-surface-800/60'
                            "
                            :aria-label="`${cell.day} ${calendarMonthLabel}${cell.tasks.length > 0 ? `, ${cell.tasks.length} tenggat` : ''}`"
                            :aria-pressed="selectedDateKey === cell.key"
                            @click="toggleCalendarDate(cell.key)"
                        >
                            <span
                                class="grid h-7 w-7 place-items-center rounded-lg font-mono text-[11px] tabular-nums transition-colors"
                                :class="
                                    cell.isToday
                                        ? 'bg-[#16332B] font-bold text-white shadow-2xs dark:bg-[#47A389] dark:text-[#071A14]'
                                        : cell.inMonth
                                          ? 'font-medium text-surface-800 dark:text-surface-200'
                                          : 'text-surface-300 dark:text-surface-600'
                                "
                            >
                                {{ cell.day }}
                            </span>
                            <span
                                class="mt-0.5 h-1.5 w-1.5 rounded-full"
                                :class="
                                    cell.tasks.length === 0
                                        ? 'bg-transparent'
                                        : cell.hasOverdue
                                          ? 'bg-[#E0A300] dark:bg-[#FFC107]'
                                          : 'bg-[#47A389]'
                                "
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </div>

                <!-- Contextual Agenda Preview Footer -->
                <div
                    class="border-t border-surface-100 bg-surface-50/65 px-4 py-3 dark:border-surface-800 dark:bg-[#0D1218]/75"
                >
                    <template v-if="selectedDateKey">
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="font-mono text-[10px] font-bold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                            >
                                {{ selectedDateLabel }}
                            </span>
                            <button
                                type="button"
                                class="cursor-pointer text-[10.5px] font-semibold text-surface-400 hover:text-surface-700 dark:hover:text-surface-200"
                                @click="selectedDateKey = null"
                            >
                                Ringkas
                            </button>
                        </div>

                        <div
                            v-if="selectedDateTasks.length > 0"
                            class="mt-2 space-y-1.5"
                        >
                            <Link
                                v-for="item in selectedDateTasks.slice(0, 2)"
                                :key="`cal-task-${item.id}`"
                                :href="`/tasks/${item.id}`"
                                class="flex items-center justify-between gap-2 rounded-md border border-surface-200/80 bg-white px-2.5 py-1.5 text-xs transition hover:border-[#47A389]/50 dark:border-surface-800 dark:bg-[#11161C]"
                            >
                                <span
                                    class="flex min-w-0 items-center gap-1.5 truncate font-medium text-surface-800 dark:text-surface-200"
                                >
                                    <span
                                        class="h-1.5 w-1.5 shrink-0 rounded-full"
                                        :class="
                                            getUrgencyMeta(
                                                item.deadline_urgency,
                                            ).dotClass
                                        "
                                        aria-hidden="true"
                                    />
                                    <span class="truncate">{{
                                        item.title
                                    }}</span>
                                </span>
                                <ArrowUpRight
                                    class="h-3 w-3 shrink-0 text-surface-400"
                                    aria-hidden="true"
                                />
                            </Link>
                            <p
                                v-if="selectedDateTasks.length > 2"
                                class="font-mono text-[10px] text-surface-500"
                            >
                                +{{ selectedDateTasks.length - 2 }} tenggat
                                lainnya
                            </p>
                        </div>
                        <p
                            v-else
                            class="mt-1.5 text-[11px] text-surface-500 dark:text-surface-400"
                        >
                            Tidak ada tenggat terjadwal pada tanggal ini.
                        </p>
                    </template>

                    <div
                        v-else
                        class="flex items-center justify-between gap-2 text-xs"
                    >
                        <div
                            class="flex items-center gap-2 text-[11px] font-medium text-surface-600 dark:text-surface-300"
                        >
                            <span
                                class="h-2 w-2 shrink-0 rounded-full bg-[#E0A300] dark:bg-[#FFC107]"
                                aria-hidden="true"
                            />
                            <span class="tabular-nums">
                                {{ upcomingDeadlines.length }} tenggat aktif ·
                                klik tanggal
                            </span>
                        </div>
                        <Link
                            v-if="canViewCalendar"
                            href="/calendar"
                            class="inline-flex shrink-0 items-center gap-1 text-[11px] font-bold text-[#1D5E4C] transition hover:text-[#123E32] dark:text-[#7AD4BA] dark:hover:text-[#A4E8D4]"
                        >
                            <Calendar class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Kalender</span>
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================== -->
        <!-- 4. ROW 3: BALANCED PORTFOLIO MASTER-DETAIL (8) + FEED (4)       -->
        <!-- ============================================================== -->
        <section class="grid grid-cols-1 items-stretch gap-5 lg:grid-cols-12">
            <!-- Left 8 cols: Proyek Berjalan (Zero dead space, unified stat strip) -->
            <div
                class="dash-stagger flex flex-col overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card lg:col-span-8 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <!-- Header -->
                <div
                    class="flex items-center justify-between gap-3 border-b border-surface-100 px-5 py-4 dark:border-surface-800"
                >
                    <div class="flex items-center gap-2.5">
                        <h2
                            class="text-sm font-bold text-surface-950 dark:text-surface-50"
                        >
                            Proyek Berjalan
                        </h2>
                        <span
                            class="rounded-md border border-[#47A389]/25 bg-[#F2FAF7] px-2 py-0.5 font-mono text-[10px] font-bold text-[#1D5E4C] tabular-nums dark:border-[#47A389]/30 dark:bg-[#47A389]/16 dark:text-[#86D9C0]"
                        >
                            {{ projectProgress.length }} proyek
                        </span>
                    </div>

                    <Link
                        :href="projects.index.url()"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-[#1D5E4C] transition hover:text-[#123E32] dark:text-[#7AD4BA] dark:hover:text-[#A4E8D4]"
                    >
                        <span>Kelola Portofolio</span>
                        <ArrowUpRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>

                <!-- Empty State -->
                <div
                    v-if="visibleProjects.length === 0"
                    class="flex flex-1 flex-col items-center justify-center px-6 py-12 text-center"
                >
                    <FolderKanban
                        class="h-8 w-8 text-surface-300 dark:text-surface-600"
                        aria-hidden="true"
                    />
                    <p
                        class="mt-2.5 text-sm font-semibold text-surface-800 dark:text-surface-200"
                    >
                        Belum ada proyek aktif
                    </p>
                    <p
                        class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                    >
                        Proyek yang berjalan akan tampil otomatis beserta detail
                        progresnya.
                    </p>
                </div>

                <!-- Balanced 2-Column Master-Detail Split -->
                <div
                    v-else
                    class="grid flex-1 grid-cols-1 divide-y divide-surface-100 md:grid-cols-12 md:divide-x md:divide-y-0 dark:divide-surface-800"
                >
                    <!-- Left 6 cols: Project Selector + Anchored Portfolio Footer -->
                    <div class="flex flex-col justify-between md:col-span-6">
                        <div
                            class="divide-y divide-surface-100 dark:divide-surface-800/70"
                        >
                            <button
                                v-for="proj in visibleProjects"
                                :key="proj.id"
                                type="button"
                                class="group relative flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3.5 text-left transition-colors focus-visible:bg-[#F5FBF9] focus-visible:outline-hidden dark:focus-visible:bg-[#0F241F]"
                                :class="
                                    selectedProject?.id === proj.id
                                        ? 'bg-[#F2FAF7]/85 dark:bg-[#0F241F]/90'
                                        : 'hover:bg-surface-50 dark:hover:bg-surface-800/35'
                                "
                                @click="selectedProjectId = proj.id"
                            >
                                <!-- Crisp Left Selection Bar -->
                                <span
                                    v-if="selectedProject?.id === proj.id"
                                    class="absolute inset-y-2 left-0 w-[3px] rounded-r-full bg-[#35836C] dark:bg-[#47A389]"
                                    aria-hidden="true"
                                />

                                <div class="flex min-w-0 items-center gap-2.5">
                                    <span
                                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border font-mono text-[10px] font-bold transition-colors"
                                        :class="
                                            selectedProject?.id === proj.id
                                                ? 'border-[#35836C] bg-[#35836C] text-white dark:border-[#47A389] dark:bg-[#47A389] dark:text-[#071A14]'
                                                : 'border-surface-200 bg-surface-50 text-surface-600 group-hover:border-[#47A389]/40 group-hover:bg-[#F2FAF7] group-hover:text-[#1D5E4C] dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                                        "
                                        aria-hidden="true"
                                    >
                                        {{ projectInitials(proj.name) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-[12.5px] font-semibold"
                                            :class="
                                                selectedProject?.id === proj.id
                                                    ? 'text-surface-950 dark:text-surface-50'
                                                    : 'text-surface-800 dark:text-surface-200'
                                            "
                                            :title="proj.name"
                                        >
                                            {{ proj.name }}
                                        </p>
                                        <p
                                            class="mt-0.5 truncate font-mono text-[10.5px] text-surface-400 tabular-nums dark:text-surface-500"
                                        >
                                            {{
                                                canViewTasks
                                                    ? `${proj.completed_tasks_count}/${proj.tasks_count} tuntas`
                                                    : 'Proyek aktif'
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <span
                                    class="shrink-0 font-mono text-[11px] font-bold tabular-nums"
                                    :class="
                                        selectedProject?.id === proj.id
                                            ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                            : 'text-surface-500 dark:text-surface-400'
                                    "
                                >
                                    {{ proj.progress_percent }}%
                                </span>
                            </button>
                        </div>

                        <!-- Bottom Portfolio Context Bar (eliminates blank void on short lists!) -->
                        <div
                            class="mt-auto flex items-center justify-between gap-2 border-t border-surface-100 bg-surface-50/55 px-4 py-3 text-[11px] dark:border-surface-800 dark:bg-[#0D1218]/65"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-medium text-surface-500 dark:text-surface-400"
                            >
                                <Users
                                    class="h-3.5 w-3.5 text-[#47A389]"
                                    aria-hidden="true"
                                />
                                <span class="tabular-nums"
                                    >{{
                                        stats?.team_members_count ?? 0
                                    }}
                                    anggota tim</span
                                >
                            </span>
                            <Link
                                href="/timeline"
                                class="inline-flex items-center gap-1 font-semibold text-[#1D5E4C] transition hover:text-[#123E32] dark:text-[#7AD4BA]"
                            >
                                <span>Linimasa</span>
                                <ArrowUpRight
                                    class="h-3 w-3"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>

                    <!-- Right 6 cols: Calm Editorial Project Detail Panel -->
                    <div
                        v-if="selectedProject"
                        class="flex flex-col justify-between bg-surface-50/40 p-5 md:col-span-6 dark:bg-[#0D1218]/55"
                    >
                        <div class="space-y-4">
                            <!-- Project Title + Code + Date Range -->
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3
                                        class="truncate text-base font-bold text-surface-950 dark:text-surface-50"
                                    >
                                        {{ selectedProject.name }}
                                    </h3>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-xs text-surface-500 dark:text-surface-400"
                                    >
                                        <span>
                                            {{
                                                selectedProject.progress_percent ===
                                                100
                                                    ? 'Target penyelesaian tercapai'
                                                    : 'Aktif dalam pengerjaan tim'
                                            }}
                                        </span>
                                        <template
                                            v-if="
                                                formatProjectDateRange(
                                                    selectedProject.start_date,
                                                    selectedProject.end_date,
                                                )
                                            "
                                        >
                                            <span
                                                class="text-surface-300 dark:text-surface-700"
                                                >·</span
                                            >
                                            <span
                                                class="inline-flex items-center gap-1 font-mono text-[11px] tabular-nums"
                                            >
                                                <CalendarDays
                                                    class="h-3 w-3 text-[#47A389]"
                                                    aria-hidden="true"
                                                />
                                                {{
                                                    formatProjectDateRange(
                                                        selectedProject.start_date,
                                                        selectedProject.end_date,
                                                    )
                                                }}
                                            </span>
                                        </template>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 rounded-md border border-surface-200 bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-surface-600 dark:border-surface-700 dark:bg-[#11161C] dark:text-surface-300"
                                >
                                    PRJ-{{
                                        String(selectedProject.id).padStart(
                                            3,
                                            '0',
                                        )
                                    }}
                                </span>
                            </div>

                            <!-- Unified Hairline-Divided 3-Column Metric Strip (No clashing colored boxes!) -->
                            <div
                                class="grid grid-cols-3 divide-x divide-surface-200/80 rounded-lg border border-surface-200/80 bg-white dark:divide-surface-800 dark:border-surface-800 dark:bg-[#11161C]"
                            >
                                <div class="px-3.5 py-2.5">
                                    <p
                                        class="font-mono text-[10px] font-semibold tracking-wider text-surface-400 uppercase"
                                    >
                                        Total
                                    </p>
                                    <p
                                        class="mt-1 font-mono text-base font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                    >
                                        {{ selectedProject.tasks_count }}
                                    </p>
                                </div>
                                <div class="px-3.5 py-2.5">
                                    <p
                                        class="font-mono text-[10px] font-semibold tracking-wider text-[#2A6A58] uppercase dark:text-[#7AD4BA]"
                                    >
                                        Selesai
                                    </p>
                                    <p
                                        class="mt-1 font-mono text-base font-bold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                                    >
                                        {{
                                            selectedProject.completed_tasks_count
                                        }}
                                    </p>
                                </div>
                                <div class="px-3.5 py-2.5">
                                    <p
                                        class="font-mono text-[10px] font-semibold tracking-wider text-[#9A6B00] uppercase dark:text-[#FFD54F]"
                                    >
                                        Tersisa
                                    </p>
                                    <p
                                        class="mt-1 font-mono text-base font-bold text-surface-950 tabular-nums dark:text-surface-50"
                                    >
                                        {{
                                            Math.max(
                                                0,
                                                selectedProject.tasks_count -
                                                    selectedProject.completed_tasks_count,
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>

                            <!-- Progress Bar -->
                            <div class="space-y-1.5">
                                <div
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span
                                        class="font-medium text-surface-600 dark:text-surface-400"
                                    >
                                        Capaian Progres
                                    </span>
                                    <span
                                        class="font-mono font-bold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                                    >
                                        {{ selectedProject.progress_percent }}%
                                    </span>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-surface-200/80 dark:bg-surface-800"
                                >
                                    <div
                                        class="h-full rounded-full bg-[#47A389] transition-all duration-300"
                                        :style="{
                                            width: `${selectedProject.progress_percent}%`,
                                        }"
                                    />
                                </div>
                            </div>

                            <!-- Description -->
                            <div>
                                <p
                                    class="font-mono text-[10px] font-bold tracking-wider text-surface-400 uppercase dark:text-surface-500"
                                >
                                    Deskripsi Proyek
                                </p>
                                <p
                                    class="mt-1 line-clamp-3 text-xs leading-relaxed text-surface-600 dark:text-surface-300"
                                >
                                    {{
                                        selectedProject.description ||
                                        'Belum ada deskripsi proyek yang ditambahkan.'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="mt-5 flex flex-wrap items-center justify-end gap-2 border-t border-surface-200/70 pt-3.5 dark:border-surface-800/80"
                        >
                            <Link
                                :href="`/projects/${selectedProject.id}`"
                                class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#16332B] px-4 text-xs font-semibold text-white shadow-2xs transition hover:bg-[#35836C] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                            >
                                <span>Buka Detail Proyek</span>
                                <ArrowUpRight
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right 4 cols: Streamlined Hairline-Divided Tenggat & Aktivitas Feed -->
            <div
                class="dash-stagger flex flex-col justify-between overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card lg:col-span-4 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <!-- Header + Accessible Segmented Tab Switcher -->
                <div
                    class="flex items-center justify-between gap-2 border-b border-surface-100 px-5 py-3.5 dark:border-surface-800"
                >
                    <h2
                        class="text-sm font-bold text-surface-950 dark:text-surface-50"
                    >
                        {{
                            feedTab === 'deadlines' && canViewTasks
                                ? 'Tenggat Terdekat'
                                : 'Aktivitas Terkini'
                        }}
                    </h2>

                    <div
                        v-if="canViewTasks"
                        class="inline-flex rounded-lg border border-surface-200/80 bg-surface-100/75 p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                        role="tablist"
                        aria-label="Pilih daftar ringkasan"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="feedTab === 'deadlines'"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-semibold transition"
                            :class="
                                feedTab === 'deadlines'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="feedTab = 'deadlines'"
                        >
                            <span>Tenggat</span>
                            <span
                                v-if="upcomingDeadlines.length > 0"
                                class="font-mono text-[10px] tabular-nums opacity-70"
                            >
                                {{ upcomingDeadlines.length }}
                            </span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="feedTab === 'activities'"
                            class="cursor-pointer rounded-md px-2.5 py-1 text-[11px] font-semibold transition"
                            :class="
                                feedTab === 'activities'
                                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                    : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                            "
                            @click="feedTab = 'activities'"
                        >
                            Aktivitas
                        </button>
                    </div>
                </div>

                <!-- Hairline-Divided Feed Body (Zero noisy stacked boxes!) -->
                <div class="flex-1">
                    <!-- Deadlines List -->
                    <template v-if="feedTab === 'deadlines' && canViewTasks">
                        <div
                            v-if="upcomingDeadlines.length === 0"
                            class="flex h-full min-h-[220px] flex-col items-center justify-center px-6 py-10 text-center"
                        >
                            <CheckCircle2
                                class="h-7 w-7 text-[#47A389]"
                                aria-hidden="true"
                            />
                            <p
                                class="mt-2.5 text-xs font-semibold text-surface-800 dark:text-surface-200"
                            >
                                Tidak ada tenggat mendesak
                            </p>
                            <p
                                class="mt-1 text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                Semua tugas terjadwal dalam kondisi aman.
                            </p>
                        </div>

                        <div
                            v-else
                            class="divide-y divide-surface-100 dark:divide-surface-800/80"
                        >
                            <Link
                                v-for="task in upcomingDeadlines"
                                :key="task.id"
                                :href="`/tasks/${task.id}`"
                                class="group flex items-start justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-surface-50/90 dark:hover:bg-surface-800/30"
                            >
                                <div class="flex min-w-0 items-start gap-2.5">
                                    <span
                                        class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                                        :class="
                                            getUrgencyMeta(
                                                task.deadline_urgency,
                                            ).dotClass
                                        "
                                        aria-hidden="true"
                                    />
                                    <div class="min-w-0">
                                        <p
                                            class="line-clamp-1 text-xs font-semibold text-surface-900 transition-colors group-hover:text-[#1D5E4C] dark:text-surface-100 dark:group-hover:text-[#7AD4BA]"
                                            :title="task.title"
                                        >
                                            {{ task.title }}
                                        </p>
                                        <p
                                            class="mt-0.5 truncate text-[11px] text-surface-500 dark:text-surface-400"
                                        >
                                            {{
                                                task.project?.name ||
                                                'Proyek Tim'
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    class="flex shrink-0 flex-col items-end gap-1"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 font-mono text-[10.5px] font-semibold text-surface-600 tabular-nums dark:text-surface-300"
                                    >
                                        <Clock
                                            class="h-3 w-3 text-surface-400"
                                            aria-hidden="true"
                                        />
                                        {{ formatShortDate(task.due_date) }}
                                    </span>
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            class="rounded border px-1.5 py-0.5 text-[9.5px] leading-none font-bold"
                                            :class="
                                                getUrgencyMeta(
                                                    task.deadline_urgency,
                                                ).badgeClass
                                            "
                                        >
                                            {{
                                                getUrgencyMeta(
                                                    task.deadline_urgency,
                                                ).label
                                            }}
                                        </span>
                                        <Avatar
                                            v-if="task.assignee"
                                            :src="task.assignee.avatar"
                                            :initials="
                                                task.assignee.initials ||
                                                task.assignee.name
                                                    .slice(0, 2)
                                                    .toUpperCase()
                                            "
                                            :alt="task.assignee.name"
                                            size="xs"
                                        />
                                    </div>
                                </div>
                            </Link>
                        </div>
                    </template>

                    <!-- Recent Activities List -->
                    <template v-else>
                        <div
                            v-if="recentActivities.length === 0"
                            class="flex h-full min-h-[220px] flex-col items-center justify-center px-6 py-10 text-center"
                        >
                            <Activity
                                class="h-6 w-6 text-surface-300 dark:text-surface-600"
                                aria-hidden="true"
                            />
                            <p
                                class="mt-2 text-xs font-semibold text-surface-700 dark:text-surface-300"
                            >
                                Belum ada aktivitas tercatat
                            </p>
                        </div>

                        <div
                            v-else
                            class="divide-y divide-surface-100 dark:divide-surface-800/80"
                        >
                            <div
                                v-for="act in recentActivities.slice(0, 5)"
                                :key="act.id"
                                class="flex items-start gap-2.5 px-5 py-3"
                            >
                                <Avatar
                                    :src="act.user?.avatar"
                                    :initials="
                                        act.user?.initials ||
                                        act.user?.name
                                            ?.slice(0, 2)
                                            .toUpperCase() ||
                                        'TM'
                                    "
                                    :alt="act.user?.name || 'Anggota Tim'"
                                    size="xs"
                                    class="mt-0.5 shrink-0"
                                />

                                <div class="min-w-0 flex-1">
                                    <p
                                        class="text-xs leading-snug text-surface-700 dark:text-surface-300"
                                    >
                                        <span
                                            class="font-semibold text-surface-900 dark:text-surface-100"
                                        >
                                            {{ act.user?.name }}
                                        </span>
                                        {{ ' ' }}
                                        <span>
                                            {{
                                                act.description ||
                                                'memperbarui tugas'
                                            }}
                                        </span>
                                    </p>
                                    <div
                                        class="mt-1 flex items-center justify-between gap-2 text-[10.5px] text-surface-400"
                                    >
                                        <Link
                                            v-if="act.task?.url"
                                            :href="act.task.url"
                                            class="truncate font-semibold text-[#1D5E4C] hover:underline dark:text-[#7AD4BA]"
                                        >
                                            {{ act.task.title }}
                                        </Link>
                                        <span v-else />
                                        <span
                                            class="shrink-0 font-mono tabular-nums"
                                        >
                                            {{ formatRelative(act.created_at) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Aligned Footer CTA -->
                <div
                    class="border-t border-surface-100 bg-surface-50/55 px-5 py-3 dark:border-surface-800 dark:bg-[#0D1218]/65"
                >
                    <Link
                        :href="
                            feedTab === 'deadlines' && canViewTasks
                                ? tasks.index.url()
                                : '/activity-log'
                        "
                        class="flex items-center justify-between text-xs font-semibold text-surface-700 transition hover:text-[#1D5E4C] dark:text-surface-300 dark:hover:text-[#7AD4BA]"
                    >
                        <span>
                            {{
                                feedTab === 'deadlines' && canViewTasks
                                    ? 'Lihat semua tugas'
                                    : 'Lihat log aktivitas lengkap'
                            }}
                        </span>
                        <ArrowUpRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </section>
    </div>
</template>
