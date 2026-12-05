<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    MessageSquare,
    Pencil,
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
const NEAR_BOTTOM_PX = 80;
const COMPOSER_MAX_HEIGHT_PX = 128;

const messages = ref<ChatMessage[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);
const sending = ref(false);
const savingEdit = ref(false);
const draft = ref('');
const replyTarget = ref<ChatMessage | null>(null);
const editTarget = ref<ChatMessage | null>(null);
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
const showJumpButton = ref(false);
const newMessagesBelow = ref(0);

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

const isEditing = computed<boolean>(() => editTarget.value !== null);

const lastMessageId = computed<number>(() =>
    messages.value.length
        ? Math.max(...messages.value.map((message) => message.id))
        : 0,
);

const filteredMentionUsers = computed<ChatUser[]>(() => {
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

function isOwnMessage(message: ChatMessage): boolean {
    return message.user_id === currentUserId.value;
}

async function fetchMessages(): Promise<void> {
    loading.value = true;
    loadError.value = null;

    try {
        const response = await api.get<ChatResponse>('/chat');
        messages.value = response.data.messages;
    } catch {
        loadError.value = 'Gagal memuat pesan.';
        const { error } = useToast();
        error('Gagal memuat pesan', 'Coba lagi nanti.');
    } finally {
        loading.value = false;
    }

    await nextTick();
    scrollToBottom();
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
        if (!incoming.length) return;

        const shouldStickToBottom = isNearBottom();
        messages.value = [...messages.value, ...incoming];

        if (shouldStickToBottom) {
            await nextTick();
            scrollToBottom();
        } else {
            newMessagesBelow.value += incoming.length;
            showJumpButton.value = true;
        }
    } catch {
        // diam: tidak ada toast saat polling gagal
    } finally {
        pollInFlight = false;
    }
}

function mentionIdsFromDraft(body: string): number[] {
    return appliedMentions.value
        .filter((user) => body.includes('@' + user.name))
        .map((user) => user.id);
}

async function sendMessage(): Promise<void> {
    const body = draft.value.trim();

    if (!body || sending.value) return;

    sending.value = true;

    try {
        const response = await api.post<{ message: ChatMessage }>('/chat', {
            body,
            reply_to_id: replyTarget.value?.id ?? null,
            mention_ids: mentionIdsFromDraft(body),
        });

        messages.value = [...messages.value, response.data.message];
        resetComposer();

        const { success } = useToast();
        success('Pesan terkirim');

        await nextTick();
        scrollToBottom(true);
    } catch {
        const { error } = useToast();
        error('Gagal mengirim pesan', 'Coba lagi.');
    } finally {
        sending.value = false;
    }
}

function submitComposer(): void {
    if (isEditing.value) {
        void saveEdit();
        return;
    }

    void sendMessage();
}

function startEdit(message: ChatMessage): void {
    if (!message.can_edit) return;

    editTarget.value = message;
    replyTarget.value = null;
    draft.value = message.body;
    appliedMentions.value = props.mentionableUsers.filter((user) =>
        message.mentions.includes(user.id),
    );
    mentionOpen.value = false;

    void nextTick(() => {
        autoGrowComposer();
        const textarea = composer.value;
        if (!textarea) return;
        textarea.focus();
        const end = textarea.value.length;
        textarea.setSelectionRange(end, end);
    });
}

function cancelEdit(): void {
    editTarget.value = null;
    resetComposer();
}

async function saveEdit(): Promise<void> {
    const target = editTarget.value;
    const body = draft.value.trim();

    if (!target || !body || savingEdit.value) return;

    savingEdit.value = true;

    try {
        const response = await api.patch<{ message: ChatMessage }>(
            `/chat/${target.id}`,
            {
                body,
                mention_ids: mentionIdsFromDraft(body),
            },
        );

        const updated = response.data.message;
        messages.value = messages.value.map((message) =>
            message.id === updated.id ? updated : message,
        );

        editTarget.value = null;
        resetComposer();

        const { success } = useToast();
        success('Pesan diperbarui');
    } catch {
        const { error } = useToast();
        error('Gagal menyimpan perubahan', 'Coba lagi.');
    } finally {
        savingEdit.value = false;
    }
}

function resetComposer(): void {
    draft.value = '';
    replyTarget.value = null;
    appliedMentions.value = [];
    mentionOpen.value = false;

    if (composer.value) {
        composer.value.style.height = 'auto';
    }
}

function startReply(message: ChatMessage): void {
    editTarget.value = null;
    resetComposer();
    replyTarget.value = message;

    void nextTick(() => composer.value?.focus());
}

function cancelReply(): void {
    replyTarget.value = null;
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
        mentionIndex.value = 0;
    } else {
        mentionOpen.value = false;
    }

    autoGrowComposer();
}

