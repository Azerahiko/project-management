<script setup lang="ts">
import { computed } from 'vue';
import { getIcon } from '@/components/sidebar/icons';

const props = withDefaults(
    defineProps<{
        dueDate: string | null;
        status?: string;
        isOverdue?: boolean;
        showDate?: boolean;
        size?: 'xs' | 'sm' | 'md';
        showIcon?: boolean;
    }>(),
    {
        status: 'todo',
        isOverdue: false,
        showDate: true,
        size: 'sm',
        showIcon: true,
    },
);

const formattedDate = computed(() => {
    if (!props.dueDate) return '';
    const date = new Date(props.dueDate);
    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
});

const info = computed(() => {
    if (props.status === 'done') {
        return {
            tone: 'completed',
            statusLabel: 'Selesai',
            icon: 'CheckCircle2',
            badgeClass:
                'border-surface-200/90 bg-white text-surface-600 font-medium dark:border-surface-800 dark:bg-surface-900/60 dark:text-surface-300',
            iconClass: 'text-[#35836C] dark:text-[#58B499]',
        };
    }

    if (!props.dueDate) {
        return {
            tone: 'none',
            statusLabel: 'Tanpa tenggat',
            icon: 'Calendar',
            badgeClass:
                'border-transparent bg-transparent text-surface-400 font-normal dark:text-surface-500',
            iconClass: 'text-surface-400 dark:text-surface-500',
        };
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const due = new Date(props.dueDate);
    due.setHours(0, 0, 0, 0);

    const diffMs = due.getTime() - today.getTime();
    const diffDays = Math.round(diffMs / 86_400_000);

    if (diffDays < 0 || props.isOverdue) {
        const absDays = Math.abs(diffDays);
        return {
            tone: 'overdue',
            statusLabel:
                diffDays === -1 ? 'Lewat kemarin' : `Lewat ${absDays} hari`,
            icon: 'AlertTriangle',
            badgeClass:
                'border-[#FFC107]/50 bg-[#FFFDF2] text-[#7A5200] font-semibold dark:border-[#FFC107]/30 dark:bg-[#FFC107]/10 dark:text-[#FFD54F]',
            iconClass: 'text-[#C98E00] dark:text-[#FFC107]',
        };
    }

    if (diffDays === 0) {
        return {
            tone: 'today',
            statusLabel: 'Hari ini',
            icon: 'Clock',
            badgeClass:
                'border-[#47A389]/40 bg-[#F4FBF8] text-[#1D5E4C] font-semibold dark:border-[#47A389]/35 dark:bg-[#47A389]/12 dark:text-[#7AD4BA]',
            iconClass: 'text-[#35836C] dark:text-[#58B499]',
        };
    }

    if (diffDays <= 3) {
        return {
            tone: 'approaching',
            statusLabel: diffDays === 1 ? 'Besok' : `${diffDays} hari lagi`,
            icon: 'Clock',
            badgeClass:
                'border-surface-200/90 bg-white text-surface-800 font-semibold dark:border-surface-700 dark:bg-surface-900 dark:text-surface-200',
            iconClass: 'text-[#C98E00] dark:text-[#FFC107]',
        };
    }

    return {
        tone: 'upcoming',
        statusLabel: formattedDate.value,
        icon: 'Calendar',
        badgeClass:
            'border-transparent bg-transparent text-surface-600 font-medium dark:text-surface-300',
        iconClass: 'text-surface-400 dark:text-surface-500',
    };
});
</script>

<template>
    <div
        class="inline-flex max-w-full items-center gap-1.5 rounded-md border transition-colors"
        :class="[
            info.badgeClass,
            size === 'xs' ? 'px-2 py-1 text-[11px] leading-none' : '',
            size === 'sm' ? 'px-2.5 py-1 text-xs leading-none' : '',
            size === 'md' ? 'px-3 py-1.5 text-sm leading-none' : '',
        ]"
    >
        <component
            v-if="showIcon"
            :is="getIcon(info.icon)"
            class="shrink-0"
            :class="[
                info.iconClass,
                size === 'xs' ? 'h-3 w-3' : '',
                size === 'sm' ? 'h-3.5 w-3.5' : '',
                size === 'md' ? 'h-4 w-4' : '',
            ]"
        />

        <span class="truncate">
            <template v-if="showDate && dueDate && info.tone !== 'upcoming'">
                <span class="opacity-75">{{ formattedDate }} · </span>
            </template>
            <span>{{ info.statusLabel }}</span>
        </span>
    </div>
</template>
