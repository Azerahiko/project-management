<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import api from '@/lib/api';
import { getIcon } from '@/components/sidebar/icons';
import { RefreshCw, Search, X } from '@lucide/vue';
import tasksRoute from '@/routes/tasks';
import penugasanRoute from '@/routes/penugasan';
import type { User } from '@/types';

interface Props {
    open: boolean;
}

const props = defineProps<Props>();
const emit = defineEmits<{ close: [] }>();

interface SearchProject {
    id: number;
    name: string;
    status: string;
    status_label: string;
    status_color: string;
    url: string;
}

interface SearchTask {
    id: number;
    title: string;
    status: string;
    status_label: string;
    status_color: string;
    priority: string;
    priority_label: string;
    priority_color: string;
    project: { id: number; name: string } | null;
    url: string;
}

interface SearchUser {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    initials: string;
    roles: string[];
    url: string;
}

interface SearchAnnouncement {
    id: number;
    title: string;
    excerpt: string;
    is_pinned: boolean;
    published_at: string | null;
    url: string;
}

interface SearchResponse {
    query: string;
    projects: SearchProject[];
    tasks: SearchTask[];
    users: SearchUser[];
    announcements: SearchAnnouncement[];
}

interface OverlayItem {
    key: string;
    label: string;
    description?: string;
    badge?: string;
    icon: string;
    onSelect: () => void;
    onRemove?: () => void;
}

interface OverlaySection {
    title: string;
    items: OverlayItem[];
}

const RECENT_LIMIT = 5;
const SEARCH_DEBOUNCE_MS = 250;

const page = usePage();
const user = computed(() => page.props.auth?.user as User | null);
const permissions = computed<string[]>(
    () => (user.value?.permissions as string[] | undefined) ?? [],
);

const query = ref('');
const input = ref<HTMLInputElement | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const results = ref<SearchResponse | null>(null);
const bootstrapProjects = ref<SearchProject[]>([]);
const recent = ref<string[]>([]);
const activeIndex = ref(0);

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
let controller: AbortController | null = null;
let requestId = 0;

const storageKey = computed(
    () => `digitalcode:global-search:recent:${user.value?.id ?? 'guest'}`,
);

function can(permission: string): boolean {
    return permissions.value.includes(permission);
}

function loadRecent(): void {
    if (typeof window === 'undefined') return;

    try {
        const raw = window.localStorage.getItem(storageKey.value);
        const parsed: unknown = raw ? JSON.parse(raw) : [];

        recent.value = Array.isArray(parsed)
            ? parsed.filter((value): value is string => typeof value === 'string').slice(0, RECENT_LIMIT)
            : [];
    } catch {
        recent.value = [];
    }
}

function persistRecent(): void {
    if (typeof window === 'undefined') return;

    window.localStorage.setItem(storageKey.value, JSON.stringify(recent.value));
}

function remember(term: string): void {
    const value = term.trim();

    if (value === '') return;

    recent.value = [value, ...recent.value.filter((item) => item !== value)].slice(0, RECENT_LIMIT);
    persistRecent();
}

function removeRecent(term: string): void {
    recent.value = recent.value.filter((item) => item !== term);
    persistRecent();
}

function clearRecent(): void {
    recent.value = [];
    persistRecent();
}

function close(): void {
    emit('close');
}

function visit(url: string, rememberTerm?: string): void {
    if (rememberTerm) remember(rememberTerm);

    close();
    router.visit(url);
}

function cancelPending(): void {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
        debounceTimer = null;
    }

    controller?.abort();
    controller = null;
    requestId += 1;
}

async function fetchBootstrap(): Promise<void> {
    try {
        const { data } = await api.get<SearchResponse>('/global-search');
        bootstrapProjects.value = data.projects;
    } catch {
        bootstrapProjects.value = [];
    }
}

async function runSearch(term: string): Promise<void> {
    const currentId = ++requestId;

    controller?.abort();
    controller = new AbortController();

    loading.value = true;
    error.value = null;

    try {
        const { data } = await api.get<SearchResponse>('/global-search', {
            params: { q: term },
            signal: controller.signal,
        });

        if (currentId !== requestId) return;

        results.value = data;
    } catch {
        if (currentId !== requestId) return;

        results.value = null;
        error.value = 'Gagal memuat hasil pencarian. Coba lagi.';
    } finally {
        if (currentId === requestId) {
            loading.value = false;
        }
    }
}

