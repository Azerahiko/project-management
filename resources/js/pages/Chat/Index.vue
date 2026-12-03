<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, MessageSquare } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import GlobalChat from '@/components/chat/GlobalChat.vue';
import projects from '@/routes/projects';
import type { ChatUser } from '@/types';

defineOptions({
    layout: AppLayout,
});

defineProps<{
    mentionableUsers: ChatUser[];
}>();
</script>

<template>
    <div class="mx-auto flex max-w-5xl flex-col gap-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <div
                    class="flex items-center gap-2 text-xs font-semibold tracking-wider text-primary-700 uppercase dark:text-primary-300"
                >
                    <MessageSquare class="h-4 w-4" />
                    Ruang Tim
                </div>
                <h1
                    class="mt-1 font-serif text-2xl font-bold text-surface-950 dark:text-surface-50"
                >
                    Obrolan Tim
                </h1>
                <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                    Satu ruang untuk koordinasi harian, keputusan cepat, dan
                    saling sebut antar anggota tim.
                </p>
            </div>

            <Link
                :href="projects.index.url()"
                class="inline-flex items-center gap-1.5 rounded-xl border border-surface-200 bg-white px-3 py-2 text-xs font-semibold text-surface-700 shadow-2xs transition-colors hover:border-primary-300 hover:text-surface-950 active:scale-[0.98] dark:border-surface-800 dark:bg-surface-900 dark:text-surface-200 dark:hover:border-primary-800 dark:hover:text-white"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                Kembali ke Proyek
            </Link>
        </div>

        <GlobalChat :mentionable-users="mentionableUsers" />
    </div>
</template>
