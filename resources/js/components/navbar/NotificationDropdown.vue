<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { notifications as notificationsRoute } from '@/routes';
import { getIcon } from '@/components/sidebar/icons';
import { gsap } from 'gsap';
import { prefersReducedMotion } from '@/lib/motion';
import { useNotifications } from '@/composables/useNotifications';
import { useToast } from '@/composables/useToast';
import {
    formatNotificationTime,
    getNotificationPresentation,
} from '@/lib/notifications';
import { ArrowRight, Bell, CheckCheck, Settings } from '@lucide/vue';
import type { Notification } from '@/types';

interface Props {
    user: {
        id: number;
        name: string;
    };
}

defineProps<Props>();

const {
    notifications,
    loading,
    unreadCount,
    permissionStatus,
    markAsRead,
    markAllAsRead,
    fetchNotifications,
    requestNotificationPermission,
} = useNotifications();
const { success, error: toastError } = useToast();

const open = ref(false);
const activeTab = ref<'all' | 'unread'>('all');
const markingAll = ref(false);
const root = ref<HTMLElement | null>(null);
const content = ref<HTMLElement | null>(null);
let dropdownCtx: gsap.Context | null = null;

const visibleNotifications = computed<Notification[]>(() => {
    const list =
        activeTab.value === 'unread'
            ? notifications.value.filter((item) => !item.read_at)
            : notifications.value;
    return list.slice(0, 6);
});

function toggle(): void {
    open.value = !open.value;
    if (open.value) {
        void fetchNotifications(1);
    }
}

function close(): void {
    open.value = false;
}

function goToNotifications(): void {
    close();
    router.visit(notificationsRoute.url());
}

function onDocumentClick(event: MouseEvent): void {
    if (
        open.value &&
        root.value &&
        !root.value.contains(event.target as Node)
    ) {
        close();
    }
}

function onEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close();
    }
}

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

    close();

    if (notification.data.url) {
        router.visit(notification.data.url);
    }
}

async function handleMarkAllRead(event: Event): Promise<void> {
    event.stopPropagation();

    if (markingAll.value || unreadCount.value === 0) {
        return;
    }

    markingAll.value = true;

    try {
        await markAllAsRead();
        success('Semua notifikasi ditandai telah dibaca');
    } catch {
        toastError(
            'Gagal menandai semua notifikasi',
            'Terjadi kesalahan saat memperbarui status baca.',
        );
    } finally {
        markingAll.value = false;
    }
}

async function handleEnablePermission(): Promise<void> {
    const status = await requestNotificationPermission();
    if (status === 'granted') {
        success('Notifikasi browser diaktifkan');
    }
}

function tileToneClass(
    tone: 'teal' | 'gold' | 'neutral',
    isUnread: boolean,
): string {
    if (!isUnread) {
        return 'border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700/80 dark:bg-surface-800/80 dark:text-surface-400';
    }
    if (tone === 'gold') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]';
    }
    if (tone === 'neutral') {
        return 'border-surface-300 bg-surface-100 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200';
    }
    return 'border-[#47A389]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]';
}

function animateOpen(isOpen: boolean): void {
    dropdownCtx?.revert();

    if (!content.value || !isOpen || prefersReducedMotion()) return;

    dropdownCtx = gsap.context(() => {
        gsap.fromTo(
            content.value!,
            { opacity: 0, y: -6 },
            {
                opacity: 1,
                y: 0,
                duration: 0.18,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
            },
        );
    });
}

watch(open, animateOpen, { flush: 'post' });

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onEscape);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onEscape);
    dropdownCtx?.revert();
});
</script>

