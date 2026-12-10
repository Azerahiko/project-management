<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { getIcon } from '@/components/sidebar/icons';
import AppLayout from '@/layouts/AppLayout.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import { useToast } from '@/composables/useToast';
import {
    useNotifications,
    type NotificationFilter,
} from '@/composables/useNotifications';
import {
    formatNotificationClock,
    formatNotificationTime,
    getNotificationPresentation,
    groupNotificationsByDate,
} from '@/lib/notifications';
import {
    ArrowRight,
    Bell,
    BellRing,
    Check,
    CheckCheck,
    CheckSquare,
    FolderKanban,
    Inbox,
    RefreshCw,
    Search,
    Settings,
    X,
} from '@lucide/vue';
import type { Notification } from '@/types';

defineOptions({
    layout: AppLayout,
});

const {
    notifications,
    meta,
    loading,
    error: loadError,
    unreadCount,
    permissionStatus,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    requestNotificationPermission,
} = useNotifications();
const { success, error: toastError } = useToast();

const activeTab = ref<NotificationFilter>('all');
const searchQuery = ref('');
const browserPromptDismissed = ref(false);
const markingAll = ref(false);
const markingIds = ref<Set<string>>(new Set());

const tabs = computed<FilterTabItem[]>(() => [
    { value: 'all', label: 'Semua', icon: Inbox },
    {
        value: 'unread',
        label: 'Belum Dibaca',
        icon: BellRing,
        count: unreadCount.value > 0 ? unreadCount.value : undefined,
        tone: 'gold',
    },
    { value: 'tasks', label: 'Tugas', icon: CheckSquare, tone: 'teal' },
    {
        value: 'projects',
        label: 'Proyek',
        icon: FolderKanban,
        tone: 'teal',
    },
]);

