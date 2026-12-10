<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    onUnmounted,
    ref,
    watch,
} from 'vue';
import { usePage, Link, router } from '@inertiajs/vue3';
import { getIcon } from './icons';
import { LogOut, X, Sparkles, Plus, Search } from '@lucide/vue';
import { gsap } from 'gsap';
import { prefersReducedMotion } from '@/lib/motion';
import { useNotifications } from '@/composables/useNotifications';
import { logout } from '@/routes';
import tasks from '@/routes/tasks';
import penugasan from '@/routes/penugasan';
import projects from '@/routes/projects';
import users from '@/routes/users';

interface Props {
    open: boolean;
}

interface Emits {
    close: [];
}

interface SidebarItem {
    label: string;
    href?: string;
    icon: string;
    permission?: string;
    badge?: number;
    badgeLabel?: string;
    isComingSoon?: boolean;
    comingSoonDesc?: string;
}

interface MenuSection {
    title: string;
    items: SidebarItem[];
}

const props = defineProps<Props>();
defineEmits<Emits>();

const page = usePage();
const user = computed(() => page.props.auth?.user);

const currentPath = computed(() => {
    const rawUrl = page.url || '';
    return rawUrl.split('?')[0].split('#')[0];
});

function isActive(href?: string): boolean {
    if (!href) return false;
    const path = currentPath.value;
    const cleanHref = href.split('?')[0].split('#')[0];

    if (cleanHref === '/dashboard' || cleanHref === '/') {
        return path === '/dashboard' || path === '/';
    }

    return path === cleanHref || path.startsWith(`${cleanHref}/`);
}

const userPermissions = computed(
    () => (page.props.auth?.user as any)?.permissions || [],
);

function can(perm?: string): boolean {
    if (!perm) return true;
    return userPermissions.value.includes(perm);
}

const stats = computed(() => (page.props.stats as any) || {});
const { unreadCount, stopPolling } = useNotifications();

const allMenuSections = computed<MenuSection[]>(() => [
    {
        title: 'UTAMA',
        items: [
            {
                label: 'Dashboard',
                href: '/dashboard',
                icon: 'Home',
                permission: 'dashboard.view',
            },
            {
                label: 'Tugas Saya',
                href: tasks.index.url(),
                icon: 'CheckSquare',
                permission: 'tasks.view',
                badge: stats.value.my_tasks_count,
            },
            {
                label: 'Penugasan',
                href: penugasan.index.url(),
                icon: 'ListChecks',
                permission: 'tasks.create',
            },
            {
                label: 'Proyek Tim',
                href: projects.index.url(),
                icon: 'FolderKanban',
                permission: 'projects.view',
                badge: stats.value.projects_count,
            },
            {
                label: 'Jadwal & Kalender',
                href: '/calendar',
                icon: 'Calendar',
                permission: 'calendar.view',
            },
            {
                label: 'Timeline & Roadmap',
                href: '/timeline',
                icon: 'TrendingUp',
                permission: 'projects.view',
            },
        ],
    },
    {
        title: 'KOLABORASI',
        items: [
            {
                label: 'Anggota Tim',
                href: can('users.view') ? users.index.url() : '/teams',
                icon: 'Users',
                permission: can('users.view') ? 'users.view' : 'teams.view',
                badge: stats.value.team_members_count,
            },
            {
                label: 'Notifikasi',
                href: '/notifications',
                icon: 'Bell',
                permission: 'notifications.view',
                badge: unreadCount.value,
            },
            {
                label: 'Global Chat',
                href: '/chat',
                icon: 'MessageSquare',
                permission: 'chat.view',
            },
            {
                label: 'Pengumuman Tim',
                href: '/announcements',
                icon: 'Radio',
                permission: 'chat.view',
            },
        ],
    },
    {
        title: 'DOKUMEN & KPI',
        items: [
            {
                label: 'Laporan & KPI',
                href: '/reports',
                icon: 'BarChart3',
                permission: 'reports.view',
            },
            {
                label: 'Berkas Dokumen',
                href: '/documents',
                icon: 'FileText',
                permission: 'documents.view',
            },
            {
                label: 'Log Aktivitas',
                href: '/activity-log',
                icon: 'Sparkles',
                permission: 'activity-log.view',
            },
        ],
    },
    {
        title: 'SISTEM',
        items: [
            {
                label: 'Role & Permissions',
                href: '/roles/permissions',
                icon: 'Shield',
                permission: 'roles.manage',
            },
            {
                label: 'Pengaturan Akun',
                href: '/settings',
                icon: 'Settings',
            },
        ],
    },
]);

