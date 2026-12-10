<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { calendar } from '@/routes';
import taskRoutes from '@/routes/tasks';
import penugasan from '@/routes/penugasan';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import {
    AlertTriangle,
    ArrowDownCircle,
    ArrowUpCircle,
    ArrowUpRight,
    Calendar,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock,
    Flame,
    FolderKanban,
    LayoutGrid,
    List,
    Minus,
    Plus,
    SlidersHorizontal,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface CalendarTask {
    id: number;
    title: string;
    status: string;
    status_label: string;
    priority: string;
    priority_label: string;
    priority_color: string;
    due_date: string | null;
    start_date: string | null;
    project_name: string;
    assignee: {
        id: number;
        name: string;
        avatar: string | null;
        initials: string;
    } | null;
}

interface DayCell {
    date: number;
    iso: string;
    isCurrentMonth: boolean;
    isToday: boolean;
    isWeekend: boolean;
    tasks: CalendarTask[];
}

interface WeekDay {
    label: string;
    short: string;
    isWeekend: boolean;
}

const page = usePage();

// Get current date in UTC timezone using Intl.DateTimeFormat
const now = new Date();
const formatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'UTC',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});
const nowParts = formatter.formatToParts(now);
const todayYear = Number(nowParts.find((p) => p.type === 'year')?.value);
const todayMonth = Number(nowParts.find((p) => p.type === 'month')?.value);
const todayDay = Number(nowParts.find((p) => p.type === 'day')?.value);

const month =
    (page.props.month as string) ??
    `${todayYear}-${String(todayMonth).padStart(2, '0')}`;
const allTasks = computed(() => (page.props.tasks as CalendarTask[]) ?? []);
const canViewTasks = computed(() => Boolean(page.props.can_view_tasks));

const [year, monthNum] = month.split('-').map(Number);
const firstOfMonth = new Date(Date.UTC(year, monthNum - 1, 1));
const lastOfMonth = new Date(Date.UTC(year, monthNum, 0));