function handleComposerKeydown(event: KeyboardEvent): void {
    const options = filteredMentionUsers.value;

    if (mentionOpen.value && event.key === 'Escape') {
        event.preventDefault();
        mentionOpen.value = false;
        return;
    }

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
        }

        return;
    }

    if (event.key === 'Escape') {
        if (isEditing.value) {
            event.preventDefault();
            cancelEdit();
            return;
        }

        if (replyTarget.value) {
            event.preventDefault();
            cancelReply();
            return;
        }
    }

    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        submitComposer();
    }
}

function selectMention(user: ChatUser): void {
    const textarea = composer.value;
    const value = draft.value;
    const caret = textarea?.selectionStart ?? value.length;
    const before = value.slice(0, caret);
    const match = before.match(/(?:^|\s)@([\p{L}\p{N}._-]*)$/u);
    const start = match ? caret - match[1].length - 1 : mentionStart.value;
    const replacement = `@${user.name} `;
    const nextValue = value.slice(0, start) + replacement + value.slice(caret);

    draft.value = nextValue;
    mentionOpen.value = false;

    if (!appliedMentions.value.some((item) => item.id === user.id)) {
        appliedMentions.value = [...appliedMentions.value, user];
    }

    const nextCaret = start + replacement.length;

    void nextTick(() => {
        autoGrowComposer();
        const element = composer.value;
        if (!element) return;
        element.focus();
        element.setSelectionRange(nextCaret, nextCaret);
    });
}

function autoGrowComposer(): void {
    const element = composer.value;
    if (!element) return;

    element.style.height = 'auto';
    element.style.height = `${Math.min(element.scrollHeight, COMPOSER_MAX_HEIGHT_PX)}px`;
}

function isNearBottom(): boolean {
    const element = stream.value;
    if (!element) return true;

    return (
        element.scrollHeight - element.scrollTop - element.clientHeight <=
        NEAR_BOTTOM_PX
    );
}

function scrollToBottom(smooth = false): void {
    const element = stream.value;
    if (!element) return;

    element.scrollTo({
        top: element.scrollHeight,
        behavior: smooth ? 'smooth' : 'auto',
    });

    showJumpButton.value = false;
    newMessagesBelow.value = 0;
}

