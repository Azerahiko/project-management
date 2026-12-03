<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronUp,
    MessageSquare,
    Reply,
    Send,
    Trash2,
    X,
} from '@lucide/vue';
import { useToast } from '@/composables/useToast';
import api from '@/lib/api';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import type { ChatMessage, ChatResponse, ChatUser } from '@/types';

const props = defineProps<{ mentionableUsers: ChatUser[] }>();

const POLL_INTERVAL_MS = 4000;
const GROUP_WINDOW_MS = 3 * 60 * 1000;

const messages = ref<ChatMessage[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);
const sending = ref(false);
const draft = ref('');
const replyTarget = ref<ChatMessage | null>(null);
const deleteTarget = ref<ChatMessage | null>(null);
const deleteOpen = ref(false);
const deleting = ref(false);
const stream = ref<HTMLElement | null>(null);
const composer = ref<HTMLTextAreaElement | null>(null);
const appliedMentions = ref<ChatUser[]>([]);
const mentionOpen = ref(false);
const mentionQuery = ref('');
const mentionStart = ref(0);
const mentionIndex = ref(0);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let pollInFlight = false;

interface Segment {
    type: 'text' | 'mention' | 'self';
    text: string;
}

const page = usePage();

const currentUserId = computed<number | null>(
    () => page.props.auth?.user?.id ?? null,
);

const lastMessageId = computed(() =>
    messages.value.length
        ? Math.max(...messages.value.map((message) => message.id))
        : 0,
);

const filteredMentionUsers = computed(() => {
    const query = mentionQuery.value.toLowerCase();

    return props.mentionableUsers
        .filter((user) => user.name.toLowerCase().includes(query))
        .slice(0, 6);
});

const chatRows = computed(() => {
    const rows: Array<
        | { type: 'date'; iso: string }
        | { type: 'message'; message: ChatMessage; grouped: boolean }
    > = [];
    let previous: ChatMessage | null = null;

    for (const message of messages.value) {
        if (
            !previous ||
            dateKey(previous.created_at) !== dateKey(message.created_at)
        ) {
            rows.push({ type: 'date', iso: message.created_at });
            previous = null;
        }

        const grouped = Boolean(
            previous &&
            previous.user_id === message.user_id &&
            dateKey(previous.created_at) === dateKey(message.created_at) &&
            new Date(message.created_at).getTime() -
                new Date(previous.created_at).getTime() <
                GROUP_WINDOW_MS,
        );

        rows.push({ type: 'message', message, grouped });
        previous = message;
    }

    return rows;
});

async function fetchMessages(): Promise<void> {
    loading.value = true;
    loadError.value = null;

    try {
        const response = await api.get<ChatResponse>('/chat');
        messages.value = response.data.messages;
        scrollToBottom();
    } catch {
        loadError.value = 'Gagal memuat pesan.';
        const { error: toastError } = useToast();
        toastError('Gagal memuat pesan', 'Coba lagi nanti.');
    } finally {
        loading.value = false;
    }
}

async function pollMessages(): Promise<void> {
    if (
        document.visibilityState !== 'visible' ||
        pollInFlight ||
        sending.value ||
        lastMessageId.value === 0
    ) {
        return;
    }

    pollInFlight = true;

    try {
        const response = await api.get<ChatResponse>('/chat', {
            params: { after_id: lastMessageId.value },
        });

        const incoming = response.data.messages;
        if (incoming.length) {
            messages.value = [...messages.value, ...incoming];
        }
    } catch {
        // diam: tidak ada toast saat polling gagal
    } finally {
        pollInFlight = false;
    }
}

async function sendMessage(): Promise<void> {
    const body = draft.value.trim();

    if (!body || sending.value) return;

    sending.value = true;

    try {
        const mentionIds = appliedMentions.value
            .filter((user) => body.includes('@' + user.name))
            .map((user) => user.id);

        const response = await api.post<{ message: ChatMessage }>('/chat', {
            body,
            reply_to_id: replyTarget.value?.id ?? null,
            mention_ids: mentionIds,
        });

        const message = response.data.message as ChatMessage;
        messages.value = [...messages.value, message];

        draft.value = '';
        replyTarget.value = null;
        appliedMentions.value = [];
        mentionOpen.value = false;

        const { success } = useToast();
        success('Pesan terkirim');
    } finally {
        sending.value = false;
    }

    scrollToBottom();
}