<template>
    <div ref="root" class="relative">
        <!-- Bell Trigger Button -->
        <button
            type="button"
            :aria-expanded="open"
            aria-label="Notifikasi"
            class="relative grid h-7.5 w-7.5 place-items-center rounded-md text-surface-500 transition-colors hover:bg-white hover:text-[#2A6A58] hover:shadow-2xs dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
            @click.stop="toggle"
        >
            <Bell class="h-3.5 w-3.5" aria-hidden="true" />
            <span
                v-if="unreadCount > 0"
                class="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded bg-[#FFC107] px-1 font-mono text-[9px] font-bold text-[#1D1705] tabular-nums ring-2 ring-white dark:ring-[#11161C]"
            >
                {{ unreadCount > 9 ? '9+' : unreadCount }}
            </span>
        </button>

        <!-- Elevated Notification Popover -->
        <div
            v-show="open"
            ref="content"
            class="absolute right-0 z-50 mt-2 w-[360px] max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-floating dark:border-surface-800 dark:bg-[#141A23]"
            role="dialog"
            aria-label="Daftar notifikasi terbaru"
        >
            <!-- Top Header -->
            <div
                class="flex items-center justify-between gap-2 border-b border-surface-100 px-4 py-3 dark:border-surface-800"
            >
                <div class="flex items-center gap-2">
                    <h3
                        class="text-[13.5px] font-bold tracking-tight text-surface-950 dark:text-surface-50"
                    >
                        Notifikasi
                    </h3>
                    <span
                        v-if="unreadCount > 0"
                        class="rounded-md bg-[#FFF8DF] px-1.5 py-0.5 font-mono text-[10px] font-bold text-[#8A5D00] tabular-nums dark:bg-[#FFC107]/16 dark:text-[#FFD54F]"
                    >
                        {{ unreadCount }} baru
                    </span>
                </div>

                <button
                    v-if="unreadCount > 0"
                    type="button"
                    :disabled="markingAll"
                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-semibold text-[#2A6A58] transition hover:bg-[#EAF6F2] disabled:opacity-50 dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                    @click="handleMarkAllRead"
                >
                    <CheckCheck class="h-3 w-3" aria-hidden="true" />
                    <span>{{
                        markingAll ? 'Memproses...' : 'Tandai semua'
                    }}</span>
                </button>
            </div>

            <!-- Compact Filter Strip -->
            <div
                class="flex items-center justify-between border-b border-surface-100 bg-[#F8FAFC] px-3 py-1.5 dark:border-surface-800 dark:bg-[#0F141C]"
            >
                <div
                    class="inline-flex items-center gap-1"
                    role="tablist"
                    aria-label="Filter cepat notifikasi"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'all'"
                        class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition-colors"
                        :class="
                            activeTab === 'all'
                                ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/90 dark:bg-[#1B2330] dark:text-white dark:ring-surface-700'
                                : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                        "
                        @click="activeTab = 'all'"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'unread'"
                        class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition-colors"
                        :class="
                            activeTab === 'unread'
                                ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/90 dark:bg-[#1B2330] dark:text-white dark:ring-surface-700'
                                : 'text-surface-500 hover:text-surface-900 dark:text-surface-400 dark:hover:text-surface-100'
                        "
                        @click="activeTab = 'unread'"
                    >
                        Belum Dibaca
                    </button>
                </div>

                <Link
                    href="/settings"
                    class="grid h-6.5 w-6.5 place-items-center rounded-md text-surface-400 transition hover:bg-white hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                    title="Preferensi notifikasi"
                    aria-label="Preferensi notifikasi"
                    @click="close"
                >
                    <Settings class="h-3.5 w-3.5" />
                </Link>
            </div>

            <!-- Browser Permission Banner -->
            <div
                v-if="permissionStatus === 'default'"
                class="flex items-center justify-between gap-2 border-b border-[#47A389]/20 bg-[#EAF6F2]/75 px-3.5 py-2 text-[11.5px] text-[#184B3D] dark:border-[#47A389]/20 dark:bg-[#47A389]/12 dark:text-[#86D9C0]"
            >
                <span class="flex items-center gap-1.5 font-medium">
                    <Bell class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>Aktifkan notifikasi browser</span>
                </span>
                <button
                    type="button"
                    class="shrink-0 rounded-md bg-[#35836C] px-2.5 py-1 text-[10.5px] font-semibold text-white transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14]"
                    @click="handleEnablePermission"
                >
                    Izinkan
                </button>
            </div>

            <!-- Scrollable List -->
            <div class="max-h-96 overflow-y-auto">
                <div
                    v-if="notifications.length === 0 && loading"
                    class="space-y-3 p-4"
                >
                    <div
                        v-for="i in 3"
                        :key="i"
                        class="flex items-start gap-2.5"
                    >
                        <div
                            class="h-8 w-8 shrink-0 animate-pulse rounded-lg bg-surface-100 dark:bg-surface-800"
                        />
                        <div class="flex-1 space-y-1.5">
                            <div
                                class="h-3.5 w-4/5 animate-pulse rounded bg-surface-200/80 dark:bg-surface-800"
                            />
                            <div
                                class="h-2.5 w-1/2 animate-pulse rounded bg-surface-100 dark:bg-surface-800"
                            />
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="visibleNotifications.length === 0"
                    class="flex flex-col items-center justify-center px-6 py-10 text-center"
                >
                    <span
                        class="grid h-10 w-10 place-items-center rounded-xl border border-[#47A389]/25 bg-[#EAF6F2] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                    >
                        <CheckCheck class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <p
                        class="mt-3 text-xs font-semibold text-surface-800 dark:text-surface-200"
                    >
                        {{
                            activeTab === 'unread'
                                ? 'Semua notifikasi sudah dibaca'
                                : 'Belum ada notifikasi'
                        }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-surface-500">
                        Pembaruan tugas dan proyek akan tampil di sini.
                    </p>
                </div>

                <div
                    v-else
                    class="divide-y divide-surface-100 dark:divide-surface-800/80"
                >
                    <button
                        v-for="notification in visibleNotifications"
                        :key="notification.id"
                        type="button"
                        class="group relative flex w-full items-start gap-3 px-4 py-3 text-left transition-colors"
                        :class="
                            !notification.read_at
                                ? 'bg-[#F5FBF9]/80 hover:bg-[#EAF6F2]/80 dark:bg-[#47A389]/[0.07] dark:hover:bg-[#47A389]/[0.13]'
                                : 'hover:bg-[#F8FAFC] dark:hover:bg-[#19212E]'
                        "
                        @click="handleNotificationClick(notification)"
                    >
                        <!-- 3px Emerald Unread Rail -->
                        <span
                            v-if="!notification.read_at"
                            class="absolute inset-y-0 left-0 w-[3px] bg-[#47A389]"
                            aria-hidden="true"
                        />

                        <span
                            class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-lg border"
                            :class="
                                tileToneClass(
                                    getNotificationPresentation(notification)
                                        .tone,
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
                                class="h-3.5 w-3.5"
                            />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p
                                class="line-clamp-2 text-xs leading-snug"
                                :class="
                                    !notification.read_at
                                        ? 'font-semibold text-surface-950 dark:text-white'
                                        : 'font-medium text-surface-700 dark:text-surface-300'
                                "
                            >
                                {{
                                    getNotificationPresentation(notification)
                                        .title
                                }}
                            </p>

                            <p
                                v-if="
                                    getNotificationPresentation(notification)
                                        .statusTransition
                                "
                                class="mt-1 inline-flex items-center gap-1 font-mono text-[10.5px] font-semibold text-[#1D5E4C] dark:text-[#7AD4BA]"
                            >
                                <span>{{
                                    getNotificationPresentation(notification)
                                        .statusTransition?.from
                                }}</span>
                                <span aria-hidden="true">→</span>
                                <span>{{
                                    getNotificationPresentation(notification)
                                        .statusTransition?.to
                                }}</span>
                            </p>

                            <p
                                v-else-if="
                                    getNotificationPresentation(notification)
                                        .quote
                                "
                                class="mt-1 line-clamp-1 text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                “{{
                                    getNotificationPresentation(notification)
                                        .quote
                                }}”
                            </p>

                            <p
                                v-else
                                class="mt-0.5 line-clamp-1 text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                {{
                                    getNotificationPresentation(notification)
                                        .description
                                }}
                            </p>

                            <p
                                class="mt-1 font-mono text-[10px] text-surface-400 tabular-nums dark:text-surface-500"
                            >
                                {{
                                    formatNotificationTime(
                                        notification.created_at,
                                    )
                                }}
                            </p>
                        </div>

                        <span
                            v-if="!notification.read_at"
                            class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#47A389]"
                            title="Belum dibaca"
                        />
                    </button>
                </div>
            </div>

            <!-- Footer CTA -->
            <div
                class="border-t border-surface-100 bg-[#F8FAFC] p-1.5 dark:border-surface-800 dark:bg-[#0F141C]"
            >
                <button
                    type="button"
                    class="flex w-full items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-semibold text-[#1D5E4C] transition hover:bg-[#EAF6F2] dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/15"
                    @click.prevent="goToNotifications"
                >
                    <span>Lihat semua notifikasi</span>
                    <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>
