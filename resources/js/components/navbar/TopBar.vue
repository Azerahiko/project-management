<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { usePage, Link, router } from '@inertiajs/vue3';
import UserDropdown from './UserDropdown.vue';
import NotificationDropdown from './NotificationDropdown.vue';
import { getIcon } from '@/components/sidebar/icons';
import { useTheme } from '@/composables/useTheme';
import { useToast } from '@/composables/useToast';
import { Plus, Search, Moon, Sun, Menu } from '@lucide/vue';
import tasks from '@/routes/tasks';
import penugasan from '@/routes/penugasan';
import type { User } from '@/types';

interface Props {
    sidebarOpen: boolean;
}

interface Emits {
    'toggle-sidebar': [];
}

defineProps<Props>();
defineEmits<Emits>();

const page = usePage();
const user = computed(() => page.props.auth?.user as User | null);
const { nextTheme, toggleTheme } = useTheme();

const searchQuery = ref('');
const searchInputRef = ref<HTMLInputElement | null>(null);

const currentPath = computed(() => {
    const raw = page.url || '';
    return raw.split('?')[0].split('#')[0];
});

const pageMeta = computed(() => {
    const p = currentPath.value;
    if (p === '/dashboard' || p === '/')
        return { title: 'Dashboard', icon: 'LayoutDashboard' };
    if (p.startsWith('/penugasan'))
        return { title: 'Penugasan', icon: 'ListChecks' };
    if (p.startsWith('/tasks'))
        return { title: 'Tugas Saya', icon: 'CheckSquare' };
    if (p.startsWith('/projects'))
        return { title: 'Proyek Tim', icon: 'FolderKanban' };
    if (p.startsWith('/calendar'))
        return { title: 'Jadwal & Kalender', icon: 'Calendar' };
    if (p.startsWith('/timeline'))
        return { title: 'Timeline & Roadmap', icon: 'TrendingUp' };
    if (p.startsWith('/documents'))
        return { title: 'Berkas Dokumen', icon: 'FileText' };
    if (p.startsWith('/reports'))
        return { title: 'Laporan & KPI', icon: 'BarChart3' };
    if (p.startsWith('/activity-log'))
        return { title: 'Log Aktivitas', icon: 'Activity' };
    if (p.startsWith('/notifications'))
        return { title: 'Notifikasi', icon: 'Bell' };
    if (p.startsWith('/announcements'))
        return { title: 'Pengumuman Tim', icon: 'Radio' };
    if (p.startsWith('/roles'))
        return { title: 'Role & Permissions', icon: 'Shield' };
    if (p.startsWith('/teams') || p.startsWith('/users'))
        return { title: 'Anggota Tim', icon: 'Users' };
    if (p.startsWith('/chat'))
        return { title: 'Global Chat', icon: 'MessageSquare' };
    if (p.startsWith('/settings'))
        return { title: 'Pengaturan Akun', icon: 'Settings' };
    return { title: 'Ruang Kerja', icon: 'Compass' };
});

const pageTitle = computed(() => pageMeta.value.title);
const pageIcon = computed(() => pageMeta.value.icon);

const toast = useToast();

const canCreateTask = computed(() => {
    const roles = user.value?.roles ?? [];
    const perms = user.value?.permissions ?? [];
    return (
        roles.some((r: string) =>
            ['administrator', 'project_manager'].includes(r),
        ) || perms.includes('tasks.create')
    );
});

function handleSearchSubmit(): void {
    if (!searchQuery.value.trim()) return;
    router.visit(
        tasks.index.url({ query: { search: searchQuery.value.trim() } }),
    );
}

function handleGlobalKeydown(e: KeyboardEvent): void {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        searchInputRef.value?.focus();
        searchInputRef.value?.select();
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
});
</script>