function handleStreamScroll(): void {
    if (isNearBottom()) {
        showJumpButton.value = false;
        newMessagesBelow.value = 0;
    }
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

        const user = users.find((item) => item.name === match[1]);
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

function segmentClass(segment: Segment, message: ChatMessage): string {
    if (segment.type === 'text') return '';

    if (isOwnMessage(message)) {
        return segment.type === 'self'
            ? 'rounded bg-white/20 px-1 font-semibold text-white'
            : 'font-semibold text-white underline decoration-white/40';
    }

    return segment.type === 'self'
        ? 'rounded bg-amber-200/70 px-1 text-amber-950 dark:bg-amber-400/30 dark:text-amber-100'
        : 'font-semibold text-primary-700 dark:text-primary-300';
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
</script>

<template>
    <div
        class="flex h-[calc(100dvh-10.5rem)] min-h-[28rem] flex-col overflow-hidden"
    >
        <!-- 1. Header channel -->
        <div
            class="flex shrink-0 flex-col gap-1.5 border-b border-surface-200 pb-3 dark:border-surface-800"
        >
            <div class="flex items-center gap-2">
                <MessageSquare
                    class="h-5 w-5 text-primary-600 dark:text-primary-400"
                />
                <span
                    class="text-xs font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                >
                    #global-chat
                </span>
            </div>
            <p class="text-xs text-surface-400 dark:text-surface-500">
                Global Chat · sinkron tiap 4 detik
            </p>
        </div>

        <!-- 2. Area pesan: satu-satunya bagian yang scroll -->
        <div
            ref="stream"
            class="min-h-0 flex-1 space-y-2 overflow-y-auto p-4"
            @scroll="handleStreamScroll"
        >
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
                <div
                    v-else-if="row.type === 'message'"
                    class="mb-2 flex w-full gap-2"
                    :class="
                        isOwnMessage(row.message)
                            ? 'flex-row-reverse'
                            : 'flex-row'
                    "
                >
                    <div v-if="!row.grouped" class="shrink-0">
                        <Avatar
                            :src="row.message.user.avatar"
                            :initials="row.message.user.initials"
                            size="sm"
                        />
                    </div>
                    <div v-else class="w-8 shrink-0"></div>

                    <div
                        class="flex max-w-[75%] min-w-0 flex-col"
                        :class="
                            isOwnMessage(row.message)
                                ? 'items-end'
                                : 'items-start'
                        "
                    >
                        <div
                            v-if="!row.grouped"
                            class="mb-0.5 flex items-center gap-1.5"
                        >
                            <span
                                class="text-sm font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ row.message.user.name }}
                            </span>
                        </div>

                        <div
                            v-if="row.message.reply_to"
                            class="mb-1 w-full rounded-md border-l-2 border-surface-300 bg-surface-50 px-2 py-1 dark:border-surface-600 dark:bg-surface-800/60"
                        >
                            <span
                                class="text-[10px] font-semibold text-surface-500 dark:text-surface-400"
                            >
                                Balas ke
                                {{ row.message.reply_to.user_name }}
                            </span>
                            <p
                                class="line-clamp-1 text-xs text-surface-600 dark:text-surface-300"
                            >
                                {{ row.message.reply_to.body }}
                            </p>
                        </div>

                        <div
                            class="rounded-2xl px-3 py-2 text-sm leading-relaxed break-words whitespace-pre-wrap"
                            :class="
                                isOwnMessage(row.message)
                                    ? 'bg-primary-600 text-white'
                                    : 'bg-surface-100 text-surface-700 dark:bg-surface-800 dark:text-surface-200'
                            "
                        >
                            <span
                                v-for="(segment, s) in segmentsFor(row.message)"
                                :key="s"
                                :class="segmentClass(segment, row.message)"
                            >
                                {{ segment.text }}
                            </span>
                        </div>

                        <div
                            class="mt-1 flex flex-wrap items-center gap-1"
                            :class="
                                isOwnMessage(row.message)
                                    ? 'justify-end'
                                    : 'justify-start'
                            "
                        >
                            <span
                                class="text-[10px] text-surface-400 dark:text-surface-500"
                            >
                                {{ timeLabel(row.message.created_at) }}
                            </span>
                            <span
                                v-if="row.message.edited_at"
                                class="text-[10px] text-surface-400 dark:text-surface-500"
                            >
                                (diedit)
                            </span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-surface-100 hover:text-primary-700 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-primary-300"
                                @click="startReply(row.message)"
                            >
                                <Reply class="h-3 w-3" />
                                Balas
                            </button>
                            <button
                                v-if="row.message.can_edit"
                                type="button"
                                class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-surface-100 hover:text-primary-700 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-primary-300"
                                @click="startEdit(row.message)"
                            >
                                <Pencil class="h-3 w-3" />
                                Edit
                            </button>
                            <button
                                v-if="row.message.can_delete"
                                type="button"
                                class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[11px] font-medium text-red-500 transition-colors hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/40 dark:hover:text-red-300"
                                @click="requestDelete(row.message)"
                            >
                                <Trash2 class="h-3 w-3" />
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Composer -->
        <div
            class="relative shrink-0 border-t border-surface-200 bg-white p-4 dark:border-surface-800 dark:bg-surface-900"
        >
            <!-- tombol lompat ke pesan baru -->
            <button
                v-if="showJumpButton && !mentionOpen"
                type="button"
                class="absolute bottom-full left-1/2 z-10 mb-2 inline-flex -translate-x-1/2 items-center gap-1 rounded-full bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white shadow-lg transition-colors hover:bg-primary-700"
                @click="scrollToBottom(true)"
            >
                <ArrowDown class="h-3.5 w-3.5" />
                {{
                    newMessagesBelow > 0
                        ? `${newMessagesBelow} pesan baru`
                        : 'Pesan baru'
                }}
            </button>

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
                    class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm select-none hover:bg-surface-50 dark:hover:bg-surface-800"
                    @mousedown.prevent="selectMention(user)"
                >
                    <Avatar
                        :src="user.avatar"
                        :initials="user.initials"
                        size="sm"
                    />
                    <span class="text-surface-900 dark:text-surface-100">
                        {{ user.name }}
                    </span>
                </div>
            </div>

            <!-- banner mode edit -->
            <div
                v-if="editTarget"
                class="mb-2 flex items-start justify-between gap-2 rounded-lg border border-primary-200 bg-primary-50 px-3 py-2 dark:border-primary-800 dark:bg-primary-950/40"
            >
                <div class="min-w-0">
                    <span
                        class="text-xs font-semibold text-primary-700 dark:text-primary-300"
                    >
                        Mengedit pesan
                    </span>
                    <p
                        class="line-clamp-1 text-xs text-primary-600/80 dark:text-primary-400/80"
                    >
                        {{ editTarget.body }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded p-0.5 text-primary-600 hover:bg-primary-100 dark:text-primary-300 dark:hover:bg-primary-900/40"
                    aria-label="Batal mengedit"
                    @click="cancelEdit"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- preview quote reply -->
            <div
                v-if="replyTarget"
                class="mb-2 flex items-start gap-2 rounded-lg border-l-2 border-primary-400 bg-surface-50 px-3 py-2 dark:bg-surface-800/60"
            >
                <div class="min-w-0 flex-1">
                    <span
                        class="text-[10px] font-semibold text-primary-700 dark:text-primary-300"
                    >
                        Membalas {{ replyTarget.user.name }}
                    </span>
                    <p
                        class="line-clamp-1 text-xs text-surface-600 dark:text-surface-300"
                    >
                        {{ replyTarget.body }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded p-0.5 text-surface-500 hover:bg-surface-200 dark:text-surface-400 dark:hover:bg-surface-700"
                    aria-label="Batal membalas"
                    @click="cancelReply"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <form @submit.prevent="submitComposer" class="flex flex-col gap-2">
                <textarea
                    ref="composer"
                    v-model="draft"
                    rows="1"
                    class="max-h-32 min-h-11 w-full resize-none overflow-y-auto rounded-xl border border-surface-200 bg-white px-3 py-2.5 text-sm text-surface-900 outline-none placeholder:text-surface-400 focus:border-primary-400 dark:border-surface-700 dark:bg-surface-950 dark:text-surface-100 dark:placeholder:text-surface-500"
                    placeholder="Ketik pesan untuk seluruh workspace…"
                    @input="handleComposerInput"
                    @keydown="handleComposerKeydown"
                ></textarea>

                <div class="flex items-center justify-between gap-2">
                    <p
                        class="text-[10px] text-surface-400 dark:text-surface-500"
                    >
                        Enter kirim · Shift+Enter baris baru · @ untuk menyebut
                    </p>
                    <div class="flex items-center gap-2">
                        <template v-if="isEditing">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="cancelEdit"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                :loading="savingEdit"
                                :disabled="!draft.trim()"
                            >
                                Simpan
                            </Button>
                        </template>
                        <Button
                            v-else
                            type="submit"
                            :loading="sending"
                            :disabled="!draft.trim()"
                        >
                            <Send class="h-4 w-4" />
                        </Button>
                    </div>
                </div>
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
