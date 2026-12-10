<script setup lang="ts">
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
    <GlobalChat :mentionable-users="mentionableUsers" />
</template>
