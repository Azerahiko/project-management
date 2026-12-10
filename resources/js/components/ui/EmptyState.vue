<script setup lang="ts">
import { getIcon } from '@/components/sidebar/icons';

interface Props {
    icon?: string;
    title: string;
    description: string;
    badge?: string;
    note?: string;
}

const props = withDefaults(defineProps<Props>(), {
    icon: 'FileText',
});
</script>

<template>
    <section
        class="rounded-xl border border-dashed border-surface-300/90 bg-white px-6 py-12 text-center shadow-2xs sm:px-10 sm:py-14 dark:border-surface-800 dark:bg-[#11161C]"
    >
        <div class="mx-auto flex max-w-md flex-col items-center">
            <span
                class="grid h-12 w-12 place-items-center rounded-xl border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]"
            >
                <component :is="getIcon(props.icon)" class="h-5 w-5" />
            </span>

            <span
                v-if="props.badge"
                class="mt-4 rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-0.5 font-mono text-[10.5px] font-semibold text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
            >
                {{ props.badge }}
            </span>

            <h2
                class="mt-4 text-base font-bold tracking-tight text-surface-950 sm:text-lg dark:text-surface-50"
            >
                {{ props.title }}
            </h2>

            <p
                class="mt-1.5 text-xs leading-relaxed text-surface-500 sm:text-sm dark:text-surface-400"
            >
                {{ props.description }}
            </p>

            <p
                v-if="props.note"
                class="mt-4 rounded-lg border border-[#FFC107]/40 bg-[#FFFDF2] px-3.5 py-2 text-xs leading-relaxed text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/10 dark:text-[#FFE082]"
            >
                {{ props.note }}
            </p>

            <slot />
        </div>
    </section>
</template>
