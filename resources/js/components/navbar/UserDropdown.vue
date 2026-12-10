<script setup lang="ts">
import { ref, watch, nextTick, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { logout, settings } from '@/routes';
import { getIcon } from '@/components/sidebar/icons';
import { gsap } from 'gsap';
import type { User } from '@/types';

interface Props {
    user: User;
}

const props = defineProps<Props>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
let dropdownCtx: gsap.Context | null = null;

function toggle(): void {
    open.value = !open.value;
}

function close(): void {
    open.value = false;
}

function onDocumentClick(event: MouseEvent): void {
    if (root.value && !root.value.contains(event.target as Node)) {
        close();
    }
}

function onEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close();
    }
}

function handleLogout(): void {
    router.post(logout.url(), {}, { preserveScroll: true });
}

watch(open, async (isOpen) => {
    if (!isOpen) {
        dropdownCtx?.revert();
        dropdownCtx = null;
        return;
    }

    await nextTick();

    if (!root.value) return;
    const content = root.value.querySelector<HTMLElement>(
        '[data-dropdown-content]',
    );
    if (!content) return;

    dropdownCtx?.revert();
    dropdownCtx = gsap.context(() => {
        gsap.fromTo(
            content,
            { opacity: 0, scale: 0.95, y: -8 },
            { opacity: 1, scale: 1, y: 0, duration: 0.18, ease: 'power2.out' },
        );
    }, content);
});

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
        <button
            type="button"
            class="flex h-8.5 items-center gap-2 rounded-lg border border-surface-200/90 bg-white py-0.5 pr-2.5 pl-1 shadow-2xs transition-all duration-150 hover:border-[#47A389]/50 hover:bg-[#F5FBF9] dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-[#47A389]/45 dark:hover:bg-[#14231F]"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="toggle"
        >
            <span class="relative shrink-0">
                <img
                    v-if="props.user.avatar"
                    :src="props.user.avatar"
                    :alt="props.user.name"
                    class="h-6.5 w-6.5 rounded-md object-cover ring-1 ring-[#47A389]/25"
                />
                <span
                    v-else
                    class="flex h-6.5 w-6.5 items-center justify-center rounded-md bg-[#35836C] font-mono text-[10px] font-bold text-white dark:bg-[#47A389] dark:text-[#071A14]"
                >
                    {{ props.user.initials }}
                </span>
            </span>
            <span
                class="hidden max-w-[120px] truncate text-xs font-semibold text-surface-800 sm:block dark:text-surface-200"
            >
                {{ props.user.name }}
            </span>
            <component
                :is="getIcon('ChevronDown')"
                class="h-3.5 w-3.5 text-surface-400 transition-transform duration-200"
                :class="{ 'rotate-180': open }"
            />
        </button>

        <div
            v-show="open"
            role="menu"
            data-dropdown-content
            class="animate-scale-in dropdown absolute right-0 z-50 mt-2.5 min-w-[220px] origin-top-right"
        >
            <div class="p-3">
                <p
                    class="truncate text-sm font-semibold text-surface-900 dark:text-surface-100"
                >
                    {{ props.user.name }}
                </p>
                <p
                    class="truncate text-xs text-surface-500 dark:text-surface-400"
                >
                    {{ props.user.email }}
                </p>
                <div
                    v-if="props.user.roles && props.user.roles.length"
                    class="mt-2 flex flex-wrap gap-1"
                >
                    <span
                        v-for="role in props.user.roles"
                        :key="role"
                        class="inline-flex items-center rounded-md border border-[#47A389]/25 bg-[#EAF6F2] px-2 py-0.5 text-[11px] font-semibold text-[#226B56] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                    >
                        {{ role }}
                    </span>
                </div>
            </div>

            <div class="dropdown-divider" />

            <button
                type="button"
                role="menuitem"
                class="dropdown-item w-full justify-start"
                @click="router.visit(settings.url())"
            >
                <component :is="getIcon('Settings')" class="h-4 w-4" />
                Pengaturan
            </button>

            <button
                type="button"
                role="menuitem"
                class="dropdown-item w-full justify-start text-surface-700 hover:bg-[#FFF8DF] hover:text-[#7A5400] dark:text-surface-300 dark:hover:bg-[#FFC107]/15 dark:hover:text-[#FFD54F]"
                @click="handleLogout"
            >
                <component :is="getIcon('LogOut')" class="h-4 w-4" />
                Keluar
            </button>
        </div>
    </div>
</template>