const recentItems = computed<OverlayItem[]>(() =>
    recent.value.map((term) => ({
        key: `recent:${term}`,
        label: term,
        icon: 'Clock',
        badge: 'Terakhir',
        onSelect: () => {
            remember(term);
            query.value = term;
            void nextTick(() => input.value?.focus());
        },
        onRemove: () => removeRecent(term),
    })),
);

const jumpItems = computed<OverlayItem[]>(() => {
    const links = [
        { href: '/dashboard', label: 'Dashboard', icon: 'Home', permission: 'dashboard.view' },
        { href: tasksRoute.index.url(), label: 'Tugas Saya', icon: 'CheckSquare', permission: 'tasks.view' },
        { href: penugasanRoute.index.url(), label: 'Penugasan', icon: 'ListChecks', permission: 'tasks.create' },
        { href: '/projects', label: 'Proyek Tim', icon: 'FolderKanban', permission: 'projects.view' },
        { href: '/calendar', label: 'Jadwal & Kalender', icon: 'Calendar', permission: 'calendar.view' },
        { href: '/timeline', label: 'Timeline & Roadmap', icon: 'TrendingUp', permission: 'projects.view' },
        { href: '/users', label: 'Anggota Tim', icon: 'Users', permission: 'users.view' },
        { href: '/announcements', label: 'Pengumuman Tim', icon: 'Radio', permission: 'chat.view' },
        { href: '/documents', label: 'Berkas Dokumen', icon: 'FileText', permission: 'documents.view' },
        { href: '/reports', label: 'Laporan & KPI', icon: 'BarChart3', permission: 'reports.view' },
        { href: '/activity-log', label: 'Log Aktivitas', icon: 'Activity', permission: 'activity-log.view' },
        { href: '/roles/permissions', label: 'Role & Permissions', icon: 'Shield', permission: 'roles.manage' },
        { href: '/settings', label: 'Pengaturan Akun', icon: 'Settings', permission: 'settings.view' },
    ];

    return links
        .filter((link) => can(link.permission))
        .map((link) => ({
            key: `jump:${link.href}`,
            label: link.label,
            icon: link.icon,
            badge: 'Lompat ke',
            onSelect: () => visit(link.href),
        }));
});

const projectItems = computed<OverlayItem[]>(() =>
    bootstrapProjects.value.map((project) => ({
        key: `project:${project.id}`,
        label: project.name,
        description: project.status_label,
        icon: 'FolderKanban',
        onSelect: () => visit(project.url),
    })),
);

const suggestionItems = computed<OverlayItem[]>(() => {
    const items: OverlayItem[] = [];

    if (can('tasks.create')) {
        items.push({
            key: 'action:create-task',
            label: 'Buat Tugas Baru',
            description: 'Delegasikan pekerjaan ke anggota tim',
            icon: 'Plus',
            badge: 'Aksi',
            onSelect: () => visit(penugasanRoute.create.url()),
        });
    }

    if (can('projects.create')) {
        items.push({
            key: 'action:create-project',
            label: 'Buat Proyek Baru',
            description: 'Mulai proyek baru untuk tim',
            icon: 'FolderPlus',
            badge: 'Aksi',
            onSelect: () => visit('/projects/create'),
        });
    }

    if (can('settings.view')) {
        items.push({
            key: 'action:settings',
            label: 'Buka Pengaturan Akun',
            description: 'Profil, keamanan, dan notifikasi',
            icon: 'Settings',
            badge: 'Aksi',
            onSelect: () => visit('/settings'),
        });
    }

    return items;
});

const taskItems = computed<OverlayItem[]>(() =>
    (results.value?.tasks ?? []).map((task) => ({
        key: `task:${task.id}`,
        label: task.title,
        description: task.project?.name,
        badge: task.status_label,
        icon: 'CheckSquare',
        onSelect: () => visit(task.url, query.value),
    })),
);

