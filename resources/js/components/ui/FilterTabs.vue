<script setup lang="ts">
import type { Component } from 'vue';

export interface FilterTabItem {
    value: string;
    label: string;
    icon?: Component;
    count?: number;
    tone?: 'teal' | 'gold' | 'neutral';
}

const props = withDefaults(
    defineProps<{
        modelValue: string;
        items: FilterTabItem[];
        ariaLabel?: string;
    }>(),
    {
        ariaLabel: 'Filter',
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'change', value: string): void;
}>();

function select(value: string): void {
    emit('update:modelValue', value);
    emit('change', value);
}

function activeIconClass(tone?: 'teal' | 'gold' | 'neutral'): string {
    if (tone === 'gold') return 'text-[#C98E00] dark:text-[#FFC107]';
    if (tone === 'neutral') return 'text-surface-700 dark:text-surface-200';
    return 'text-[#35836C] dark:text-[#58B499]';
}

function activeCountClass(tone?: 'teal' | 'gold' | 'neutral'): string {
    if (tone === 'gold') {
        return 'bg-[#FFF8DF] text-[#7A5200] dark:bg-[#FFC107]/18 dark:text-[#FFE082]';
    }
    if (tone === 'neutral') {
        return 'bg-surface-100 text-surface-700 dark:bg-surface-800 dark:text-surface-200';
    }
    return 'bg-[#EAF6F2] text-[#1D5E4C] dark:bg-[#47A389]/20 dark:text-[#7AD4BA]';
}
</script>

<template>
    <div
        class="no-scrollbar inline-flex max-w-full items-center gap-1 overflow-x-auto rounded-lg border border-surface-200/90 bg-surface-100/80 p-1 dark:border-surface-800 dark:bg-[#0D1117]"
        role="tablist"
        :aria-label="props.ariaLabel"
    >
        <button
            v-for="item in props.items"
            :key="item.value"
            type="button"
            role="tab"
            :aria-selected="props.modelValue === item.value"
            class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold whitespace-nowrap transition-all duration-150 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#47A389]"
            :class="
                props.modelValue === item.value
                    ? 'bg-white text-surface-950 shadow-2xs ring-1 ring-surface-200/95 dark:bg-[#19222C] dark:text-white dark:ring-surface-700/90'
                    : 'text-surface-500 hover:bg-white/65 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/70 dark:hover:text-surface-100'
            "
            @click="select(item.value)"
        >
            <component
                :is="item.icon"
                v-if="item.icon"
                class="h-3.5 w-3.5 shrink-0 transition-colors"
                :class="
                    props.modelValue === item.value
                        ? activeIconClass(item.tone)
                        : 'text-surface-400 dark:text-surface-500'
                "
                aria-hidden="true"
            />
            <span>{{ item.label }}</span>
            <span
                v-if="item.count !== undefined"
                class="ml-0.5 rounded px-1.5 py-0.5 font-mono text-[10px] leading-none font-bold tabular-nums transition-colors"
                :class="
                    props.modelValue === item.value
                        ? activeCountClass(item.tone)
                        : 'bg-surface-200/75 text-surface-500 dark:bg-surface-800 dark:text-surface-400'
                "
            >
                {{ item.count }}
            </span>
        </button>
    </div>
</template>