// Hide sections whose items are all filtered out by permissions
const menuSections = computed<MenuSection[]>(() =>
    allMenuSections.value
        .map((section) => ({
            ...section,
            items: section.items.filter((item) => can(item.permission)),
        }))
        .filter((section) => section.items.length > 0),
);

const comingSoonModal = ref<{
    isOpen: boolean;
    title: string;
    desc: string;
}>({
    isOpen: false,
    title: '',
    desc: '',
});

function openComingSoon(item: SidebarItem): void {
    comingSoonModal.value = {
        isOpen: true,
        title: item.label,
        desc:
            item.comingSoonDesc ||
            'Fitur ini sedang dalam tahap pengembangan dan akan segera siap digunakan.',
    };
}

function closeComingSoon(): void {
    comingSoonModal.value.isOpen = false;
}

function handleLogout(): void {
    router.post(logout.url(), {}, { preserveScroll: true });
}

const MOBILE_BREAKPOINT = 1024;
const SIDEBAR_WIDTH = 250;

let drawerCtx: gsap.Context | null = null;

function drawer(): HTMLElement | null {
    return document.querySelector<HTMLElement>('[data-sidebar]');
}

function isMobile(): boolean {
    return (
        typeof window !== 'undefined' && window.innerWidth < MOBILE_BREAKPOINT
    );
}

onMounted(() => {
    syncDrawerPosition();
    window.addEventListener('resize', syncDrawerPosition);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', syncDrawerPosition);
    drawerCtx?.revert();
    drawerCtx = null;
});

onUnmounted(() => {
    stopPolling();
});

function syncDrawerPosition(): void {
    drawerCtx?.revert();
    drawerCtx = null;

    const element = drawer();
    if (!element) return;

    if (!isMobile()) {
        gsap.set(element, { clearProps: 'transform' });
        return;
    }

    gsap.set(element, { x: props.open ? 0 : -SIDEBAR_WIDTH });
}

watch(
    () => props.open,
    (open) => {
        if (!isMobile()) return;

        drawerCtx?.revert();

        if (prefersReducedMotion()) {
            gsap.set(drawer(), { x: open ? 0 : -SIDEBAR_WIDTH });
            return;
        }

        drawerCtx = gsap.context(() => {
            gsap.to(drawer(), {
                x: open ? 0 : -SIDEBAR_WIDTH,
                duration: open ? 0.3 : 0.22,
                ease: open ? 'power3.out' : 'power2.in',
            });
        });
    },
);
</script>