const today = new Date(Date.UTC(todayYear, todayMonth - 1, todayDay));

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function toDateKey(date: Date): string {
    return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

const todayKey = toDateKey(today);

const monthNameOnly = computed(() =>
    new Date(
        Date.UTC(firstOfMonth.getUTCFullYear(), firstOfMonth.getUTCMonth(), 1),
    ).toLocaleDateString('id-ID', {
        month: 'long',
    }),
);

const monthYearNumber = computed(() => firstOfMonth.getUTCFullYear());

const isCurrentMonth = computed(() => month === todayKey.slice(0, 7));

const viewMode = ref<'month' | 'agenda'>('month');
const selectedDate = ref(
    isCurrentMonth.value ? todayKey : toDateKey(firstOfMonth),
);
const selectedPriority = ref('all');

function shiftMonth(offset: number): string {
    const shifted = new Date(Date.UTC(year, monthNum - 1 + offset, 1));
    return `${shifted.getUTCFullYear()}-${pad(shifted.getUTCMonth() + 1)}`;
}

const prevMonth = computed(() => shiftMonth(-1));
const nextMonth = computed(() => shiftMonth(1));

const filteredTasks = computed(() => {
    if (selectedPriority.value === 'all') return allTasks.value;
    return allTasks.value.filter((t) => t.priority === selectedPriority.value);
});

// Tasks that only have a start_date still need a day to sit on.
function taskDate(task: CalendarTask): string {
    return task.due_date ?? task.start_date ?? '';
}

const tasksByDate = computed(() => {
    const map: Record<string, CalendarTask[]> = {};
    for (const task of filteredTasks.value) {
        const date = taskDate(task);
        if (!date) continue;
        (map[date] ??= []).push(task);
    }
    return map;
});

const selectedDateTasks = computed(() => {
    return tasksByDate.value[selectedDate.value] ?? [];
});

const selectedDateLabel = computed(() => {
    const [y, m, d] = selectedDate.value.split('-').map(Number);
    const utcDate = new Date(Date.UTC(y, m - 1, d));
    return utcDate.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

const selectedWeekdayIndex = computed(() => {
    const [y, m, d] = selectedDate.value.split('-').map(Number);
    const utcDate = new Date(Date.UTC(y, m - 1, d));
    return (utcDate.getUTCDay() + 6) % 7;
});

// Nearest tasks fallback when selected date has no scheduled tasks
const nearestTasks = computed(() => {
    const [sy, sm, sd] = selectedDate.value.split('-').map(Number);
    const target = Date.UTC(sy, sm - 1, sd);
    return filteredTasks.value
        .slice()
        .sort((a, b) => {
            const dateA = taskDate(a);
            const dateB = taskDate(b);
            if (!dateA || !dateB) return 0;
            const [ay, am, ad] = dateA.split('-').map(Number);
            const [by, bm, bd] = dateB.split('-').map(Number);
            const timeA = Date.UTC(ay, am - 1, ad);
            const timeB = Date.UTC(by, bm - 1, bd);
            return Math.abs(timeA - target) - Math.abs(timeB - target);
        })
        .slice(0, 5);
});

const displayedEventTasks = computed(() =>
    selectedDateTasks.value.length > 0
        ? selectedDateTasks.value
        : nearestTasks.value,
);

const days = computed<DayCell[]>(() => {
    const cells: DayCell[] = [];
    const leading = (firstOfMonth.getUTCDay() + 6) % 7;
    const daysInMonth = lastOfMonth.getUTCDate();
    const prevMonthLastDay = new Date(Date.UTC(year, monthNum - 1, 0));
    const prevMonthDays = prevMonthLastDay.getUTCDate();

    for (let i = leading; i > 0; i--) {
        const date = new Date(
            Date.UTC(year, monthNum - 2, prevMonthDays - i + 1),
        );
        cells.push({
            date: date.getUTCDate(),
            iso: toDateKey(date),
            isCurrentMonth: false,
            isToday: false,
            isWeekend: date.getUTCDay() === 0 || date.getUTCDay() === 6,
            tasks: [],
        });
    }

    for (let d = 1; d <= daysInMonth; d++) {
        const date = new Date(Date.UTC(year, monthNum - 1, d));
        const iso = toDateKey(date);
        cells.push({
            date: d,
            iso,
            isCurrentMonth: true,
            isToday: iso === todayKey,
            isWeekend: date.getUTCDay() === 0 || date.getUTCDay() === 6,
            tasks: tasksByDate.value[iso] ?? [],
        });
    }

    const remainder = (7 - (cells.length % 7)) % 7;
    for (let d = 1; d <= remainder; d++) {
        const date = new Date(Date.UTC(year, monthNum, d));
        cells.push({
            date: d,
            iso: toDateKey(date),
            isCurrentMonth: false,
            isToday: false,
            isWeekend: date.getUTCDay() === 0 || date.getUTCDay() === 6,
            tasks: [],
        });
    }

    return cells;
});

const weekDays: WeekDay[] = [
    { label: 'Senin', short: 'SEN', isWeekend: false },
    { label: 'Selasa', short: 'SEL', isWeekend: false },
    { label: 'Rabu', short: 'RAB', isWeekend: false },
    { label: 'Kamis', short: 'KAM', isWeekend: false },
    { label: 'Jumat', short: 'JUM', isWeekend: false },
    { label: 'Sabtu', short: 'SAB', isWeekend: true },
    { label: 'Minggu', short: 'MIN', isWeekend: true },
];

const totalTasks = computed(() => allTasks.value.length);
const completedTasks = computed(
    () => allTasks.value.filter((task) => task.status === 'done').length,
);
const overdueTasks = computed(
    () =>
        allTasks.value.filter(
            (task) =>
                task.status !== 'done' &&
                task.due_date !== null &&
                task.due_date < todayKey,
        ).length,
);
const completionRate = computed(() =>
    totalTasks.value === 0
        ? 0
        : Math.round((completedTasks.value / totalTasks.value) * 100),
);

interface ProjectDeadlineSummary {
    projectName: string;
    totalTasks: number;
    completedTasks: number;
    completionRate: number;
    earliestDue: string;
    latestDue: string;
    urgentCount: number;
    highCount: number;
}

const projectDeadlinesSummary = computed<ProjectDeadlineSummary[]>(() => {
    const map = new Map<string, ProjectDeadlineSummary>();

    for (const task of allTasks.value) {
        const date = taskDate(task);
        if (!date) continue;

        const name = task.project_name || 'Proyek Tanpa Nama';
        if (!map.has(name)) {
            map.set(name, {
                projectName: name,
                totalTasks: 0,
                completedTasks: 0,
                completionRate: 0,
                earliestDue: date,
                latestDue: date,
                urgentCount: 0,
                highCount: 0,
            });
        }
        const item = map.get(name)!;
        item.totalTasks++;
        if (task.status === 'done') item.completedTasks++;
        if (task.priority === 'urgent') item.urgentCount++;
        if (task.priority === 'high') item.highCount++;
        if (date < item.earliestDue) item.earliestDue = date;
        if (date > item.latestDue) item.latestDue = date;
    }

    for (const item of map.values()) {
        item.completionRate =
            item.totalTasks > 0
                ? Math.round((item.completedTasks / item.totalTasks) * 100)
                : 0;
    }

    return Array.from(map.values()).sort((a, b) => b.totalTasks - a.totalTasks);
});

// Upcoming agenda tasks sorted chronologically
const agendaTasks = computed(() => {
    const sorted = filteredTasks.value
        .slice()
        .sort((a, b) => taskDate(a).localeCompare(taskDate(b)));

    if (!isCurrentMonth.value) {
        return sorted.slice(0, 8);
    }

    const upcoming = sorted.filter((task) => taskDate(task) >= todayKey);
    return (upcoming.length > 0 ? upcoming : sorted).slice(0, 8);
});

// Grouped by date for Agenda View
const agendaDays = computed(() => {
    const dates = Object.keys(tasksByDate.value).sort();
    return dates.map((date) => {
        const [y, m, d] = date.split('-').map(Number);
        const utcDate = new Date(Date.UTC(y, m - 1, d));
        return {
            date,
            formattedDate: utcDate.toLocaleDateString('id-ID', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }),
            isToday: date === todayKey,
            isPast: date < todayKey,
            tasks: tasksByDate.value[date] ?? [],
        };
    });
});

const priorityFilters: FilterTabItem[] = [
    { value: 'all', label: 'Semua', icon: SlidersHorizontal, tone: 'teal' },
    { value: 'urgent', label: 'Mendesak', icon: Flame, tone: 'gold' },
    { value: 'high', label: 'Tinggi', icon: ArrowUpCircle, tone: 'gold' },
    { value: 'medium', label: 'Sedang', icon: Minus, tone: 'teal' },
    {
        value: 'low',
        label: 'Rendah',
        icon: ArrowDownCircle,
        tone: 'neutral',
    },
];

// Brand-harmonized status & priority square badges (zero red, zero pills)
function getTaskStatusTagClass(task: CalendarTask): string {
    const isOverdue =
        task.status !== 'done' &&
        task.due_date !== null &&
        task.due_date < todayKey;

    if (task.status === 'done') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#7AD4BA]';
    }
    if (isOverdue || task.priority === 'urgent') {
        return 'border-[#FFC107]/60 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/40 dark:bg-[#FFC107]/14 dark:text-[#FFE082]';
    }
    if (task.status === 'in_progress') {
        return 'border-[#47A389]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#86D9C0]';
    }
    if (task.status === 'in_review' || task.priority === 'high') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function getDateStampClass(task: CalendarTask): string {
    const isOverdue =
        task.status !== 'done' &&
        task.due_date !== null &&
        task.due_date < todayKey;
    if (isOverdue || task.priority === 'urgent' || task.priority === 'high') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    if (task.status === 'done') {
        return 'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function cellHasPriorityAlert(cell: DayCell): boolean {
    return cell.tasks.some(
        (t) =>
            t.priority === 'urgent' ||
            (t.status !== 'done' &&
                t.due_date !== null &&
                t.due_date < todayKey),
    );
}

function selectDate(cell: DayCell): void {
    if (!cell.isCurrentMonth) return;
    selectedDate.value = cell.iso;
}

function formatDate(value: string): string {
    if (!value) return '—';
    const [y, m, d] = value.split('-').map(Number);
    const utcDate = new Date(Date.UTC(y, m - 1, d));
    return utcDate.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function dateParts(value: string): {
    day: string;
    month: string;
    weekday: string;
} {
    if (!value) return { day: '—', month: '', weekday: '' };
    const [y, m, d] = value.split('-').map(Number);
    const utcDate = new Date(Date.UTC(y, m - 1, d));
    return {
        day: String(d).padStart(2, '0'),
        month: utcDate
            .toLocaleDateString('id-ID', { month: 'short' })
            .replace('.', '')
            .toUpperCase(),
        weekday: utcDate
            .toLocaleDateString('id-ID', { weekday: 'short' })
            .replace('.', '')
            .toUpperCase(),
    };
}

function projectInitials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
}

function relativeDueLabel(value: string): string {
    const [y, m, d] = value.split('-').map(Number);
    const due = new Date(Date.UTC(y, m - 1, d));
    const diffDays = Math.round((due.getTime() - today.getTime()) / 86_400_000);

    if (diffDays === 0) return 'Hari ini';
    if (diffDays === 1) return 'Besok';
    if (diffDays === -1) return 'Kemarin';
    if (diffDays < 0) return `Lewat ${Math.abs(diffDays)} hari`;
    if (diffDays <= 7) return `${diffDays} hari lagi`;

    return formatDate(value);
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Executive Editorial Page Header -->
        <PageHeader
            :icon="Calendar"
            banner="analytics"
            eyebrow="Penjadwalan Tim"
            title="Kalender Kerja"
        >
            <template #description>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span
                        class="font-medium text-surface-700 capitalize dark:text-surface-300"
                    >
                        {{ monthNameOnly }} {{ monthYearNumber }}
                    </span>
                    <span class="text-surface-300 dark:text-surface-700"
                        >·</span
                    >
                    <span class="tabular-nums">
                        {{ totalTasks }} agenda terjadwal
                    </span>
                    <span class="text-surface-300 dark:text-surface-700"
                        >·</span
                    >
                    <span
                        class="font-semibold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                    >
                        {{ completionRate }}% tuntas
                    </span>
                    <template v-if="overdueTasks > 0">
                        <span class="text-surface-300 dark:text-surface-700"
                            >·</span
                        >
                        <span
                            class="inline-flex items-center gap-1 font-semibold text-[#8A5D00] tabular-nums dark:text-[#FFD54F]"
                        >
                            <AlertTriangle
                                class="h-3 w-3 text-[#C98E00] dark:text-[#FFC107]"
                            />
                            {{ overdueTasks }} lewat tenggat
                        </span>
                    </template>
                </span>
            </template>

            <template #actions>
                <!-- View Switcher (Kalender | Agenda) -->
                <div
                    class="inline-flex h-9 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#0D1117]"
                >
                    <button
                        type="button"
                        class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition"
                        :class="
                            viewMode === 'month'
                                ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                        "
                        @click="viewMode = 'month'"
                    >
                        <LayoutGrid
                            class="h-3.5 w-3.5"
                            :class="
                                viewMode === 'month' ? 'text-[#47A389]' : ''
                            "
                        />
                        <span>Kalender</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-full items-center gap-1.5 rounded-md px-2.5 text-xs font-semibold transition"
                        :class="
                            viewMode === 'agenda'
                                ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                        "
                        @click="viewMode = 'agenda'"
                    >
                        <List
                            class="h-3.5 w-3.5"
                            :class="
                                viewMode === 'agenda' ? 'text-[#47A389]' : ''
                            "
                        />
                        <span>Agenda</span>
                    </button>
                </div>

                <!-- Month Stepper Cluster (< | Bulan Ini | >) -->
                <div
                    class="inline-flex h-9 items-center overflow-hidden rounded-lg border border-surface-200/90 bg-white shadow-2xs dark:border-surface-800 dark:bg-[#0D1117]"
                >
                    <Link
                        :href="calendar.url({ query: { month: prevMonth } })"
                        class="grid h-full w-8 place-items-center text-surface-600 transition hover:bg-surface-50 hover:text-surface-950 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-white"
                        aria-label="Bulan sebelumnya"
                    >
                        <ChevronLeft class="h-3.5 w-3.5" />
                    </Link>
                    <Link
                        :href="calendar.url()"
                        class="grid h-full place-items-center border-x border-surface-200/80 px-3 text-xs font-semibold text-surface-800 transition hover:bg-surface-50 dark:border-surface-800 dark:text-surface-100 dark:hover:bg-surface-800"
                    >
                        Bulan Ini
                    </Link>
                    <Link
                        :href="calendar.url({ query: { month: nextMonth } })"
                        class="grid h-full w-8 place-items-center text-surface-600 transition hover:bg-surface-50 hover:text-surface-950 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-white"
                        aria-label="Bulan berikutnya"
                    >
                        <ChevronRight class="h-3.5 w-3.5" />
                    </Link>
                </div>

                <!-- Primary CTA -->
                <Link
                    v-if="canViewTasks"
                    :href="penugasan.create.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.4]" />
                    <span>Buat Tugas</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. TOP UNIFIED DUAL-PANE BOARD (Reference-Inspired Recessed Shell) -->
        <section
            class="rounded-xl border border-surface-200/90 bg-surface-50/85 p-2 shadow-card dark:border-surface-800 dark:bg-[#0D1117]"
        >
            <!-- Priority Filter Segmented Bar inside Shell Header -->
            <div
                class="flex flex-wrap items-center justify-between gap-2.5 px-1.5 pt-0.5 pb-2.5"
            >
                <FilterTabs
                    v-model="selectedPriority"
                    :items="priorityFilters"
                    aria-label="Filter prioritas kalender"
                />

                <span
                    class="px-1.5 font-mono text-[10.5px] font-semibold text-surface-400 tabular-nums dark:text-surface-500"
                >
                    {{ filteredTasks.length }} dari {{ totalTasks }} tugas
                    ditampilkan
                </span>
            </div>

            <!-- MAIN SPLIT SURFACE: Calendar Grid (Left) + Your Events Rail (Right) -->
            <div
                v-if="viewMode === 'month'"
                class="grid items-stretch gap-2 lg:grid-cols-12"
            >
                <!-- LEFT PANE: Minimalist Architectural Month Calendar -->
                <div
                    class="flex flex-col justify-between rounded-lg border border-surface-200/90 bg-white p-5 sm:p-6 lg:col-span-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div>
                        <!-- Month Title (Bold Month + Muted Year like Reference "December 2025") -->
                        <div
                            class="mb-5 flex items-center justify-between gap-3"
                        >
                            <h2
                                class="text-lg font-bold tracking-tight text-surface-950 capitalize sm:text-xl dark:text-white"
                            >
                                {{ monthNameOnly }}
                                <span
                                    class="font-medium text-surface-400 dark:text-surface-500"
                                >
                                    {{ monthYearNumber }}
                                </span>
                            </h2>

                            <button
                                v-if="
                                    selectedDate !== todayKey && isCurrentMonth
                                "
                                type="button"
                                class="rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 text-[11px] font-semibold text-surface-700 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200 dark:hover:text-[#7AD4BA]"
                                @click="selectedDate = todayKey"
                            >
                                Ke Hari Ini
                            </button>
                        </div>

                        <!-- Weekday Header Micro-Tiles (Reference SUN..SAT Rhythm) -->
                        <div class="mb-2.5 grid grid-cols-7 gap-2">
                            <div
                                v-for="(day, idx) in weekDays"
                                :key="day.short"
                                class="rounded-md py-1.5 text-center font-mono text-[10px] font-bold tracking-wider uppercase transition-colors"
                                :class="
                                    idx === selectedWeekdayIndex
                                        ? 'bg-surface-200/90 text-surface-950 dark:bg-surface-700 dark:text-white'
                                        : 'bg-surface-100/75 text-surface-400 dark:bg-surface-800/60 dark:text-surface-500'
                                "
                            >
                                {{ day.short }}
                            </div>
                        </div>

                        <!-- Clean Airy Square-Tile Date Grid -->
                        <div class="grid grid-cols-7 gap-2">
                            <button
                                v-for="cell in days"
                                :key="cell.iso"
                                type="button"
                                :disabled="!cell.isCurrentMonth"
                                class="group relative flex h-13 flex-col items-center justify-center rounded-xl text-xs transition-all duration-150 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#47A389] sm:h-14"
                                :class="[
                                    !cell.isCurrentMonth
                                        ? 'cursor-default bg-transparent text-surface-300 dark:text-surface-700'
                                        : cell.iso === selectedDate
                                          ? 'bg-[#122620] font-bold text-white shadow-sm dark:bg-[#47A389] dark:text-[#071A14]'
                                          : cell.isToday
                                            ? 'bg-[#F2FAF7] font-bold text-[#1D5E4C] ring-1 ring-[#47A389]/60 hover:bg-[#E2F4EE] dark:bg-[#47A389]/14 dark:text-[#7AD4BA] dark:ring-[#47A389]/50'
                                            : 'bg-surface-50/85 font-semibold text-surface-800 hover:bg-surface-100 dark:bg-[#161D25] dark:text-surface-200 dark:hover:bg-[#1E2732]',
                                ]"
                                :aria-label="`${cell.date} ${monthNameOnly} ${monthYearNumber}, ${cell.tasks.length} tugas`"
                                :aria-pressed="cell.iso === selectedDate"
                                @click="selectDate(cell)"
                            >
                                <!-- Clean Single Dot Above Date Number (Exact Reference Detail) -->
                                <span
                                    v-if="
                                        cell.isCurrentMonth &&
                                        cell.tasks.length > 0
                                    "
                                    class="mb-1 h-1.5 w-1.5 rounded-[2px] transition-colors"
                                    :class="
                                        cell.iso === selectedDate
                                            ? cellHasPriorityAlert(cell)
                                                ? 'bg-[#FFC107] dark:bg-[#071A14]'
                                                : 'bg-white dark:bg-[#071A14]'
                                            : cellHasPriorityAlert(cell)
                                              ? 'bg-[#FFC107]'
                                              : 'bg-[#47A389]'
                                    "
                                />
                                <span v-else class="mb-1 h-1.5 w-1.5" />

                                <span
                                    class="font-mono text-[13px] tabular-nums"
                                >
                                    {{ cell.date }}
                                </span>

                                <!-- Quiet numeric count cue if multiple tasks on day -->
                                <span
                                    v-if="
                                        cell.isCurrentMonth &&
                                        cell.tasks.length > 1
                                    "
                                    class="absolute right-1.5 bottom-1 font-mono text-[8.5px] leading-none font-bold tabular-nums opacity-60"
                                >
                                    {{ cell.tasks.length }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Subtle Legend Footer -->
                    <div
                        class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-surface-100 pt-3.5 text-[10.5px] text-surface-500 dark:border-surface-800 dark:text-surface-400"
                    >
                        <div class="flex flex-wrap items-center gap-3.5">
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-[2px] bg-[#47A389]"
                                />
                                Terjadwal
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-[2px] bg-[#FFC107]"
                                />
                                Mendesak / Lewat Tenggat
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-[2px] bg-[#122620] dark:bg-[#47A389]"
                                />
                                Dipilih
                            </span>
                        </div>
                        <span class="font-mono text-[10px] text-surface-400">
                            Klik tanggal untuk melihat detail
                        </span>
                    </div>
                </div>

                <!-- RIGHT PANE: "Jadwal & Agenda" (Exact Reference Date-Rail Cards) -->
                <div
                    class="flex flex-col rounded-lg border border-surface-200/90 bg-white p-5 sm:p-6 lg:col-span-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <!-- Panel Header -->
                    <div
                        class="mb-4 flex items-center justify-between gap-3 border-b border-surface-100 pb-3.5 dark:border-surface-800"
                    >
                        <div class="min-w-0">
                            <h2
                                class="text-base font-bold tracking-tight text-surface-950 sm:text-lg dark:text-white"
                            >
                                {{
                                    selectedDateTasks.length > 0
                                        ? 'Jadwal Tanggal Terpilih'
                                        : 'Jadwal Terdekat'
                                }}
                            </h2>
                            <p
                                class="mt-0.5 truncate text-xs text-surface-500 capitalize dark:text-surface-400"
                            >
                                {{ selectedDateLabel }}
                                <span
                                    v-if="selectedDateTasks.length === 0"
                                    class="text-surface-400 normal-case"
                                >
                                    · Tidak ada tenggat tepat di tanggal ini
                                </span>
                            </p>
                        </div>

                        <span
                            class="shrink-0 rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 font-mono text-[10.5px] font-bold text-surface-700 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                        >
                            {{ displayedEventTasks.length }} item
                        </span>
                    </div>

                    <!-- Date-Rail Structured Event Cards (Zero Pills) -->
                    <div
                        v-if="displayedEventTasks.length > 0"
                        class="max-h-[410px] flex-1 space-y-2.5 overflow-y-auto pr-0.5"
                    >
                        <component
                            :is="canViewTasks ? Link : 'div'"
                            v-for="task in displayedEventTasks"
                            :key="`event-rail-${task.id}`"
                            :href="
                                canViewTasks
                                    ? taskRoutes.show.url(task.id)
                                    : undefined
                            "
                            class="group flex items-center gap-3.5 rounded-xl border border-surface-200/90 bg-white px-4 py-3.5 transition-all hover:border-[#47A389]/55 hover:bg-surface-50/50 dark:border-surface-800 dark:bg-[#151B23] dark:hover:border-[#47A389]/50 dark:hover:bg-[#19212B]"
                        >
                            <!-- Left Date Column (20 / FRI like Reference) -->
                            <div
                                class="flex w-12 shrink-0 flex-col items-center justify-center border-r border-surface-200/80 pr-3.5 text-center dark:border-surface-800"
                            >
                                <span
                                    class="font-mono text-base leading-none font-bold text-surface-950 tabular-nums dark:text-white"
                                >
                                    {{ dateParts(taskDate(task)).day }}
                                </span>
                                <span
                                    class="mt-1 font-mono text-[9.5px] font-bold tracking-wider text-surface-400 uppercase dark:text-surface-500"
                                >
                                    {{ dateParts(taskDate(task)).weekday }}
                                </span>
                            </div>

                            <!-- Center Event Details -->
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-[13.5px] font-bold text-surface-950 transition group-hover:text-[#1D5E4C] dark:text-white dark:group-hover:text-[#7AD4BA]"
                                    :class="
                                        task.status === 'done'
                                            ? 'line-through opacity-60'
                                            : ''
                                    "
                                >
                                    {{ task.title }}
                                </p>

                                <div
                                    class="mt-1.5 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-surface-500 dark:text-surface-400"
                                >
                                    <!-- Crisp Rectangular Status Tag (No Pill) -->
                                    <span
                                        class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                        :class="getTaskStatusTagClass(task)"
                                    >
                                        {{ task.status_label }}
                                    </span>

                                    <span
                                        class="inline-flex items-center gap-1 font-mono text-[10.5px] tabular-nums"
                                    >
                                        <Calendar
                                            class="h-3 w-3 shrink-0 text-surface-400"
                                        />
                                        {{ formatDate(taskDate(task)) }}
                                    </span>

                                    <span
                                        class="inline-flex min-w-0 items-center gap-1 truncate"
                                    >
                                        <FolderKanban
                                            class="h-3 w-3 shrink-0 text-surface-400"
                                        />
                                        <span class="truncate">{{
                                            task.project_name
                                        }}</span>
                                    </span>
                                </div>
                            </div>

                            <!-- Right Assignee / Arrow -->
                            <div class="flex shrink-0 items-center gap-2">
                                <Avatar
                                    v-if="task.assignee"
                                    :src="task.assignee.avatar"
                                    :initials="task.assignee.initials"
                                    :alt="task.assignee.name"
                                    size="xs"
                                />
                                <ArrowUpRight
                                    v-if="canViewTasks"
                                    class="h-3.5 w-3.5 text-surface-300 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-[#47A389] dark:text-surface-600"
                                />
                            </div>
                        </component>
                    </div>

                    <!-- Empty Month State -->
                    <div
                        v-else
                        class="flex flex-1 flex-col items-center justify-center rounded-lg border border-dashed border-surface-200 px-6 py-14 text-center dark:border-surface-800"
                    >
                        <Calendar
                            class="h-7 w-7 text-surface-300 dark:text-surface-600"
                        />
                        <p
                            class="mt-3 text-xs font-semibold text-surface-700 dark:text-surface-300"
                        >
                            Belum ada tugas terjadwal pada bulan ini
                        </p>
                        <p
                            class="mt-1 max-w-xs text-[11px] text-surface-400 dark:text-surface-500"
                        >
                            Tambahkan tanggal tenggat pada tugas agar muncul di
                            kalender kerja tim.
                        </p>
                    </div>
                </div>
            </div>

            <!-- ALTERNATE FULL AGENDA CHRONOLOGICAL VIEW -->
            <div
                v-else
                class="rounded-lg border border-surface-200/90 bg-white p-5 sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    v-if="agendaDays.length > 0"
                    class="divide-y divide-surface-100 dark:divide-surface-800"
                >
                    <div
                        v-for="group in agendaDays"
                        :key="group.date"
                        class="py-4 first:pt-0 last:pb-0"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-bold capitalize"
                                    :class="
                                        group.isToday
                                            ? 'border-[#122620] bg-[#122620] text-white dark:border-[#47A389] dark:bg-[#47A389] dark:text-[#071A14]'
                                            : 'border-surface-200 bg-surface-50 text-surface-800 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200'
                                    "
                                >
                                    <Calendar class="h-3.5 w-3.5" />
                                    {{ group.formattedDate }}
                                </span>
                                <span
                                    v-if="group.isToday"
                                    class="font-mono text-[10.5px] font-bold text-[#2A6A58] uppercase dark:text-[#7AD4BA]"
                                >
                                    Hari Ini
                                </span>
                            </div>
                            <span
                                class="font-mono text-[11px] font-semibold text-surface-400 tabular-nums"
                            >
                                {{ group.tasks.length }} tugas
                            </span>
                        </div>

                        <div class="grid gap-2.5 sm:grid-cols-2">
                            <component
                                :is="canViewTasks ? Link : 'div'"
                                v-for="task in group.tasks"
                                :key="task.id"
                                :href="
                                    canViewTasks
                                        ? taskRoutes.show.url(task.id)
                                        : undefined
                                "
                                class="group flex items-center justify-between gap-3 rounded-xl border border-surface-200/90 bg-white px-4 py-3 transition hover:border-[#47A389]/55 hover:bg-surface-50/50 dark:border-surface-800 dark:bg-[#151B23] dark:hover:border-[#47A389]/50"
                            >
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="truncate text-xs font-bold text-surface-950 transition group-hover:text-[#1D5E4C] dark:text-white dark:group-hover:text-[#7AD4BA]"
                                        :class="
                                            task.status === 'done'
                                                ? 'line-through opacity-60'
                                                : ''
                                        "
                                    >
                                        {{ task.title }}
                                    </p>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-surface-500 dark:text-surface-400"
                                    >
                                        <span
                                            class="inline-flex rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                            :class="getTaskStatusTagClass(task)"
                                        >
                                            {{ task.priority_label }}
                                        </span>
                                        <span class="truncate">{{
                                            task.project_name
                                        }}</span>
                                    </div>
                                </div>
                                <Avatar
                                    v-if="task.assignee"
                                    :src="task.assignee.avatar"
                                    :initials="task.assignee.initials"
                                    :alt="task.assignee.name"
                                    size="xs"
                                    class="shrink-0"
                                />
                            </component>
                        </div>
                    </div>
                </div>

                <div v-else class="py-14 text-center">
                    <p
                        class="text-xs font-semibold text-surface-600 dark:text-surface-300"
                    >
                        Tidak ada agenda pada filter prioritas ini.
                    </p>
                </div>
            </div>
        </section>

        <!-- 3. BOTTOM EQUAL-HEIGHT SPLIT SECTION (Mirroring Reference Notices + Todo List) -->
        <div class="grid items-stretch gap-5 lg:grid-cols-12">
            <!-- BOTTOM-LEFT: Project Deadline Distribution (Echoing Reference Clean List Panel) -->
            <section
                class="flex flex-col rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 lg:col-span-6 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-surface-100 pb-3.5 dark:border-surface-800"
                >
                    <div>
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-white"
                        >
                            Distribusi Tenggat Proyek
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Progres penyelesaian per proyek di bulan ini
                        </p>
                    </div>
                    <span
                        class="rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 font-mono text-[10.5px] font-bold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        {{ projectDeadlinesSummary.length }} proyek
                    </span>
                </div>

                <div
                    v-if="projectDeadlinesSummary.length > 0"
                    class="mt-2 divide-y divide-surface-100 dark:divide-surface-800/80"
                >
                    <div
                        v-for="proj in projectDeadlinesSummary"
                        :key="proj.projectName"
                        class="flex items-start gap-3.5 py-3.5 first:pt-2.5 last:pb-0"
                    >
                        <!-- Project Monogram Avatar Square -->
                        <span
                            class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] font-mono text-[11px] font-bold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
                        >
                            {{ projectInitials(proj.projectName) }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div
                                class="flex items-baseline justify-between gap-2"
                            >
                                <h3
                                    class="truncate text-[13px] font-bold text-surface-950 dark:text-white"
                                >
                                    {{ proj.projectName }}
                                </h3>
                                <span
                                    class="shrink-0 font-mono text-[11px] font-bold text-surface-700 tabular-nums dark:text-surface-200"
                                >
                                    {{ proj.completionRate }}%
                                </span>
                            </div>

                            <p
                                class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11.5px] text-surface-500 dark:text-surface-400"
                            >
                                <span class="tabular-nums">
                                    {{ proj.completedTasks }}/{{
                                        proj.totalTasks
                                    }}
                                    tugas selesai
                                </span>
                                <span
                                    class="text-surface-300 dark:text-surface-700"
                                    >·</span
                                >
                                <span class="font-mono text-[10.5px]">
                                    {{ formatDate(proj.earliestDue) }} –
                                    {{ formatDate(proj.latestDue) }}
                                </span>
                                <template v-if="proj.urgentCount > 0">
                                    <span
                                        class="text-surface-300 dark:text-surface-700"
                                        >·</span
                                    >
                                    <span
                                        class="font-semibold text-[#8A5D00] dark:text-[#FFD54F]"
                                    >
                                        {{ proj.urgentCount }} mendesak
                                    </span>
                                </template>
                            </p>

                            <div
                                class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full bg-[#47A389] transition-all duration-500"
                                    :style="{
                                        width: `${proj.completionRate}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-else
                    class="flex flex-1 items-center justify-center py-12 text-xs text-surface-400"
                >
                    Belum ada proyek dengan agenda tenggat pada bulan ini.
                </div>
            </section>

            <!-- BOTTOM-RIGHT: Checklist-Style Upcoming Agenda (Mirroring Reference Todo List) -->
            <section
                class="flex flex-col rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 lg:col-span-6 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-surface-100 pb-3.5 dark:border-surface-800"
                >
                    <div>
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-white"
                        >
                            Daftar Agenda Mendatang
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Urutan kronologis tenggat tugas tim bulan ini
                        </p>
                    </div>
                    <span
                        class="inline-flex items-center gap-1 rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 font-mono text-[10.5px] font-bold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        <Clock class="h-3 w-3 text-[#47A389]" />
                        {{ agendaTasks.length }} agenda
                    </span>
                </div>

                <div
                    v-if="agendaTasks.length > 0"
                    class="mt-3 flex-1 space-y-2"
                >
                    <component
                        :is="canViewTasks ? Link : 'div'"
                        v-for="task in agendaTasks"
                        :key="`todo-agenda-${task.id}`"
                        :href="
                            canViewTasks
                                ? taskRoutes.show.url(task.id)
                                : undefined
                        "
                        class="group flex items-center gap-3 rounded-xl border border-surface-200/85 bg-surface-50/45 px-3.5 py-3 transition hover:border-[#47A389]/55 hover:bg-white dark:border-surface-800 dark:bg-[#151B23]/70 dark:hover:border-[#47A389]/50 dark:hover:bg-[#171E27]"
                    >
                        <!-- Crisp Checkbox-Style Status Indicator (Exact Reference Todo Feel) -->
                        <span
                            class="grid h-4.5 w-4.5 shrink-0 place-items-center rounded-[5px] border transition"
                            :class="
                                task.status === 'done'
                                    ? 'border-[#122620] bg-[#122620] text-white dark:border-[#47A389] dark:bg-[#47A389] dark:text-[#071A14]'
                                    : 'border-surface-300 bg-white group-hover:border-[#47A389] dark:border-surface-600 dark:bg-[#0D1117]'
                            "
                        >
                            <Check
                                v-if="task.status === 'done'"
                                class="h-3 w-3 stroke-[2.8]"
                            />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-[13px] font-semibold text-surface-900 transition group-hover:text-[#1D5E4C] dark:text-surface-100 dark:group-hover:text-[#7AD4BA]"
                                :class="
                                    task.status === 'done'
                                        ? 'line-through opacity-55'
                                        : ''
                                "
                            >
                                {{ task.title }}
                            </p>
                            <p
                                class="mt-0.5 truncate text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                {{ task.project_name }} ·
                                {{
                                    task.due_date
                                        ? relativeDueLabel(task.due_date)
                                        : 'Tanggal mulai'
                                }}
                            </p>
                        </div>

                        <!-- Right-Aligned Rectangular Date Stamp (Like SEP 01 / SEP 02 in Reference) -->
                        <div class="flex shrink-0 items-center gap-2">
                            <Avatar
                                v-if="task.assignee"
                                :src="task.assignee.avatar"
                                :initials="task.assignee.initials"
                                :alt="task.assignee.name"
                                size="xs"
                                class="hidden sm:inline-flex"
                            />
                            <span
                                class="rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold tracking-wide uppercase tabular-nums"
                                :class="getDateStampClass(task)"
                            >
                                {{ dateParts(taskDate(task)).month }}
                                {{ dateParts(taskDate(task)).day }}
                            </span>
                        </div>
                    </component>
                </div>

                <div
                    v-else
                    class="flex flex-1 items-center justify-center py-12 text-xs text-surface-400"
                >
                    Tidak ada agenda mendatang pada bulan ini.
                </div>
            </section>
        </div>
    </div>
</template>
