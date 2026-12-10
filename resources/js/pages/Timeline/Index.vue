<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import projectRoutes from '@/routes/projects';
import taskRoutes from '@/routes/tasks';
import {
    AlertTriangle,
    ArrowUpRight,
    BadgeCheck,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Crosshair,
    FileText,
    Flag,
    FolderKanban,
    FolderOpen,
    GanttChartSquare,
    Info,
    Layers,
    PauseCircle,
    Search,
    User,
    X,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface TimelineAssignee {
    id: number;
    name: string;
    avatar: string | null;
    initials: string;
}

interface TimelineTask {
    id: number;
    title: string;
    status: string;
    status_label: string;
    priority: string;
    priority_label: string;
    start_date: string | null;
    due_date: string | null;
    is_overdue: boolean;
    assignee: TimelineAssignee | null;
}

interface TimelineProject {
    id: number;
    name: string;
    status: string;
    status_label: string;
    start_date: string | null;
    end_date: string | null;
    tasks: TimelineTask[];
    tasks_with_undated: TimelineTask[];
}

type ZoomScale = 'week' | 'month' | 'quarter' | 'all';

interface BarGeometry {
    leftPx: number;
    widthPx: number;
    isVisible: boolean;
    clippedLeft: boolean;
    clippedRight: boolean;
    durationDays: number;
}

const MS_PER_DAY = 1000 * 60 * 60 * 24;
const INLINE_LABEL_MIN_PX = 165;
const PROJECT_INLINE_LABEL_MIN_PX = 180;

const page = usePage();
const rawProjects = computed(
    () => (page.props.projects as TimelineProject[]) ?? [],
);
const canViewTasks = computed(() => Boolean(page.props.can_view_tasks));
const userTimezone = computed(
    () => (page.props.userTimezone as string | undefined) || undefined,
);

// Respect user's server-provided timezone so Today matches backend overdue calculations
function getTodayInTimezone(tz?: string): Date {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: tz,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(new Date());
        const get = (type: string): number =>
            Number(parts.find((part) => part.type === type)?.value);
        const y = get('year');
        const m = get('month');
        const d = get('day');
        if (y && m && d) {
            return new Date(y, m - 1, d);
        }
    } catch {
        // Fallback to local browser timezone
    }
    const local = new Date();
    return new Date(local.getFullYear(), local.getMonth(), local.getDate());
}

const now = computed(() => getTodayInTimezone(userTimezone.value));

function parseIso(value: string): Date {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Date(year, month - 1, day);
}

function diffCalendarDays(start: Date, end: Date): number {
    const utcStart = Date.UTC(
        start.getFullYear(),
        start.getMonth(),
        start.getDate(),
    );
    const utcEnd = Date.UTC(end.getFullYear(), end.getMonth(), end.getDate());
    return Math.round((utcEnd - utcStart) / MS_PER_DAY);
}

function addDays(date: Date, days: number): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

function formatShortDate(date: Date): string {
    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function formatMonthYear(date: Date): string {
    return date.toLocaleDateString('id-ID', {
        month: 'long',
        year: 'numeric',
    });
}

function formatCompactDate(value: string | null): string {
    if (!value) return '—';
    return parseIso(value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
    });
}

function formatCompactRange(start: string | null, end: string | null): string {
    if (!start && !end) return 'Belum dijadwalkan';
    if (start && end && start !== end) {
        return `${formatCompactDate(start)} – ${formatCompactDate(end)}`;
    }
    return formatCompactDate(start ?? end);
}

function formatDurationLabel(
    start: string | null,
    end: string | null,
): string | null {
    if (!start && !end) return null;
    const s = parseIso(start ?? end!);
    const e = parseIso(end ?? start!);
    const days = Math.max(1, diffCalendarDays(s, e) + 1);
    return `${days} hari`;
}

const formattedTodayHeader = computed(() =>
    now.value.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }),
);

const todayChipLabel = computed(() =>
    now.value.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
    }),
);

// Viewport & zoom state
const scrollContainerRef = ref<HTMLElement | null>(null);
const trackScrollLeft = ref(0);
const rangeMode = ref<ZoomScale>('month');
const cursorDate = ref(
    new Date(now.value.getFullYear(), now.value.getMonth(), 1),
);

const statusFilter = ref('all');
const onlyOverdue = ref(false);
const searchQuery = ref('');
const expandedProjects = ref<Record<number, boolean>>({});
const selectedProject = ref<TimelineProject | null>(null);
const selectedTaskContext = ref<{
    task: TimelineTask;
    project: TimelineProject;
} | null>(null);

// Expand projects intelligently by default so timeline is immediately rich
watch(
    rawProjects,
    (list) => {
        if (Object.keys(expandedProjects.value).length > 0 || list.length === 0)
            return;
        const initial: Record<number, boolean> = {};
        const countToOpen = list.length <= 4 ? list.length : 2;
        for (let i = 0; i < countToOpen; i++) {
            initial[list[i].id] = true;
        }
        expandedProjects.value = initial;
    },
    { immediate: true },
);

function selectProject(project: TimelineProject): void {
    selectedTaskContext.value = null;
    selectedProject.value =
        selectedProject.value?.id === project.id ? null : project;
}

function selectTask(task: TimelineTask, project: TimelineProject): void {
    selectedProject.value = null;
    selectedTaskContext.value =
        selectedTaskContext.value?.task.id === task.id
            ? null
            : { task, project };
}

function closeInspector(): void {
    selectedProject.value = null;
    selectedTaskContext.value = null;
}

function toggleProjectExpand(id: number): void {
    expandedProjects.value[id] = !expandedProjects.value[id];
}

function expandAll(): void {
    const next: Record<number, boolean> = {};
    for (const p of rawProjects.value) {
        next[p.id] = true;
    }
    expandedProjects.value = next;
}

function collapseAll(): void {
    expandedProjects.value = {};
}

const isAnyExpanded = computed(() =>
    Object.values(expandedProjects.value).some(Boolean),
);

// Keyboard Escape closes the inspector
function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        closeInspector();
    }
}

// Timeline bounds per zoom scale
const timelineBounds = computed(() => {
    const cursor = cursorDate.value;

    if (rangeMode.value === 'week') {
        // 6 weeks centered around today/cursor month
        const anchor =
            cursor.getFullYear() === now.value.getFullYear() &&
            cursor.getMonth() === now.value.getMonth()
                ? now.value
                : new Date(cursor.getFullYear(), cursor.getMonth(), 15);
        const weekdayOffset = (anchor.getDay() + 6) % 7; // Monday start
        const weekStart = addDays(anchor, -weekdayOffset - 14);
        const weekEnd = addDays(weekStart, 41); // 6 full weeks (42 days)
        return { start: weekStart, end: weekEnd };
    }

    if (rangeMode.value === 'month') {
        // 3-month navigable track centered around cursor month (e.g., Nov - Jan)
        const start = new Date(cursor.getFullYear(), cursor.getMonth() - 1, 1);
        const end = new Date(cursor.getFullYear(), cursor.getMonth() + 2, 0);
        return { start, end };
    }

    if (rangeMode.value === 'quarter') {
        // 4-month strategic window
        const start = new Date(cursor.getFullYear(), cursor.getMonth() - 1, 1);
        const end = new Date(cursor.getFullYear(), cursor.getMonth() + 3, 0);
        return { start, end };
    }

    // 'all': fit entire span of projects & tasks with clean month padding
    const allDates: Date[] = [];
    for (const p of rawProjects.value) {
        if (p.start_date) allDates.push(parseIso(p.start_date));
        if (p.end_date) allDates.push(parseIso(p.end_date));
        for (const t of p.tasks) {
            if (t.start_date) allDates.push(parseIso(t.start_date));
            if (t.due_date) allDates.push(parseIso(t.due_date));
        }
    }

    if (allDates.length === 0) {
        const start = new Date(
            now.value.getFullYear(),
            now.value.getMonth() - 1,
            1,
        );
        const end = new Date(
            now.value.getFullYear(),
            now.value.getMonth() + 2,
            0,
        );
        return { start, end };
    }

    const min = new Date(Math.min(...allDates.map((d) => d.getTime())));
    const max = new Date(Math.max(...allDates.map((d) => d.getTime())));
    const start = new Date(min.getFullYear(), min.getMonth(), 1);
    const end = new Date(max.getFullYear(), max.getMonth() + 1, 0);
    return { start, end };
});

const totalTimelineDays = computed(() =>
    Math.max(
        1,
        diffCalendarDays(timelineBounds.value.start, timelineBounds.value.end) +
            1,
    ),
);

// Dynamic pixels-per-day per zoom scale so bars are spacious and legible
const pxPerDay = computed(() => {
    if (rangeMode.value === 'week') return 42;
    if (rangeMode.value === 'month') return 26;
    if (rangeMode.value === 'quarter') return 13;
    // 'all' mode: keep comfortable readability without runaway width
    const target = Math.round(1180 / Math.max(30, totalTimelineDays.value));
    return Math.min(20, Math.max(8, target));
});

const trackWidthPx = computed(() =>
    Math.max(760, Math.round(totalTimelineDays.value * pxPerDay.value)),
);

const rangeHeadline = computed(() => {
    const startLabel = formatMonthYear(timelineBounds.value.start);
    const endLabel = formatMonthYear(timelineBounds.value.end);
    return startLabel === endLabel ? startLabel : `${startLabel} – ${endLabel}`;
});

// Tier 1 Header: Month Bands
const timelineMonths = computed(() => {
    const months: Array<{
        key: string;
        label: string;
        shortName: string;
        year: number;
        leftPx: number;
        widthPx: number;
    }> = [];

    const boundStart = timelineBounds.value.start;
    const boundEnd = timelineBounds.value.end;
    const current = new Date(
        boundStart.getFullYear(),
        boundStart.getMonth(),
        1,
    );

    while (current <= boundEnd) {
        const monthStart =
            current < boundStart ? boundStart : new Date(current);
        const lastOfMonth = new Date(
            current.getFullYear(),
            current.getMonth() + 1,
            0,
        );
        const monthEnd = lastOfMonth > boundEnd ? boundEnd : lastOfMonth;

        const offsetDays = diffCalendarDays(boundStart, monthStart);
        const daysInSlice = diffCalendarDays(monthStart, monthEnd) + 1;

        months.push({
            key: `${current.getFullYear()}-${current.getMonth()}`,
            label: current.toLocaleDateString('id-ID', {
                month: 'long',
                year: 'numeric',
            }),
            shortName: current.toLocaleDateString('id-ID', { month: 'short' }),
            year: current.getFullYear(),
            leftPx: offsetDays * pxPerDay.value,
            widthPx: daysInSlice * pxPerDay.value,
        });

        current.setMonth(current.getMonth() + 1);
    }

    return months;
});

