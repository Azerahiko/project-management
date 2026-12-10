<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Dropdown from '@/components/ui/Dropdown.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import Input from '@/components/ui/Input.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import { useToast } from '@/composables/useToast';
import announcements from '@/routes/announcements';
import {
    ArrowRight,
    CalendarDays,
    Clock,
    Copy,
    Eye,
    Inbox,
    Megaphone,
    MoreHorizontal,
    Pin,
    PinOff,
    Plus,
    Search,
    Trash2,
    UsersRound,
    X,
} from '@lucide/vue';

defineOptions({
    layout: AppLayout,
});

interface AnnouncementAuthor {
    id: number;
    name: string;
    avatar: string | null;
    initials: string;
}

interface AnnouncementItem {
    id: number;
    title: string;
    body: string;
    is_pinned: boolean;
    published_at: string;
    author: AnnouncementAuthor;
}

interface AnnouncementSummary {
    total: number;
    pinned: number;
    recent: number;
    this_month: number;
    contributors: number;
}

const page = usePage();
const { success, error: toastError } = useToast();

const announcementsPayload = computed(
    () => (page.props.announcements as any) ?? {},
);
const filters = computed(
    () =>
        (page.props.filters as
            | { search?: string; filter?: string }
            | undefined) ?? {},
);

const canManage = computed(() => Boolean(page.props.can_manage));

const announcementList = computed<AnnouncementItem[]>(() => {
    const raw = announcementsPayload.value;
    if (Array.isArray(raw.data)) return raw.data;
    if (Array.isArray(raw)) return raw;
    return [];
});

const meta = computed(() => {
    const raw = announcementsPayload.value;
    return {
        current_page: Number(raw.meta?.current_page ?? raw.current_page ?? 1),
        last_page: Number(raw.meta?.last_page ?? raw.last_page ?? 1),
        from: raw.meta?.from ?? raw.from ?? null,
        to: raw.meta?.to ?? raw.to ?? null,
        total: Number(
            raw.meta?.total ?? raw.total ?? announcementList.value.length,
        ),
    };
});

const summary = computed<AnnouncementSummary>(() => {
    const raw = page.props.summary as Partial<AnnouncementSummary> | undefined;

    return {
        total: Number(raw?.total ?? meta.value.total),
        pinned: Number(raw?.pinned ?? 0),
        recent: Number(raw?.recent ?? 0),
        this_month: Number(raw?.this_month ?? 0),
        contributors: Number(raw?.contributors ?? 0),
    };
});

const searchQuery = ref(filters.value.search ?? '');
const activeFilter = ref(filters.value.filter ?? 'all');

const filterOptions = computed<FilterTabItem[]>(() => [
    {
        value: 'all',
        label: 'Semua',
        icon: Inbox,
        count: summary.value.total,
    },
    {
        value: 'pinned',
        label: 'Disematkan',
        icon: Pin,
        count: summary.value.pinned,
        tone: 'gold',
    },
    {
        value: 'recent',
        label: '7 Hari',
        icon: Clock,
        count: summary.value.recent,
    },
    {
        value: 'month',
        label: 'Bulan Ini',
        icon: CalendarDays,
        count: summary.value.this_month,
    },
]);

const activeFilterLabel = computed(
    () =>
        filterOptions.value.find(
            (option) => option.value === activeFilter.value,
        )?.label ?? 'Semua',
);

const highlights = computed(() => [
    {
        label: 'Total Pengumuman',
        value: summary.value.total,
        icon: Megaphone,
        iconClass:
            'border border-[#47A389]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    },
    {
        label: 'Disematkan',
        value: summary.value.pinned,
        icon: Pin,
        iconClass:
            'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    },
    {
        label: '7 Hari Terakhir',
        value: summary.value.recent,
        icon: Clock,
        iconClass:
            'border border-[#2A6A58]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    },
    {
        label: 'Kontributor',
        value: summary.value.contributors,
        icon: UsersRound,
        iconClass:
            'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    },
]);

const hasActiveFilters = computed(
    () => searchQuery.value.trim() !== '' || activeFilter.value !== 'all',
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(searchQuery, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        visitAnnouncements(1);
    }, 350);
});

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
});

