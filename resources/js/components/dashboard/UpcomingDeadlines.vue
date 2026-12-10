<script setup lang="ts">
import { computed } from 'vue';
import { getIcon } from '@/components/sidebar/icons';
import EmptyState from '@/components/ui/EmptyState.vue';
import { router } from '@inertiajs/vue3';
import tasks from '@/routes/tasks';
import type { UpcomingDeadline, DeadlineUrgency } from '@/types';

interface Props {
    upcoming_deadlines: UpcomingDeadline[];
}

const props = defineProps<Props>();

const urgencyLabels: Record<DeadlineUrgency, string> = {
    overdue: 'Terlewat',
    critical: 'Kritis (< 24 jam)',
    warning: 'Peringatan (24–72 jam)',
    normal: 'Normal (> 72 jam)',
};

const urgencyColors: Record<
    DeadlineUrgency,
    { bg: string; text: string; icon: string }
> = {
    overdue: {
        bg: 'border-dashed border-[#FFC107]/70 bg-[#FFFDF2] dark:border-[#FFC107]/45 dark:bg-[#FFC107]/14',
        text: 'text-[#7A5200] dark:text-[#FFE082]',
        icon: 'AlertTriangle',
    },
    critical: {
        bg: 'border-[#FFC107]/55 bg-[#FFFDF2] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/12',
        text: 'text-[#8A5D00] dark:text-[#FFD54F]',
        icon: 'AlertTriangle',
    },
    warning: {
        bg: 'border-[#FFC107]/40 bg-[#FFFDF2] dark:border-[#FFC107]/25 dark:bg-[#FFC107]/10',
        text: 'text-[#8A5D00] dark:text-[#FFD54F]',
        icon: 'Clock',
    },
    normal: {
        bg: 'border-surface-200 bg-surface-50 dark:border-surface-700 dark:bg-surface-800',
        text: 'text-surface-700 dark:text-surface-300',
        icon: 'Calendar',
    },
};

function formatDate(dateString: string | null): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formatTime(dateString: string | null): string {
    if (!dateString) return '';
    return new Date(dateString).toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function navigateToTask(taskId: number): void {
    router.visit(tasks.show.url(taskId));
}
</script>

<template>
    <section class="card" v-if="upcoming_deadlines.length > 0">
        <div class="border-b border-surface-200 pb-4 dark:border-surface-800">
            <h2
                class="text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Deadline Mendekat
            </h2>
        </div>
        <div class="mt-4 space-y-3">
            <div
                v-for="task in upcoming_deadlines"
                :key="task.id"
                class="card card-hover group cursor-pointer p-4"
                @click="navigateToTask(task.id)"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <h3
                                class="truncate font-medium text-surface-900 dark:text-surface-100"
                            >
                                {{ task.title }}
                            </h3>
                            <span
                                class="ml-2 inline-flex flex-shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    urgencyColors[task.deadline_urgency].bg +
                                    ' ' +
                                    urgencyColors[task.deadline_urgency].text
                                "
                            >
                                <component
                                    :is="
                                        getIcon(
                                            urgencyColors[task.deadline_urgency]
                                                .icon,
                                        )
                                    "
                                    class="h-3 w-3"
                                />
                                {{ urgencyLabels[task.deadline_urgency] }}
                            </span>
                        </div>
                        <p
                            v-if="task.project"
                            class="mt-1 truncate text-sm text-primary-600 dark:text-primary-400"
                        >
                            {{ task.project.name }}
                        </p>
                        <div
                            class="mt-2 flex items-center gap-4 text-sm text-surface-500 dark:text-surface-400"
                        >
                            <span class="flex items-center gap-1">
                                <component
                                    :is="getIcon('Calendar')"
                                    class="h-4 w-4"
                                />
                                {{ formatDate(task.due_date) }}
                            </span>
                            <span
                                v-if="task.due_date"
                                class="flex items-center gap-1"
                            >
                                <component
                                    :is="getIcon('Clock')"
                                    class="h-4 w-4"
                                />
                                {{ formatTime(task.due_date) }}
                            </span>
                        </div>
                    </div>
                    <component
                        :is="getIcon('ChevronRight')"
                        class="h-5 w-5 flex-shrink-0 text-surface-300 transition-colors group-hover:text-primary-600 dark:text-surface-600 dark:group-hover:text-primary-400"
                    />
                </div>
            </div>
        </div>
    </section>

    <section v-else class="card">
        <div
            class="mb-4 border-b border-surface-200 pb-4 dark:border-surface-800"
        >
            <h2
                class="text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Deadline Mendekat
            </h2>
        </div>
        <EmptyState
            icon="Calendar"
            title="Tidak ada deadline mendekat"
            description="Semua tugas sudah selesai atau tidak memiliki deadline."
        />
    </section>
</template>