const resultProjectItems = computed<OverlayItem[]>(() =>
    (results.value?.projects ?? []).map((project) => ({
        key: `result-project:${project.id}`,
        label: project.name,
        description: project.status_label,
        badge: 'Proyek',
        icon: 'FolderKanban',
        onSelect: () => visit(project.url, query.value),
    })),
);

const userItems = computed<OverlayItem[]>(() =>
    (results.value?.users ?? []).map((member) => ({
        key: `user:${member.id}`,
        label: member.name,
        description: member.email,
        badge: member.roles[0],
        icon: 'User',
        onSelect: () => visit(member.url, query.value),
    })),
);

const announcementItems = computed<OverlayItem[]>(() =>
    (results.value?.announcements ?? []).map((announcement) => ({
        key: `announcement:${announcement.id}`,
        label: announcement.title,
        description: announcement.excerpt,
        badge: announcement.is_pinned ? 'Disematkan' : 'Pengumuman',
        icon: 'Radio',
        onSelect: () => visit(announcement.url, query.value),
    })),
);

const sections = computed<OverlaySection[]>(() => {
    if (query.value.trim() !== '') {
        const typingSections: OverlaySection[] = [];

        if (taskItems.value.length > 0) {
            typingSections.push({ title: 'Tugas', items: taskItems.value });
        }
        if (resultProjectItems.value.length > 0) {
            typingSections.push({ title: 'Proyek', items: resultProjectItems.value });
        }
        if (userItems.value.length > 0) {
            typingSections.push({ title: 'Anggota Tim', items: userItems.value });
        }
        if (announcementItems.value.length > 0) {
            typingSections.push({ title: 'Pengumuman', items: announcementItems.value });
        }

        return typingSections;
    }

    const defaultSections: OverlaySection[] = [];

    if (recentItems.value.length > 0) {
        defaultSections.push({
            title: 'Pencarian Terakhir',
            items: recentItems.value,
        });
    }

    const jump = [...projectItems.value, ...jumpItems.value];

    if (jump.length > 0) {
        defaultSections.push({ title: 'Proyek & Lompat Cepat', items: jump });
    }

    if (suggestionItems.value.length > 0) {
        defaultSections.push({ title: 'Saran Tindakan', items: suggestionItems.value });
    }

    return defaultSections;
});

const allItems = computed<OverlayItem[]>(() =>
    sections.value.flatMap((section) => section.items),
);

const isTyping = computed(() => query.value.trim() !== '');

const showLoadingState = computed(
    () => isTyping.value && loading.value && sections.value.length === 0,
);

const showEmptyState = computed(
    () =>
        isTyping.value &&
        !loading.value &&
        error.value === null &&
        sections.value.length === 0,
);

watch(
    () => props.open,
    async (open) => {
        if (!open) {
            document.body.style.overflow = '';
            cancelPending();
            loading.value = false;
            return;
        }

        document.body.style.overflow = 'hidden';
        query.value = '';
        results.value = null;
        error.value = null;
        loading.value = false;
        activeIndex.value = 0;
        loadRecent();
        void fetchBootstrap();

        await nextTick();
        input.value?.focus();
    },
);

watch(query, (value) => {
    cancelPending();

    const term = value.trim();

    results.value = null;
    error.value = null;

    if (term === '') {
        loading.value = false;
        return;
    }

    loading.value = true;

    debounceTimer = setTimeout(() => {
        void runSearch(term);
    }, SEARCH_DEBOUNCE_MS);
});

watch(allItems, () => {
    activeIndex.value = 0;
});

function itemIndex(section: OverlaySection, index: number): number {
    let offset = 0;

    for (const current of sections.value) {
        if (current.title === section.title) return offset + index;

        offset += current.items.length;
    }

    return index;
}

function rowClass(section: OverlaySection, index: number): string {
    return itemIndex(section, index) === activeIndex.value
        ? 'bg-[#EAF6F2] dark:bg-[#47A389]/15'
        : 'hover:bg-surface-50 dark:hover:bg-surface-800/60';
}