<template>
    <aside
        data-sidebar
        class="fixed inset-y-0 left-0 z-50 flex h-full w-[250px] shrink-0 flex-col overflow-hidden border-r border-surface-200/90 bg-white px-3 pb-3.5 transition-transform duration-200 select-none lg:sticky lg:top-0 lg:z-30 lg:h-screen lg:translate-x-0 dark:border-surface-800/90 dark:bg-[#0D1117]"
        aria-label="Navigasi Utama"
    >
        <!-- Continuous 2px Brand Top Hairline (aligns seamlessly with TopBar) -->
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-[2px] bg-[#47A389]"
            aria-hidden="true"
        />

        <!-- Top: Brand Header & Navigation Menus -->
        <div class="flex min-h-0 flex-1 flex-col">
            <!-- Brand Logo Header (aligned 56px with TopBar) -->
            <div
                class="-mx-3 flex h-14 shrink-0 items-center justify-between border-b border-surface-200/90 px-4 dark:border-surface-800/90"
            >
                <Link
                    href="/dashboard"
                    class="flex min-w-0 items-center rounded-md py-1 transition-opacity hover:opacity-85"
                    :aria-label="page.props.app.name"
                >
                    <img
                        src="/images/logo.png"
                        :alt="page.props.app.name"
                        class="h-6 w-auto max-w-[172px] object-contain object-left dark:brightness-125"
                    />
                </Link>

                <!-- Mobile Close Button -->
                <button
                    type="button"
                    class="grid h-7 w-7 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 lg:hidden dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-white"
                    @click="$emit('close')"
                    aria-label="Tutup menu"
                >
                    <X class="h-4 w-4 stroke-[2]" />
                </button>
            </div>

            <!-- Quick Jump Control -->
            <div class="shrink-0 pt-3.5 pb-2">
                <Link
                    :href="tasks.index.url()"
                    class="group flex h-8.5 w-full items-center justify-between rounded-lg border border-surface-200/90 bg-surface-50/80 px-2.5 text-xs font-medium text-surface-500 transition-all hover:border-[#47A389]/50 hover:bg-[#F5FBF9] hover:text-surface-900 dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-400 dark:hover:border-[#47A389]/45 dark:hover:bg-[#13231E] dark:hover:text-surface-100"
                >
                    <div class="flex items-center gap-2">
                        <Search
                            class="h-3.5 w-3.5 text-surface-400 transition-colors group-hover:text-[#35836C] dark:group-hover:text-[#7AD4BA]"
                        />
                        <span>Cari cepat...</span>
                    </div>
                    <kbd
                        class="rounded border border-surface-200/90 bg-white px-1.5 py-0.5 font-mono text-[9px] font-semibold text-surface-400 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
                    >
                        ⌘K
                    </kbd>
                </Link>
            </div>

            <!-- Categorized Navigation Groups -->
            <nav
                class="no-scrollbar flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto py-1.5"
            >
                <div
                    v-for="(section, sIdx) in menuSections"
                    :key="section.title"
                    class="flex flex-col gap-0.5"
                    :class="
                        sIdx > 0
                            ? 'border-t border-surface-100 pt-3 dark:border-surface-800/70'
                            : ''
                    "
                >
                    <!-- Category Header -->
                    <div
                        class="px-2.5 pb-1.5 text-[10px] font-bold tracking-[0.12em] text-surface-400 uppercase dark:text-surface-500"
                    >
                        {{ section.title }}
                    </div>

                    <!-- Items -->
                    <template v-for="item in section.items" :key="item.label">
                        <Link
                            :href="item.href!"
                            class="group relative flex h-9 items-center justify-between rounded-lg px-2.5 text-[13px] transition-all duration-150"
                            :class="
                                isActive(item.href)
                                    ? 'bg-[#EAF6F2] font-semibold text-[#184B3D] dark:bg-[#47A389]/15 dark:text-[#86D9C0]'
                                    : 'font-medium text-surface-600 hover:bg-surface-100/80 hover:text-surface-950 dark:text-surface-400 dark:hover:bg-surface-800/55 dark:hover:text-surface-100'
                            "
                            @click="isMobile() ? $emit('close') : undefined"
                        >
                            <!-- Active Accent Indicator -->
                            <span
                                v-if="isActive(item.href)"
                                class="absolute inset-y-1.5 left-0 w-[3px] rounded-r-sm bg-[#47A389]"
                            />

                            <div class="flex min-w-0 items-center gap-2.5">
                                <component
                                    :is="getIcon(item.icon)"
                                    class="h-4 w-4 shrink-0 transition-colors"
                                    :class="
                                        isActive(item.href)
                                            ? 'text-[#2A6A58] dark:text-[#7AD4BA]'
                                            : 'text-surface-400 group-hover:text-surface-700 dark:text-surface-500 dark:group-hover:text-surface-200'
                                    "
                                />
                                <span class="truncate">{{ item.label }}</span>
                            </div>

                            <!-- Count Indicator (Square-corner, non-pill) -->
                            <div
                                v-if="
                                    item.badge !== undefined &&
                                    item.badge !== null &&
                                    item.badge > 0
                                "
                                class="flex items-center"
                            >
                                <span
                                    class="min-w-[20px] rounded-md px-1.5 py-0.5 text-center font-mono text-[10px] font-bold tabular-nums transition-colors"
                                    :class="
                                        isActive(item.href)
                                            ? 'bg-[#35836C] text-white dark:bg-[#47A389] dark:text-[#071A14]'
                                            : item.href === '/notifications'
                                              ? 'border border-[#FFC107]/45 bg-[#FFF8DF] text-[#7A5400] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]'
                                              : 'border border-surface-200/80 bg-surface-50 text-surface-600 dark:border-surface-800 dark:bg-surface-900 dark:text-surface-400'
                                    "
                                >
                                    {{ item.badge }}
                                </span>
                            </div>
                        </Link>
                    </template>
                </div>
            </nav>
        </div>

        <!-- Bottom: User Profile Card Footer -->
        <div
            class="mt-2 shrink-0 border-t border-surface-200/80 pt-3 dark:border-surface-800/80"
        >
            <div
                v-if="user"
                class="flex items-center justify-between gap-2 rounded-xl border border-surface-200/80 bg-surface-50/80 p-2 transition-colors hover:border-[#47A389]/40 dark:border-surface-800/90 dark:bg-[#11161C] dark:hover:border-[#47A389]/40"
            >
                <Link
                    href="/settings"
                    class="flex min-w-0 flex-1 items-center gap-2.5"
                >
                    <div class="relative shrink-0">
                        <img
                            v-if="user.avatar"
                            :src="user.avatar"
                            :alt="user.name"
                            class="h-8 w-8 rounded-lg object-cover ring-1 ring-surface-200 dark:ring-surface-700"
                        />
                        <div
                            v-else
                            class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#35836C] font-mono text-[11px] font-bold text-white dark:bg-[#47A389] dark:text-[#071A14]"
                        >
                            {{
                                user.initials ||
                                user.name.slice(0, 2).toUpperCase()
                            }}
                        </div>
                        <span
                            class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-[#47A389] ring-2 ring-white dark:ring-[#11161C]"
                            title="Online"
                        />
                    </div>
                    <div class="flex min-w-0 flex-col leading-tight">
                        <span
                            class="truncate text-xs font-semibold text-surface-900 dark:text-surface-100"
                        >
                            {{ user.name }}
                        </span>
                        <span
                            class="mt-0.5 truncate text-[10px] font-medium text-surface-500 capitalize dark:text-surface-400"
                        >
                            {{
                                (user.roles?.[0] || 'Developer').replace(
                                    /_/g,
                                    ' ',
                                )
                            }}
                        </span>
                    </div>
                </Link>

                <button
                    type="button"
                    class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-surface-400 transition hover:bg-[#FFF8DF] hover:text-[#8A5D00] dark:hover:bg-[#FFC107]/15 dark:hover:text-[#FFD54F]"
                    title="Keluar"
                    aria-label="Keluar"
                    @click="handleLogout"
                >
                    <LogOut class="h-3.5 w-3.5 stroke-[2]" />
                </button>
            </div>
        </div>

        <!-- Modal info -->
        <div
            v-if="comingSoonModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-surface-900/50 p-4 backdrop-blur-xs"
            @click.self="closeComingSoon"
        >
            <div
                class="w-full max-w-sm rounded-xl border border-surface-200/90 bg-white p-5 text-surface-900 shadow-floating dark:border-surface-800 dark:bg-[#11161C] dark:text-white"
            >
                <div class="flex items-center justify-between pb-3">
                    <div class="flex items-center gap-2">
                        <span
                            class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#EAF6F2] text-[#2A6A58] dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            <Sparkles class="h-4 w-4" />
                        </span>
                        <h3 class="text-sm font-bold">
                            {{ comingSoonModal.title }}
                        </h3>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-surface-400 hover:bg-surface-100 dark:hover:bg-surface-800"
                        @click="closeComingSoon"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
                <p
                    class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
                >
                    {{ comingSoonModal.desc }}
                </p>
            </div>
        </div>
    </aside>
</template>