function visitAnnouncements(pageNumber = 1): void {
    router.get(
        announcements.index.url({
            query: {
                search: searchQuery.value.trim() || undefined,
                filter:
                    activeFilter.value !== 'all'
                        ? activeFilter.value
                        : undefined,
                page: pageNumber > 1 ? pageNumber : undefined,
            },
        }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['announcements', 'filters', 'summary'],
        },
    );
}

function setFilter(value: string): void {
    activeFilter.value = value;
    visitAnnouncements(1);
}

function resetFilters(): void {
    searchQuery.value = '';
    activeFilter.value = 'all';
    visitAnnouncements(1);
}

function changePage(pageNumber: number): void {
    visitAnnouncements(pageNumber);
}

const createOpen = ref(false);
const deleteTarget = ref<AnnouncementItem | null>(null);
const deleting = ref(false);
const detailId = ref<number | null>(null);

const detailAnnouncement = computed(
    () =>
        announcementList.value.find(
            (announcement) => announcement.id === detailId.value,
        ) ?? null,
);

const form = useForm({
    title: '',
    body: '',
    is_pinned: false,
});

function openCreate(): void {
    form.reset();
    form.clearErrors();
    createOpen.value = true;
}

function closeCreate(): void {
    if (form.processing) return;
    createOpen.value = false;
}

function submitAnnouncement(): void {
    form.post(announcements.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            form.reset();
            success(
                'Pengumuman dibuat',
                'Pengumuman berhasil dibagikan ke tim.',
            );
        },
        onError: () => {
            toastError(
                'Gagal membuat pengumuman',
                'Periksa kembali judul dan isi pengumuman.',
            );
        },
    });
}

function openDetail(announcement: AnnouncementItem): void {
    detailId.value = announcement.id;
}

function closeDetail(): void {
    detailId.value = null;
}

function askDelete(announcement: AnnouncementItem): void {
    detailId.value = null;
    deleteTarget.value = announcement;
}

function closeDelete(): void {
    if (deleting.value) return;
    deleteTarget.value = null;
}

function deleteAnnouncement(): void {
    if (!deleteTarget.value) return;

    deleting.value = true;

    router.delete(announcements.destroy.url(deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            success('Pengumuman dihapus');
            deleteTarget.value = null;
            detailId.value = null;
        },
        onError: () => {
            toastError('Gagal menghapus pengumuman');
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}

function togglePin(announcement: AnnouncementItem): void {
    router.patch(
        announcements.pin.url(announcement.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                success(
                    announcement.is_pinned
                        ? 'Sematan dilepas'
                        : 'Pengumuman disematkan',
                );
            },
            onError: () => {
                toastError('Gagal mengubah sematan');
            },
        },
    );
}

async function copyAnnouncementLink(
    announcement: AnnouncementItem,
): Promise<void> {
    const url = `${window.location.origin}${announcements.index.url()}#pengumuman-${announcement.id}`;

    try {
        await navigator.clipboard.writeText(url);
        success('Tautan disalin', 'Tautan pengumuman siap dibagikan ke tim.');
    } catch {
        toastError(
            'Gagal menyalin tautan',
            'Salin tautan langsung dari bilah alamat browser.',
        );
    }
}

function formatDate(value: string, long = false): string {
    return new Date(value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: long ? 'long' : 'short',
        year: 'numeric',
    });
}