function badgeClass(badge?: string): string {
    if (badge === 'Disematkan') {
        return 'border-[#FFC107]/45 bg-[#FFF8DF] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]';
    }

    return 'border-[#47A389]/25 bg-[#EAF6F2] text-[#226B56] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
}

function scrollActiveIntoView(): void {
    void nextTick(() => {
        const element = document.querySelector<HTMLElement>(
            '[data-global-search-active="true"]',
        );

        element?.scrollIntoView({ block: 'nearest' });
    });
}

function onPanelKeydown(event: KeyboardEvent): void {
    const items = allItems.value;

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (items.length === 0) return;

        activeIndex.value = (activeIndex.value + 1) % items.length;
        scrollActiveIntoView();

        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (items.length === 0) return;

        activeIndex.value = (activeIndex.value - 1 + items.length) % items.length;
        scrollActiveIntoView();

        return;
    }

    if (event.key === 'Enter') {
        const item = items[activeIndex.value];

        if (!item) return;

        event.preventDefault();
        item.onSelect();
    }
}

function onDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        close();
    }
}

function clearQuery(): void {
    query.value = '';
    results.value = null;
    input.value?.focus();
}

function viewAllTasks(): void {
    const term = query.value.trim();

    if (term === '') return;

    remember(term);
    close();
    router.visit(tasksRoute.index.url({ query: { search: term } }));
}