// Tier 2 Header: Precision Date Ticks & Weekend Columns
interface TimelineTick {
    key: string;
    dayLabel: string;
    weekdayShort?: string;
    leftPx: number;
    widthPx: number;
    isWeekend: boolean;
    isToday: boolean;
    isMonthStart: boolean;
    isMajor: boolean;
}

const weekdayInitials = ['M', 'S', 'S', 'R', 'K', 'J', 'S']; // Sun..Sat

const timelineTicks = computed<TimelineTick[]>(() => {
    const boundStart = timelineBounds.value.start;
    const totalDays = totalTimelineDays.value;
    const todayDate = now.value;
    const ticks: TimelineTick[] = [];

    if (rangeMode.value === 'week') {
        for (let i = 0; i < totalDays; i++) {
            const d = addDays(boundStart, i);
            const dow = d.getDay();
            const isToday = diffCalendarDays(d, todayDate) === 0;
            ticks.push({
                key: `d-${i}`,
                dayLabel: String(d.getDate()),
                weekdayShort: weekdayInitials[dow],
                leftPx: i * pxPerDay.value,
                widthPx: pxPerDay.value,
                isWeekend: dow === 0 || dow === 6,
                isToday,
                isMonthStart: d.getDate() === 1,
                isMajor: dow === 1 || d.getDate() === 1,
            });
        }
        return ticks;
    }

    if (rangeMode.value === 'month') {
        // Group into Monday-aligned weekly bands + exact date ticks (1, 5, 10, 15, 20, 25)
        for (let i = 0; i < totalDays; i++) {
            const d = addDays(boundStart, i);
            const dayNum = d.getDate();
            const dow = d.getDay();
            const showTick =
                dayNum === 1 ||
                dayNum === 5 ||
                dayNum === 10 ||
                dayNum === 15 ||
                dayNum === 20 ||
                dayNum === 25;
            if (!showTick && dow !== 0 && dow !== 6) continue;
            ticks.push({
                key: `m-${i}`,
                dayLabel: showTick ? String(dayNum) : '',
                leftPx: i * pxPerDay.value,
                widthPx: pxPerDay.value,
                isWeekend: dow === 0 || dow === 6,
                isToday: diffCalendarDays(d, todayDate) === 0,
                isMonthStart: dayNum === 1,
                isMajor: dayNum === 1 || dayNum === 15,
            });
        }
        return ticks;
    }

    // Quarter & All: 1st and 15th markers
    for (let i = 0; i < totalDays; i++) {
        const d = addDays(boundStart, i);
        const dayNum = d.getDate();
        if (dayNum === 1 || dayNum === 15) {
            ticks.push({
                key: `q-${i}`,
                dayLabel: String(dayNum),
                leftPx: i * pxPerDay.value,
                widthPx: pxPerDay.value * 4,
                isWeekend: false,
                isToday: false,
                isMonthStart: dayNum === 1,
                isMajor: dayNum === 1,
            });
        }
    }

    return ticks;
});

// Weekend column strips for week & month zoom (adds spatial rhythm)
const weekendStrips = computed(() => {
    if (rangeMode.value !== 'week' && rangeMode.value !== 'month') return [];
    const strips: Array<{ key: string; leftPx: number; widthPx: number }> = [];
    const boundStart = timelineBounds.value.start;
    const totalDays = totalTimelineDays.value;
    let i = 0;
    while (i < totalDays) {
        const d = addDays(boundStart, i);
        const dow = d.getDay();
        if (dow === 6 || dow === 0) {
            const startIdx = i;
            while (
                i < totalDays &&
                (addDays(boundStart, i).getDay() === 6 ||
                    addDays(boundStart, i).getDay() === 0)
            ) {
                i++;
            }
            strips.push({
                key: `wknd-${startIdx}`,
                leftPx: startIdx * pxPerDay.value,
                widthPx: (i - startIdx) * pxPerDay.value,
            });
        } else {
            i++;
        }
    }
    return strips;
});

// Today hairline pixel offset (centered in Today's day column)
const todayMarkerPx = computed<number | null>(() => {
    const diff = diffCalendarDays(timelineBounds.value.start, now.value);
    if (diff < 0 || diff >= totalTimelineDays.value) {
        return null;
    }
    return Math.round((diff + 0.5) * pxPerDay.value);
});

// Pixel bar geometry calculation
function getBarGeometry(
    startDateStr: string | null,
    endDateStr: string | null,
): BarGeometry {
    const boundStart = timelineBounds.value.start;
    const boundEnd = timelineBounds.value.end;

    const start = startDateStr
        ? parseIso(startDateStr)
        : endDateStr
          ? parseIso(endDateStr)
          : boundStart;
    const end = endDateStr ? parseIso(endDateStr) : start;
    const durationDays = Math.max(1, diffCalendarDays(start, end) + 1);

    if (end < boundStart || start > boundEnd) {
        return {
            leftPx: 0,
            widthPx: 0,
            isVisible: false,
            clippedLeft: false,
            clippedRight: false,
            durationDays,
        };
    }

    const clippedLeft = start < boundStart;
    const clippedRight = end > boundEnd;
    const clampedStart = clippedLeft ? boundStart : start;
    const clampedEnd = clippedRight ? boundEnd : end;

    const startOffsetDays = diffCalendarDays(boundStart, clampedStart);
    const visibleDays = Math.max(
        1,
        diffCalendarDays(clampedStart, clampedEnd) + 1,
    );

    return {
        leftPx: Math.round(startOffsetDays * pxPerDay.value),
        widthPx: Math.max(20, Math.round(visibleDays * pxPerDay.value)),
        isVisible: true,
        clippedLeft,
        clippedRight,
        durationDays,
    };
}

function handleTrackScroll(): void {
    trackScrollLeft.value = scrollContainerRef.value?.scrollLeft ?? 0;
}

function projectStickyContentStyle(bar: BarGeometry): Record<string, string> {
    const maxOffset = Math.max(0, bar.widthPx - 260);
    const offset = Math.max(
        0,
        Math.min(maxOffset, trackScrollLeft.value - bar.leftPx),
    );
    return {
        paddingLeft: `${offset}px`,
    };
}

function isTickNearToday(leftPx: number): boolean {
    if (todayMarkerPx.value === null) return false;
    return Math.abs(leftPx - todayMarkerPx.value) < 36;
}

function shouldFlipExternalLabel(bar: BarGeometry): boolean {
    return (
        bar.leftPx + bar.widthPx + 240 > trackWidthPx.value && bar.leftPx > 240
    );
}

// Smoothly scroll horizontal viewport so Today sits comfortably near the left-center
function scrollToToday(smooth = true): void {
    nextTick(() => {
        const el = scrollContainerRef.value;
        if (!el || todayMarkerPx.value === null) return;
        const leftColWidth = window.innerWidth >= 640 ? 300 : 210;
        const visibleTrack = Math.max(320, el.clientWidth - leftColWidth);
        const target = Math.max(0, todayMarkerPx.value - visibleTrack * 0.44);
        el.scrollTo({
            left: target,
            behavior: smooth ? 'smooth' : 'auto',
        });
        trackScrollLeft.value = target;
    });
}

function shiftTimeline(direction: -1 | 1): void {
    if (rangeMode.value === 'all') return;
    const stepMonths = rangeMode.value === 'quarter' ? 3 : 1;
    cursorDate.value = new Date(
        cursorDate.value.getFullYear(),
        cursorDate.value.getMonth() + direction * stepMonths,
        1,
    );
}

function goToToday(): void {
    cursorDate.value = new Date(
        now.value.getFullYear(),
        now.value.getMonth(),
        1,
    );
    scrollToToday(true);
}

watch(rangeMode, () => {
    scrollToToday(false);
});

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    scrollToToday(false);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});

// Helper counts & stats
function allProjectTasks(project: TimelineProject): TimelineTask[] {
    return [...project.tasks, ...project.tasks_with_undated];
}

function projectDoneCount(project: TimelineProject): number {
    return allProjectTasks(project).filter((t) => t.status === 'done').length;
}

function projectOverdueCount(project: TimelineProject): number {
    return allProjectTasks(project).filter(
        (t) => t.is_overdue && t.status !== 'done',
    ).length;
}

function projectCompletion(project: TimelineProject): number {
    const total = allProjectTasks(project).length;
    if (total === 0) return 0;
    return Math.round((projectDoneCount(project) / total) * 100);
}

function projectInitials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
}

const summary = computed(() => {
    const totalProjects = rawProjects.value.length;
    let totalTasks = 0;
    let completedTasks = 0;
    let overdueTasks = 0;
    let undatedTasks = 0;

    for (const p of rawProjects.value) {
        for (const t of p.tasks) {
            totalTasks++;
            if (t.status === 'done') completedTasks++;
            if (t.is_overdue && t.status !== 'done') overdueTasks++;
        }
        for (const t of p.tasks_with_undated) {
            totalTasks++;
            undatedTasks++;
            if (t.status === 'done') completedTasks++;
            if (t.is_overdue && t.status !== 'done') overdueTasks++;
        }
    }

    return {
        totalProjects,
        totalTasks,
        completedTasks,
        overdueTasks,
        undatedTasks,
        completionRate:
            totalTasks > 0
                ? Math.round((completedTasks / totalTasks) * 100)
                : 0,
    };
});

