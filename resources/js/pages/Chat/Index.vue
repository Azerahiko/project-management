<script setup lang="ts">
import { MessageSquare } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import GlobalChat from '@/components/chat/GlobalChat.vue';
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
        <div class="flex flex-col gap-3">
            <div>
                <div
                    class="flex items-center gap-2 text-xs font-semibold tracking-wider text-primary-700 uppercase dark:text-primary-300"
                >
                    <MessageSquare class="h-4 w-4" />
                    Global Chat
                </div>
                <h1
                    class="mt-1 font-serif text-2xl font-bold text-surface-950 dark:text-surface-50"
                >
                    Global Chat
                </h1>
                <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                    Ruang obrolan global untuk seluruh anggota workspace, tanpa
                    terikat proyek atau tugas.
                </p>
            </div>
        </div>

        <GlobalChat :mentionable-users="mentionableUsers" />
    </div>
</template>