<template>
    <header
        class="sticky top-0 z-30 flex h-14 w-full items-center justify-between gap-3 border-b border-surface-200/90 bg-white/95 px-4 backdrop-blur-md transition-colors sm:px-6 lg:px-8 dark:border-surface-800/90 dark:bg-[#0D1117]/92"
    >
        <!-- Subtle Dual-Tone Brand Crown (#47A389 + #FFC107) -->
        <div
            class="pointer-events-none absolute inset-x-0 top-0 flex h-[2px]"
            aria-hidden="true"
        >
            <span class="h-full flex-1 bg-[#47A389]" />
            <span class="h-full w-24 bg-[#FFC107] sm:w-36" />
        </div>

        <!-- Left: Mobile Toggle & Context-Aware Page Badge -->
        <div class="flex min-w-0 items-center gap-2.5">
            <button
                type="button"
                class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-surface-50 text-surface-600 transition hover:border-[#47A389]/50 hover:bg-[#EAF6F2]/60 hover:text-[#226B56] active:scale-95 lg:hidden dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-300 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                aria-label="Buka menu"
                @click="$emit('toggle-sidebar')"
            >
                <Menu class="h-4 w-4" />
            </button>

            <nav
                class="flex min-w-0 items-center gap-2.5"
                aria-label="Breadcrumb"
            >
                <span
                    class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-[#EAF6F2] text-[#2A6A58] ring-1 ring-[#47A389]/20 dark:bg-[#47A389]/16 dark:text-[#7AD4BA] dark:ring-[#47A389]/25"
                >
                    <component :is="getIcon(pageIcon)" class="h-3.5 w-3.5" />
                </span>

                <div class="flex min-w-0 items-center gap-1.5 text-xs">
                    <Link
                        href="/dashboard"
                        class="hidden shrink-0 font-medium text-surface-400 transition-colors hover:text-[#2A6A58] xl:inline dark:text-surface-500 dark:hover:text-[#7AD4BA]"
                    >
                        {{ page.props.app.shortName || page.props.app.name }}
                    </Link>
                    <span
                        class="hidden text-surface-300 xl:inline dark:text-surface-700"
                    >
                        /
                    </span>
                    <span
                        class="truncate text-[13px] font-bold tracking-tight text-surface-950 dark:text-surface-50"
                    >
                        {{ pageTitle }}
                    </span>
                </div>
            </nav>
        </div>

        <!-- Center: Command Search Bar -->
        <div class="hidden max-w-md flex-1 justify-center px-2 md:flex">
            <form
                @submit.prevent="handleSearchSubmit"
                class="group relative flex h-8.5 w-full items-center rounded-lg border border-surface-200/90 bg-surface-50/90 pr-2 pl-2.5 shadow-2xs transition-all focus-within:border-[#47A389] focus-within:bg-white focus-within:ring-2 focus-within:ring-[#47A389]/15 hover:border-[#47A389]/45 dark:border-surface-800 dark:bg-[#11161C] dark:focus-within:border-[#47A389] dark:focus-within:bg-[#131A22] dark:hover:border-[#47A389]/40"
            >
                <Search
                    class="h-3.5 w-3.5 shrink-0 text-surface-400 transition-colors group-focus-within:text-[#35836C] dark:group-focus-within:text-[#7AD4BA]"
                />

                <input
                    ref="searchInputRef"
                    v-model="searchQuery"
                    type="search"
                    placeholder="Cari tugas, proyek, aktivitas..."
                    class="h-full min-w-0 flex-1 bg-transparent px-2.5 text-xs text-surface-900 placeholder-surface-400 focus:outline-hidden dark:text-surface-100 dark:placeholder-surface-500"
                />

                <kbd
                    class="hidden shrink-0 rounded border border-surface-200/90 bg-white px-1.5 py-0.5 font-mono text-[10px] font-semibold text-surface-400 lg:inline-block dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
                >
                    ⌘K
                </kbd>
            </form>
        </div>

        <!-- Right: Brand CTA + Grouped Utility Dock + Profile Control -->
        <div class="flex shrink-0 items-center gap-2 sm:gap-2.5">
            <!-- Primary Action Button -->
            <Link
                v-if="canCreateTask"
                :href="penugasan.create.url()"
                class="inline-flex h-8.5 items-center gap-1.5 rounded-lg bg-[#35836C] px-3 text-xs font-semibold text-white shadow-xs transition-all hover:bg-[#2A6A58] active:scale-97 dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
            >
                <Plus class="h-3.5 w-3.5 stroke-[2.5]" />
                <span class="hidden sm:inline">Penugasan Baru</span>
            </Link>

            <!-- Grouped Utility Dock (Theme + Notifications) -->
            <div
                class="flex items-center gap-0.5 rounded-lg border border-surface-200/90 bg-surface-50/90 p-0.5 dark:border-surface-800 dark:bg-[#11161C]"
            >
                <button
                    type="button"
                    class="grid h-7.5 w-7.5 place-items-center rounded-md text-surface-500 transition-colors hover:bg-white hover:text-[#2A6A58] hover:shadow-2xs dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-[#FFD54F]"
                    :title="nextTheme === 'dark' ? 'Mode Gelap' : 'Mode Terang'"
                    :aria-label="
                        nextTheme === 'dark' ? 'Mode Gelap' : 'Mode Terang'
                    "
                    @click="toggleTheme"
                >
                    <Moon v-if="nextTheme === 'dark'" class="h-3.5 w-3.5" />
                    <Sun
                        v-else
                        class="h-3.5 w-3.5 text-[#D99B00] dark:text-[#FFD54F]"
                    />
                </button>

                <NotificationDropdown v-if="user" :user="user" />
            </div>

            <!-- User Profile Capsule -->
            <UserDropdown v-if="user" :user="user" />
        </div>
    </header>
</template>