// Filter tabs with live project counts
const statusTabs = computed<FilterTabItem[]>(() => {
    const counts: Record<string, number> = {
        all: rawProjects.value.length,
        active: 0,
        completed: 0,
        on_hold: 0,
        draft: 0,
    };
    for (const p of rawProjects.value) {
        if (p.status in counts) {
            counts[p.status]++;
        }
    }
    return [
        {
            value: 'all',
            label: 'Semua',
            icon: Layers,
            tone: 'teal',
            count: counts.all,
        },
        {
            value: 'active',
            label: 'Aktif',
            icon: FolderOpen,
            tone: 'teal',
            count: counts.active,
        },
        {
            value: 'completed',
            label: 'Selesai',
            icon: BadgeCheck,
            tone: 'teal',
            count: counts.completed,
        },
        {
            value: 'on_hold',
            label: 'Ditahan',
            icon: PauseCircle,
            tone: 'gold',
            count: counts.on_hold,
        },
        {
            value: 'draft',
            label: 'Draft',
            icon: FileText,
            tone: 'neutral',
            count: counts.draft,
        },
    ];
});

// Filtered projects and tasks
const filteredProjects = computed(() => {
    let list = rawProjects.value;

    if (statusFilter.value !== 'all') {
        list = list.filter((p) => p.status === statusFilter.value);
    }

    const query = searchQuery.value.trim().toLowerCase();

    return list
        .map((project) => {
            const matchesProjectName =
                !query || project.name.toLowerCase().includes(query);

            const filterTask = (t: TimelineTask): boolean => {
                if (onlyOverdue.value && !(t.is_overdue && t.status !== 'done'))
                    return false;
                if (query && !matchesProjectName) {
                    return (
                        t.title.toLowerCase().includes(query) ||
                        (t.assignee?.name.toLowerCase().includes(query) ??
                            false)
                    );
                }
                return true;
            };

            const dated = project.tasks.filter(filterTask);
            const undated = project.tasks_with_undated.filter(filterTask);

            if (onlyOverdue.value && dated.length === 0 && undated.length === 0)
                return null;
            if (
                query &&
                !matchesProjectName &&
                dated.length === 0 &&
                undated.length === 0
            ) {
                return null;
            }

            return {
                ...project,
                tasks: dated,
                tasks_with_undated: undated,
            };
        })
        .filter((p): p is TimelineProject => p !== null);
});

// Semantic visual classes (Brand Teal #47A389 + Amber #FFC107 + Slate Neutrals)
const statusBadgeClasses: Record<string, string> = {
    active: 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    completed:
        'border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    on_hold:
        'border-[#FFC107]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]',
    draft: 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
    archived:
        'border-surface-200 bg-surface-100 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400',
};

const priorityDotColors: Record<string, string> = {
    urgent: 'bg-[#E5A800]',
    critical: 'bg-[#E5A800]',
    high: 'bg-[#FFC107]',
    medium: 'bg-[#47A389]',
    low: 'bg-surface-400',
};

function projectBarClass(project: TimelineProject): string {
    const isSelected = selectedProject.value?.id === project.id;
    const ring = isSelected
        ? 'ring-2 ring-[#47A389] ring-offset-1 dark:ring-offset-[#11161C]'
        : '';

    if (project.status === 'active') {
        return `border border-[#16332B] bg-[#16332B] text-white shadow-xs hover:bg-[#1D4238] dark:border-[#47A389]/55 dark:bg-[#153129] dark:text-[#EAF6F2] dark:hover:bg-[#1C4036] ${ring}`;
    }
    if (project.status === 'completed') {
        return `border border-[#47A389]/45 bg-[#EAF6F2] text-[#1D5E4C] hover:border-[#47A389] dark:border-[#47A389]/40 dark:bg-[#47A389]/16 dark:text-[#86D9C0] ${ring}`;
    }
    if (project.status === 'on_hold') {
        return `border border-dashed border-[#E5A800] bg-[#FFFDF2] text-[#7A5200] hover:border-[#C98E00] dark:border-[#FFC107]/55 dark:bg-[#FFC107]/12 dark:text-[#FFE082] ${ring}`;
    }
    return `border border-surface-300 bg-surface-100 text-surface-800 hover:border-surface-400 dark:border-surface-700 dark:bg-[#171E26] dark:text-surface-200 ${ring}`;
}

function isTaskReview(task: TimelineTask): boolean {
    return task.status === 'review' || task.status === 'in_review';
}

function taskBarClass(task: TimelineTask): string {
    const isSelected = selectedTaskContext.value?.task.id === task.id;
    const ring = isSelected
        ? 'ring-2 ring-[#35836C] ring-offset-1 dark:ring-[#58B499] dark:ring-offset-[#11161C]'
        : '';

    if (task.is_overdue && task.status !== 'done') {
        return `border border-dashed border-[#E0A300] bg-[#FFFDF3] text-[#734D00] hover:border-[#B88200] hover:shadow-xs dark:border-[#FFC107]/60 dark:bg-[#221C0D] dark:text-[#FFE082] ${ring}`;
    }
    if (task.status === 'in_progress') {
        return `border border-[#1E4439] bg-[#1E4439] text-white shadow-2xs hover:bg-[#265648] dark:border-[#47A389]/70 dark:bg-[#1E4A3E] dark:text-[#EDF9F5] dark:hover:bg-[#255C4D] ${ring}`;
    }
    if (task.status === 'done') {
        return `border border-[#47A389]/45 bg-[#EDF8F4] text-[#1D5E4C] hover:border-[#47A389]/80 dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#86D9C0] ${ring}`;
    }
    if (isTaskReview(task)) {
        return `border border-[#E5A800]/55 bg-[#FFF9E6] text-[#7A5200] hover:border-[#C98E00] dark:border-[#FFC107]/45 dark:bg-[#FFC107]/14 dark:text-[#FFD54F] ${ring}`;
    }
    return `border border-surface-300/90 bg-white text-surface-800 shadow-2xs hover:border-[#47A389]/60 dark:border-surface-700 dark:bg-[#161E27] dark:text-surface-100 dark:hover:border-[#47A389]/55 ${ring}`;
}

function taskAccentStripeClass(task: TimelineTask): string {
    if (task.is_overdue && task.status !== 'done') return 'bg-[#E0A300]';
    if (task.status === 'in_progress') return 'bg-[#58B499]';
    if (task.status === 'done') return 'bg-[#47A389]';
    if (isTaskReview(task)) return 'bg-[#FFC107]';
    return 'bg-surface-400 dark:bg-surface-500';
}

function taskStatusDotClass(task: TimelineTask): string {
    if (task.is_overdue && task.status !== 'done') return 'bg-[#E0A300]';
    if (task.status === 'done') return 'bg-[#47A389]';
    if (task.status === 'in_progress') return 'bg-[#1E4439] dark:bg-[#58B499]';
    if (isTaskReview(task)) return 'bg-[#FFC107]';
    return 'bg-surface-400';
}