function handleComposerInput(event: Event): void {
    const textarea = event.target as HTMLTextAreaElement | null;
    if (!textarea) return;

    const caret = textarea.selectionStart ?? 0;
    const before = textarea.value.slice(0, caret);
    const match = before.match(/(?:^|\s)@([\p{L}\p{N}._-]*)$/u);

    if (match) {
        mentionOpen.value = true;
        mentionQuery.value = match[1];
        mentionStart.value = caret - match[1].length - 1;
    } else {
        mentionOpen.value = false;
    }
}

function handleComposerKeydown(event: KeyboardEvent): void {
    const options = filteredMentionUsers.value;

    if (mentionOpen.value && options.length) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            mentionIndex.value = (mentionIndex.value + 1) % options.length;
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            mentionIndex.value =
                (mentionIndex.value - 1 + options.length) % options.length;
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            selectMention(options[mentionIndex.value]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            mentionOpen.value = false;
        }

        return;
    }

    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendMessage();
    }
}

function selectMention(user: ChatUser): void {
    if (!composer.value) return;

    const value = composer.value.value;
    const caret = composer.value.selectionStart ?? 0;
    const start = mentionStart.value;
    const replacement = `@${user.name} `;

    composer.value.value =
        value.slice(0, start) + replacement + value.slice(caret);
    composer.value.focus();
    composer.value.setSelectionRange(
        start + replacement.length,
        start + replacement.length,
    );

    mentionOpen.value = false;

    if (!appliedMentions.value.some((u) => u.id === user.id)) {
        appliedMentions.value = [...appliedMentions.value, user];
    }
}

function scrollToBottom(): void {
    if (!stream.value) return;
    stream.value.scrollTop = stream.value.scrollHeight;
}

function requestDelete(message: ChatMessage): void {
    deleteTarget.value = message;
    deleteOpen.value = true;
}

async function confirmDelete(): Promise<void> {
    const target = deleteTarget.value;
    if (!target) return;

    deleting.value = true;

    try {
        await api.delete('/chat/' + target.id);
        messages.value = messages.value.filter(
            (message) => message.id !== target.id,
        );
        const { success } = useToast();
        success('Pesan dihapus');
    } catch {
        // gagal diam-diam, modal tetap ditutup
    } finally {
        deleting.value = false;
        deleteTarget.value = null;
        deleteOpen.value = false;
    }
}

function segmentsFor(message: ChatMessage): Segment[] {
    const body = message.body;
    const users = [...props.mentionableUsers]
        .filter((user) => message.mentions.includes(user.id))
        .sort((a, b) => b.name.length - a.name.length);

    if (!users.length) return [{ type: 'text', text: body }];

    const pattern = new RegExp(
        '@(' + users.map((user) => escapeRegExp(user.name)).join('|') + ')',
        'g',
    );
    const segments: Segment[] = [];
    let lastIndex = 0;

    for (const match of body.matchAll(pattern)) {
        const index = match.index ?? 0;

        if (index > lastIndex) {
            segments.push({ type: 'text', text: body.slice(lastIndex, index) });
        }

        const user = users.find((u) => u.name === match[1]);
        segments.push({
            type: user?.id === currentUserId.value ? 'self' : 'mention',
            text: match[0],
        });

        lastIndex = index + match[0].length;
    }

    if (lastIndex < body.length) {
        segments.push({ type: 'text', text: body.slice(lastIndex) });
    }

    return segments;
}