function relativeTime(value: string): string {
    const date = new Date(value);
    const seconds = Math.max(
        0,
        Math.floor((Date.now() - date.getTime()) / 1000),
    );

    if (seconds < 60) return 'Baru saja';
    if (seconds < 3600) return `${Math.floor(seconds / 60)} menit lalu`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)} jam lalu`;
    if (seconds < 604800) return `${Math.floor(seconds / 86400)} hari lalu`;

    return formatDate(value);
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">
        <!-- 1. Branded Page Header (Illustration preserved 100%) -->
        <PageHeader
            banner="announce"
            eyebrow="INFORMASI TIM"
            title="Pengumuman Tim"
            description="Kabar penting, pengingat sprint, dan keputusan tim dalam satu direktori yang rapi dan mudah dipindai."
            :icon="Megaphone"
        >
            <template v-if="canManage" #actions>
                <button
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#35836C] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#2A6A58] active:scale-[0.98] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    @click="openCreate"
                >
                    <Plus class="h-3.5 w-3.5 stroke-[2.5]" aria-hidden="true" />
                    <span>Buat Pengumuman</span>
                </button>
            </template>
        </PageHeader>

        <!-- 2. Aligned 4-Metric Strip -->
        <section
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-surface-200/90 bg-surface-200/75 shadow-card sm:grid-cols-4 dark:border-surface-800 dark:bg-surface-800"
            aria-label="Ringkasan pengumuman"
        >
            <div
                v-for="item in highlights"
                :key="item.label"
                class="flex flex-col justify-between bg-white px-3.5 py-3 sm:px-5 sm:py-3.5 dark:bg-[#11161C]"
            >
                <p
                    class="text-[10px] leading-tight font-bold tracking-[0.07em] text-surface-500 uppercase sm:text-[10.5px] sm:tracking-[0.09em] dark:text-surface-400"
                >
                    {{ item.label }}
                </p>
                <div class="mt-2 flex items-end justify-between gap-2">
                    <p
                        class="font-mono text-2xl leading-none font-bold text-surface-950 tabular-nums dark:text-surface-50"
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
            </div>
        </section>

        <!-- 3. Single-Row Unified Filter + Search Toolbar -->
        <section
            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-white p-3.5 shadow-card lg:flex-row lg:items-center lg:justify-between dark:border-surface-800 dark:bg-[#11161C]"
        >
            <FilterTabs
                :model-value="activeFilter"
                :items="filterOptions"
                aria-label="Filter pengumuman"
                @change="setFilter"
            />

            <div class="relative w-full lg:max-w-sm">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-surface-400"
                    aria-hidden="true"
                />
                <input
                    v-model="searchQuery"
                    type="search"
                    placeholder="Cari judul, penulis, atau isi..."
                    aria-label="Cari pengumuman"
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
        </section>

        <!-- Active Filter & Result Meta Strip -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 px-0.5 text-xs"
        >
            <p class="font-medium text-surface-500 dark:text-surface-400">
                <template v-if="meta.total > 0">
                    Menampilkan
                    <span
                        class="font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                    >
                        {{ meta.from ?? 0 }}–{{ meta.to ?? 0 }}
                    </span>
                    dari
                    <span
                        class="font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                    >
                        {{ meta.total }}
                    </span>
                    pengumuman
                </template>
                <template v-else>Tidak ada pengumuman yang cocok</template>
            </p>

            <div
                v-if="hasActiveFilters"
                class="flex flex-wrap items-center gap-1.5"
            >
                <span
                    v-if="activeFilter !== 'all'"
                    class="inline-flex items-center gap-1 rounded-md border border-[#47A389]/35 bg-[#EAF6F2] px-2 py-0.5 text-[11px] font-semibold text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                >
                    {{ activeFilterLabel }}
                    <button
                        type="button"
                        class="rounded p-0.5 hover:bg-[#47A389]/15"
                        aria-label="Hapus filter"
                        @click="setFilter('all')"
                    >
                        <X class="h-2.5 w-2.5" />
                    </button>
                </span>

                <span
                    v-if="searchQuery.trim()"
                    class="inline-flex items-center gap-1 rounded-md border border-surface-200/90 bg-surface-100 px-2 py-0.5 text-[11px] font-semibold text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                >
                    “{{ searchQuery.trim() }}”
                    <button
                        type="button"
                        class="rounded p-0.5 hover:bg-surface-200 dark:hover:bg-surface-700"
                        aria-label="Hapus pencarian"
                        @click="searchQuery = ''"
                    >
                        <X class="h-2.5 w-2.5" />
                    </button>
                </span>

                <button
                    type="button"
                    class="ml-1 text-[11px] font-semibold text-[#2A6A58] hover:underline dark:text-[#7AD4BA]"
                    @click="resetFilters"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- 4. Aligned Equal-Height Announcement Grid -->
        <div
            v-if="announcementList.length > 0"
            class="grid items-stretch gap-4 md:grid-cols-2"
        >
            <article
                v-for="announcement in announcementList"
                :id="`pengumuman-${announcement.id}`"
                :key="announcement.id"
                role="button"
                tabindex="0"
                :aria-label="`Baca pengumuman: ${announcement.title}`"
                class="group relative flex cursor-pointer flex-col overflow-hidden rounded-xl border bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:shadow-panel focus-visible:ring-2 focus-visible:ring-[#47A389]/45 focus-visible:outline-hidden dark:bg-[#11161C]"
                :class="
                    announcement.is_pinned
                        ? 'border-[#FFC107]/50 hover:border-[#FFC107]/80 dark:border-[#FFC107]/35 dark:hover:border-[#FFC107]/55'
                        : 'border-surface-200/90 hover:border-[#47A389]/45 dark:border-surface-800 dark:hover:border-[#47A389]/45'
                "
                @click="openDetail(announcement)"
                @keydown.enter="openDetail(announcement)"
                @keydown.space.prevent="openDetail(announcement)"
            >
                <!-- Signature 3px Gold Left Accent Bar for Pinned Items -->
                <span
                    v-if="announcement.is_pinned"
                    class="absolute inset-y-0 left-0 w-[3px] bg-[#FFC107]"
                    aria-hidden="true"
                />

                <!-- Top Meta & Actions -->
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <span
                            v-if="announcement.is_pinned"
                            class="inline-flex items-center gap-1 rounded-md border border-[#FFC107]/45 bg-[#FFF8DF] px-2 py-0.5 text-[10px] font-bold tracking-wide text-[#8A5D00] uppercase dark:border-[#FFC107]/35 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]"
                        >
                            <Pin class="h-3 w-3" aria-hidden="true" />
                            Disematkan
                        </span>
                        <span
                            class="inline-flex items-center gap-1 font-mono text-[11px] font-medium text-surface-500 tabular-nums dark:text-surface-400"
                        >
                            <Clock class="h-3 w-3" aria-hidden="true" />
                            {{ relativeTime(announcement.published_at) }}
                        </span>
                    </div>

                    <div class="-mt-1 -mr-1 shrink-0" @click.stop>
                        <Dropdown align="right" label="Menu pengumuman">
                            <template #trigger>
                                <MoreHorizontal
                                    class="h-4 w-4 text-surface-400"
                                />
                            </template>

                            <button
                                type="button"
                                class="dropdown-item w-full text-surface-700 dark:text-surface-200"
                                @click="openDetail(announcement)"
                            >
                                <Eye class="h-3.5 w-3.5" />
                                Lihat detail
                            </button>
                            <button
                                type="button"
                                class="dropdown-item w-full text-surface-700 dark:text-surface-200"
                                @click="copyAnnouncementLink(announcement)"
                            >
                                <Copy class="h-3.5 w-3.5" />
                                Salin tautan
                            </button>
                            <template v-if="canManage">
                                <div
                                    class="my-1 h-px bg-surface-100 dark:bg-surface-800"
                                />
                                <button
                                    type="button"
                                    class="dropdown-item w-full text-surface-700 dark:text-surface-200"
                                    @click="togglePin(announcement)"
                                >
                                    <PinOff
                                        v-if="announcement.is_pinned"
                                        class="h-3.5 w-3.5"
                                    />
                                    <Pin v-else class="h-3.5 w-3.5" />
                                    {{
                                        announcement.is_pinned
                                            ? 'Lepas sematan'
                                            : 'Sematkan'
                                    }}
                                </button>
                                <button
                                    type="button"
                                    class="dropdown-item w-full text-[#8A5D00] hover:bg-[#FFFDF2] hover:text-[#7A5200] dark:text-[#FFD54F] dark:hover:bg-[#1E1A0E] dark:hover:text-[#FFE082]"
                                    @click="askDelete(announcement)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    Hapus pengumuman
                                </button>
                            </template>
                        </Dropdown>
                    </div>
                </div>

                <!-- Title & Excerpt -->
                <div class="mt-3 flex-1">
                    <h2
                        class="line-clamp-2 text-[16px] leading-snug font-bold tracking-tight text-surface-950 transition-colors group-hover:text-[#1D5E4C] dark:text-surface-50 dark:group-hover:text-[#7AD4BA]"
                    >
                        {{ announcement.title }}
                    </h2>
                    <p
                        class="mt-2 line-clamp-3 text-[13px] leading-relaxed whitespace-pre-line text-surface-600 dark:text-surface-400"
                    >
                        {{ announcement.body }}
                    </p>
                </div>

                <!-- Pinned Bottom Author & CTA Footer -->
                <div
                    class="mt-5 flex items-center justify-between gap-3 border-t border-surface-100 pt-3.5 dark:border-surface-800/90"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <Avatar
                            :src="announcement.author.avatar"
                            :initials="announcement.author.initials"
                            :alt="announcement.author.name"
                            size="sm"
                            class="!rounded-full"
                        />
                        <div class="min-w-0 leading-tight">
                            <p
                                class="truncate text-xs font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ announcement.author.name }}
                            </p>
                            <p
                                class="mt-0.5 flex items-center gap-1 font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                            >
                                <CalendarDays
                                    class="h-3 w-3"
                                    aria-hidden="true"
                                />
                                {{ formatDate(announcement.published_at) }}
                            </p>
                        </div>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-[#2A6A58] dark:text-[#7AD4BA]"
                    >
                        <span>Baca</span>
                        <ArrowRight
                            class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </span>
                </div>
            </article>

            <!-- Balanced Create Card when odd count -->
            <button
                v-if="
                    canManage &&
                    !hasActiveFilters &&
                    announcementList.length % 2 === 1
                "
                type="button"
                class="group flex min-h-[220px] flex-col items-center justify-center gap-2.5 rounded-xl border border-dashed border-surface-300 bg-white/70 p-6 text-center transition hover:border-[#47A389] hover:bg-[#F2FAF7]/60 dark:border-surface-700 dark:bg-[#11161C]/60 dark:hover:border-[#47A389]/60 dark:hover:bg-[#47A389]/10"
                @click="openCreate"
            >
                <span
                    class="grid h-10 w-10 place-items-center rounded-lg border border-[#47A389]/25 bg-[#EAF6F2] text-[#2A6A58] transition group-hover:scale-105 dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                >
                    <Plus class="h-5 w-5" aria-hidden="true" />
                </span>
                <span
                    class="text-sm font-semibold text-surface-900 dark:text-surface-100"
                >
                    Bagikan kabar baru
                </span>
                <span
                    class="max-w-[16rem] text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                >
                    Tulis pengumuman singkat agar seluruh tim tetap selaras.
                </span>
            </button>
        </div>

        <!-- Search Empty State -->
        <div
            v-else-if="summary.total > 0"
            class="rounded-xl border border-surface-200/90 bg-white py-14 text-center shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <span
                class="mx-auto grid h-11 w-11 place-items-center rounded-xl border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
            >
                <Search class="h-5 w-5" aria-hidden="true" />
            </span>
            <p
                class="mt-3.5 text-base font-bold text-surface-950 dark:text-surface-50"
            >
                Pengumuman tidak ditemukan
            </p>
            <p
                class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-surface-500 dark:text-surface-400"
            >
                Coba kata kunci lain, ubah filter, atau tampilkan semua
                pengumuman.
            </p>
            <button
                v-if="hasActiveFilters"
                type="button"
                class="btn btn-secondary btn-sm mt-4"
                @click="resetFilters"
            >
                Reset filter
            </button>
        </div>

        <!-- First Empty State -->
        <EmptyState
            v-else
            icon="Radio"
            title="Belum ada pengumuman"
            description="Bagikan informasi penting, pengingat sprint, atau kabar terbaru agar seluruh tim tetap selaras."
        >
            <Button v-if="canManage" class="mt-5" @click="openCreate">
                <Plus class="h-4 w-4" />
                Buat Pengumuman Pertama
            </Button>
        </EmptyState>

        <Pagination
            v-if="meta.last_page > 1"
            :current-page="meta.current_page"
            :last-page="meta.last_page"
            :from="meta.from"
            :to="meta.to"
            :total="meta.total"
            @change="changePage"
        />

        <!-- Detail Modal -->
        <Modal
            :open="detailAnnouncement !== null"
            title="Detail Pengumuman"
            size="lg"
            @close="closeDetail"
        >
            <div v-if="detailAnnouncement" class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-if="detailAnnouncement.is_pinned"
                        class="inline-flex items-center gap-1 rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-2 py-0.5 text-[10px] font-bold tracking-wide text-[#8A5D00] uppercase dark:border-[#FFC107]/35 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                    >
                        <Pin class="h-3 w-3" />
                        Disematkan
                    </span>
                    <span
                        class="inline-flex items-center gap-1 font-mono text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                    >
                        <CalendarDays class="h-3.5 w-3.5" />
                        {{ formatDate(detailAnnouncement.published_at, true) }}
                    </span>
                </div>

                <h2
                    class="text-xl leading-tight font-bold text-surface-950 dark:text-surface-50"
                >
                    {{ detailAnnouncement.title }}
                </h2>

                <div class="flex items-center gap-2.5">
                    <Avatar
                        :src="detailAnnouncement.author.avatar"
                        :initials="detailAnnouncement.author.initials"
                        :alt="detailAnnouncement.author.name"
                        size="sm"
                        class="!rounded-full"
                    />
                    <div class="leading-tight">
                        <p
                            class="text-xs font-semibold text-surface-900 dark:text-surface-100"
                        >
                            {{ detailAnnouncement.author.name }}
                        </p>
                        <p
                            class="text-[11px] text-surface-500 dark:text-surface-400"
                        >
                            {{ relativeTime(detailAnnouncement.published_at) }}
                        </p>
                    </div>
                </div>

                <div
                    class="max-h-[45vh] overflow-y-auto rounded-xl border border-surface-200/80 bg-[#F8FAFC] p-4 dark:border-surface-800 dark:bg-[#0D1117]"
                >
                    <p
                        class="text-sm leading-7 whitespace-pre-line text-surface-700 dark:text-surface-200"
                    >
                        {{ detailAnnouncement.body }}
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-surface-100 pt-3 dark:border-surface-800"
                >
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-surface-600 transition hover:text-[#2A6A58] dark:text-surface-400 dark:hover:text-[#7AD4BA]"
                        @click="copyAnnouncementLink(detailAnnouncement)"
                    >
                        <Copy class="h-3.5 w-3.5" />
                        Salin tautan
                    </button>

                    <div
                        v-if="canManage"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <Button
                            variant="secondary"
                            size="sm"
                            @click="togglePin(detailAnnouncement)"
                        >
                            <PinOff
                                v-if="detailAnnouncement.is_pinned"
                                class="h-3.5 w-3.5"
                            />
                            <Pin v-else class="h-3.5 w-3.5" />
                            {{
                                detailAnnouncement.is_pinned
                                    ? 'Lepas sematan'
                                    : 'Sematkan'
                            }}
                        </Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            @click="askDelete(detailAnnouncement)"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            Hapus
                        </Button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Create Modal -->
        <Modal
            :open="createOpen"
            title="Buat Pengumuman"
            size="lg"
            @close="closeCreate"
        >
            <form class="space-y-4" @submit.prevent="submitAnnouncement">
                <Input
                    v-model="form.title"
                    label="Judul"
                    placeholder="Contoh: Sprint review hari Jumat"
                    :error="form.errors.title"
                    required
                />
                <Input
                    v-model="form.body"
                    type="textarea"
                    label="Isi pengumuman"
                    placeholder="Tulis informasi yang ingin dibagikan ke tim..."
                    :rows="6"
                    :error="form.errors.body"
                    required
                />
                <label
                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-surface-200/90 bg-surface-50/70 p-3 dark:border-surface-800 dark:bg-[#0D1117]"
                >
                    <input
                        v-model="form.is_pinned"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-surface-300 text-[#35836C] focus:ring-[#47A389]"
                    />
                    <span>
                        <span
                            class="block text-sm font-medium text-surface-800 dark:text-surface-100"
                            >Sematkan di atas</span
                        >
                        <span
                            class="block text-xs text-surface-500 dark:text-surface-400"
                            >Pengumuman penting akan ditampilkan paling
                            atas.</span
                        >
                    </span>
                </label>

                <div
                    class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        @click="closeCreate"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :loading="form.processing">
                        Bagikan Pengumuman
                    </Button>
                </div>
            </form>
        </Modal>

        <!-- Delete Confirmation -->
        <Modal
            :open="deleteTarget !== null"
            title="Hapus Pengumuman"
            size="sm"
            @close="closeDelete"
        >
            <p class="text-sm leading-6 text-surface-700 dark:text-surface-200">
                Yakin ingin menghapus
                <span class="font-semibold">“{{ deleteTarget?.title }}”</span>?
                Tindakan ini tidak dapat dibatalkan.
            </p>
            <div
                class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <Button variant="secondary" @click="closeDelete">Batal</Button>
                <Button
                    variant="destructive"
                    :loading="deleting"
                    @click="deleteAnnouncement"
                >
                    Hapus
                </Button>
            </div>
        </Modal>
    </div>
</template>
