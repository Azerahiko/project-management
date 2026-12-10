<script setup lang="ts">
import { ref } from 'vue';
import { getIcon } from '@/components/sidebar/icons';
import Avatar from '@/components/ui/Avatar.vue';
import { Activity, ChevronDown, ChevronUp } from '@lucide/vue';
import type { Task, TaskActivity } from '@/types';
import {
    activityDescription,
    formatActivityValue,
    getActivityLabel,
} from '@/lib/activity';

defineProps<{
    task: Task;
    activities: TaskActivity[];
    loading?: boolean;
}>();

const expandedActivityId = ref<number | null>(null);

const activityIcons: Record<string, string> = {
    'task.created': 'PlusCircle',
    'task.updated': 'Edit',
    'task.deleted': 'Trash2',
    'comment.created': 'MessageCircle',
    'comment.updated': 'Edit',
    'comment.deleted': 'Trash2',
};

const fieldLabels: Record<string, string> = {
    status: 'Status',
    review_status: 'Status Review',
    priority: 'Prioritas',
    assignee_id: 'Penugasan',
    due_date: 'Deadline',
    start_date: 'Tanggal Mulai',
    content: 'Konten',
    title: 'Judul Tugas',
    description: 'Deskripsi',
};

function resolveAvatar(
    user?: { avatar_url?: string | null; avatar?: string | null } | null,
): string | null {
    return user?.avatar_url ?? user?.avatar ?? null;
}

function formatRelativeTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'Baru saja';
    if (diffMins < 60) return `${diffMins} menit lalu`;
    if (diffHours < 24) return `${diffHours} jam lalu`;
    if (diffDays < 7) return `${diffDays} hari lalu`;

    return date.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formatFullDateTime(dateString: string): string {
    return new Date(dateString).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function getActivityIcon(type: string): string {
    return activityIcons[type] || 'Activity';
}

function getFieldLabel(field: string | null): string {
    if (!field) return '—';
    return fieldLabels[field] || field;
}

function getActivityBadgeClass(type: string): string {
    if (type.includes('deleted')) {
        return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-300';
    }
    if (type.includes('updated')) {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
}

function getActivityDotClass(type: string): string {
    if (type.includes('deleted')) return 'bg-rose-500';
    if (type.includes('updated')) return 'bg-[#FFC107]';
    return 'bg-[#47A389]';
}

function toggleExpand(activity: TaskActivity): void {
    expandedActivityId.value =
        expandedActivityId.value === activity.id ? null : activity.id;
}
</script>

<template>
    <section
        class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
    >
        <div
            class="flex items-center justify-between gap-2 border-b border-surface-100 px-5 py-4 dark:border-surface-800/90"
        >
            <div class="flex items-center gap-2.5">
                <span
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                >
                    <Activity class="h-4 w-4" />
                </span>
                <h3
                    class="text-sm font-bold tracking-tight text-surface-950 sm:text-base dark:text-surface-50"
                >
                    Riwayat Aktivitas
                </h3>
            </div>
            <span
                class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-0.5 font-mono text-xs font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
            >
                {{ activities.length }} aktivitas
            </span>
        </div>

        <div class="p-5">
            <!-- Loading Skeleton -->
            <div v-if="loading" class="space-y-3">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-16 animate-pulse rounded-xl bg-surface-100 dark:bg-surface-800"
                />
            </div>

            <!-- Empty State -->
            <div
                v-else-if="activities.length === 0"
                class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 px-4 py-10 text-center dark:border-surface-800 dark:bg-[#0D1117]/60"
            >
                <Activity
                    class="mx-auto mb-2.5 h-8 w-8 text-surface-300 dark:text-surface-600"
                />
                <p
                    class="text-sm font-semibold text-surface-700 dark:text-surface-200"
                >
                    Belum ada riwayat aktivitas
                </p>
                <p class="mt-1 text-xs text-surface-500 dark:text-surface-400">
                    Setiap perubahan status, penugasan, dan komentar akan
                    tercatat otomatis di sini.
                </p>
            </div>

            <!-- Timeline -->
            <ol v-else class="relative space-y-4">
                <li
                    v-for="(activity, index) in activities"
                    :key="activity.id"
                    class="relative pl-8"
                >
                    <!-- Vertical Connector -->
                    <span
                        v-if="index < activities.length - 1"
                        class="absolute top-5 bottom-[-16px] left-[9px] w-px bg-surface-200 dark:bg-surface-800"
                        aria-hidden="true"
                    />
                    <!-- Status Dot -->
                    <span
                        class="absolute top-1.5 left-[4px] h-2.5 w-2.5 rounded-full ring-4 ring-white dark:ring-[#11161C]"
                        :class="getActivityDotClass(activity.activity_type)"
                        aria-hidden="true"
                    />

                    <div
                        class="rounded-xl border border-surface-200/80 bg-surface-50/50 p-3.5 transition-colors hover:border-surface-300/90 dark:border-surface-800/90 dark:bg-[#0D1117]/60 dark:hover:border-surface-700"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            getActivityBadgeClass(
                                                activity.activity_type,
                                            )
                                        "
                                    >
                                        <component
                                            :is="
                                                getIcon(
                                                    getActivityIcon(
                                                        activity.activity_type,
                                                    ),
                                                )
                                            "
                                            class="h-3 w-3"
                                        />
                                        {{
                                            getActivityLabel(
                                                activity.activity_type,
                                            )
                                        }}
                                    </span>

                                    <time
                                        class="text-xs whitespace-nowrap text-surface-500 tabular-nums dark:text-surface-400"
                                        :title="
                                            formatFullDateTime(
                                                activity.created_at,
                                            )
                                        "
                                    >
                                        {{
                                            formatRelativeTime(
                                                activity.created_at,
                                            )
                                        }}
                                    </time>
                                </div>

                                <p
                                    class="mt-1.5 text-sm leading-relaxed text-surface-800 dark:text-surface-200"
                                >
                                    {{
                                        activityDescription(
                                            activity.description,
                                        )
                                    }}
                                </p>

                                <!-- Diff Chip -->
                                <div
                                    v-if="
                                        activity.field &&
                                        (activity.old_value ||
                                            activity.new_value)
                                    "
                                    class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-surface-600 dark:text-surface-400"
                                >
                                    <span
                                        class="font-semibold text-surface-700 dark:text-surface-300"
                                    >
                                        {{ getFieldLabel(activity.field) }}:
                                    </span>
                                    <span
                                        v-if="activity.old_value"
                                        class="rounded bg-surface-100 px-1.5 py-0.5 text-surface-500 line-through dark:bg-surface-800 dark:text-surface-400"
                                    >
                                        {{
                                            formatActivityValue(
                                                activity.field,
                                                activity.old_value,
                                            )
                                        }}
                                    </span>
                                    <component
                                        v-if="
                                            activity.old_value &&
                                            activity.new_value
                                        "
                                        :is="getIcon('ArrowRight')"
                                        class="h-3 w-3 text-surface-400"
                                    />
                                    <span
                                        v-if="activity.new_value"
                                        class="rounded bg-[#F2FAF7] px-1.5 py-0.5 font-semibold text-[#1D5E4C] dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                    >
                                        {{
                                            formatActivityValue(
                                                activity.field,
                                                activity.new_value,
                                            )
                                        }}
                                    </span>
                                </div>

                                <p
                                    v-if="
                                        activity.activity_type ===
                                            'comment.deleted' &&
                                        activity.old_value
                                    "
                                    class="mt-2 rounded-lg border border-surface-200/80 bg-white px-3 py-2 text-xs text-surface-600 italic dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-400"
                                >
                                    "Komentar dihapus:
                                    {{ activity.old_value.substring(0, 120)
                                    }}{{
                                        activity.old_value.length > 120
                                            ? '...'
                                            : ''
                                    }}"
                                </p>

                                <button
                                    v-if="
                                        activity.field ||
                                        activity.old_value ||
                                        activity.new_value
                                    "
                                    type="button"
                                    class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[#2A6A58] transition hover:text-[#1D5E4C] dark:text-[#7AD4BA] dark:hover:text-[#9BE3CD]"
                                    @click="toggleExpand(activity)"
                                >
                                    <span>
                                        {{
                                            expandedActivityId === activity.id
                                                ? 'Sembunyikan rincian'
                                                : 'Lihat rincian perubahan'
                                        }}
                                    </span>
                                    <ChevronUp
                                        v-if="
                                            expandedActivityId === activity.id
                                        "
                                        class="h-3.5 w-3.5"
                                    />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>

                                <!-- Clean Indonesian Change Metadata -->
                                <dl
                                    v-if="expandedActivityId === activity.id"
                                    class="mt-2.5 grid grid-cols-1 gap-x-4 gap-y-1.5 rounded-lg border border-surface-200/80 bg-white p-3 text-xs sm:grid-cols-[120px_minmax(0,1fr)] dark:border-surface-800 dark:bg-[#11161C]"
                                >
                                    <dt
                                        class="font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        Jenis Aktivitas
                                    </dt>
                                    <dd
                                        class="font-medium text-surface-800 dark:text-surface-200"
                                    >
                                        {{
                                            getActivityLabel(
                                                activity.activity_type,
                                            )
                                        }}
                                    </dd>

                                    <template v-if="activity.field">
                                        <dt
                                            class="font-medium text-surface-500 dark:text-surface-400"
                                        >
                                            Kolom Diubah
                                        </dt>
                                        <dd
                                            class="font-medium text-surface-800 dark:text-surface-200"
                                        >
                                            {{ getFieldLabel(activity.field) }}
                                        </dd>
                                    </template>

                                    <template v-if="activity.old_value">
                                        <dt
                                            class="font-medium text-surface-500 dark:text-surface-400"
                                        >
                                            Nilai Sebelumnya
                                        </dt>
                                        <dd
                                            class="break-words text-surface-700 dark:text-surface-300"
                                        >
                                            {{
                                                formatActivityValue(
                                                    activity.field,
                                                    activity.old_value,
                                                )
                                            }}
                                        </dd>
                                    </template>

                                    <template v-if="activity.new_value">
                                        <dt
                                            class="font-medium text-surface-500 dark:text-surface-400"
                                        >
                                            Nilai Baru
                                        </dt>
                                        <dd
                                            class="font-medium break-words text-[#1D5E4C] dark:text-[#7AD4BA]"
                                        >
                                            {{
                                                formatActivityValue(
                                                    activity.field,
                                                    activity.new_value,
                                                )
                                            }}
                                        </dd>
                                    </template>

                                    <dt
                                        class="font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        Pelaku
                                    </dt>
                                    <dd
                                        class="font-medium text-surface-800 dark:text-surface-200"
                                    >
                                        {{ activity.user?.name || 'Sistem' }}
                                    </dd>

                                    <dt
                                        class="font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        Waktu
                                    </dt>
                                    <dd
                                        class="font-mono text-[11px] text-surface-700 tabular-nums dark:text-surface-300"
                                    >
                                        {{
                                            formatFullDateTime(
                                                activity.created_at,
                                            )
                                        }}
                                    </dd>
                                </dl>
                            </div>

                            <div class="shrink-0">
                                <Avatar
                                    v-if="activity.user"
                                    :initials="activity.user.initials"
                                    :src="resolveAvatar(activity.user)"
                                    :alt="activity.user.name"
                                    size="sm"
                                />
                                <div
                                    v-else
                                    class="grid h-8 w-8 place-items-center rounded-full border border-surface-200 bg-surface-100 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
                                    title="Sistem"
                                >
                                    <component
                                        :is="getIcon('Cpu')"
                                        class="h-4 w-4"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </li>
            </ol>
        </div>
    </section>
</template>