function timeLabel(iso: string): string {
    return new Date(iso).toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function dateKey(iso: string): string {
    const d = new Date(iso);
    return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`;
}

function dateLabel(iso: string): string {
    const d = new Date(iso);
    const today = new Date();
    const yesterday = new Date(today);
    yesterday.setDate(yesterday.getDate() - 1);

    const isToday =
        d.getDate() === today.getDate() &&
        d.getMonth() === today.getMonth() &&
        d.getFullYear() === today.getFullYear();

    const isYesterday =
        d.getDate() === yesterday.getDate() &&
        d.getMonth() === yesterday.getMonth() &&
        d.getFullYear() === yesterday.getFullYear();

    if (isToday) return 'Hari Ini';
    if (isYesterday) return 'Kemarin';

    return d.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

onMounted(() => {
    fetchMessages();
    pollTimer = setInterval(pollMessages, POLL_INTERVAL_MS);
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});

watch(() => messages.value.length, scrollToBottom, { flush: 'post' });
</script>

<template>
    <div class="flex h-full flex-col">
        <!-- 1. Header channel -->
        <div class="flex flex-col gap-1.5">
            <div class="flex items-center gap-2">
                <MessageSquare
                    class="h-5 w-5 text-primary-600 dark:text-primary-400"
                />
                <span
                    class="text-xs font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                >
                    #ruang-obrolan-tim
                </span>
            </div>
            <p class="text-xs text-surface-400 dark:text-surface-500">
                Obrolan tim · sinkron tiap 4 detik
            </p>
        </div>

        <!-- 2. Area pesan -->
        <div ref="stream" class="min-h-0 flex-1 space-y-2 overflow-y-auto p-4">
            <div
                v-if="loading"
                class="flex h-full flex-col items-center justify-center text-surface-400 dark:text-surface-500"
            >
                Memuat pesan…
            </div>

            <div
                v-else-if="loadError"
                class="flex h-full flex-col items-center justify-center text-sm text-red-500"
            >
                {{ loadError }}
            </div>

            <div
                v-else-if="messages.length === 0"
                class="flex h-full flex-col items-center justify-center text-sm text-surface-400 dark:text-surface-500"
            >
                Belum ada percakapan. Mulai dengan mengirim pesan di bawah.
            </div>

            <div v-else v-for="(row, i) in chatRows" :key="i" class="w-full">
                <!-- pemisah tanggal -->
                <div
                    v-if="row.type === 'date'"
                    class="my-2 flex items-center justify-center"
                >
                    <span
                        class="rounded border border-surface-200 bg-white px-2 py-0.5 text-[10px] font-medium text-surface-400 dark:border-surface-800 dark:bg-surface-900 dark:text-surface-500"
                    >
                        {{ dateLabel(row.iso) }}
                    </span>
                </div>

                <!-- pesan -->
                <div v-else-if="row.type === 'message'" class="mb-2 flex gap-3">
                    <div v-if="!row.grouped" class="shrink-0">
                        <Avatar
                            :src="row.message.user.avatar"
                            :initials="row.message.user.initials"
                        />
                    </div>
                    <div v-else class="w-8"></div>

                    <div class="min-w-0 flex-1">
                        <div
                            v-if="!row.grouped"
                            class="mb-0.5 flex items-center gap-1.5"
                        >
                            <span
                                class="text-sm font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ row.message.user.name }}
                            </span>
                            <span
                                class="rounded border border-surface-200 px-1.5 py-0.5 text-[10px] font-medium text-surface-500 dark:border-surface-800 dark:text-surface-400"
                            >
                                {{ row.message.user.role_label }}
                            </span>
                            <span
                                class="ml-auto text-[10px] text-surface-400 dark:text-surface-500"
                            >
                                {{ timeLabel(row.message.created_at) }}
                            </span>
                        </div>

                        <div
                            v-if="row.message.reply_to"
                            class="mb-1 border-l-2 border-surface-200 pl-3 dark:border-surface-800"
                        >
                            <span
                                class="text-[10px] font-semibold text-surface-500 dark:text-surface-400"
                            >
                                Balas ke {{ row.message.reply_to.user_name }}
                            </span>
                            <p
                                class="mt-0.5 line-clamp-1 text-xs text-surface-600 dark:text-surface-300"
                            >
                                {{ row.message.reply_to.body }}
                            </p>
                        </div>

                        <div
                            class="text-sm leading-relaxed break-words text-surface-700 dark:text-surface-300"
                        >
                            <span
                                v-for="(segment, s) in segmentsFor(row.message)"
                                :key="s"
                                :class="
                                    segment.type === 'text'
                                        ? 'text-surface-700 dark:text-surface-300'
                                        : segment.type === 'self'
                                          ? 'rounded bg-amber-200/70 px-1 text-amber-950 dark:bg-amber-400/30 dark:text-amber-100'
                                          : 'font-semibold text-primary-700 dark:text-primary-300'
                                "
                            >
                                {{ segment.text }}
                            </span>
                        </div>

                        <div
                            v-if="row.message.can_delete"
                            class="mt-1 flex justify-end"
                        >
                            <Button
                                variant="ghost"
                                size="sm"
                                class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300"
                                @click.stop="requestDelete(row.message)"
                            >
                                Hapus
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Composer -->
        <div
            class="relative border-t border-surface-200 bg-white p-4 dark:border-surface-800 dark:bg-surface-900"
        >
            <!-- popover mention -->
            <div
                v-if="mentionOpen && filteredMentionUsers.length"
                class="absolute bottom-full left-0 z-20 mb-2 w-64 rounded-xl border border-surface-200 bg-white shadow-lg dark:border-surface-800 dark:bg-surface-900"
                role="listbox"
                aria-label="Sebutkan anggota tim"
            >
                <div
                    v-for="(user, index) in filteredMentionUsers"
                    :key="user.id"
                    role="option"
                    :aria-selected="index === mentionIndex"
                    @mousedown.prevent="selectMention(user)"
                    class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm select-none hover:bg-surface-50 dark:hover:bg-surface-800"
                >
                    <Avatar
                        :src="user.avatar"
                        :initials="user.initials"
                        size="sm"
                    />
                    <span class="text-surface-900 dark:text-surface-100">
                        {{ user.name }}
                    </span>
                    <span
                        class="ml-auto text-[10px] text-surface-400 dark:text-surface-500"
                    >
                        {{ user.role_label }}
                    </span>
                </div>
            </div>

            <!-- preview quote reply -->
            <div
                v-if="replyTarget"
                class="mb-2 border-l-2 border-primary-300 pl-3 dark:border-primary-600"
            >
                <button
                    type="button"
                    class="mb-1 text-[10px] text-red-500 hover:underline"
                    @click="replyTarget = null"
                >
                    <X class="inline h-3 w-3" /> Batal
                </button>
                <span
                    class="text-[10px] font-semibold text-primary-700 dark:text-primary-400"
                >
                    {{ replyTarget.user.name }}
                </span>
                <p
                    class="mt-0.5 line-clamp-1 text-xs text-surface-600 dark:text-surface-300"
                >
                    {{ replyTarget.body }}
                </p>
            </div>

            <form @submit.prevent="sendMessage" class="flex items-end gap-2">
                <textarea
                    v-model="draft"
                    ref="composer"
                    @input="handleComposerInput"
                    @keydown="handleComposerKeydown"
                    rows="1"
                    min-h-11
                    class="min-w-0 flex-1 resize-none text-sm text-surface-900 outline-none placeholder:text-surface-400 dark:text-surface-100 dark:placeholder:text-surface-500"
                    placeholder="Ketik pesan di sini…"
                ></textarea>
                <p
                    class="text-[10px] whitespace-nowrap text-surface-400 dark:text-surface-500"
                >
                    Enter kirim · Shift+Enter baris baru · @ untuk menyebut
                </p>
                <Button
                    type="submit"
                    :loading="sending"
                    :disabled="!draft.trim()"
                >
                    <Send class="h-4 w-4" />
                </Button>
            </form>
        </div>

        <!-- 4. Modal hapus -->
        <Modal
            :open="deleteOpen"
            title="Hapus pesan?"
            @close="
                deleteOpen = false;
                deleteTarget = null;
            "
        >
            <div class="text-sm text-surface-600 dark:text-surface-300">
                Yakinkan menghapus pesan ini? Tindakan tidak dapat dibatalkan.
            </div>
            <template #footer>
                <Button
                    variant="secondary"
                    @click="
                        deleteOpen = false;
                        deleteTarget = null;
                    "
                >
                    Batal
                </Button>
                <Button
                    variant="destructive"
                    :loading="deleting"
                    @click="confirmDelete"
                >
                    Hapus
                </Button>
            </template>
        </Modal>
    </div>
</template>