function taskStatusBadgeClass(task: TimelineTask): string {
    if (task.is_overdue && task.status !== 'done') {
        return 'border-[#E0A300]/55 bg-[#FFFDF2] text-[#734D00] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFE082]';
    }
    if (task.status === 'done') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
    }
    if (task.status === 'in_progress') {
        return 'border-[#1E4439]/25 bg-[#1E4439] text-white dark:border-[#47A389]/40 dark:bg-[#47A389]/20 dark:text-[#86D9C0]';
    }
    if (isTaskReview(task)) {
        return 'border-[#FFC107]/50 bg-[#FFF9E6] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]';
    }
    return 'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-4 pb-12">
        <!-- 1. Executive Editorial Page Header -->
        <PageHeader
            :icon="GanttChartSquare"
            banner="analytics"
            eyebrow="Jadwal & Roadmap"
            title="Linimasa Proyek"
        >
            <template #description>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span
                        class="font-medium text-surface-700 dark:text-surface-300"
                    >
                        {{ formattedTodayHeader }}
                    </span>
                    <span class="text-surface-300 dark:text-surface-700"
                        >·</span
                    >
                    <span class="tabular-nums">
                        {{ summary.totalProjects }} proyek
                    </span>
                    <span class="text-surface-300 dark:text-surface-700"
                        >·</span
                    >
                    <span class="tabular-nums">
                        {{ summary.completedTasks }}/{{
                            summary.totalTasks
                        }}
                        tugas selesai ({{ summary.completionRate }}%)
                    </span>
                    <template v-if="summary.overdueTasks > 0">
                        <span class="text-surface-300 dark:text-surface-700"
                            >·</span
                        >
                        <button
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1 font-semibold text-[#8A5D00] tabular-nums underline-offset-2 transition hover:underline dark:text-[#FFD54F]"
                            @click="onlyOverdue = !onlyOverdue"
                        >
                            <AlertTriangle
                                class="h-3 w-3 text-[#C98E00] dark:text-[#FFC107]"
                                aria-hidden="true"
                            />
                            {{ summary.overdueTasks }} lewat tenggat
                        </button>
                    </template>
                </span>
            </template>

            <template #actions>
                <Link
                    href="/calendar"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:bg-[#142621] dark:hover:text-[#7AD4BA]"
                >
                    <Calendar
                        class="h-3.5 w-3.5 text-[#47A389]"
                        aria-hidden="true"
                    />
                    <span>Kalender</span>
                </Link>

                <Link
                    :href="projectRoutes.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <FolderKanban class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Daftar Proyek</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. Unified Filter, Quick-Overdue & Search Strip -->
        <div
            class="flex flex-col justify-between gap-2.5 rounded-xl border border-surface-200/90 bg-white px-3.5 py-2.5 shadow-2xs lg:flex-row lg:items-center dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div class="flex flex-wrap items-center gap-2">
                <FilterTabs
                    v-model="statusFilter"
                    :items="statusTabs"
                    aria-label="Filter status proyek"
                />

                <!-- Interactive Overdue Quick Filter -->
                <button
                    v-if="summary.overdueTasks > 0"
                    type="button"
                    class="inline-flex h-8.5 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-xs font-semibold transition"
                    :aria-pressed="onlyOverdue"
                    :class="
                        onlyOverdue
                            ? 'border-[#C98E00] bg-[#FFF8DF] text-[#6E4A00] shadow-2xs dark:border-[#FFC107] dark:bg-[#FFC107]/20 dark:text-[#FFE082]'
                            : 'border-surface-200/90 bg-surface-50/80 text-surface-600 hover:border-[#FFC107]/60 hover:bg-[#FFFDF4] hover:text-[#7A5200] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300 dark:hover:border-[#FFC107]/45 dark:hover:text-[#FFD54F]'
                    "
                    @click="onlyOverdue = !onlyOverdue"
                >
                    <AlertTriangle
                        class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFC107]"
                        aria-hidden="true"
                    />
                    <span>Lewat Tenggat</span>
                    <span
                        class="rounded px-1.5 py-0.5 font-mono text-[10px] leading-none font-bold tabular-nums"
                        :class="
                            onlyOverdue
                                ? 'bg-[#FFC107]/35 text-[#5E3E00] dark:bg-[#FFC107]/30 dark:text-[#FFF3CD]'
                                : 'bg-[#FFF5D1] text-[#8A5D00] dark:bg-[#FFC107]/15 dark:text-[#FFD54F]'
                        "
                    >
                        {{ summary.overdueTasks }}
                    </span>
                </button>
            </div>

            <!-- Inline Search -->
            <div class="w-full lg:w-64">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Cari proyek, tugas, atau PIC..."
                        aria-label="Cari proyek, tugas, atau penanggung jawab"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-surface-50/70 pr-3 pl-8.5 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                </div>
            </div>
        </div>

        <!-- 3. Precision Architectural Schedule Board -->
        <section
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            aria-label="Papan Linimasa Gantt"
        >
            <!-- Top Board Control & Legend Bar (Viewport controls directly above Gantt) -->
            <div
                class="flex flex-col gap-2.5 border-b border-surface-200/80 bg-surface-50/70 px-4 py-3 dark:border-surface-800 dark:bg-[#0D1117]/85"
            >
                <!-- Row A: Period + Viewport Controls -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2.5"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        <div
                            class="inline-flex items-center gap-1.5 font-mono text-[11px] font-bold tracking-[0.06em] text-surface-800 uppercase dark:text-surface-100"
                        >
                            <Calendar
                                class="h-3.5 w-3.5 text-[#35836C] dark:text-[#58B499]"
                                aria-hidden="true"
                            />
                            <span>{{ rangeHeadline }}</span>
                        </div>

                        <span
                            class="hidden h-3.5 w-px bg-surface-200 sm:inline-block dark:bg-surface-800"
                            aria-hidden="true"
                        />

                        <!-- Compact Completion Gauge -->
                        <div class="flex items-center gap-2 text-xs">
                            <div
                                class="h-1.5 w-16 overflow-hidden rounded-full bg-surface-200/90 dark:bg-surface-800"
                                aria-hidden="true"
                            >
                                <div
                                    class="h-full rounded-full bg-[#47A389] transition-all duration-300"
                                    :style="{
                                        width: `${summary.completionRate}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="font-mono text-[11px] font-semibold text-surface-700 tabular-nums dark:text-surface-300"
                            >
                                {{ summary.completionRate }}% tuntas
                            </span>
                            <span
                                v-if="summary.undatedTasks > 0"
                                class="rounded bg-surface-200/70 px-1.5 py-0.5 font-mono text-[10px] font-medium text-surface-600 dark:bg-surface-800 dark:text-surface-400"
                            >
                                {{ summary.undatedTasks }} tanpa tanggal
                            </span>
                        </div>
                    </div>

                    <!-- Right: Direct Gantt Viewport Controls -->
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Date Stepper (< | Hari Ini | >) -->
                        <div
                            class="inline-flex h-8 items-center overflow-hidden rounded-lg border border-surface-200/90 bg-white shadow-2xs dark:border-surface-800 dark:bg-[#11161C]"
                        >
                            <button
                                type="button"
                                :disabled="rangeMode === 'all'"
                                class="grid h-full w-7 cursor-pointer place-items-center text-surface-600 transition hover:bg-surface-50 hover:text-surface-950 disabled:cursor-not-allowed disabled:opacity-35 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-white"
                                aria-label="Rentang sebelumnya"
                                @click="shiftTimeline(-1)"
                            >
                                <ChevronLeft
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                class="inline-flex h-full cursor-pointer items-center gap-1 border-x border-surface-200/80 px-2.5 text-[11.5px] font-semibold text-surface-800 transition hover:bg-[#F2FAF7] hover:text-[#1D5E4C] dark:border-surface-800 dark:text-surface-100 dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
                                @click="goToToday"
                            >
                                <Crosshair
                                    class="h-3 w-3 text-[#35836C] dark:text-[#58B499]"
                                    aria-hidden="true"
                                />
                                <span>Hari Ini</span>
                            </button>
                            <button
                                type="button"
                                :disabled="rangeMode === 'all'"
                                class="grid h-full w-7 cursor-pointer place-items-center text-surface-600 transition hover:bg-surface-50 hover:text-surface-950 disabled:cursor-not-allowed disabled:opacity-35 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-white"
                                aria-label="Rentang berikutnya"
                                @click="shiftTimeline(1)"
                            >
                                <ChevronRight
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>

                        <!-- 4-Level Zoom Switcher -->
                        <div
                            class="inline-flex h-8 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#11161C]"
                            role="group"
                            aria-label="Skala tampilan linimasa"
                        >
                            <button
                                v-for="mode in [
                                    { value: 'week', label: 'Minggu' },
                                    { value: 'month', label: 'Bulan' },
                                    { value: 'quarter', label: 'Kuartal' },
                                    { value: 'all', label: 'Semua' },
                                ] as const"
                                :key="mode.value"
                                type="button"
                                class="h-full cursor-pointer rounded-md px-2 text-[11.5px] font-semibold transition"
                                :aria-pressed="rangeMode === mode.value"
                                :class="
                                    rangeMode === mode.value
                                        ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                        : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                                "
                                @click="rangeMode = mode.value"
                            >
                                {{ mode.label }}
                            </button>
                        </div>

                        <!-- Expand / Collapse Toggle -->
                        <div
                            class="inline-flex h-8 items-center rounded-lg border border-surface-200/90 bg-surface-100/80 p-0.5 dark:border-surface-800 dark:bg-[#11161C]"
                            role="group"
                            aria-label="Tampilan rincian tugas"
                        >
                            <button
                                type="button"
                                class="h-full cursor-pointer rounded-md px-2 text-[11.5px] font-semibold transition"
                                :aria-pressed="isAnyExpanded"
                                :class="
                                    isAnyExpanded
                                        ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                        : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                                "
                                @click="expandAll"
                            >
                                Rincian
                            </button>
                            <button
                                type="button"
                                class="h-full cursor-pointer rounded-md px-2 text-[11.5px] font-semibold transition"
                                :aria-pressed="!isAnyExpanded"
                                :class="
                                    !isAnyExpanded
                                        ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/80 dark:bg-surface-800 dark:text-white dark:ring-surface-700'
                                        : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                                "
                                @click="collapseAll"
                            >
                                Ringkas
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Row B: Unified Status Legend -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-surface-200/60 pt-2 dark:border-surface-800/70"
                >
                    <div
                        class="flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[11px] font-medium text-surface-600 dark:text-surface-400"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-2.5 w-2.5 rounded-[3px] border border-surface-300 bg-white dark:border-surface-600 dark:bg-[#161E27]"
                                aria-hidden="true"
                            />
                            Terjadwal
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-2.5 w-2.5 rounded-[3px] bg-[#1E4439] dark:bg-[#47A389]"
                                aria-hidden="true"
                            />
                            Berjalan
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-2.5 w-2.5 rounded-[3px] border border-[#E5A800]/65 bg-[#FFF9E6] dark:border-[#FFC107]/55 dark:bg-[#FFC107]/20"
                                aria-hidden="true"
                            />
                            Peninjauan
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-2.5 w-2.5 rounded-[3px] border border-[#47A389]/55 bg-[#EDF8F4] dark:border-[#47A389]/60 dark:bg-[#47A389]/25"
                                aria-hidden="true"
                            />
                            Selesai
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-2.5 w-2.5 rounded-[3px] border border-dashed border-[#E0A300] bg-[#FFFDF3] dark:border-[#FFC107]/70 dark:bg-[#221C0D]"
                                aria-hidden="true"
                            />
                            Terlambat
                        </span>
                    </div>

                    <span
                        class="hidden font-mono text-[10px] text-surface-400 sm:inline dark:text-surface-500"
                    >
                        Klik balok untuk detail cepat
                    </span>
                </div>
            </div>

            <!-- Scrollable Schedule Grid Canvas -->
            <div
                ref="scrollContainerRef"
                class="gantt-canvas overflow-x-auto"
                @scroll.passive="handleTrackScroll"
            >
                <div
                    class="relative select-none"
                    :style="{
                        width: `calc(var(--gantt-left-col, 300px) + ${trackWidthPx}px)`,
                    }"
                >
                    <!-- ============================================ -->
                    <!-- TWO-TIER TIME AXIS HEADER (Zero Collision!)  -->
                    <!-- ============================================ -->
                    <div
                        class="sticky top-0 z-20 flex border-b border-surface-200/90 bg-surface-50/95 backdrop-blur-xs dark:border-surface-800 dark:bg-[#0F141A]/95"
                    >
                        <!-- Sticky Top-Left Header Cell -->
                        <div
                            class="gantt-left-col sticky left-0 z-30 flex shrink-0 flex-col justify-between border-r border-surface-200/90 bg-surface-50 px-3.5 py-2 sm:px-4 dark:border-surface-800 dark:bg-[#0F141A]"
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="font-mono text-[10px] font-bold tracking-[0.12em] text-surface-500 uppercase dark:text-surface-400"
                                >
                                    Proyek &amp; Tugas
                                </span>
                                <span
                                    class="rounded bg-surface-200/70 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                                >
                                    {{ filteredProjects.length }} proyek
                                </span>
                            </div>
                            <span
                                class="font-mono text-[10px] text-surface-400 dark:text-surface-500"
                            >
                                {{
                                    onlyOverdue
                                        ? 'Filter: lewat tenggat'
                                        : 'Klik baris atau balok untuk detail'
                                }}
                            </span>
                        </div>

                        <!-- Right Time Axis (Tier 1: Months + Tier 2: Date Ticks & Today Pill) -->
                        <div
                            class="relative shrink-0"
                            :style="{ width: `${trackWidthPx}px` }"
                        >
                            <!-- Tier 1: Month Row (30px) -->
                            <div
                                class="relative h-[30px] border-b border-surface-200/75 dark:border-surface-800/80"
                            >
                                <div
                                    v-for="m in timelineMonths"
                                    :key="`hdr-m-${m.key}`"
                                    class="absolute inset-y-0 flex items-center border-l border-surface-200/90 px-2.5 first:border-l-0 dark:border-surface-800"
                                    :style="{
                                        left: `${m.leftPx}px`,
                                        width: `${m.widthPx}px`,
                                    }"
                                >
                                    <span
                                        class="truncate font-mono text-[10.5px] font-bold tracking-[0.08em] text-surface-700 uppercase dark:text-surface-200"
                                    >
                                        {{ m.shortName }} {{ m.year }}
                                    </span>
                                </div>
                            </div>

                            <!-- Tier 2: Precision Date Tick Ruler (28px) -->
                            <div class="relative h-[28px]">
                                <!-- Weekend subtle tint in Tier 2 -->
                                <div
                                    v-for="strip in weekendStrips"
                                    :key="`hdr-${strip.key}`"
                                    class="pointer-events-none absolute inset-y-0 bg-surface-100/75 dark:bg-surface-900/60"
                                    :style="{
                                        left: `${strip.leftPx}px`,
                                        width: `${strip.widthPx}px`,
                                    }"
                                />

                                <!-- Ticks -->
                                <div
                                    v-for="tick in timelineTicks"
                                    :key="tick.key"
                                    class="absolute inset-y-0 flex items-center"
                                    :class="
                                        rangeMode === 'week'
                                            ? 'justify-center border-l border-surface-200/60 dark:border-surface-800/60'
                                            : 'pl-1.5'
                                    "
                                    :style="{
                                        left: `${tick.leftPx}px`,
                                        width:
                                            rangeMode === 'week'
                                                ? `${tick.widthPx}px`
                                                : undefined,
                                    }"
                                >
                                    <template v-if="rangeMode === 'week'">
                                        <span
                                            class="inline-flex items-baseline gap-0.5 font-mono text-[10px] tabular-nums"
                                            :class="
                                                tick.isToday
                                                    ? 'font-bold text-transparent'
                                                    : tick.isWeekend
                                                      ? 'text-surface-400 dark:text-surface-600'
                                                      : 'font-medium text-surface-500 dark:text-surface-400'
                                            "
                                        >
                                            <span
                                                class="text-[8.5px] opacity-75"
                                            >
                                                {{ tick.weekdayShort }}
                                            </span>
                                            <span>{{ tick.dayLabel }}</span>
                                        </span>
                                    </template>
                                    <template
                                        v-else-if="
                                            tick.dayLabel &&
                                            !isTickNearToday(tick.leftPx)
                                        "
                                    >
                                        <span
                                            class="font-mono text-[9.5px] tabular-nums"
                                            :class="
                                                tick.isMajor
                                                    ? 'font-semibold text-surface-500 dark:text-surface-400'
                                                    : 'text-surface-400 dark:text-surface-500'
                                            "
                                        >
                                            {{ tick.dayLabel }}
                                        </span>
                                    </template>
                                </div>

                                <!-- Today Pill anchored cleanly inside Tier 2 (NEVER overlaps Month Tier 1!) -->
                                <span
                                    v-if="todayMarkerPx !== null"
                                    class="pointer-events-none absolute top-1/2 z-10 -translate-x-1/2 -translate-y-1/2 rounded-md bg-[#16332B] px-2 py-0.5 font-mono text-[10px] leading-none font-bold whitespace-nowrap text-white shadow-xs dark:bg-[#47A389] dark:text-[#071A14]"
                                    :style="{
                                        left: `${Math.min(trackWidthPx - 32, Math.max(32, todayMarkerPx))}px`,
                                    }"
                                >
                                    {{ todayChipLabel }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- ============================================ -->
                    <!-- LANES BODY WITH CONTINUOUS VERTICAL GUIDES   -->
                    <!-- ============================================ -->
                    <div class="relative">
                        <!-- Continuous Background Gridlines + Weekend Tint + Today Hairline -->
                        <div
                            class="gantt-track-overlay pointer-events-none absolute top-0 right-0 bottom-0 z-0"
                            aria-hidden="true"
                        >
                            <!-- Weekend shading columns -->
                            <div
                                v-for="strip in weekendStrips"
                                :key="`body-${strip.key}`"
                                class="absolute inset-y-0 bg-surface-50/90 dark:bg-[#0C1016]/75"
                                :style="{
                                    left: `${strip.leftPx}px`,
                                    width: `${strip.widthPx}px`,
                                }"
                            />

                            <!-- Month boundary vertical hairlines -->
                            <div
                                v-for="m in timelineMonths"
                                :key="`grid-m-${m.key}`"
                                class="absolute inset-y-0 border-l border-surface-200/80 dark:border-surface-800/80"
                                :style="{ left: `${m.leftPx}px` }"
                            />

                            <!-- Secondary dashed ticks (15th or week lines) -->
                            <template
                                v-for="tick in timelineTicks"
                                :key="`g-${tick.key}`"
                            >
                                <div
                                    v-if="
                                        !tick.isMonthStart &&
                                        (tick.isMajor || rangeMode === 'week')
                                    "
                                    class="absolute inset-y-0 border-l border-dashed border-surface-200/55 dark:border-surface-800/45"
                                    :style="{ left: `${tick.leftPx}px` }"
                                />
                            </template>

                            <!-- Today vertical highlight band + crisp hairline -->
                            <template v-if="todayMarkerPx !== null">
                                <div
                                    class="absolute inset-y-0 -translate-x-1/2 bg-[#47A389]/[0.055] dark:bg-[#47A389]/[0.07]"
                                    :style="{
                                        left: `${todayMarkerPx}px`,
                                        width: `${Math.max(12, pxPerDay)}px`,
                                    }"
                                />
                                <div
                                    class="absolute inset-y-0 w-[1.5px] -translate-x-1/2 bg-[#35836C]/80 dark:bg-[#47A389]/85"
                                    :style="{ left: `${todayMarkerPx}px` }"
                                />
                            </template>
                        </div>

                        <!-- PROJECT & TASK LANES -->
                        <template v-if="filteredProjects.length > 0">
                            <template
                                v-for="project in filteredProjects"
                                :key="`lane-project-${project.id}`"
                            >
                                <!-- PROJECT LANE ROW -->
                                <div
                                    class="group/row relative z-10 flex h-[56px] border-b border-surface-200/75 transition-colors hover:bg-surface-50/75 dark:border-surface-800/80 dark:hover:bg-surface-800/20"
                                    :class="
                                        selectedProject?.id === project.id
                                            ? 'bg-[#F2FAF7]/70 dark:bg-[#47A389]/[0.08]'
                                            : ''
                                    "
                                >
                                    <!-- Sticky Left Project Cell -->
                                    <div
                                        class="gantt-left-col sticky left-0 z-20 flex shrink-0 items-center gap-2 border-r border-surface-200/90 bg-white px-2.5 transition-colors group-hover/row:bg-surface-50 sm:px-3 dark:border-surface-800 dark:bg-[#11161C] dark:group-hover/row:bg-[#151C24]"
                                        :class="
                                            selectedProject?.id === project.id
                                                ? '!bg-[#F2FAF7] dark:!bg-[#132220]'
                                                : ''
                                        "
                                    >
                                        <button
                                            type="button"
                                            class="grid h-6 w-6 shrink-0 cursor-pointer place-items-center rounded-md text-surface-400 transition hover:bg-surface-200/80 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                                            :aria-expanded="
                                                Boolean(
                                                    expandedProjects[
                                                        project.id
                                                    ],
                                                )
                                            "
                                            :aria-label="`${expandedProjects[project.id] ? 'Lipat' : 'Tampilkan'} tugas ${project.name}`"
                                            @click.stop="
                                                toggleProjectExpand(project.id)
                                            "
                                        >
                                            <ChevronDown
                                                v-if="
                                                    expandedProjects[project.id]
                                                "
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                            <ChevronRight
                                                v-else
                                                class="h-3.5 w-3.5"
                                                aria-hidden="true"
                                            />
                                        </button>

                                        <span
                                            class="grid h-7.5 w-7.5 shrink-0 place-items-center rounded-lg border font-mono text-[10px] font-bold"
                                            :class="
                                                project.status === 'active'
                                                    ? 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                                    : project.status ===
                                                        'on_hold'
                                                      ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]'
                                                      : 'border-surface-200 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                                            "
                                            aria-hidden="true"
                                        >
                                            {{ projectInitials(project.name) }}
                                        </span>

                                        <button
                                            type="button"
                                            class="min-w-0 flex-1 cursor-pointer text-left focus:outline-hidden"
                                            @click="selectProject(project)"
                                        >
                                            <div
                                                class="flex items-center justify-between gap-1.5"
                                            >
                                                <p
                                                    class="truncate text-[12.5px] font-bold text-surface-950 transition group-hover/row:text-[#2A6A58] dark:text-surface-50 dark:group-hover/row:text-[#7AD4BA]"
                                                    :title="project.name"
                                                >
                                                    {{ project.name }}
                                                </p>
                                            </div>
                                            <div
                                                class="mt-1 flex items-center gap-2"
                                            >
                                                <div
                                                    class="h-1 w-12 shrink-0 overflow-hidden rounded-full bg-surface-200/80 dark:bg-surface-800"
                                                    aria-hidden="true"
                                                >
                                                    <div
                                                        class="h-full rounded-full bg-[#47A389]"
                                                        :style="{
                                                            width: `${projectCompletion(project)}%`,
                                                        }"
                                                    />
                                                </div>
                                                <span
                                                    class="font-mono text-[10px] font-semibold text-surface-600 tabular-nums dark:text-surface-300"
                                                >
                                                    {{
                                                        projectCompletion(
                                                            project,
                                                        )
                                                    }}%
                                                </span>
                                                <span
                                                    class="font-mono text-[10px] text-surface-400 tabular-nums dark:text-surface-500"
                                                >
                                                    {{
                                                        projectDoneCount(
                                                            project,
                                                        )
                                                    }}/{{
                                                        allProjectTasks(project)
                                                            .length
                                                    }}
                                                </span>
                                                <span
                                                    v-if="
                                                        projectOverdueCount(
                                                            project,
                                                        ) > 0
                                                    "
                                                    class="inline-flex items-center gap-0.5 rounded bg-[#FFF5D1] px-1 py-0.5 font-mono text-[9px] leading-none font-bold text-[#8A5D00] tabular-nums dark:bg-[#FFC107]/18 dark:text-[#FFD54F]"
                                                    :title="`${projectOverdueCount(project)} tugas lewat tenggat`"
                                                >
                                                    !{{
                                                        projectOverdueCount(
                                                            project,
                                                        )
                                                    }}
                                                </span>
                                            </div>
                                        </button>
                                    </div>

                                    <!-- Right Project Gantt Track -->
                                    <div
                                        class="relative shrink-0 cursor-pointer"
                                        :style="{ width: `${trackWidthPx}px` }"
                                        @click="selectProject(project)"
                                    >
                                        <template
                                            v-for="bar in [
                                                getBarGeometry(
                                                    project.start_date,
                                                    project.end_date,
                                                ),
                                            ]"
                                            :key="`pbar-${project.id}`"
                                        >
                                            <template v-if="bar.isVisible">
                                                <button
                                                    type="button"
                                                    class="group/bar absolute top-[12px] flex h-[32px] cursor-pointer items-center justify-between gap-2 overflow-hidden rounded-md px-2.5 text-left transition-all duration-150"
                                                    :class="[
                                                        projectBarClass(
                                                            project,
                                                        ),
                                                        bar.clippedLeft
                                                            ? 'rounded-l-none border-l-0'
                                                            : '',
                                                        bar.clippedRight
                                                            ? 'rounded-r-none border-r-0'
                                                            : '',
                                                    ]"
                                                    :style="{
                                                        left: `${bar.leftPx}px`,
                                                        width: `${bar.widthPx}px`,
                                                    }"
                                                    :title="`${project.name} (${formatCompactRange(project.start_date, project.end_date)}) — ${projectCompletion(project)}%`"
                                                    @click.stop="
                                                        selectProject(project)
                                                    "
                                                >
                                                    <!-- Bottom Progress Fill Rail -->
                                                    <span
                                                        class="pointer-events-none absolute right-0 bottom-0 left-0 h-[3px] bg-black/15 dark:bg-black/30"
                                                    >
                                                        <span
                                                            class="block h-full transition-all duration-300"
                                                            :class="
                                                                project.status ===
                                                                'on_hold'
                                                                    ? 'bg-[#FFC107]'
                                                                    : 'bg-[#58B499]'
                                                            "
                                                            :style="{
                                                                width: `${projectCompletion(project)}%`,
                                                            }"
                                                        />
                                                    </span>

                                                    <template
                                                        v-if="
                                                            bar.widthPx >=
                                                            PROJECT_INLINE_LABEL_MIN_PX
                                                        "
                                                    >
                                                        <div
                                                            class="flex min-w-0 items-center gap-2.5"
                                                            :style="
                                                                projectStickyContentStyle(
                                                                    bar,
                                                                )
                                                            "
                                                        >
                                                            <span
                                                                class="max-w-[260px] truncate text-[11.5px] font-bold"
                                                            >
                                                                {{
                                                                    project.name
                                                                }}
                                                            </span>
                                                            <span
                                                                class="hidden shrink-0 font-mono text-[10px] tabular-nums opacity-75 sm:inline"
                                                            >
                                                                {{
                                                                    formatCompactRange(
                                                                        project.start_date,
                                                                        project.end_date,
                                                                    )
                                                                }}
                                                            </span>
                                                            <span
                                                                class="shrink-0 rounded bg-white/15 px-1.5 py-0.5 font-mono text-[10px] leading-none font-bold tabular-nums dark:bg-white/12"
                                                            >
                                                                {{
                                                                    projectCompletion(
                                                                        project,
                                                                    )
                                                                }}%
                                                            </span>
                                                        </div>
                                                    </template>
                                                </button>

                                                <!-- External Project Label when bar is narrow -->
                                                <button
                                                    v-if="
                                                        bar.widthPx <
                                                        PROJECT_INLINE_LABEL_MIN_PX
                                                    "
                                                    type="button"
                                                    class="absolute top-[12px] flex h-[32px] cursor-pointer items-center gap-1.5 text-left text-xs font-semibold whitespace-nowrap text-surface-800 transition hover:text-[#2A6A58] dark:text-surface-200 dark:hover:text-[#7AD4BA]"
                                                    :style="{
                                                        left: `${bar.leftPx + bar.widthPx + 8}px`,
                                                    }"
                                                    @click.stop="
                                                        selectProject(project)
                                                    "
                                                >
                                                    <span>{{
                                                        project.name
                                                    }}</span>
                                                    <span
                                                        class="font-mono text-[10px] text-surface-400 tabular-nums"
                                                    >
                                                        {{
                                                            projectCompletion(
                                                                project,
                                                            )
                                                        }}%
                                                    </span>
                                                </button>
                                            </template>
                                        </template>
                                    </div>
                                </div>

                                <!-- EXPANDED DATED TASK ROWS -->
                                <template v-if="expandedProjects[project.id]">
                                    <div
                                        v-for="(task, tIdx) in project.tasks"
                                        :key="`lane-task-${task.id}`"
                                        class="group/task relative z-10 flex h-[46px] border-b border-surface-100/90 transition-colors hover:bg-surface-50/75 dark:border-surface-800/55 dark:hover:bg-surface-800/20"
                                        :class="
                                            selectedTaskContext?.task.id ===
                                            task.id
                                                ? '!bg-[#F2FAF7]/75 dark:!bg-[#47A389]/[0.09]'
                                                : ''
                                        "
                                    >
                                        <!-- Sticky Left Task Cell with Tree Connector -->
                                        <div
                                            class="gantt-left-col sticky left-0 z-20 flex shrink-0 items-center justify-between gap-2 border-r border-surface-200/90 bg-white pr-3 pl-6 transition-colors group-hover/task:bg-surface-50 sm:pl-7 dark:border-surface-800 dark:bg-[#11161C] dark:group-hover/task:bg-[#151C24]"
                                            :class="
                                                selectedTaskContext?.task.id ===
                                                task.id
                                                    ? '!bg-[#F2FAF7] dark:!bg-[#132220]'
                                                    : ''
                                            "
                                        >
                                            <!-- Subtle Vertical Tree Guide Line -->
                                            <span
                                                class="pointer-events-none absolute top-0 left-[19px] w-px bg-surface-200/80 sm:left-[23px] dark:bg-surface-800"
                                                :class="
                                                    tIdx ===
                                                        project.tasks.length -
                                                            1 &&
                                                    project.tasks_with_undated
                                                        .length === 0
                                                        ? 'h-1/2'
                                                        : 'bottom-0'
                                                "
                                                aria-hidden="true"
                                            />
                                            <span
                                                class="pointer-events-none absolute top-1/2 left-[19px] h-px w-2.5 bg-surface-200/80 sm:left-[23px] dark:bg-surface-800"
                                                aria-hidden="true"
                                            />

                                            <button
                                                type="button"
                                                class="flex min-w-0 flex-1 cursor-pointer items-center gap-2 pl-2 text-left focus:outline-hidden"
                                                @click="
                                                    selectTask(task, project)
                                                "
                                            >
                                                <!-- Status Marker (consistent with Legend!) -->
                                                <CheckCircle2
                                                    v-if="
                                                        task.status === 'done'
                                                    "
                                                    class="h-3.5 w-3.5 shrink-0 text-[#47A389]"
                                                    aria-hidden="true"
                                                />
                                                <AlertTriangle
                                                    v-else-if="task.is_overdue"
                                                    class="h-3.5 w-3.5 shrink-0 text-[#C98E00] dark:text-[#FFC107]"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    v-else
                                                    class="h-2 w-2 shrink-0 rounded-[2px]"
                                                    :class="
                                                        taskStatusDotClass(task)
                                                    "
                                                    aria-hidden="true"
                                                />

                                                <span
                                                    class="truncate text-xs font-medium transition group-hover/task:text-[#2A6A58] dark:group-hover/task:text-[#7AD4BA]"
                                                    :class="
                                                        task.status === 'done'
                                                            ? 'text-surface-400 dark:text-surface-500'
                                                            : 'text-surface-700 dark:text-surface-200'
                                                    "
                                                    :title="task.title"
                                                >
                                                    {{ task.title }}
                                                </span>
                                            </button>

                                            <Avatar
                                                v-if="task.assignee"
                                                :src="task.assignee.avatar"
                                                :initials="
                                                    task.assignee.initials
                                                "
                                                :alt="task.assignee.name"
                                                size="xs"
                                                class="shrink-0"
                                            />
                                        </div>

                                        <!-- Right Task Timeline Track -->
                                        <div
                                            class="relative shrink-0"
                                            :style="{
                                                width: `${trackWidthPx}px`,
                                            }"
                                        >
                                            <template
                                                v-for="bar in [
                                                    getBarGeometry(
                                                        task.start_date,
                                                        task.due_date,
                                                    ),
                                                ]"
                                                :key="`tbar-${task.id}`"
                                            >
                                                <template v-if="bar.isVisible">
                                                    <!-- Task Pill Bar -->
                                                    <button
                                                        type="button"
                                                        class="group/tbar absolute top-[8px] flex h-[30px] cursor-pointer items-center gap-1.5 overflow-hidden rounded-md pr-2.5 pl-2 text-left transition-all duration-150"
                                                        :class="[
                                                            taskBarClass(task),
                                                            bar.clippedLeft
                                                                ? 'rounded-l-none border-l-0'
                                                                : '',
                                                            bar.clippedRight
                                                                ? 'rounded-r-none border-r-0'
                                                                : '',
                                                        ]"
                                                        :style="{
                                                            left: `${bar.leftPx}px`,
                                                            width: `${bar.widthPx}px`,
                                                        }"
                                                        :title="`${task.title} · ${formatCompactRange(task.start_date, task.due_date)} (${task.status_label})`"
                                                        @click.stop="
                                                            selectTask(
                                                                task,
                                                                project,
                                                            )
                                                        "
                                                    >
                                                        <!-- Crisp 3px Left Semantic Accent Stripe -->
                                                        <span
                                                            v-if="
                                                                !bar.clippedLeft
                                                            "
                                                            class="pointer-events-none absolute inset-y-0 left-0 w-[3px]"
                                                            :class="
                                                                taskAccentStripeClass(
                                                                    task,
                                                                )
                                                            "
                                                            aria-hidden="true"
                                                        />

                                                        <!-- Wide Bar: Crisp Inline Label + Date -->
                                                        <template
                                                            v-if="
                                                                bar.widthPx >=
                                                                INLINE_LABEL_MIN_PX
                                                            "
                                                        >
                                                            <Check
                                                                v-if="
                                                                    task.status ===
                                                                    'done'
                                                                "
                                                                class="ml-0.5 h-3 w-3 shrink-0"
                                                                aria-hidden="true"
                                                            />
                                                            <AlertTriangle
                                                                v-else-if="
                                                                    task.is_overdue
                                                                "
                                                                class="ml-0.5 h-3 w-3 shrink-0 text-[#C98E00] dark:text-[#FFC107]"
                                                                aria-hidden="true"
                                                            />
                                                            <span
                                                                class="min-w-0 flex-1 truncate text-[11px] font-semibold"
                                                                :class="
                                                                    task.status !==
                                                                        'done' &&
                                                                    !task.is_overdue
                                                                        ? 'ml-0.5'
                                                                        : ''
                                                                "
                                                            >
                                                                {{ task.title }}
                                                            </span>
                                                            <span
                                                                v-if="
                                                                    bar.widthPx >=
                                                                    235
                                                                "
                                                                class="shrink-0 font-mono text-[9.5px] tabular-nums opacity-75"
                                                            >
                                                                {{
                                                                    formatCompactRange(
                                                                        task.start_date,
                                                                        task.due_date,
                                                                    )
                                                                }}
                                                            </span>
                                                        </template>

                                                        <!-- Compact Bar: Crisp Duration Pill Inside -->
                                                        <template
                                                            v-else-if="
                                                                bar.widthPx >=
                                                                52
                                                            "
                                                        >
                                                            <span
                                                                class="ml-1 truncate font-mono text-[9.5px] font-bold tabular-nums"
                                                            >
                                                                {{
                                                                    bar.durationDays
                                                                }}h
                                                            </span>
                                                        </template>
                                                    </button>

                                                    <!-- Smart External Label beside narrow bars (auto-flips near right edge) -->
                                                    <button
                                                        v-if="
                                                            bar.widthPx <
                                                            INLINE_LABEL_MIN_PX
                                                        "
                                                        type="button"
                                                        class="absolute top-[8px] flex h-[30px] cursor-pointer items-center gap-1.5 rounded-md px-1.5 text-left whitespace-nowrap transition hover:bg-surface-100/80 dark:hover:bg-surface-800/60"
                                                        :style="
                                                            shouldFlipExternalLabel(
                                                                bar,
                                                            )
                                                                ? {
                                                                      right: `${trackWidthPx - bar.leftPx + 6}px`,
                                                                  }
                                                                : {
                                                                      left: `${bar.leftPx + bar.widthPx + 6}px`,
                                                                  }
                                                        "
                                                        @click.stop="
                                                            selectTask(
                                                                task,
                                                                project,
                                                            )
                                                        "
                                                    >
                                                        <span
                                                            class="max-w-[220px] truncate text-[11.5px] font-semibold"
                                                            :class="
                                                                task.is_overdue &&
                                                                task.status !==
                                                                    'done'
                                                                    ? 'text-[#7A5200] dark:text-[#FFE082]'
                                                                    : task.status ===
                                                                        'done'
                                                                      ? 'text-surface-500 dark:text-surface-400'
                                                                      : 'text-surface-800 dark:text-surface-100'
                                                            "
                                                        >
                                                            {{ task.title }}
                                                        </span>
                                                        <span
                                                            class="font-mono text-[10px] text-surface-400 tabular-nums dark:text-surface-500"
                                                        >
                                                            {{
                                                                formatCompactRange(
                                                                    task.start_date,
                                                                    task.due_date,
                                                                )
                                                            }}
                                                        </span>
                                                    </button>
                                                </template>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- EXPANDED UNDATED TASK ROWS -->
                                    <div
                                        v-for="(
                                            task, uIdx
                                        ) in project.tasks_with_undated"
                                        :key="`lane-undated-${task.id}`"
                                        class="group/undated relative z-10 flex h-[44px] border-b border-surface-100/90 bg-surface-50/20 transition-colors hover:bg-surface-50/75 dark:border-surface-800/50 dark:bg-[#0D1117]/40 dark:hover:bg-surface-800/20"
                                    >
                                        <div
                                            class="gantt-left-col sticky left-0 z-20 flex shrink-0 items-center justify-between gap-2 border-r border-surface-200/90 bg-surface-50/40 pr-3 pl-6 sm:pl-7 dark:border-surface-800 dark:bg-[#0F141A]"
                                        >
                                            <span
                                                class="pointer-events-none absolute top-0 left-[19px] w-px bg-surface-200/80 sm:left-[23px] dark:bg-surface-800"
                                                :class="
                                                    uIdx ===
                                                    project.tasks_with_undated
                                                        .length -
                                                        1
                                                        ? 'h-1/2'
                                                        : 'bottom-0'
                                                "
                                                aria-hidden="true"
                                            />
                                            <span
                                                class="pointer-events-none absolute top-1/2 left-[19px] h-px w-2.5 bg-surface-200/80 sm:left-[23px] dark:bg-surface-800"
                                                aria-hidden="true"
                                            />

                                            <button
                                                type="button"
                                                class="flex min-w-0 flex-1 cursor-pointer items-center gap-2 pl-2 text-left focus:outline-hidden"
                                                @click="
                                                    selectTask(task, project)
                                                "
                                            >
                                                <span
                                                    class="h-2 w-2 shrink-0 rounded-[2px] border border-dashed border-surface-400"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    class="truncate text-xs text-surface-500 transition group-hover/undated:text-[#2A6A58] dark:text-surface-400 dark:group-hover/undated:text-[#7AD4BA]"
                                                    :title="task.title"
                                                >
                                                    {{ task.title }}
                                                </span>
                                            </button>

                                            <Avatar
                                                v-if="task.assignee"
                                                :src="task.assignee.avatar"
                                                :initials="
                                                    task.assignee.initials
                                                "
                                                :alt="task.assignee.name"
                                                size="xs"
                                                class="shrink-0"
                                            />
                                        </div>

                                        <div
                                            class="relative flex shrink-0 items-center px-3 py-1.5"
                                            :style="{
                                                width: `${trackWidthPx}px`,
                                            }"
                                        >
                                            <button
                                                type="button"
                                                class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-dashed border-surface-200/95 bg-surface-50/75 px-3 py-1 text-left text-[11px] text-surface-500 transition hover:border-[#47A389]/50 hover:text-surface-700 dark:border-surface-800 dark:bg-[#0D1117]/75 dark:text-surface-400 dark:hover:border-[#47A389]/40 dark:hover:text-surface-200"
                                                @click="
                                                    selectTask(task, project)
                                                "
                                            >
                                                <Info
                                                    class="h-3.5 w-3.5 shrink-0 text-surface-400"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    Belum memiliki tanggal
                                                    jadwal ·
                                                    {{ task.status_label }} ·
                                                    Prioritas
                                                    {{ task.priority_label }}
                                                </span>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </template>
                        </template>

                        <!-- Empty State inside Grid -->
                        <div
                            v-else
                            class="flex flex-col items-center justify-center px-6 py-16 text-center"
                        >
                            <span
                                class="grid h-11 w-11 place-items-center rounded-xl border border-surface-200 bg-surface-50 text-surface-400 dark:border-surface-800 dark:bg-surface-900"
                            >
                                <FolderKanban
                                    class="h-5 w-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <p
                                class="mt-3 text-sm font-semibold text-surface-900 dark:text-surface-100"
                            >
                                Tidak ada jadwal pada filter ini
                            </p>
                            <p
                                class="mt-1 max-w-sm text-xs text-surface-500 dark:text-surface-400"
                            >
                                Ubah kata kunci pencarian, matikan filter lewat
                                tenggat, atau pilih status proyek lain.
                            </p>
                            <button
                                v-if="
                                    onlyOverdue ||
                                    statusFilter !== 'all' ||
                                    searchQuery.trim()
                                "
                                type="button"
                                class="mt-4 inline-flex h-8 cursor-pointer items-center rounded-lg border border-surface-200 bg-white px-3 text-xs font-semibold text-surface-700 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                                @click="
                                    statusFilter = 'all';
                                    onlyOverdue = false;
                                    searchQuery = '';
                                "
                            >
                                Reset semua filter
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Subtle Footer Meta Strip -->
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-t border-surface-200/75 bg-surface-50/50 px-4 py-2 font-mono text-[10px] font-medium tracking-[0.06em] text-surface-400 uppercase dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-500"
            >
                <span class="tabular-nums">
                    Menampilkan {{ filteredProjects.length }} dari
                    {{ summary.totalProjects }} proyek · Skala
                    {{
                        rangeMode === 'week'
                            ? 'Mingguan'
                            : rangeMode === 'month'
                              ? 'Bulanan'
                              : rangeMode === 'quarter'
                                ? 'Kuartalan'
                                : 'Keseluruhan'
                    }}
                </span>
                <span>Geser horizontal untuk menelusuri rentang waktu</span>
            </div>
        </section>

        <!-- 4. Refined Floating Quick-Inspector Card (Dismissible via Esc) -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-3 opacity-0 scale-[0.98]"
            enter-to-class="translate-y-0 opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 opacity-100 scale-100"
            leave-to-class="translate-y-2 opacity-0 scale-[0.98]"
        >
            <!-- A. TASK QUICK-INSPECTOR -->
            <aside
                v-if="selectedTaskContext"
                class="fixed inset-x-4 bottom-5 z-40 mx-auto max-w-md overflow-hidden rounded-xl border border-surface-200/95 bg-white shadow-[0_24px_60px_-14px_rgba(15,41,34,0.28)] sm:inset-x-auto sm:right-6 sm:bottom-6 sm:w-[410px] dark:border-surface-700/90 dark:bg-[#11161C] dark:shadow-[0_24px_60px_-14px_rgba(0,0,0,0.75)]"
                aria-label="Detail cepat tugas"
            >
                <!-- Semantic Top Accent Bar -->
                <div
                    class="h-[3px] w-full"
                    :class="taskAccentStripeClass(selectedTaskContext.task)"
                    aria-hidden="true"
                />

                <!-- Header -->
                <div class="flex items-start justify-between gap-3 p-4 pb-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <Avatar
                            v-if="selectedTaskContext.task.assignee"
                            :src="selectedTaskContext.task.assignee.avatar"
                            :initials="
                                selectedTaskContext.task.assignee.initials
                            "
                            :alt="selectedTaskContext.task.assignee.name"
                            size="md"
                            class="shrink-0"
                        />
                        <span
                            v-else
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-surface-200 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                        >
                            <User class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <h2
                                class="truncate text-sm font-bold text-surface-950 dark:text-white"
                            >
                                {{ selectedTaskContext.task.title }}
                            </h2>
                            <p
                                class="mt-0.5 truncate text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                {{ selectedTaskContext.project.name }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                            :class="
                                taskStatusBadgeClass(selectedTaskContext.task)
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-[2px]"
                                :class="
                                    taskStatusDotClass(selectedTaskContext.task)
                                "
                                aria-hidden="true"
                            />
                            {{ selectedTaskContext.task.status_label }}
                        </span>
                        <button
                            type="button"
                            class="grid h-7 w-7 cursor-pointer place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-white"
                            aria-label="Tutup ringkasan"
                            @click="closeInspector"
                        >
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Structured Metadata Rows -->
                <div
                    class="divide-y divide-surface-100 border-y border-surface-100 px-4 text-xs dark:divide-surface-800/80 dark:border-surface-800"
                >
                    <div class="flex items-center justify-between py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Jadwal &amp; Durasi
                        </span>
                        <span
                            class="font-mono font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                        >
                            {{
                                formatCompactRange(
                                    selectedTaskContext.task.start_date,
                                    selectedTaskContext.task.due_date,
                                )
                            }}
                            <span
                                v-if="
                                    formatDurationLabel(
                                        selectedTaskContext.task.start_date,
                                        selectedTaskContext.task.due_date,
                                    )
                                "
                                class="ml-1 font-normal text-surface-400"
                            >
                                ({{
                                    formatDurationLabel(
                                        selectedTaskContext.task.start_date,
                                        selectedTaskContext.task.due_date,
                                    )
                                }})
                            </span>
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Penanggung Jawab
                        </span>
                        <span
                            class="font-semibold text-surface-900 dark:text-surface-100"
                        >
                            {{
                                selectedTaskContext.task.assignee?.name ??
                                'Belum ditugaskan'
                            }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Prioritas
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 font-semibold text-surface-900 dark:text-surface-100"
                        >
                            <Flag
                                class="h-3 w-3"
                                :class="
                                    selectedTaskContext.task.priority ===
                                        'urgent' ||
                                    selectedTaskContext.task.priority === 'high'
                                        ? 'text-[#C98E00] dark:text-[#FFC107]'
                                        : 'text-[#47A389]'
                                "
                                aria-hidden="true"
                            />
                            {{ selectedTaskContext.task.priority_label }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Kondisi Tenggat
                        </span>
                        <span
                            v-if="
                                selectedTaskContext.task.is_overdue &&
                                selectedTaskContext.task.status !== 'done'
                            "
                            class="inline-flex items-center gap-1 font-semibold text-[#8A5D00] dark:text-[#FFD54F]"
                        >
                            <AlertTriangle
                                class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFC107]"
                                aria-hidden="true"
                            />
                            Melewati tenggat waktu
                        </span>
                        <span
                            v-else-if="
                                selectedTaskContext.task.status === 'done'
                            "
                            class="inline-flex items-center gap-1 font-semibold text-[#1D5E4C] dark:text-[#7AD4BA]"
                        >
                            <CheckCircle2
                                class="h-3.5 w-3.5 text-[#47A389]"
                                aria-hidden="true"
                            />
                            Tugas tuntas
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 font-medium text-surface-700 dark:text-surface-300"
                        >
                            <Clock
                                class="h-3.5 w-3.5 text-surface-400"
                                aria-hidden="true"
                            />
                            Sesuai jadwal
                        </span>
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="flex items-center gap-2 p-3.5">
                    <Link
                        v-if="canViewTasks"
                        :href="taskRoutes.show.url(selectedTaskContext.task.id)"
                        class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-[#16332B] px-3.5 text-xs font-semibold text-white transition hover:bg-[#35836C] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    >
                        <span>Buka Tugas</span>
                        <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                    <Link
                        :href="
                            projectRoutes.show.url(
                                selectedTaskContext.project.id,
                            )
                        "
                        class="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-surface-200 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200 dark:hover:bg-surface-700"
                        :class="canViewTasks ? '' : 'flex-1'"
                    >
                        <span>Buka Proyek</span>
                        <ArrowUpRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
            </aside>

            <!-- B. PROJECT QUICK-INSPECTOR -->
            <aside
                v-else-if="selectedProject"
                class="fixed inset-x-4 bottom-5 z-40 mx-auto max-w-md overflow-hidden rounded-xl border border-surface-200/95 bg-white shadow-[0_24px_60px_-14px_rgba(15,41,34,0.28)] sm:inset-x-auto sm:right-6 sm:bottom-6 sm:w-[420px] dark:border-surface-700/90 dark:bg-[#11161C] dark:shadow-[0_24px_60px_-14px_rgba(0,0,0,0.75)]"
                aria-label="Detail cepat proyek"
            >
                <div class="h-[3px] w-full bg-[#47A389]" aria-hidden="true" />

                <!-- Header -->
                <div class="flex items-start justify-between gap-3 p-4 pb-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-[#47A389]/30 bg-[#F2FAF7] font-mono text-xs font-bold text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            {{ projectInitials(selectedProject.name) }}
                        </span>
                        <div class="min-w-0">
                            <h2
                                class="truncate text-sm font-bold text-surface-950 dark:text-white"
                            >
                                {{ selectedProject.name }}
                            </h2>
                            <p
                                class="mt-0.5 font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                {{ projectDoneCount(selectedProject) }}/{{
                                    allProjectTasks(selectedProject).length
                                }}
                                tugas selesai
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <span
                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold"
                            :class="
                                statusBadgeClasses[selectedProject.status] ??
                                statusBadgeClasses.draft
                            "
                        >
                            {{ selectedProject.status_label }}
                        </span>
                        <button
                            type="button"
                            class="grid h-7 w-7 cursor-pointer place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-800 dark:hover:bg-surface-800 dark:hover:text-white"
                            aria-label="Tutup ringkasan"
                            @click="closeInspector"
                        >
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Metadata Rows -->
                <div
                    class="divide-y divide-surface-100 border-y border-surface-100 px-4 text-xs dark:divide-surface-800/80 dark:border-surface-800"
                >
                    <div class="flex items-center justify-between py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Rentang Jadwal
                        </span>
                        <span
                            class="font-mono font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                        >
                            {{
                                selectedProject.start_date
                                    ? formatShortDate(
                                          parseIso(selectedProject.start_date),
                                      )
                                    : '—'
                            }}
                            –
                            {{
                                selectedProject.end_date
                                    ? formatShortDate(
                                          parseIso(selectedProject.end_date),
                                      )
                                    : '—'
                            }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <span class="text-surface-500 dark:text-surface-400">
                            Capaian Progres
                        </span>
                        <div class="flex items-center gap-2.5">
                            <div
                                class="h-1.5 w-24 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full bg-[#47A389]"
                                    :style="{
                                        width: `${projectCompletion(selectedProject)}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="font-mono font-bold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ projectCompletion(selectedProject) }}%
                            </span>
                        </div>
                    </div>

                    <!-- Scrollable Mini Task List -->
                    <div
                        v-if="allProjectTasks(selectedProject).length > 0"
                        class="py-2.5"
                    >
                        <p
                            class="mb-2 font-mono text-[10px] font-bold tracking-wider text-surface-400 uppercase dark:text-surface-500"
                        >
                            Daftar Tugas ({{
                                allProjectTasks(selectedProject).length
                            }})
                        </p>
                        <div class="max-h-36 space-y-1.5 overflow-y-auto pr-1">
                            <button
                                v-for="task in allProjectTasks(selectedProject)"
                                :key="`inspector-task-${task.id}`"
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-surface-200/80 bg-surface-50/70 px-2.5 py-1.5 text-left transition hover:border-[#47A389]/50 hover:bg-[#F2FAF7]/60 dark:border-surface-800 dark:bg-[#0D1117]/70 dark:hover:border-[#47A389]/40"
                                @click="selectTask(task, selectedProject)"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="h-1.5 w-1.5 shrink-0 rounded-[2px]"
                                        :class="
                                            priorityDotColors[task.priority] ??
                                            'bg-surface-400'
                                        "
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="truncate text-[11.5px] font-medium text-surface-800 dark:text-surface-200"
                                    >
                                        {{ task.title }}
                                    </span>
                                </div>
                                <span
                                    class="shrink-0 font-mono text-[10px] text-surface-400 tabular-nums"
                                >
                                    {{
                                        task.due_date
                                            ? formatCompactDate(task.due_date)
                                            : '—'
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="flex items-center gap-2 p-3.5">
                    <Link
                        :href="projectRoutes.show.url(selectedProject.id)"
                        class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-[#16332B] px-3.5 text-xs font-semibold text-white transition hover:bg-[#35836C] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    >
                        <span>Buka Detail Proyek</span>
                        <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                    <button
                        type="button"
                        class="inline-flex h-9 cursor-pointer items-center justify-center rounded-lg border border-surface-200 bg-white px-3.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200 dark:hover:bg-surface-700"
                        @click="toggleProjectExpand(selectedProject.id)"
                    >
                        {{
                            expandedProjects[selectedProject.id]
                                ? 'Lipat Tugas'
                                : 'Lihat di Grid'
                        }}
                    </button>
                </div>
            </aside>
        </Transition>
    </div>
</template>

<style scoped>
.gantt-canvas {
    --gantt-left-col: 210px;
}

.gantt-left-col {
    width: var(--gantt-left-col);
}

.gantt-track-overlay {
    left: var(--gantt-left-col);
}

@media (min-width: 640px) {
    .gantt-canvas {
        --gantt-left-col: 300px;
    }
}
</style>