const filteredNotifications = computed<Notification[]>(() => {
    const query = searchQuery.value.trim().toLowerCase();
    if (!query) return notifications.value;

    return notifications.value.filter((item) => {
        const metaInfo = getNotificationPresentation(item);
        const haystack = [
            metaInfo.title,
            metaInfo.description,
            metaInfo.quote ?? '',
            metaInfo.contextBadge ?? '',
            metaInfo.category,
            item.data.task_title ?? '',
            item.data.project_name ?? '',
            item.data.author_name ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

const groupedNotifications = computed(() =>
    groupNotificationsByDate(filteredNotifications.value),
);

const isSearching = computed(() => searchQuery.value.trim() !== '');

const emptyCopy = computed(() => {
    if (isSearching.value) {
        return {
            title: 'Tidak ada pemberitahuan yang cocok',
            description:
                'Coba gunakan kata kunci lain atau hapus pencarian untuk menampilkan daftar pada tab ini.',
            icon: 'Search',
            showResetSearch: true,
        };
    }

    if (activeTab.value === 'unread') {
        return {
            title: 'Semua sudah dibaca',
            description:
                'Tidak ada pemberitahuan yang belum dibaca saat ini. Anda sudah mengikuti seluruh pembaruan tim.',
            icon: 'CheckCheck',
            showResetSearch: false,
        };
    }

    if (activeTab.value === 'tasks') {
        return {
            title: 'Belum ada pemberitahuan tugas',
            description:
                'Penugasan baru, komentar, dan perubahan status tugas akan muncul di sini.',
            icon: 'CheckSquare',
            showResetSearch: false,
        };
    }

    if (activeTab.value === 'projects') {
        return {
            title: 'Belum ada pemberitahuan proyek',
            description:
                'Pembaruan keanggotaan dan pengalihan kepemilikan proyek akan muncul di sini.',
            icon: 'FolderKanban',
            showResetSearch: false,
        };
    }

    return {
        title: 'Belum ada pemberitahuan',
        description:
            'Pemberitahuan penugasan, komentar, perubahan status, dan proyek Anda akan tampil rapi di sini.',
        icon: 'CheckCheck',
        showResetSearch: false,
    };
});

async function loadNotifications(page = 1): Promise<boolean> {
    const ok = await fetchNotifications(page, activeTab.value);

    if (!ok && loadError.value) {
        toastError('Gagal memuat notifikasi', loadError.value);
    }

    return ok;
}

async function selectTab(tab: NotificationFilter): Promise<void> {
    if (activeTab.value === tab) {
        return;
    }

    activeTab.value = tab;
    await loadNotifications(1);
}

onMounted(() => {
    void loadNotifications(1);
});

async function handleNotificationClick(
    notification: Notification,
): Promise<void> {
    if (!notification.read_at) {
        try {
            await markAsRead(notification.id);
        } catch {
            toastError(
                'Gagal memperbarui notifikasi',
                'Status baca tidak dapat disimpan. Coba lagi.',
            );
        }
    }

    if (notification.data.url) {
        router.visit(notification.data.url);
        return;
    }

    if (activeTab.value === 'unread') {
        await loadNotifications(meta.value.current_page);
    }
}

async function handleMarkSingleRead(
    notification: Notification,
    event: Event,
): Promise<void> {
    event.stopPropagation();

    if (markingIds.value.has(notification.id)) {
        return;
    }

    markingIds.value = new Set(markingIds.value).add(notification.id);

    try {
        await markAsRead(notification.id);

        if (activeTab.value === 'unread') {
            await loadNotifications(meta.value.current_page);
        }
    } catch {
        toastError(
            'Gagal memperbarui notifikasi',
            'Status baca tidak dapat disimpan. Coba lagi.',
        );
    } finally {
        const next = new Set(markingIds.value);
        next.delete(notification.id);
        markingIds.value = next;
    }
}

async function handleMarkAllRead(): Promise<void> {
    if (markingAll.value || unreadCount.value === 0) {
        return;
    }

    markingAll.value = true;

    try {
        await markAllAsRead();
        success('Semua notifikasi ditandai telah dibaca');

        if (activeTab.value !== 'all') {
            await loadNotifications(1);
        }
    } catch {
        toastError(
            'Gagal menandai semua notifikasi',
            'Terjadi kesalahan saat memperbarui status baca.',
        );
    } finally {
        markingAll.value = false;
    }
}

async function enableBrowserNotifications(): Promise<void> {
    const result = await requestNotificationPermission();
    if (result === 'granted') {
        success(
            'Notifikasi browser aktif',
            'Pemberitahuan penting akan muncul meski tab berada di latar belakang.',
        );
    }
}

function iconTileClasses(
    tone: 'teal' | 'gold' | 'neutral',
    isUnread: boolean,
): string {
    if (!isUnread) {
        return 'border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-800 dark:bg-surface-900 dark:text-surface-400';
    }
    if (tone === 'gold') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]';
    }
    if (tone === 'neutral') {
        return 'border-surface-300 bg-surface-100 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200';
    }
    return 'border-[#47A389]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]';
}

function handlePageChange(pageNum: number): void {
    void loadNotifications(pageNum);
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Branded Page Header (Illustration preserved 100%) -->
        <PageHeader
            banner="announce"
            eyebrow="PUSAT NOTIFIKASI"
            title="Pemberitahuan & Aktivitas"
            description="Pantau pembaruan tugas, komentar, dan aktivitas proyek secara kronologis dalam satu kotak masuk."
            :icon="Bell"
        >
            <template #actions>
                <button
                    v-if="unreadCount > 0"
                    type="button"
                    :disabled="markingAll"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] disabled:opacity-55 dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    @click="handleMarkAllRead"
                >
                    <CheckCheck class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{
                        markingAll
                            ? 'Memproses...'
                            : `Tandai Semua Dibaca (${unreadCount})`
                    }}</span>
                </button>

                <Link
                    href="/settings"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3.5 text-xs font-semibold text-surface-700 shadow-2xs transition hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                >
                    <Settings
                        class="h-3.5 w-3.5 text-surface-500 dark:text-surface-400"
                        aria-hidden="true"
                    />
                    <span>Preferensi</span>
                </Link>
            </template>
        </PageHeader>

        <!-- Optional Compact Browser Notification Prompt -->
        <div
            v-if="permissionStatus === 'default' && !browserPromptDismissed"
            class="flex flex-col gap-2.5 rounded-xl border border-[#47A389]/30 bg-[#F2FAF7] px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-[#47A389]/30 dark:bg-[#10231D]"
        >
            <div
                class="flex items-center gap-2.5 text-xs text-[#184B3D] dark:text-[#86D9C0]"
            >
                <Bell
                    class="h-4 w-4 shrink-0 text-[#35836C] dark:text-[#7AD4BA]"
                    aria-hidden="true"
                />
                <span>
                    Aktifkan notifikasi browser agar pembaruan tugas dan review
                    segera muncul meski tab di latar belakang.
                </span>
            </div>
            <div class="flex shrink-0 items-center gap-2 self-end sm:self-auto">
                <button
                    type="button"
                    class="rounded-lg bg-[#35836C] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    @click="enableBrowserNotifications"
                >
                    Izinkan
                </button>
                <button
                    type="button"
                    class="grid h-7 w-7 place-items-center rounded-lg text-[#2A6A58] transition hover:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                    aria-label="Tutup banner izin notifikasi"
                    @click="browserPromptDismissed = true"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>

        <!-- 2. Unified Single-Row Filter & Search Toolbar -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card lg:flex-row lg:items-center lg:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                :model-value="activeTab"
                :items="tabs"
                aria-label="Filter pemberitahuan"
                @change="(val) => selectTab(val as NotificationFilter)"
            />

            <div
                class="flex flex-col gap-2.5 sm:flex-row sm:items-center lg:min-w-[360px]"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                        aria-hidden="true"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Cari tugas, proyek, atau isi..."
                        aria-label="Cari pemberitahuan"
                        class="h-9 w-full rounded-lg border border-surface-200/90 bg-[#F6F8FA] pr-8 pl-8.5 text-xs text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:bg-white focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="absolute top-1/2 right-2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded text-surface-400 transition hover:bg-surface-200/70 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        aria-label="Hapus pencarian"
                        @click="searchQuery = ''"
                    >
                        <X class="h-3 w-3" />
                    </button>
                </div>

                <div
                    class="flex shrink-0 items-center justify-between gap-2 sm:justify-end"
                >
                    <span
                        class="font-mono text-[11px] font-medium text-surface-500 tabular-nums dark:text-surface-400"
                    >
                        <template v-if="isSearching">
                            {{ filteredNotifications.length }} dari
                            {{ notifications.length }}
                        </template>
                        <template v-else>
                            {{ meta.total }} pemberitahuan
                        </template>
                    </span>

                    <button
                        type="button"
                        class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-white text-surface-500 transition hover:border-[#47A389]/50 hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-400 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                        aria-label="Muat ulang notifikasi"
                        title="Muat ulang"
                        @click="loadNotifications(meta.current_page)"
                    >
                        <RefreshCw
                            class="h-3.5 w-3.5"
                            :class="
                                loading ? 'animate-spin text-[#47A389]' : ''
                            "
                        />
                    </button>
                </div>
            </div>
        </section>

        <!-- 3. Error State -->
        <div
            v-if="loadError && notifications.length === 0 && !loading"
            class="flex flex-col items-start gap-3 rounded-xl border border-[#FFC107]/50 bg-[#FFFDF2] p-4 sm:flex-row sm:items-center sm:justify-between dark:border-[#FFC107]/30 dark:bg-[#1E1A0E]"
            role="alert"
        >
            <div class="flex items-start gap-3">
                <span
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-[#FFC107]/40 bg-[#FFF8DF] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]"
                >
                    <component :is="getIcon('AlertTriangle')" class="h-4 w-4" />
                </span>
                <div>
                    <p
                        class="text-sm font-semibold text-[#7A5200] dark:text-[#FFE082]"
                    >
                        Gagal memuat notifikasi
                    </p>
                    <p
                        class="mt-0.5 text-xs text-[#8A5D00] dark:text-[#FFD54F]"
                    >
                        {{ loadError }}
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="inline-flex h-8.5 items-center gap-1.5 rounded-lg border border-[#FFC107]/50 bg-white px-3 text-xs font-semibold text-[#7A5200] shadow-2xs transition hover:bg-[#FFF8DF] dark:border-[#FFC107]/35 dark:bg-[#11161C] dark:text-[#FFE082] dark:hover:bg-[#FFC107]/15"
                @click="loadNotifications(1)"
            >
                <RefreshCw class="h-3.5 w-3.5" />
                <span>Coba lagi</span>
            </button>
        </div>

        <!-- 4. Skeleton Loading Panel -->
        <div
            v-else-if="loading && notifications.length === 0"
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            aria-busy="true"
            aria-label="Memuat daftar notifikasi"
        >
            <div
                class="border-b border-surface-100 bg-[#F8FAFC] px-5 py-2.5 dark:border-surface-800 dark:bg-[#0D1117]"
            >
                <div
                    class="h-3 w-20 animate-pulse rounded bg-surface-200 dark:bg-surface-800"
                />
            </div>
            <div class="divide-y divide-surface-100 dark:divide-surface-800/80">
                <div
                    v-for="i in 4"
                    :key="i"
                    class="flex items-start gap-3.5 px-5 py-4"
                >
                    <div
                        class="h-9 w-9 shrink-0 animate-pulse rounded-lg bg-surface-100 dark:bg-surface-800"
                    />
                    <div class="flex-1 space-y-2">
                        <div
                            class="h-3 w-40 animate-pulse rounded bg-surface-100 dark:bg-surface-800"
                        />
                        <div
                            class="h-4 w-2/3 animate-pulse rounded bg-surface-200/80 dark:bg-surface-800"
                        />
                        <div
                            class="h-3 w-1/2 animate-pulse rounded bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Empty State -->
        <div
            v-else-if="filteredNotifications.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-surface-200/90 bg-white px-6 py-16 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <span
                class="grid h-12 w-12 place-items-center rounded-xl border border-[#47A389]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
            >
                <component :is="getIcon(emptyCopy.icon)" class="h-5 w-5" />
            </span>
            <h2
                class="mt-4 text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
            >
                {{ emptyCopy.title }}
            </h2>
            <p
                class="mt-1.5 max-w-md text-xs leading-relaxed text-surface-500 dark:text-surface-400"
            >
                {{ emptyCopy.description }}
            </p>
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
                <button
                    v-if="emptyCopy.showResetSearch"
                    type="button"
                    class="btn btn-secondary btn-sm"
                    @click="searchQuery = ''"
                >
                    Hapus pencarian
                </button>
                <button
                    v-if="activeTab !== 'all'"
                    type="button"
                    class="btn btn-secondary btn-sm"
                    @click="selectTab('all')"
                >
                    Lihat semua notifikasi
                </button>
            </div>
        </div>

        <!-- 6. Chronological Grouped Inbox Panel -->
        <div
            v-else
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <section
                v-for="(group, gIdx) in groupedNotifications"
                :key="group.key"
                :class="
                    gIdx > 0
                        ? 'border-t border-surface-200/90 dark:border-surface-800'
                        : ''
                "
            >
                <!-- Time Group Sticky Header -->
                <div
                    class="flex items-center justify-between border-b border-surface-100 bg-[#F8FAFC] px-4 py-2 sm:px-5 dark:border-surface-800/90 dark:bg-[#0E131A]"
                >
                    <h2
                        class="text-[11px] font-bold tracking-[0.12em] text-surface-500 uppercase dark:text-surface-400"
                    >
                        {{ group.label }}
                    </h2>
                    <span
                        class="font-mono text-[10.5px] font-semibold text-surface-400 tabular-nums dark:text-surface-500"
                    >
                        {{ group.items.length }} item
                    </span>
                </div>

                <!-- Grouped Rows -->
                <div
                    class="divide-y divide-surface-100 dark:divide-surface-800/80"
                >
                    <article
                        v-for="notification in group.items"
                        :key="notification.id"
                        role="button"
                        tabindex="0"
                        :aria-label="`Buka notifikasi: ${getNotificationPresentation(notification).title}`"
                        class="group relative flex cursor-pointer flex-col gap-3 px-4 py-4 transition-colors focus-visible:ring-2 focus-visible:ring-[#47A389]/45 focus-visible:outline-hidden focus-visible:ring-inset sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5"
                        :class="
                            !notification.read_at
                                ? 'bg-[#F5FBF9]/70 hover:bg-[#EAF6F2]/75 dark:bg-[#47A389]/[0.07] dark:hover:bg-[#47A389]/[0.12]'
                                : 'bg-white hover:bg-[#F8FAFC] dark:bg-[#11161C] dark:hover:bg-[#151C25]'
                        "
                        @click="handleNotificationClick(notification)"
                        @keydown.enter="handleNotificationClick(notification)"
                        @keydown.space.prevent="
                            handleNotificationClick(notification)
                        "
                    >
                        <!-- Signature 3px Emerald Unread Indicator -->
                        <span
                            v-if="!notification.read_at"
                            class="absolute inset-y-0 left-0 w-[3px] bg-[#47A389]"
                            aria-hidden="true"
                        />

                        <!-- Left Icon + Main Content -->
                        <div class="flex min-w-0 flex-1 items-start gap-3.5">
                            <span
                                class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-lg border transition-colors"
                                :class="
                                    iconTileClasses(
                                        getNotificationPresentation(
                                            notification,
                                        ).tone,
                                        !notification.read_at,
                                    )
                                "
                                aria-hidden="true"
                            >
                                <component
                                    :is="
                                        getIcon(
                                            getNotificationPresentation(
                                                notification,
                                            ).icon,
                                        )
                                    "
                                    class="h-4 w-4"
                                />
                            </span>

                            <div class="min-w-0 flex-1">
                                <!-- Top Meta Line -->
                                <div
                                    class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11.5px]"
                                >
                                    <span
                                        class="font-semibold text-surface-600 dark:text-surface-300"
                                    >
                                        {{
                                            getNotificationPresentation(
                                                notification,
                                            ).category
                                        }}
                                    </span>

                                    <span
                                        v-if="
                                            getNotificationPresentation(
                                                notification,
                                            ).contextBadge
                                        "
                                        class="inline-flex max-w-[200px] items-center truncate rounded-md border border-surface-200/80 bg-surface-50 px-1.5 py-0.5 text-[10.5px] font-medium text-surface-600 dark:border-surface-700/80 dark:bg-surface-800/80 dark:text-surface-300"
                                    >
                                        {{
                                            getNotificationPresentation(
                                                notification,
                                            ).contextBadge
                                        }}
                                    </span>

                                    <span
                                        v-if="!notification.read_at"
                                        class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/35 bg-[#EAF6F2] px-1.5 py-0.5 text-[10px] font-bold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]"
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full bg-[#47A389]"
                                        />
                                        Baru
                                    </span>

                                    <span
                                        class="font-mono text-[11px] text-surface-400 tabular-nums dark:text-surface-500"
                                        :title="
                                            formatNotificationClock(
                                                notification.created_at,
                                            )
                                        "
                                    >
                                        ·
                                        {{
                                            formatNotificationTime(
                                                notification.created_at,
                                            )
                                        }}
                                    </span>
                                </div>

                                <!-- Title -->
                                <h3
                                    class="mt-1 text-[13.5px] leading-snug tracking-tight transition-colors group-hover:text-[#1D5E4C] dark:group-hover:text-[#7AD4BA]"
                                    :class="
                                        !notification.read_at
                                            ? 'font-bold text-surface-950 dark:text-white'
                                            : 'font-semibold text-surface-800 dark:text-surface-200'
                                    "
                                >
                                    {{
                                        getNotificationPresentation(
                                            notification,
                                        ).title
                                    }}
                                </h3>

                                <!-- Description -->
                                <p
                                    class="mt-0.5 text-xs leading-relaxed text-surface-600 dark:text-surface-400"
                                >
                                    {{
                                        getNotificationPresentation(
                                            notification,
                                        ).description
                                    }}
                                </p>

                                <!-- Translated Status Transition Pill -->
                                <div
                                    v-if="
                                        getNotificationPresentation(
                                            notification,
                                        ).statusTransition
                                    "
                                    class="mt-2 inline-flex flex-wrap items-center gap-1.5 rounded-lg border border-surface-200/80 bg-white px-2.5 py-1 text-[11px] font-semibold dark:border-surface-700/80 dark:bg-[#0D1117]"
                                >
                                    <span
                                        class="text-surface-500 dark:text-surface-400"
                                    >
                                        {{
                                            getNotificationPresentation(
                                                notification,
                                            ).statusTransition?.from
                                        }}
                                    </span>
                                    <ArrowRight
                                        class="h-3 w-3 text-[#47A389]"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="text-[#1D5E4C] dark:text-[#7AD4BA]"
                                    >
                                        {{
                                            getNotificationPresentation(
                                                notification,
                                            ).statusTransition?.to
                                        }}
                                    </span>
                                </div>

                                <!-- Comment Quote Preview -->
                                <blockquote
                                    v-if="
                                        getNotificationPresentation(
                                            notification,
                                        ).quote
                                    "
                                    class="mt-2 line-clamp-2 rounded-lg border-l-2 border-[#47A389] bg-surface-50/90 px-3 py-1.5 text-xs text-surface-600 dark:bg-[#0D1117]/80 dark:text-surface-300"
                                >
                                    “{{
                                        getNotificationPresentation(
                                            notification,
                                        ).quote
                                    }}”
                                </blockquote>
                            </div>
                        </div>

                        <!-- Right Quick Actions -->
                        <div
                            class="flex shrink-0 items-center justify-end gap-2 pl-12 sm:pl-0"
                        >
                            <button
                                v-if="!notification.read_at"
                                type="button"
                                :disabled="markingIds.has(notification.id)"
                                class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-2.5 text-[11.5px] font-semibold text-surface-700 transition hover:border-[#47A389]/50 hover:bg-[#EAF6F2]/70 hover:text-[#1D5E4C] disabled:opacity-50 dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-200 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                                title="Tandai sudah dibaca"
                                @click="
                                    handleMarkSingleRead(notification, $event)
                                "
                            >
                                <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Tandai dibaca</span>
                            </button>

                            <span
                                v-if="notification.data.url"
                                class="inline-flex h-8 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-[#2A6A58] transition group-hover:bg-[#EAF6F2]/80 dark:text-[#7AD4BA] dark:group-hover:bg-[#47A389]/15"
                            >
                                <span>Buka</span>
                                <ArrowRight
                                    class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </span>
                        </div>
                    </article>
                </div>
            </section>
        </div>

        <!-- 7. Pagination -->
        <Pagination
            v-if="meta.last_page > 1"
            :current-page="meta.current_page"
            :last-page="meta.last_page"
            :from="meta.from"
            :to="meta.to"
            :total="meta.total"
            @change="handlePageChange"
        />
    </div>
</template>
