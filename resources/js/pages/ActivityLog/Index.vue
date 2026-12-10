<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import { getIcon } from '@/components/sidebar/icons';
import tasksRoute from '@/routes/tasks';
import { formatActivityText, getActivityLabel } from '@/lib/activity';
import {
    Activity,
    ArrowUpRight,
    BarChart3,
    Calendar,
    CheckSquare,
    Clock,
    GitMerge,
    MessageSquare,
    RefreshCw,
    Search,
    Shield,
    Sparkles,
    Users,
    X,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface ActivityLogItem {
    id: number;
    activity_type: string;
    description: string;
    created_at: string;
    user_name: string;
    user_avatar: string | null;
    user_initials: string | null;
    task_id: number;
    task_title: string;
}

interface ActivityStats {
    total: number;
    today: number;
    contributors: number;
    tasks: number;
    task_activities: number;
    workflow_activities: number;
    comment_activities: number;
}

interface ActivityTypeMeta {
    label: string;
    icon: string;
    badge: string;
    marker: string;
}

interface Contributor {
    name: string;
    avatar: string | null;
    initials: string;
    count: number;
}

interface ActivityGroup {
    key: string;
    label: string;
    items: ActivityLogItem[];
}

type ActivityTypeFilter = 'all' | 'workflow' | 'task' | 'comment';

const page = usePage();

const rawActivities = computed(() => (page.props.activities as any) ?? {});

const activities = computed<ActivityLogItem[]>(() => {
    if (Array.isArray(rawActivities.value.data)) {
        return rawActivities.value.data;
    }

    if (Array.isArray(rawActivities.value)) {
        return rawActivities.value;
    }

    return [];
});

const meta = computed(() => ({
    current_page: Number(
        rawActivities.value.meta?.current_page ??
            rawActivities.value.current_page ??
            1,
    ),
    last_page: Number(
        rawActivities.value.meta?.last_page ??
            rawActivities.value.last_page ??
            1,
    ),
    from: rawActivities.value.meta?.from ?? rawActivities.value.from ?? null,
    to: rawActivities.value.meta?.to ?? rawActivities.value.to ?? null,
    total: Number(
        rawActivities.value.meta?.total ??
            rawActivities.value.total ??
            activities.value.length,
    ),
}));

const defaultStats: ActivityStats = {
    total: 0,
    today: 0,
    contributors: 0,
    tasks: 0,
    task_activities: 0,
    workflow_activities: 0,
    comment_activities: 0,
};

const stats = computed<ActivityStats>(() => ({
    ...defaultStats,
    ...(page.props.stats as Partial<ActivityStats>),
}));

const serverFilters = computed(() => {
    const filters = page.props.filters as
        | { search?: string | null; type?: string | null }
        | undefined;

    return {
        search: filters?.search ?? '',
        type: filters?.type ?? null,
    };
});

const canViewTasks = computed(() => Boolean(page.props.can_view_tasks));

const search = ref(serverFilters.value.search);
const activeType = ref<ActivityTypeFilter>(
    serverFilters.value.type === 'task' ||
        serverFilters.value.type === 'workflow' ||
        serverFilters.value.type === 'comment'
        ? serverFilters.value.type
        : 'all',
);
const isRefreshing = ref(false);

const hasActiveFilters = computed(
    () => search.value.trim() !== '' || activeType.value !== 'all',
);

const statStrip = computed(() => [
    {
        label: 'Total Aktivitas',
        value: stats.value.total,
        hint: 'Seluruh riwayat tercatat',
        icon: Sparkles,
        iconClass:
            'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    },
    {
        label: 'Hari Ini',
        value: stats.value.today,
        hint: 'Pembaruan sejak 00:00',
        icon: Clock,
        iconClass:
            'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    },
    {
        label: 'Kontributor',
        value: stats.value.contributors,
        hint: 'Anggota tim terlibat',
        icon: Users,
        iconClass:
            'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    },
    {
        label: 'Tugas Terdampak',
        value: stats.value.tasks,
        hint: 'Tugas dalam riwayat log',
        icon: CheckSquare,
        iconClass:
            'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    },
]);

const typeFilters = computed<FilterTabItem[]>(() => [
    {
        value: 'all',
        label: 'Semua',
        icon: Activity,
        count: stats.value.total,
    },
    {
        value: 'workflow',
        label: 'Alur Kerja',
        icon: GitMerge,
        count: stats.value.workflow_activities,
        tone: 'teal',
    },
    {
        value: 'task',
        label: 'Tugas',
        icon: CheckSquare,
        count: stats.value.task_activities,
        tone: 'teal',
    },
    {
        value: 'comment',
        label: 'Komentar',
        icon: MessageSquare,
        count: stats.value.comment_activities,
        tone: 'gold',
    },
]);

const typeSummary = computed(() => {
    const total = stats.value.total;

    return [
        {
            key: 'workflow',
            label: 'Alur kerja & review',
            description: 'Mulai kerja, review, persetujuan, dan status',
            count: stats.value.workflow_activities,
            icon: GitMerge,
            bar: 'bg-[#2A6A58] dark:bg-[#58B499]',
            iconClass:
                'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
        },
        {
            key: 'task',
            label: 'Perubahan tugas',
            description: 'Pembuatan, pembaruan, dan penugasan',
            count: stats.value.task_activities,
            icon: CheckSquare,
            bar: 'bg-[#47A389]',
            iconClass:
                'border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
        },
        {
            key: 'comment',
            label: 'Komentar & diskusi',
            description: 'Catatan dan umpan balik tim',
            count: stats.value.comment_activities,
            icon: MessageSquare,
            bar: 'bg-[#FFC107]',
            iconClass:
                'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
        },
    ].map((item) => ({
        ...item,
        percent: total > 0 ? Math.round((item.count / total) * 100) : 0,
    }));
});

const contributors = computed<Contributor[]>(() => {
    const map = new Map<string, Contributor>();

    for (const activity of activities.value) {
        const existing = map.get(activity.user_name);

        if (existing) {
            existing.count += 1;
            continue;
        }

        map.set(activity.user_name, {
            name: activity.user_name,
            avatar: activity.user_avatar,
            initials:
                activity.user_initials ?? initialsFromName(activity.user_name),
            count: 1,
        });
    }

    return [...map.values()]
        .sort((first, second) => second.count - first.count)
        .slice(0, 5);
});

const maxContributorCount = computed(() => contributors.value[0]?.count ?? 1);

const groupedActivities = computed<ActivityGroup[]>(() => {
    const groups: ActivityGroup[] = [];

    for (const activity of activities.value) {
        const key = localDateKey(activity.created_at);
        const existing = groups.find((group) => group.key === key);

        if (existing) {
            existing.items.push(activity);
            continue;
        }

        groups.push({
            key,
            label: dateGroupLabel(key),
            items: [activity],
        });
    }

    return groups;
});

let searchTimeout: ReturnType<typeof setTimeout> | null = null;

watch(search, () => {
    if (searchTimeout !== null) {
        clearTimeout(searchTimeout);
    }

    searchTimeout = setTimeout(() => {
        searchTimeout = null;
        applyFilters();
    }, 350);
});

onBeforeUnmount(() => {
    if (searchTimeout !== null) {
        clearTimeout(searchTimeout);
    }
});

function applyFilters(): void {
    if (searchTimeout !== null) {
        clearTimeout(searchTimeout);
        searchTimeout = null;
    }

    const params: Record<string, string> = {};
    const keyword = search.value.trim();

    if (keyword !== '') {
        params.search = keyword;
    }

    if (activeType.value !== 'all') {
        params.type = activeType.value;
    }

    router.get('/activity-log', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function setType(type: ActivityTypeFilter): void {
    if (activeType.value === type) {
        return;
    }

    activeType.value = type;
    applyFilters();
}

function clearSearch(): void {
    search.value = '';
}

function resetFilters(): void {
    search.value = '';
    activeType.value = 'all';
    applyFilters();
}

function refreshActivities(): void {
    if (isRefreshing.value) return;
    isRefreshing.value = true;
    router.reload({
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function changePage(pageNumber: number): void {
    const url = new URL(window.location.href);
    url.searchParams.set('page', String(pageNumber));
    router.get(
        url.toString(),
        {},
        {
            replace: true,
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function typeMeta(type: string): ActivityTypeMeta {
    switch (type) {
        case 'task.created':
            return {
                label: 'Tugas dibuat',
                icon: 'Plus',
                badge: 'border border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
                marker: 'bg-[#35836C] text-white dark:bg-[#47A389] dark:text-[#071A14]',
            };
        case 'task.updated':
            return {
                label: 'Tugas diperbarui',
                icon: 'Pencil',
                badge: 'border border-[#47A389]/30 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]',
                marker: 'bg-[#47A389] text-white dark:bg-[#47A389] dark:text-[#071A14]',
            };
        case 'task.deleted':
            return {
                label: 'Tugas dihapus',
                icon: 'Trash2',
                badge: 'border border-dashed border-[#FFC107]/65 bg-[#FFF8DF] text-[#7A5200] dark:border-[#FFC107]/40 dark:bg-[#1E1A0E] dark:text-[#FFE082]',
                marker: 'bg-[#8A5D00] text-[#FFFDF2] dark:bg-[#FFC107] dark:text-[#1E1A0E]',
            };
        case 'comment.created':
            return {
                label: 'Komentar baru',
                icon: 'MessageSquare',
                badge: 'border border-surface-300/80 bg-surface-100 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
                marker: 'bg-surface-700 text-white dark:bg-surface-300 dark:text-surface-950',
            };
        case 'comment.updated':
            return {
                label: 'Komentar diperbarui',
                icon: 'MessageSquare',
                badge: 'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
                marker: 'bg-[#FFC107] text-[#1E1A0E]',
            };
        case 'comment.deleted':
            return {
                label: 'Komentar dihapus',
                icon: 'MessageSquare',
                badge: 'border border-dashed border-[#FFC107]/65 bg-[#FFF8DF] text-[#7A5200] dark:border-[#FFC107]/40 dark:bg-[#1E1A0E] dark:text-[#FFE082]',
                marker: 'bg-[#8A5D00] text-[#FFFDF2] dark:bg-[#FFC107] dark:text-[#1E1A0E]',
            };
        case 'started':
            return {
                label: getActivityLabel('started'),
                icon: 'Play',
                badge: 'border border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
                marker: 'bg-[#47A389] text-white dark:bg-[#47A389] dark:text-[#071A14]',
            };
        case 'submitted_review':
            return {
                label: getActivityLabel('submitted_review'),
                icon: 'Send',
                badge: 'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
                marker: 'bg-[#FFC107] text-[#1E1A0E]',
            };
        case 'approved':
            return {
                label: getActivityLabel('approved'),
                icon: 'CheckCircle',
                badge: 'border border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
                marker: 'bg-[#2A6A58] text-white dark:bg-[#58B499] dark:text-[#071A14]',
            };
        case 'revision_requested':
            return {
                label: getActivityLabel('revision_requested'),
                icon: 'RefreshCw',
                badge: 'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
                marker: 'bg-[#FFC107] text-[#1E1A0E]',
            };
        case 'rejected':
            return {
                label: getActivityLabel('rejected'),
                icon: 'XCircle',
                badge: 'border border-dashed border-[#FFC107]/65 bg-[#FFF8DF] text-[#7A5200] dark:border-[#FFC107]/40 dark:bg-[#1E1A0E] dark:text-[#FFE082]',
                marker: 'bg-[#8A5D00] text-[#FFFDF2] dark:bg-[#FFC107] dark:text-[#1E1A0E]',
            };
        case 'task.reassigned':
            return {
                label: getActivityLabel('task.reassigned'),
                icon: 'UserCheck',
                badge: 'border border-[#47A389]/30 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]',
                marker: 'bg-[#35836C] text-white dark:bg-[#47A389] dark:text-[#071A14]',
            };
        case 'status_changed':
            return {
                label: getActivityLabel('status_changed'),
                icon: 'GitMerge',
                badge: 'border border-[#47A389]/30 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]',
                marker: 'bg-[#35836C] text-white dark:bg-[#47A389] dark:text-[#071A14]',
            };
        default:
            return {
                label: 'Aktivitas',
                icon: 'Activity',
                badge: 'border border-surface-200 bg-surface-100 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
                marker: 'bg-surface-600 text-white dark:bg-surface-500 dark:text-white',
            };
    }
}

function actionText(activity: ActivityLogItem): string {
    const prefix = `${activity.user_name} `;
    const text = activity.description.startsWith(prefix)
        ? activity.description.slice(prefix.length)
        : activity.description;

    const normalized = formatActivityText(text);

    return normalized.charAt(0).toUpperCase() + normalized.slice(1);
}

function initialsFromName(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function localDateKey(value: string): string {
    const date = new Date(value);

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function dateGroupLabel(key: string): string {
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const target = new Date(`${key}T00:00:00`);
    const difference = Math.round(
        (today.getTime() - target.getTime()) / 86_400_000,
    );

    if (difference === 0) {
        return 'Hari Ini';
    }

    if (difference === 1) {
        return 'Kemarin';
    }

    return target.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatTime(value: string): string {
    return new Date(value).toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function contributorPercent(count: number): number {
    return Math.round((count / Math.max(maxContributorCount.value, 1)) * 100);
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Branded Page Header (Illustration preserved 100%, real actions only) -->
        <PageHeader
            banner="announce"
            eyebrow="AUDIT & RIWAYAT"
            title="Log Aktivitas"
            description="Pantau setiap transisi alur kerja, pembaruan tugas, dan diskusi tim secara kronologis dalam satu jejak audit."
            :icon="Activity"
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-surface-300 hover:bg-surface-50 active:scale-[0.98] disabled:opacity-60 dark:border-surface-700 dark:bg-[#161D25] dark:text-surface-200 dark:hover:border-surface-600 dark:hover:bg-surface-800"
                    :disabled="isRefreshing"
                    @click="refreshActivities"
                >
                    <RefreshCw
                        class="h-3.5 w-3.5"
                        :class="{ 'animate-spin': isRefreshing }"
                        aria-hidden="true"
                    />
                    <span>{{
                        isRefreshing ? 'Menyegarkan...' : 'Segarkan'
                    }}</span>
                </button>
                <Link
                    v-if="canViewTasks"
                    :href="tasksRoute.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                >
                    <CheckSquare class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Daftar Tugas</span>
                </Link>
            </template>
        </PageHeader>

        <!-- 2. Aligned 4-Metric Strip -->
        <section
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-surface-200/90 bg-surface-200/75 shadow-card sm:grid-cols-4 dark:border-surface-800 dark:bg-surface-800"
            aria-label="Ringkasan statistik aktivitas"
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

        <!-- 3. Single-Row Unified FilterTabs + Search Toolbar -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card lg:flex-row lg:items-center lg:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                :model-value="activeType"
                :items="typeFilters"
                aria-label="Filter jenis aktivitas"
                @change="(val) => setType(val as ActivityTypeFilter)"
            />

            <form
                class="relative w-full lg:w-72 xl:w-80"
                role="search"
                @submit.prevent="applyFilters"
            >
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                    aria-hidden="true"
                />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Cari aktivitas, anggota, atau tugas..."
                    aria-label="Cari aktivitas"
                    class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-9 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                />
                <button
                    v-if="search.length > 0"
                    type="button"
                    class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                    aria-label="Hapus pencarian"
                    @click="clearSearch"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            </form>
        </section>

        <!-- 4. Main Content Grid: Timeline Feed (Left) + Analytical Rail (Right) -->
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
            <!-- Timeline Feed -->
            <section
                class="min-w-0 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200/80 px-5 py-4 dark:border-surface-800"
                >
                    <div>
                        <h2
                            class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                        >
                            Riwayat Aktivitas
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Urutan kronologis dari proyek yang dapat Anda akses.
                        </p>
                    </div>
                    <span
                        class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 font-mono text-[11px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-300"
                    >
                        {{ meta.total }} aktivitas
                    </span>
                </div>

                <div v-if="activities.length > 0" class="space-y-6 p-4 sm:p-5">
                    <section
                        v-for="group in groupedActivities"
                        :key="group.key"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-1 text-[10px] font-bold tracking-[0.07em] text-surface-700 uppercase dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-200"
                            >
                                <Calendar
                                    class="h-3 w-3 text-[#47A389]"
                                    aria-hidden="true"
                                />
                                {{ group.label }}
                            </span>
                            <span
                                class="font-mono text-[11px] font-medium text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                {{ group.items.length }} item
                            </span>
                            <span
                                class="h-px flex-1 bg-surface-200/75 dark:bg-surface-800"
                            />
                        </div>

                        <ol class="mt-3.5">
                            <li
                                v-for="(activity, index) in group.items"
                                :key="activity.id"
                                class="relative flex gap-3 sm:gap-3.5"
                            >
                                <div
                                    class="flex w-8 shrink-0 flex-col items-center"
                                >
                                    <div class="relative mt-1">
                                        <Avatar
                                            :src="activity.user_avatar"
                                            :initials="
                                                activity.user_initials ??
                                                initialsFromName(
                                                    activity.user_name,
                                                )
                                            "
                                            size="sm"
                                            :alt="activity.user_name"
                                        />
                                        <span
                                            class="absolute -right-1 -bottom-1 grid h-4.5 w-4.5 place-items-center rounded-md ring-2 ring-white dark:ring-[#11161C]"
                                            :class="
                                                typeMeta(activity.activity_type)
                                                    .marker
                                            "
                                        >
                                            <component
                                                :is="
                                                    getIcon(
                                                        typeMeta(
                                                            activity.activity_type,
                                                        ).icon,
                                                    )
                                                "
                                                class="h-2.5 w-2.5"
                                            />
                                        </span>
                                    </div>
                                    <span
                                        v-if="index < group.items.length - 1"
                                        class="mt-1.5 w-px flex-1 bg-surface-200 dark:bg-surface-800"
                                        aria-hidden="true"
                                    />
                                </div>

                                <div
                                    class="mb-3 min-w-0 flex-1 rounded-xl border border-surface-200/80 bg-surface-50/45 p-3.5 transition-colors hover:border-surface-300 hover:bg-surface-50/80 sm:px-4 sm:py-3.5 dark:border-surface-800 dark:bg-[#0D1117]/65 dark:hover:border-surface-700 dark:hover:bg-[#0D1117]"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    >
                                        <span
                                            class="text-[13px] font-semibold text-surface-950 dark:text-surface-50"
                                        >
                                            {{ activity.user_name }}
                                        </span>
                                        <span
                                            class="rounded-md px-2 py-0.5 text-[10px] font-semibold tracking-wide uppercase"
                                            :class="
                                                typeMeta(activity.activity_type)
                                                    .badge
                                            "
                                        >
                                            {{
                                                typeMeta(activity.activity_type)
                                                    .label
                                            }}
                                        </span>
                                        <span
                                            class="ml-auto inline-flex items-center gap-1 font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                                        >
                                            <Clock
                                                class="h-3 w-3"
                                                aria-hidden="true"
                                            />
                                            {{
                                                formatTime(activity.created_at)
                                            }}
                                        </span>
                                    </div>

                                    <p
                                        class="mt-1.5 text-[13px] leading-relaxed text-surface-700 dark:text-surface-200"
                                    >
                                        {{ actionText(activity) }}
                                    </p>

                                    <Link
                                        v-if="canViewTasks"
                                        :href="
                                            tasksRoute.show.url({
                                                task: activity.task_id,
                                            })
                                        "
                                        class="mt-2.5 inline-flex max-w-full items-center gap-2 rounded-lg border border-surface-200/90 bg-white px-2.5 py-1 text-xs font-medium text-surface-700 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-700 dark:bg-[#11161C] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                                    >
                                        <CheckSquare
                                            class="h-3.5 w-3.5 shrink-0 text-[#35836C] dark:text-[#7AD4BA]"
                                            aria-hidden="true"
                                        />
                                        <span class="truncate">{{
                                            activity.task_title
                                        }}</span>
                                        <ArrowUpRight
                                            class="h-3.5 w-3.5 shrink-0 opacity-60"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                    <span
                                        v-else
                                        class="mt-2.5 inline-flex max-w-full items-center gap-2 rounded-lg border border-surface-200/90 bg-white px-2.5 py-1 text-xs font-medium text-surface-700 dark:border-surface-700 dark:bg-[#11161C] dark:text-surface-200"
                                    >
                                        <CheckSquare
                                            class="h-3.5 w-3.5 shrink-0 text-[#35836C] dark:text-[#7AD4BA]"
                                            aria-hidden="true"
                                        />
                                        <span class="truncate">{{
                                            activity.task_title
                                        }}</span>
                                    </span>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>

                <!-- Empty State -->
                <div
                    v-else
                    class="flex flex-col items-center justify-center px-6 py-16 text-center"
                >
                    <span
                        class="grid h-11 w-11 place-items-center rounded-xl border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-400"
                    >
                        <component
                            :is="hasActiveFilters ? Search : Sparkles"
                            class="h-5 w-5"
                            aria-hidden="true"
                        />
                    </span>
                    <h3
                        class="mt-3.5 text-sm font-semibold text-surface-900 dark:text-surface-100"
                    >
                        {{
                            hasActiveFilters
                                ? 'Tidak ada aktivitas yang cocok'
                                : 'Belum ada aktivitas tercatat'
                        }}
                    </h3>
                    <p
                        class="mt-1 max-w-sm text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                    >
                        {{
                            hasActiveFilters
                                ? 'Coba kata kunci lain atau hapus filter untuk melihat seluruh riwayat aktivitas.'
                                : 'Perubahan tugas, alur kerja review, dan komentar tim akan muncul di sini.'
                        }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="mt-4 inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                        @click="resetFilters"
                    >
                        <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Hapus Filter</span>
                    </button>
                </div>

                <Pagination
                    v-if="meta.last_page > 1"
                    :current-page="meta.current_page"
                    :last-page="meta.last_page"
                    :from="meta.from"
                    :to="meta.to"
                    :total="meta.total"
                    @change="changePage"
                />
            </section>

            <!-- Right Rail: Exhaustive Composition + Active Contributors -->
            <aside class="space-y-5 xl:sticky xl:top-20 xl:self-start">
                <!-- Exhaustive 100% Activity Composition -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2
                                class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                            >
                                Komposisi Aktivitas
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                Distribusi 100% dari seluruh aktivitas tercatat.
                            </p>
                        </div>
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-400"
                            aria-hidden="true"
                        >
                            <BarChart3 class="h-4 w-4" />
                        </span>
                    </div>

                    <!-- Stacked Composition Bar -->
                    <div
                        v-if="stats.total > 0"
                        class="mt-4 flex h-2 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                    >
                        <div
                            v-for="item in typeSummary"
                            v-show="item.count > 0"
                            :key="item.key"
                            class="h-full transition-all"
                            :class="item.bar"
                            :style="{ width: `${item.percent}%` }"
                            :title="`${item.label}: ${item.count} (${item.percent}%)`"
                        />
                    </div>

                    <div class="mt-4 space-y-3.5">
                        <div v-for="item in typeSummary" :key="item.key">
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg"
                                    :class="item.iconClass"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="item.icon"
                                        class="h-3.5 w-3.5"
                                    />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="truncate text-xs font-semibold text-surface-800 dark:text-surface-100"
                                    >
                                        {{ item.label }}
                                    </p>
                                    <p
                                        class="truncate text-[11px] text-surface-500 dark:text-surface-400"
                                    >
                                        {{ item.description }}
                                    </p>
                                </div>
                                <div class="text-right font-mono tabular-nums">
                                    <p
                                        class="text-xs font-bold text-surface-950 dark:text-surface-50"
                                    >
                                        {{ item.count }}
                                    </p>
                                    <p
                                        class="text-[10.5px] text-surface-500 dark:text-surface-400"
                                    >
                                        {{ item.percent }}%
                                    </p>
                                </div>
                            </div>
                            <div
                                class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                            >
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="item.bar"
                                    :style="{ width: `${item.percent}%` }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Active Contributors on Current Page -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2
                                class="text-sm font-semibold text-surface-950 sm:text-[15px] dark:text-surface-50"
                            >
                                Kontributor Aktif
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                Anggota paling aktif pada halaman ini.
                            </p>
                        </div>
                        <span
                            class="rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-[10.5px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-300"
                        >
                            {{ contributors.length }} orang
                        </span>
                    </div>

                    <div v-if="contributors.length > 0" class="mt-4 space-y-3">
                        <div
                            v-for="contributor in contributors"
                            :key="contributor.name"
                            class="flex items-center gap-3"
                        >
                            <Avatar
                                :src="contributor.avatar"
                                :initials="contributor.initials"
                                size="sm"
                                :alt="contributor.name"
                            />
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p
                                        class="truncate text-xs font-semibold text-surface-800 dark:text-surface-100"
                                    >
                                        {{ contributor.name }}
                                    </p>
                                    <span
                                        class="shrink-0 font-mono text-[10.5px] font-semibold text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        {{ contributor.count }}
                                    </span>
                                </div>
                                <div
                                    class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                >
                                    <div
                                        class="h-full rounded-full bg-[#47A389] transition-all dark:bg-[#58B499]"
                                        :style="{
                                            width: `${contributorPercent(contributor.count)}%`,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <p
                        v-else
                        class="mt-4 rounded-lg border border-surface-200/80 bg-surface-50 px-3 py-4 text-center text-xs text-surface-500 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-400"
                    >
                        Belum ada kontributor pada halaman ini.
                    </p>
                </div>

                <!-- Compact Scope Notice -->
                <div
                    class="flex items-start gap-2.5 rounded-xl border border-[#47A389]/25 bg-[#F2FAF7] px-4 py-3.5 dark:border-[#47A389]/30 dark:bg-[#47A389]/10"
                >
                    <Shield
                        class="mt-0.5 h-4 w-4 shrink-0 text-[#1D5E4C] dark:text-[#7AD4BA]"
                        aria-hidden="true"
                    />
                    <p
                        class="text-[11px] leading-relaxed text-[#2A6A58] dark:text-[#86D9C0]"
                    >
                        Log hanya menampilkan aktivitas dari proyek yang sesuai
                        dengan hak akses akun Anda.
                    </p>
                </div>
            </aside>
        </div>
    </div>
</template>