onMounted(() => {
    document.addEventListener('keydown', onDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onDocumentKeydown);
    document.body.style.overflow = '';
    cancelPending();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto p-3 sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Pencarian global"
            @keydown="onPanelKeydown"
        >
            <div
                class="fixed inset-0 bg-surface-950/45 backdrop-blur-xs"
                aria-hidden="true"
                @click="close"
            />

            <div
                class="relative mt-[6vh] w-full max-w-2xl overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-floating sm:mt-[10vh] dark:border-surface-800 dark:bg-[#141A23]"
            >
                <!-- Input bar -->
                <div
                    class="flex items-center gap-2.5 border-b border-surface-100 px-3.5 py-3 dark:border-surface-800"
                >
                    <Search
                        class="h-4 w-4 shrink-0 text-surface-400 dark:text-surface-500"
                        aria-hidden="true"
                    />

                    <input
                        ref="input"
                        v-model="query"
                        type="search"
                        placeholder="Cari tugas, proyek, anggota, atau pengumuman..."
                        class="h-7 min-w-0 flex-1 bg-transparent text-sm text-surface-900 placeholder-surface-400 focus:outline-hidden dark:text-surface-100 dark:placeholder-surface-500"
                        aria-label="Kata kunci pencarian global"
                    />

                    <RefreshCw
                        v-if="loading"
                        class="h-3.5 w-3.5 shrink-0 animate-spin text-[#47A389]"
                        aria-hidden="true"
                    />

                    <button
                        v-if="query !== ''"
                        type="button"
                        class="grid h-6 w-6 shrink-0 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                        aria-label="Bersihkan pencarian"
                        @click="clearQuery"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>

                    <button
                        type="button"
                        class="shrink-0 rounded-md border border-surface-200/90 px-1.5 py-0.5 text-[10px] font-semibold text-surface-500 transition hover:border-[#47A389]/40 hover:text-[#2A6A58] dark:border-surface-700 dark:text-surface-400 dark:hover:text-[#7AD4BA]"
                        aria-label="Tutup pencarian"
                        @click="close"
                    >
                        Esc
                    </button>
                </div>

                <!-- Results -->
                <div class="max-h-[62vh] overflow-y-auto px-2 py-2 sm:max-h-[70vh]">
                    <div
                        v-if="showLoadingState"
                        class="flex items-center justify-center gap-2 px-4 py-10 text-xs font-medium text-surface-500 dark:text-surface-400"
                    >
                        <RefreshCw class="h-4 w-4 animate-spin text-[#47A389]" />
                        <span>Mencari hasil...</span>
                    </div>

                    <div
                        v-else-if="error"
                        class="px-4 py-10 text-center text-xs text-surface-500 dark:text-surface-400"
                    >
                        {{ error }}
                    </div>

                    <div
                        v-else-if="showEmptyState"
                        class="flex flex-col items-center justify-center px-6 py-10 text-center"
                    >
                        <span
                            class="grid h-10 w-10 place-items-center rounded-xl border border-[#47A389]/25 bg-[#EAF6F2] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            <Search class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <p
                            class="mt-3 text-xs font-semibold text-surface-800 dark:text-surface-200"
                        >
                            Tidak ada hasil untuk “{{ query.trim() }}”
                        </p>
                        <p class="mt-0.5 text-[11px] text-surface-500 dark:text-surface-400">
                            Coba kata kunci lain atau gunakan pencarian lengkap di bawah.
                        </p>
                    </div>

                    <template v-for="section in sections" :key="section.title">
                        <div
                            class="flex items-center justify-between gap-2 px-2.5 pt-2.5 pb-1"
                        >
                            <p
                                class="text-[10px] font-bold tracking-[0.12em] text-surface-400 uppercase dark:text-surface-500"
                            >
                                {{ section.title }}
                            </p>

                            <button
                                v-if="section.title === 'Pencarian Terakhir'"
                                type="button"
                                class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                                @click="clearRecent"
                            >
                                Hapus semua
                            </button>
                        </div>

                        <div
                            v-for="(item, index) in section.items"
                            :key="item.key"
                            class="flex items-center gap-1 rounded-lg transition-colors"
                            :class="rowClass(section, index)"
                            :data-global-search-active="
                                itemIndex(section, index) === activeIndex
                                    ? 'true'
                                    : 'false'
                            "
                        >
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 items-center gap-2.5 px-2.5 py-2 text-left"
                                @mouseenter="activeIndex = itemIndex(section, index)"
                                @click="item.onSelect()"
                            >
                                <span
                                    class="grid h-7 w-7 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700/80 dark:bg-surface-800/80 dark:text-surface-400"
                                    aria-hidden="true"
                                >
                                    <component :is="getIcon(item.icon)" class="h-3.5 w-3.5" />
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-xs font-semibold text-surface-900 dark:text-surface-100"
                                    >
                                        {{ item.label }}
                                    </span>
                                    <span
                                        v-if="item.description"
                                        class="mt-0.5 block truncate text-[11px] text-surface-500 dark:text-surface-400"
                                    >
                                        {{ item.description }}
                                    </span>
                                </span>

                                <span
                                    v-if="item.badge"
                                    class="shrink-0 rounded-md border px-1.5 py-0.5 font-mono text-[9.5px] font-semibold"
                                    :class="badgeClass(item.badge)"
                                >
                                    {{ item.badge }}
                                </span>
                            </button>

                            <button
                                v-if="item.onRemove"
                                type="button"
                                class="mr-1.5 grid h-6 w-6 shrink-0 place-items-center rounded-md text-surface-400 transition hover:bg-white hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                                aria-label="Hapus riwayat pencarian"
                                @click.stop="item.onRemove()"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Footer -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-surface-100 bg-[#F8FAFC] px-3 py-2 dark:border-surface-800 dark:bg-[#0F141C]"
                >
                    <button
                        v-if="isTyping && can('tasks.view')"
                        type="button"
                        class="min-w-0 truncate rounded-md px-1.5 py-1 text-left text-[11px] font-semibold text-[#1D5E4C] transition hover:bg-[#EAF6F2] dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                        @click="viewAllTasks"
                    >
                        Lihat semua hasil tugas untuk “{{ query.trim() }}”
                    </button>

                    <p
                        v-else
                        class="px-1.5 text-[11px] text-surface-400 dark:text-surface-500"
                    >
                        {{
                            isTyping
                                ? 'Hasil mengikuti hak akses akun Anda.'
                                : 'Ketik untuk mencari di seluruh ruang kerja.'
                        }}
                    </p>

                    <div
                        class="hidden items-center gap-2 text-[10px] font-medium text-surface-400 sm:flex dark:text-surface-500"
                    >
                        <span>↑↓ navigasi</span>
                        <span aria-hidden="true">·</span>
                        <span>↵ buka</span>
                        <span aria-hidden="true">·</span>
                        <span>esc tutup</span>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
