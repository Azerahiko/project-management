<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    AtSign,
    Check,
    CheckCheck,
    Copy,
    Hash,
    MessageSquare,
    Pencil,
    RefreshCw,
    Reply,
    Search,
    Send,
    SlidersHorizontal,
    Smile,
    Trash2,
    Users,
    X,
} from '@lucide/vue';
import { useToast } from '@/composables/useToast';
import api from '@/lib/api';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import {
    QUICK_EMOJIS,
    formatClockTime,
    formatDateDivider,
    formatDateKey,
    parseMessageSegments,
    type MessageTextSegment,
} from './chatUtils';
import type {
    ChatMessage,
    ChatMessageFilter,
    ChatResponse,
    ChatUser,
} from '@/types';

const props = defineProps<{ mentionableUsers: ChatUser[] }>();

const POLL_INTERVAL_MS = 4000;
const GROUP_WINDOW_MS = 3 * 60 * 1000;
const NEAR_BOTTOM_PX = 84;
const COMPOSER_MAX_HEIGHT_PX = 132;
const MAX_BODY_LENGTH = 2000;

const page = usePage();
const { success, error: toastError } = useToast();

const currentUserId = computed<number | null>(
    () => page.props.auth?.user?.id ?? null,
);

// Messages & API state
const messages = ref<ChatMessage[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);
const sending = ref(false);
const savingEdit = ref(false);
const deleting = ref(false);

// Composer & interaction state
const draft = ref('');
const replyTarget = ref<ChatMessage | null>(null);
const editTarget = ref<ChatMessage | null>(null);
const deleteTarget = ref<ChatMessage | null>(null);
const deleteOpen = ref(false);
const appliedMentions = ref<ChatUser[]>([]);

// Popovers & filters
const activeFilter = ref<ChatMessageFilter>('all');
const selectedMemberId = ref<number | null>(null);
const searchOpen = ref(false);
const searchQuery = ref('');
const membersOpen = ref(false);
const memberSearch = ref('');
const prefsOpen = ref(false);
const emojiOpen = ref(false);
const mentionOpen = ref(false);
const mentionQuery = ref('');
const mentionStart = ref(0);
const mentionIndex = ref(0);
const copiedMessageId = ref<number | null>(null);

// Persisted preferences
const autoSync = ref(true);
const compactMode = ref(false);

// Scroll state
const showJumpButton = ref(false);
const newMessagesBelow = ref(0);

// Element refs
const rootRef = ref<HTMLElement | null>(null);
const streamRef = ref<HTMLElement | null>(null);
const composerRef = ref<HTMLTextAreaElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
const membersContainerRef = ref<HTMLElement | null>(null);
const prefsContainerRef = ref<HTMLElement | null>(null);
const emojiContainerRef = ref<HTMLElement | null>(null);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let pollInFlight = false;

const isEditing = computed(() => editTarget.value !== null);

const lastMessageId = computed<number>(() =>
    messages.value.length ? Math.max(...messages.value.map((m) => m.id)) : 0,
);

const selectedMember = computed<ChatUser | null>(() => {
    if (selectedMemberId.value === null) return null;
    return (
        props.mentionableUsers.find((u) => u.id === selectedMemberId.value) ??
        null
    );
});

const myMentionCount = computed<number>(() => {
    if (!currentUserId.value) return 0;
    return messages.value.filter((m) =>
        m.mentions.includes(currentUserId.value!),
    ).length;
});

const filteredMentionUsers = computed<ChatUser[]>(() => {
    const query = mentionQuery.value.toLowerCase();
    return props.mentionableUsers
        .filter((user) => user.name.toLowerCase().includes(query))
        .slice(0, 6);
});

const filteredDirectoryMembers = computed<ChatUser[]>(() => {
    const query = memberSearch.value.trim().toLowerCase();
    if (!query) return props.mentionableUsers;
    return props.mentionableUsers.filter((user) =>
        user.name.toLowerCase().includes(query),
    );
});

const filteredMessages = computed<ChatMessage[]>(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return messages.value.filter((msg) => {
        if (
            activeFilter.value === 'mentions' &&
            (!currentUserId.value ||
                !msg.mentions.includes(currentUserId.value))
        ) {
            return false;
        }
        if (activeFilter.value === 'replies' && !msg.reply_to) {
            return false;
        }
        if (
            activeFilter.value === 'mine' &&
            msg.user_id !== currentUserId.value
        ) {
            return false;
        }
        if (selectedMemberId.value !== null) {
            const memberId = selectedMemberId.value;
            if (msg.user_id !== memberId && !msg.mentions.includes(memberId)) {
                return false;
            }
        }
        if (query) {
            const matches =
                msg.body.toLowerCase().includes(query) ||
                msg.user.name.toLowerCase().includes(query);
            if (!matches) return false;
        }
        return true;
    });
});

const hasActiveFilters = computed(
    () =>
        activeFilter.value !== 'all' ||
        selectedMemberId.value !== null ||
        searchQuery.value.trim() !== '',
);

const filterTabs: Array<{ value: ChatMessageFilter; label: string }> = [
    { value: 'all', label: 'Semua' },
    { value: 'mentions', label: '@Mention saya' },
    { value: 'replies', label: 'Balasan' },
    { value: 'mine', label: 'Pesan saya' },
];

const chatRows = computed(() => {
    const rows: Array<
        | { type: 'date'; key: string; iso: string }
        | {
              type: 'message';
              key: string;
              message: ChatMessage;
              grouped: boolean;
          }
    > = [];
    let previous: ChatMessage | null = null;

    for (const message of filteredMessages.value) {
        if (
            !previous ||
            formatDateKey(previous.created_at) !==
                formatDateKey(message.created_at)
        ) {
            rows.push({
                type: 'date',
                key: `date-${formatDateKey(message.created_at)}-${message.id}`,
                iso: message.created_at,
            });
            previous = null;
        }

        const grouped = Boolean(
            previous &&
            previous.user_id === message.user_id &&
            formatDateKey(previous.created_at) ===
                formatDateKey(message.created_at) &&
            new Date(message.created_at).getTime() -
                new Date(previous.created_at).getTime() <
                GROUP_WINDOW_MS,
        );

        rows.push({
            type: 'message',
            key: `msg-${message.id}`,
            message,
            grouped,
        });
        previous = message;
    }

    return rows;
});

function isOwnMessage(message: ChatMessage): boolean {
    return (
        currentUserId.value !== null && message.user_id === currentUserId.value
    );
}

function segmentsFor(message: ChatMessage): MessageTextSegment[] {
    return parseMessageSegments(
        message.body,
        message.mentions,
        props.mentionableUsers,
        currentUserId.value,
    );
}

function segmentClass(segment: MessageTextSegment): string {
    if (segment.type === 'self') {
        return 'rounded bg-[#FFF3C4] px-1 py-0.5 font-semibold text-[#7A5200] dark:bg-[#FFC107]/25 dark:text-[#FFE082]';
    }
    if (segment.type === 'mention') {
        return 'rounded bg-[#47A389]/15 px-1 py-0.5 font-semibold text-[#1D5E4C] dark:bg-[#47A389]/25 dark:text-[#86D9C0]';
    }
    if (segment.type === 'link') {
        return 'font-medium text-[#1D6B55] underline decoration-[#47A389]/50 underline-offset-2 transition-colors hover:text-[#12493A] dark:text-[#7AD4BA] dark:hover:text-[#A3E5D1]';
    }
    return '';
}

function isNearBottom(): boolean {
    const element = streamRef.value;
    if (!element) return true;
    return (
        element.scrollHeight - element.scrollTop - element.clientHeight <=
        NEAR_BOTTOM_PX
    );
}

function scrollToBottom(smooth = false): void {
    const element = streamRef.value;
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

async function fetchMessages(scrollAfter = true): Promise<void> {
    loading.value = true;
    loadError.value = null;

    try {
        const response = await api.get<ChatResponse>('/chat');
        messages.value = response.data.messages;
    } catch {
        loadError.value = 'Gagal memuat pesan Global Chat.';
        toastError('Gagal memuat pesan', 'Periksa koneksi Anda dan coba lagi.');
    } finally {
        loading.value = false;
    }

    if (scrollAfter) {
        await nextTick();
        scrollToBottom(false);
    }
}

async function pollMessages(): Promise<void> {
    if (
        !autoSync.value ||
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
        const existingIds = new Set(messages.value.map((m) => m.id));
        const incoming = response.data.messages.filter(
            (m) => !existingIds.has(m.id),
        );
        if (!incoming.length) return;

        const shouldStick = isNearBottom();
        messages.value = [...messages.value, ...incoming];

        if (shouldStick) {
            await nextTick();
            scrollToBottom(true);
        } else {
            newMessagesBelow.value += incoming.length;
            showJumpButton.value = true;
        }
    } catch {
        // Silent fail during background polling
    } finally {
        pollInFlight = false;
    }
}

function mentionIdsFromDraft(body: string): number[] {
    return appliedMentions.value
        .filter((user) => body.includes(`@${user.name}`))
        .map((user) => user.id);
}

function autoGrowComposer(): void {
    const element = composerRef.value;
    if (!element) return;
    element.style.height = 'auto';
    element.style.height = `${Math.min(element.scrollHeight, COMPOSER_MAX_HEIGHT_PX)}px`;
}

function resetComposer(): void {
    draft.value = '';
    replyTarget.value = null;
    editTarget.value = null;
    appliedMentions.value = [];
    mentionOpen.value = false;
    emojiOpen.value = false;
    if (composerRef.value) {
        composerRef.value.style.height = 'auto';
    }
}

function insertTextAtCaret(snippet: string): void {
    const textarea = composerRef.value;
    const value = draft.value;
    const start = textarea?.selectionStart ?? value.length;
    const end = textarea?.selectionEnd ?? value.length;

    draft.value = value.slice(0, start) + snippet + value.slice(end);
    const nextCaret = start + snippet.length;

    void nextTick(() => {
        autoGrowComposer();
        if (!composerRef.value) return;
        composerRef.value.focus();
        composerRef.value.setSelectionRange(nextCaret, nextCaret);
    });
}

function mentionMemberInComposer(user: ChatUser): void {
    membersOpen.value = false;
    if (!appliedMentions.value.some((item) => item.id === user.id)) {
        appliedMentions.value = [...appliedMentions.value, user];
    }
    const needsSpace = draft.value.length > 0 && !/\s$/.test(draft.value);
    insertTextAtCaret(`${needsSpace ? ' ' : ''}@${user.name} `);
}

function filterByMember(user: ChatUser): void {
    selectedMemberId.value =
        selectedMemberId.value === user.id ? null : user.id;
    membersOpen.value = false;
}

function triggerMentionPopover(): void {
    emojiOpen.value = false;
    const needsSpace = draft.value.length > 0 && !/\s$/.test(draft.value);
    insertTextAtCaret(needsSpace ? ' @' : '@');
    void nextTick(() => {
        mentionOpen.value = true;
        mentionQuery.value = '';
        mentionStart.value = Math.max(0, draft.value.length - 1);
        mentionIndex.value = 0;
    });
}

function selectMention(user: ChatUser): void {
    const textarea = composerRef.value;
    const value = draft.value;
    const caret = textarea?.selectionStart ?? value.length;
    const before = value.slice(0, caret);
    const match = before.match(/(?:^|\s)@([\p{L}\p{N}._-]*)$/u);
    const start = match ? caret - match[1].length - 1 : mentionStart.value;
    const replacement = `@${user.name} `;

    draft.value = value.slice(0, start) + replacement + value.slice(caret);
    mentionOpen.value = false;

    if (!appliedMentions.value.some((item) => item.id === user.id)) {
        appliedMentions.value = [...appliedMentions.value, user];
    }

    const nextCaret = start + replacement.length;
    void nextTick(() => {
        autoGrowComposer();
        if (!composerRef.value) return;
        composerRef.value.focus();
        composerRef.value.setSelectionRange(nextCaret, nextCaret);
    });
}

function selectEmoji(emoji: string): void {
    insertTextAtCaret(emoji);
    emojiOpen.value = false;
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

    if (emojiOpen.value && event.key === 'Escape') {
        event.preventDefault();
        emojiOpen.value = false;
        return;
    }

    if (mentionOpen.value && event.key === 'Escape') {
        event.preventDefault();
        mentionOpen.value = false;
        return;
    }

    if (mentionOpen.value && options.length) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            mentionIndex.value = (mentionIndex.value + 1) % options.length;
            return;
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            mentionIndex.value =
                (mentionIndex.value - 1 + options.length) % options.length;
            return;
        }
        if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            selectMention(options[mentionIndex.value]);
            return;
        }
    }

    if (event.key === 'Escape') {
        if (isEditing.value) {
            event.preventDefault();
            resetComposer();
            return;
        }
        if (replyTarget.value) {
            event.preventDefault();
            replyTarget.value = null;
            return;
        }
    }

    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        submitComposer();
    }
}

async function sendMessage(): Promise<void> {
    const body = draft.value.trim();
    if (!body || body.length > MAX_BODY_LENGTH || sending.value) return;

    sending.value = true;

    try {
        const response = await api.post<{ message: ChatMessage }>('/chat', {
            body,
            reply_to_id: replyTarget.value?.id ?? null,
            mention_ids: mentionIdsFromDraft(body),
        });

        messages.value = [...messages.value, response.data.message];
        resetComposer();

        await nextTick();
        scrollToBottom(true);
    } catch {
        toastError('Gagal mengirim pesan', 'Silakan coba lagi.');
    } finally {
        sending.value = false;
    }
}

async function saveEdit(): Promise<void> {
    const target = editTarget.value;
    const body = draft.value.trim();
    if (!target || !body || body.length > MAX_BODY_LENGTH || savingEdit.value) {
        return;
    }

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
        messages.value = messages.value.map((m) =>
            m.id === updated.id ? updated : m,
        );
        resetComposer();
        success('Pesan diperbarui');
    } catch {
        toastError('Gagal menyimpan perubahan', 'Silakan coba lagi.');
    } finally {
        savingEdit.value = false;
    }
}

function submitComposer(): void {
    if (isEditing.value) {
        void saveEdit();
        return;
    }
    void sendMessage();
}

function startReply(message: ChatMessage): void {
    editTarget.value = null;
    replyTarget.value = message;
    void nextTick(() => composerRef.value?.focus());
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
    emojiOpen.value = false;

    void nextTick(() => {
        autoGrowComposer();
        const textarea = composerRef.value;
        if (!textarea) return;
        textarea.focus();
        const end = textarea.value.length;
        textarea.setSelectionRange(end, end);
    });
}

function requestDelete(message: ChatMessage): void {
    deleteTarget.value = message;
    deleteOpen.value = true;
}

function closeDeleteModal(): void {
    if (deleting.value) return;
    deleteOpen.value = false;
    deleteTarget.value = null;
}

async function confirmDelete(): Promise<void> {
    const target = deleteTarget.value;
    if (!target || deleting.value) return;

    deleting.value = true;

    try {
        await api.delete(`/chat/${target.id}`);
        messages.value = messages.value.filter((m) => m.id !== target.id);
        success('Pesan dihapus');
    } catch {
        toastError('Gagal menghapus pesan', 'Silakan coba lagi.');
    } finally {
        deleting.value = false;
        deleteTarget.value = null;
        deleteOpen.value = false;
    }
}

async function copyMessage(message: ChatMessage): Promise<void> {
    try {
        await navigator.clipboard.writeText(message.body);
        copiedMessageId.value = message.id;
        success('Pesan disalin');
        setTimeout(() => {
            if (copiedMessageId.value === message.id) {
                copiedMessageId.value = null;
            }
        }, 1800);
    } catch {
        toastError('Gagal menyalin pesan');
    }
}

function toggleSearch(): void {
    searchOpen.value = !searchOpen.value;
    if (searchOpen.value) {
        void nextTick(() => searchInputRef.value?.focus());
    } else {
        searchQuery.value = '';
    }
}

function resetFilters(): void {
    activeFilter.value = 'all';
    selectedMemberId.value = null;
    searchQuery.value = '';
}

function handleDocumentClick(event: MouseEvent): void {
    const target = event.target as Node | null;
    if (!target) return;

    if (
        membersOpen.value &&
        membersContainerRef.value &&
        !membersContainerRef.value.contains(target)
    ) {
        membersOpen.value = false;
    }

    if (
        prefsOpen.value &&
        prefsContainerRef.value &&
        !prefsContainerRef.value.contains(target)
    ) {
        prefsOpen.value = false;
    }

    if (
        emojiOpen.value &&
        emojiContainerRef.value &&
        !emojiContainerRef.value.contains(target)
    ) {
        emojiOpen.value = false;
    }
}

function handleGlobalKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        membersOpen.value = false;
        prefsOpen.value = false;
        emojiOpen.value = false;
    }
}

watch(autoSync, (value) => {
    try {
        localStorage.setItem('chat.autoSync', value ? '1' : '0');
    } catch {
        // ignore storage errors
    }
});

watch(compactMode, (value) => {
    try {
        localStorage.setItem('chat.compactMode', value ? '1' : '0');
    } catch {
        // ignore storage errors
    }
});

onMounted(() => {
    if (typeof window !== 'undefined') {
        try {
            const savedAutoSync = localStorage.getItem('chat.autoSync');
            if (savedAutoSync !== null) autoSync.value = savedAutoSync === '1';

            const savedCompact = localStorage.getItem('chat.compactMode');
            if (savedCompact !== null) compactMode.value = savedCompact === '1';
        } catch {
            // ignore storage errors
        }

        document.addEventListener('mousedown', handleDocumentClick);
        window.addEventListener('keydown', handleGlobalKeydown);
    }

    void fetchMessages(true);
    pollTimer = setInterval(() => {
        void pollMessages();
    }, POLL_INTERVAL_MS);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    if (typeof window !== 'undefined') {
        document.removeEventListener('mousedown', handleDocumentClick);
        window.removeEventListener('keydown', handleGlobalKeydown);
    }
});
</script>

<template>
    <div
        ref="rootRef"
        class="relative flex h-full min-h-0 w-full flex-col overflow-hidden bg-white dark:bg-[#0D1117]"
    >
        <!-- 1. Clean Top Header Bar (56px, flush with TopBar & Sidebar) -->
        <header
            class="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-surface-200/90 bg-white px-4 sm:px-6 dark:border-surface-800/90 dark:bg-[#0D1117]"
        >
            <div class="flex min-w-0 items-center gap-3">
                <span
                    class="grid h-8.5 w-8.5 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/16 dark:text-[#7AD4BA]"
                    aria-hidden="true"
                >
                    <Hash class="h-4 w-4" />
                </span>

                <div class="min-w-0">
                    <h1
                        class="truncate text-[15px] font-bold tracking-tight text-surface-950 dark:text-surface-50"
                    >
                        Global Chat
                    </h1>
                    <p
                        class="truncate text-[11.5px] text-surface-500 dark:text-surface-400"
                    >
                        Ruang obrolan seluruh anggota workspace ·
                        {{ mentionableUsers.length }} anggota
                    </p>
                </div>
            </div>

            <!-- Right Utilities: Team Members Popover + Search + Refresh + Display Prefs -->
            <div class="flex shrink-0 items-center gap-1.5">
                <!-- Interactive Overlapping Member Avatar Stack Popover -->
                <div
                    v-if="mentionableUsers.length > 0"
                    ref="membersContainerRef"
                    class="relative"
                >
                    <button
                        type="button"
                        class="flex h-8.5 items-center gap-2 rounded-lg border border-surface-200/90 bg-[#FAFBFC] px-2 transition hover:border-[#47A389]/50 hover:bg-[#F2FAF7] dark:border-surface-800 dark:bg-[#131922] dark:hover:border-[#47A389]/50"
                        :aria-expanded="membersOpen"
                        aria-label="Lihat daftar anggota tim"
                        title="Anggota tim di Global Chat"
                        @click="
                            membersOpen = !membersOpen;
                            prefsOpen = false;
                        "
                    >
                        <div class="hidden items-center -space-x-1.5 sm:flex">
                            <Avatar
                                v-for="member in mentionableUsers.slice(0, 4)"
                                :key="member.id"
                                :src="member.avatar"
                                :initials="member.initials"
                                :alt="member.name"
                                size="xs"
                                class="!h-6 !w-6 !rounded-full ring-2 ring-[#FAFBFC] dark:ring-[#131922]"
                            />
                        </div>
                        <Users
                            class="h-3.5 w-3.5 text-surface-500 sm:hidden dark:text-surface-400"
                            aria-hidden="true"
                        />
                        <span
                            class="font-mono text-[11px] font-semibold text-surface-700 tabular-nums dark:text-surface-200"
                        >
                            {{ mentionableUsers.length }}
                        </span>
                    </button>

                    <!-- Team Members Dropdown Popover -->
                    <div
                        v-if="membersOpen"
                        class="absolute top-full right-0 z-30 mt-2 w-72 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-floating dark:border-surface-800 dark:bg-[#141A23]"
                        role="dialog"
                        aria-label="Daftar anggota Global Chat"
                    >
                        <div
                            class="flex items-center justify-between border-b border-surface-100 px-3.5 py-2.5 dark:border-surface-800"
                        >
                            <span
                                class="text-xs font-bold text-surface-900 dark:text-surface-100"
                            >
                                Anggota Workspace
                            </span>
                            <span
                                class="font-mono text-[10.5px] font-semibold text-surface-400 tabular-nums"
                            >
                                {{ mentionableUsers.length }} aktif
                            </span>
                        </div>

                        <div
                            class="border-b border-surface-100 p-2 dark:border-surface-800"
                        >
                            <input
                                v-model="memberSearch"
                                type="search"
                                placeholder="Cari anggota..."
                                aria-label="Cari anggota tim"
                                class="h-8 w-full rounded-lg bg-[#F3F5F7] px-2.5 text-xs text-surface-900 placeholder-surface-400 focus:outline-hidden dark:bg-[#0D1117] dark:text-surface-100"
                            />
                        </div>

                        <div class="max-h-64 overflow-y-auto p-1.5">
                            <div
                                v-for="member in filteredDirectoryMembers"
                                :key="member.id"
                                class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 transition hover:bg-[#F4F6F8] dark:hover:bg-[#1B2330]"
                            >
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center gap-2 text-left"
                                    :title="`Filter pesan ${member.name}`"
                                    @click="filterByMember(member)"
                                >
                                    <Avatar
                                        :src="member.avatar"
                                        :initials="member.initials"
                                        :alt="member.name"
                                        size="xs"
                                        class="shrink-0 !rounded-full"
                                    />
                                    <span
                                        class="truncate text-xs"
                                        :class="
                                            selectedMemberId === member.id
                                                ? 'font-semibold text-[#1D5E4C] dark:text-[#7AD4BA]'
                                                : 'font-medium text-surface-800 dark:text-surface-200'
                                        "
                                    >
                                        {{ member.name }}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    class="shrink-0 rounded-md px-2 py-1 text-[10.5px] font-semibold text-[#2A6A58] transition hover:bg-[#EAF6F2] dark:text-[#7AD4BA] dark:hover:bg-[#47A389]/18"
                                    @click="mentionMemberInComposer(member)"
                                >
                                    @Sebut
                                </button>
                            </div>

                            <p
                                v-if="filteredDirectoryMembers.length === 0"
                                class="py-4 text-center text-xs text-surface-400"
                            >
                                Anggota tidak ditemukan.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Search Toggle -->
                <button
                    type="button"
                    class="grid h-8.5 w-8.5 place-items-center rounded-lg transition-colors"
                    :class="
                        searchOpen
                            ? 'bg-[#EAF6F2] text-[#1D5E4C] dark:bg-[#47A389]/18 dark:text-[#7AD4BA]'
                            : 'text-surface-500 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100'
                    "
                    :aria-pressed="searchOpen"
                    aria-label="Cari pesan di Global Chat"
                    title="Cari pesan"
                    @click="toggleSearch"
                >
                    <Search class="h-4 w-4" />
                </button>

                <!-- Refresh -->
                <button
                    type="button"
                    class="grid h-8.5 w-8.5 place-items-center rounded-lg text-surface-500 transition-colors hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                    aria-label="Muat ulang pesan"
                    title="Muat ulang pesan"
                    @click="fetchMessages(false)"
                >
                    <RefreshCw
                        class="h-4 w-4"
                        :class="loading ? 'animate-spin text-[#47A389]' : ''"
                    />
                </button>

                <!-- Display Preferences Popover -->
                <div ref="prefsContainerRef" class="relative">
                    <button
                        type="button"
                        class="grid h-8.5 w-8.5 place-items-center rounded-lg transition-colors"
                        :class="
                            prefsOpen
                                ? 'bg-[#EAF6F2] text-[#1D5E4C] dark:bg-[#47A389]/18 dark:text-[#7AD4BA]'
                                : 'text-surface-500 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100'
                        "
                        :aria-expanded="prefsOpen"
                        aria-label="Preferensi tampilan obrolan"
                        title="Preferensi obrolan"
                        @click="
                            prefsOpen = !prefsOpen;
                            membersOpen = false;
                        "
                    >
                        <SlidersHorizontal class="h-4 w-4" />
                    </button>

                    <div
                        v-if="prefsOpen"
                        class="absolute top-full right-0 z-30 mt-2 w-64 space-y-2 rounded-xl border border-surface-200/90 bg-white p-3 shadow-floating dark:border-surface-800 dark:bg-[#141A23]"
                        role="dialog"
                        aria-label="Preferensi Global Chat"
                    >
                        <p
                            class="text-[11px] font-bold tracking-wider text-surface-400 uppercase"
                        >
                            Preferensi Obrolan
                        </p>

                        <div
                            class="flex items-center justify-between gap-2 rounded-lg bg-[#F7F8FA] px-2.5 py-2 dark:bg-[#0D1117]"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-xs font-medium text-surface-800 dark:text-surface-200"
                                >
                                    Sinkron otomatis
                                </p>
                                <p class="text-[10.5px] text-surface-400">
                                    Perbarui tiap 4 detik
                                </p>
                            </div>
                            <Toggle
                                v-model="autoSync"
                                label="Aktifkan sinkron otomatis"
                            />
                        </div>

                        <div
                            class="flex items-center justify-between gap-2 rounded-lg bg-[#F7F8FA] px-2.5 py-2 dark:bg-[#0D1117]"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-xs font-medium text-surface-800 dark:text-surface-200"
                                >
                                    Mode ringkas
                                </p>
                                <p class="text-[10.5px] text-surface-400">
                                    Padatkan jarak pesan
                                </p>
                            </div>
                            <Toggle
                                v-model="compactMode"
                                label="Aktifkan mode ringkas"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- 2. Clean Filter Sub-bar -->
        <div
            class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-surface-100 bg-[#FAFBFC] px-4 py-2 sm:px-6 dark:border-surface-800/80 dark:bg-[#10151D]"
        >
            <div
                class="no-scrollbar flex items-center gap-1 overflow-x-auto"
                role="tablist"
                aria-label="Filter pesan Global Chat"
            >
                <button
                    v-for="tab in filterTabs"
                    :key="tab.value"
                    type="button"
                    role="tab"
                    :aria-selected="activeFilter === tab.value"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1 text-[11.5px] font-medium whitespace-nowrap transition-colors"
                    :class="
                        activeFilter === tab.value
                            ? 'bg-surface-950 font-semibold text-white dark:bg-[#47A389] dark:text-[#071A14]'
                            : 'text-surface-600 hover:bg-surface-200/70 hover:text-surface-950 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100'
                    "
                    @click="activeFilter = tab.value"
                >
                    <span>{{ tab.label }}</span>
                    <span
                        v-if="tab.value === 'mentions' && myMentionCount > 0"
                        class="py-0.2 rounded-full px-1.5 font-mono text-[10px] font-bold tabular-nums"
                        :class="
                            activeFilter === 'mentions'
                                ? 'bg-white/20 text-white dark:bg-black/20 dark:text-[#071A14]'
                                : 'bg-[#FFF8DF] text-[#8A5D00] dark:bg-[#FFC107]/18 dark:text-[#FFD54F]'
                        "
                    >
                        {{ myMentionCount }}
                    </span>
                </button>

                <!-- Active Member Filter Chip -->
                <div
                    v-if="selectedMember"
                    class="ml-1 inline-flex shrink-0 items-center gap-1.5 rounded-md border border-[#47A389]/35 bg-[#EAF6F2] px-2 py-0.5 text-[11px] font-semibold text-[#184B3D] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]"
                >
                    <span>{{ selectedMember.name }}</span>
                    <button
                        type="button"
                        class="rounded px-1 text-[10px] underline decoration-[#47A389]/60 hover:bg-[#47A389]/15"
                        @click="mentionMemberInComposer(selectedMember)"
                    >
                        @Sebut
                    </button>
                    <button
                        type="button"
                        class="rounded p-0.5 hover:bg-[#47A389]/20"
                        aria-label="Hapus filter anggota"
                        @click="selectedMemberId = null"
                    >
                        <X class="h-3 w-3" />
                    </button>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2.5">
                <span
                    class="font-mono text-[11px] text-surface-400 tabular-nums dark:text-surface-500"
                >
                    <template v-if="hasActiveFilters">
                        {{ filteredMessages.length }} dari {{ messages.length }}
                        pesan
                    </template>
                    <template v-else> {{ messages.length }} pesan </template>
                </span>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="text-[11px] font-semibold text-[#2A6A58] hover:underline dark:text-[#7AD4BA]"
                    @click="resetFilters"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- Expandable Inline Search Strip -->
        <div
            v-if="searchOpen"
            class="flex shrink-0 items-center gap-2 border-b border-surface-200/80 bg-[#F4F6F8] px-4 py-2 sm:px-6 dark:border-surface-800 dark:bg-[#131922]"
        >
            <Search
                class="h-3.5 w-3.5 shrink-0 text-surface-400"
                aria-hidden="true"
            />
            <input
                ref="searchInputRef"
                v-model="searchQuery"
                type="search"
                placeholder="Cari pesan atau nama pengirim..."
                aria-label="Cari pesan di Global Chat"
                class="h-7 min-w-0 flex-1 bg-transparent text-xs text-surface-900 placeholder-surface-400 focus:outline-hidden dark:text-surface-100"
            />
            <span
                v-if="searchQuery.trim()"
                class="font-mono text-[10.5px] text-surface-500 tabular-nums"
            >
                {{ filteredMessages.length }} hasil
            </span>
            <button
                type="button"
                class="grid h-6 w-6 place-items-center rounded text-surface-400 hover:bg-surface-200/70 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                aria-label="Tutup pencarian"
                @click="toggleSearch"
            >
                <X class="h-3.5 w-3.5" />
            </button>
        </div>

        <!-- 3. Spacious Centered Message Stream -->
        <div
            ref="streamRef"
            class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-8 lg:px-10"
            @scroll="handleStreamScroll"
        >
            <!-- Loading Skeleton -->
            <div
                v-if="loading && messages.length === 0"
                class="mx-auto flex max-w-4xl flex-col gap-5 py-4"
                aria-busy="true"
                aria-label="Memuat pesan Global Chat"
            >
                <div class="flex items-end gap-3">
                    <div
                        class="h-8 w-8 animate-pulse rounded-full bg-surface-200 dark:bg-surface-800"
                    />
                    <div class="space-y-2">
                        <div
                            class="h-18 w-72 animate-pulse rounded-2xl bg-[#EBF8F3] dark:bg-[#112620]"
                        />
                        <div
                            class="h-3 w-24 animate-pulse rounded bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </div>
                <div class="flex flex-row-reverse items-end gap-3">
                    <div class="space-y-2">
                        <div
                            class="h-20 w-80 animate-pulse rounded-2xl bg-[#F3F5F8] dark:bg-[#1A212D]"
                        />
                        <div
                            class="ml-auto h-3 w-24 animate-pulse rounded bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </div>
            </div>

            <!-- Error State -->
            <div
                v-else-if="loadError && messages.length === 0"
                class="flex h-full flex-col items-center justify-center text-center"
                role="alert"
            >
                <div
                    class="rounded-2xl border border-[#FFC107]/45 bg-[#FFFDF2] px-6 py-5 dark:border-[#FFC107]/30 dark:bg-[#1E1A0E]"
                >
                    <p
                        class="text-sm font-semibold text-[#7A5200] dark:text-[#FFE082]"
                    >
                        {{ loadError }}
                    </p>
                    <button
                        type="button"
                        class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-surface-950 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14]"
                        @click="fetchMessages(true)"
                    >
                        <RefreshCw class="h-3.5 w-3.5" />
                        Coba lagi
                    </button>
                </div>
            </div>

            <!-- Empty State -->
            <div
                v-else-if="filteredMessages.length === 0"
                class="flex h-full flex-col items-center justify-center px-6 text-center"
            >
                <div
                    class="grid h-12 w-12 place-items-center rounded-2xl border border-[#47A389]/25 bg-[#EAF6F2] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                >
                    <MessageSquare class="h-5 w-5" aria-hidden="true" />
                </div>
                <p
                    class="mt-3.5 text-sm font-bold text-surface-900 dark:text-surface-100"
                >
                    {{
                        hasActiveFilters
                            ? 'Tidak ada pesan yang cocok'
                            : 'Belum ada percakapan'
                    }}
                </p>
                <p
                    class="mt-1 max-w-xs text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                >
                    {{
                        hasActiveFilters
                            ? 'Coba ubah filter atau kata kunci pencarian Anda.'
                            : 'Mulai obrolan dengan mengirim pesan di bawah untuk menyapa seluruh anggota tim.'
                    }}
                </p>
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="mt-4 rounded-lg border border-surface-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-[#141A23] dark:text-surface-200"
                    @click="resetFilters"
                >
                    Reset filter
                </button>
            </div>

            <!-- Messages List -->
            <div v-else class="mx-auto max-w-4xl">
                <template v-for="row in chatRows" :key="row.key">
                    <!-- Date Separator Pill -->
                    <div
                        v-if="row.type === 'date'"
                        class="my-5 flex items-center gap-3 first:mt-0"
                    >
                        <span
                            class="h-px flex-1 bg-surface-100 dark:bg-surface-800/90"
                            aria-hidden="true"
                        />
                        <span
                            class="rounded-full border border-surface-200/80 bg-[#F8FAFC] px-3 py-0.5 font-mono text-[10.5px] font-medium text-surface-500 dark:border-surface-800 dark:bg-[#141A23] dark:text-surface-400"
                        >
                            {{ formatDateDivider(row.iso) }}
                        </span>
                        <span
                            class="h-px flex-1 bg-surface-100 dark:bg-surface-800/90"
                            aria-hidden="true"
                        />
                    </div>

                    <!-- Message Bubble Row -->
                    <div
                        v-else
                        class="group flex w-full gap-2.5"
                        :class="[
                            isOwnMessage(row.message)
                                ? 'flex-row-reverse'
                                : 'flex-row',
                            row.grouped
                                ? compactMode
                                    ? 'mt-1'
                                    : 'mt-1.5'
                                : compactMode
                                  ? 'mt-3'
                                  : 'mt-4',
                        ]"
                    >
                        <!-- Incoming Sender Avatar -->
                        <div
                            v-if="!isOwnMessage(row.message)"
                            class="flex w-8 shrink-0 items-end pb-5"
                        >
                            <Avatar
                                v-if="!row.grouped"
                                :src="row.message.user.avatar"
                                :initials="row.message.user.initials"
                                :alt="row.message.user.name"
                                size="sm"
                                class="!rounded-full"
                            />
                        </div>

                        <div
                            class="flex max-w-[85%] min-w-0 flex-col sm:max-w-[70%]"
                            :class="
                                isOwnMessage(row.message)
                                    ? 'items-end'
                                    : 'items-start'
                            "
                        >
                            <!-- Bubble Surface -->
                            <div
                                class="w-full rounded-2xl border transition-colors"
                                :class="[
                                    compactMode ? 'px-3.5 py-2' : 'px-4 py-3',
                                    isOwnMessage(row.message)
                                        ? 'rounded-br-md border-[#E4E8EF] bg-[#F3F5F8] text-[#111827] dark:border-[#2B3545] dark:bg-[#1A212D] dark:text-[#F1F5F9]'
                                        : 'rounded-bl-md border-[#CFECE1] bg-[#E9F7F2] text-[#112A23] dark:border-[#47A389]/30 dark:bg-[#112620] dark:text-[#E6F4EF]',
                                ]"
                            >
                                <!-- Inside-Bubble Header -->
                                <div
                                    v-if="!row.grouped"
                                    class="mb-1 flex items-center justify-between gap-6"
                                >
                                    <span
                                        class="truncate text-[12.5px] font-bold tracking-tight"
                                        :class="
                                            isOwnMessage(row.message)
                                                ? 'text-surface-900 dark:text-surface-100'
                                                : 'text-[#123B30] dark:text-[#86D9C0]'
                                        "
                                    >
                                        {{
                                            isOwnMessage(row.message)
                                                ? 'Anda'
                                                : row.message.user.name
                                        }}
                                    </span>

                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 font-mono text-[10.5px] text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        <span>{{
                                            formatClockTime(
                                                row.message.created_at,
                                            )
                                        }}</span>
                                        <CheckCheck
                                            v-if="isOwnMessage(row.message)"
                                            class="h-3.5 w-3.5 text-[#35836C] dark:text-[#58B499]"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </div>

                                <!-- Reply Quote -->
                                <div
                                    v-if="row.message.reply_to"
                                    class="mb-2 rounded-lg border-l-2 border-[#47A389] bg-white/75 px-2.5 py-1.5 dark:bg-black/20"
                                >
                                    <p
                                        class="text-[10.5px] font-semibold text-[#1D5E4C] dark:text-[#7AD4BA]"
                                    >
                                        Membalas
                                        {{ row.message.reply_to.user_name }}
                                    </p>
                                    <p
                                        class="line-clamp-1 text-[11.5px] text-surface-600 dark:text-surface-300"
                                    >
                                        {{ row.message.reply_to.body }}
                                    </p>
                                </div>

                                <!-- Body -->
                                <p
                                    class="leading-relaxed break-words whitespace-pre-wrap"
                                    :class="
                                        compactMode
                                            ? 'text-[13px]'
                                            : 'text-[13.5px] sm:text-sm'
                                    "
                                >
                                    <template
                                        v-for="(segment, sIdx) in segmentsFor(
                                            row.message,
                                        )"
                                        :key="sIdx"
                                    >
                                        <a
                                            v-if="
                                                segment.type === 'link' &&
                                                segment.href
                                            "
                                            :href="segment.href"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            :class="segmentClass(segment)"
                                        >
                                            {{ segment.text }}
                                        </a>
                                        <span
                                            v-else
                                            :class="segmentClass(segment)"
                                        >
                                            {{ segment.text }}
                                        </span>
                                    </template>
                                </p>
                            </div>

                            <!-- Receipt Line + Hover/Focus Actions -->
                            <div
                                class="mt-1 flex flex-wrap items-center gap-2 px-1"
                                :class="
                                    isOwnMessage(row.message)
                                        ? 'justify-end'
                                        : 'justify-start'
                                "
                            >
                                <span
                                    class="font-mono text-[10px] text-surface-400 tabular-nums dark:text-surface-500"
                                >
                                    {{
                                        isOwnMessage(row.message)
                                            ? 'Terkirim'
                                            : 'Diterima'
                                    }}
                                    {{
                                        formatClockTime(row.message.created_at)
                                    }}
                                    <template v-if="row.message.edited_at">
                                        · diedit
                                    </template>
                                </span>

                                <div
                                    class="flex items-center gap-0.5 opacity-100 transition-opacity sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-surface-100 hover:text-[#1D5E4C] dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
                                        @click="startReply(row.message)"
                                    >
                                        <Reply class="h-3 w-3" />
                                        <span>Balas</span>
                                    </button>

                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                                        @click="copyMessage(row.message)"
                                    >
                                        <Check
                                            v-if="
                                                copiedMessageId ===
                                                row.message.id
                                            "
                                            class="h-3 w-3 text-[#47A389]"
                                        />
                                        <Copy v-else class="h-3 w-3" />
                                        <span>{{
                                            copiedMessageId === row.message.id
                                                ? 'Tersalin'
                                                : 'Salin'
                                        }}</span>
                                    </button>

                                    <button
                                        v-if="row.message.can_edit"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-surface-100 hover:text-[#1D5E4C] dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
                                        @click="startEdit(row.message)"
                                    >
                                        <Pencil class="h-3 w-3" />
                                        <span>Edit</span>
                                    </button>

                                    <button
                                        v-if="row.message.can_delete"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-surface-500 transition-colors hover:bg-[#FFFDF2] hover:text-[#7A5200] dark:text-surface-400 dark:hover:bg-[#FFC107]/12 dark:hover:text-[#FFD54F]"
                                        @click="requestDelete(row.message)"
                                    >
                                        <Trash2 class="h-3 w-3" />
                                        <span>Hapus</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- 4. Centered Bottom Composer -->
        <div
            class="relative shrink-0 border-t border-surface-200/90 bg-white px-4 py-3 sm:px-8 lg:px-10 dark:border-surface-800/90 dark:bg-[#0D1117]"
        >
            <div class="relative mx-auto max-w-4xl">
                <!-- Jump to Bottom Floating Pill -->
                <button
                    v-if="showJumpButton && !mentionOpen"
                    type="button"
                    class="absolute bottom-full left-1/2 z-20 mb-3 inline-flex -translate-x-1/2 items-center gap-1.5 rounded-full bg-surface-950 px-3.5 py-1.5 text-xs font-semibold text-white shadow-floating transition hover:bg-[#2A6A58] dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                    @click="scrollToBottom(true)"
                >
                    <ArrowDown class="h-3.5 w-3.5" />
                    <span>{{
                        newMessagesBelow > 0
                            ? `${newMessagesBelow} pesan baru`
                            : 'Ke pesan terbaru'
                    }}</span>
                </button>

                <!-- @Mention Autocomplete Popover -->
                <div
                    v-if="mentionOpen && filteredMentionUsers.length"
                    class="absolute bottom-full left-0 z-30 mb-2 w-64 overflow-hidden rounded-xl border border-surface-200/90 bg-white py-1 shadow-floating dark:border-surface-800 dark:bg-[#141A23]"
                    role="listbox"
                    aria-label="Sebutkan anggota tim"
                >
                    <div
                        class="border-b border-surface-100 px-3 py-1.5 text-[10px] font-bold tracking-wider text-surface-400 uppercase dark:border-surface-800"
                    >
                        Sebut anggota tim
                    </div>
                    <button
                        v-for="(user, index) in filteredMentionUsers"
                        :key="user.id"
                        type="button"
                        role="option"
                        :aria-selected="index === mentionIndex"
                        class="flex w-full items-center gap-2.5 px-3 py-2 text-left text-xs transition-colors"
                        :class="
                            index === mentionIndex
                                ? 'bg-[#EAF6F2] font-semibold text-[#184B3D] dark:bg-[#47A389]/20 dark:text-[#86D9C0]'
                                : 'text-surface-800 hover:bg-surface-50 dark:text-surface-200 dark:hover:bg-surface-800/70'
                        "
                        @mousedown.prevent="selectMention(user)"
                    >
                        <Avatar
                            :src="user.avatar"
                            :initials="user.initials"
                            :alt="user.name"
                            size="xs"
                            class="!rounded-full"
                        />
                        <span class="truncate">{{ user.name }}</span>
                    </button>
                </div>

                <!-- Edit Mode Banner -->
                <div
                    v-if="editTarget"
                    class="mb-2 flex items-start justify-between gap-2 rounded-xl border border-[#47A389]/35 bg-[#EAF6F2] px-3 py-2 dark:border-[#47A389]/30 dark:bg-[#122620]"
                >
                    <div class="min-w-0">
                        <span
                            class="text-[11px] font-bold text-[#1D5E4C] dark:text-[#7AD4BA]"
                        >
                            Mengedit pesan
                        </span>
                        <p
                            class="line-clamp-1 text-xs text-surface-600 dark:text-surface-300"
                        >
                            {{ editTarget.body }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1 text-surface-500 hover:bg-white/70 dark:text-surface-400 dark:hover:bg-black/20"
                        aria-label="Batal mengedit"
                        @click="resetComposer"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Reply Quote Banner -->
                <div
                    v-if="replyTarget"
                    class="mb-2 flex items-start justify-between gap-2 rounded-xl border-l-2 border-[#47A389] bg-[#F4F6F8] px-3 py-2 dark:bg-[#141A23]"
                >
                    <div class="min-w-0">
                        <span
                            class="text-[11px] font-bold text-[#1D5E4C] dark:text-[#7AD4BA]"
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
                        class="rounded-md p-1 text-surface-500 hover:bg-surface-200/70 dark:text-surface-400 dark:hover:bg-surface-800"
                        aria-label="Batal membalas"
                        @click="replyTarget = null"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Pill Composer + Signature Solid Send Button -->
                <form
                    class="flex items-end gap-2.5"
                    @submit.prevent="submitComposer"
                >
                    <div
                        class="flex min-h-11 flex-1 items-end gap-1.5 rounded-xl border border-transparent bg-[#F3F5F7] px-3.5 py-1.5 transition focus-within:border-[#47A389]/60 focus-within:bg-white focus-within:ring-2 focus-within:ring-[#47A389]/15 dark:bg-[#141A23] dark:focus-within:border-[#47A389] dark:focus-within:bg-[#11161C]"
                    >
                        <textarea
                            ref="composerRef"
                            v-model="draft"
                            rows="1"
                            :maxlength="MAX_BODY_LENGTH"
                            class="max-h-32 min-h-7 flex-1 resize-none overflow-y-auto bg-transparent py-1 text-[13.5px] leading-relaxed text-surface-900 placeholder-surface-400 focus:outline-hidden sm:text-sm dark:text-surface-100 dark:placeholder-surface-500"
                            placeholder="Ketik pesan…"
                            @input="handleComposerInput"
                            @keydown="handleComposerKeydown"
                        />

                        <div class="flex shrink-0 items-center gap-0.5 pb-0.5">
                            <button
                                type="button"
                                class="grid h-7 w-7 place-items-center rounded-lg text-surface-500 transition hover:bg-surface-200/70 hover:text-[#1D5E4C] dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-[#7AD4BA]"
                                aria-label="Sebut anggota tim (@)"
                                title="Sebut anggota tim (@)"
                                @click="triggerMentionPopover"
                            >
                                <AtSign class="h-4 w-4" />
                            </button>

                            <div ref="emojiContainerRef" class="relative">
                                <button
                                    type="button"
                                    class="grid h-7 w-7 place-items-center rounded-lg transition"
                                    :class="
                                        emojiOpen
                                            ? 'bg-[#EAF6F2] text-[#1D5E4C] dark:bg-[#47A389]/20 dark:text-[#7AD4BA]'
                                            : 'text-surface-500 hover:bg-surface-200/70 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100'
                                    "
                                    aria-label="Sisipkan emoji"
                                    title="Sisipkan emoji"
                                    :aria-expanded="emojiOpen"
                                    @click="emojiOpen = !emojiOpen"
                                >
                                    <Smile class="h-4 w-4" />
                                </button>

                                <div
                                    v-if="emojiOpen"
                                    class="absolute right-0 bottom-full z-30 mb-2.5 rounded-xl border border-surface-200/90 bg-white p-2 shadow-floating dark:border-surface-800 dark:bg-[#141A23]"
                                    role="dialog"
                                    aria-label="Pilih emoji cepat"
                                >
                                    <div class="grid grid-cols-6 gap-1">
                                        <button
                                            v-for="emoji in QUICK_EMOJIS"
                                            :key="emoji"
                                            type="button"
                                            class="grid h-8 w-8 place-items-center rounded-lg text-base transition hover:bg-surface-100 dark:hover:bg-surface-800"
                                            :aria-label="`Sisipkan emoji ${emoji}`"
                                            @click="selectEmoji(emoji)"
                                        >
                                            {{ emoji }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            v-if="isEditing"
                            type="button"
                            class="h-11 rounded-xl border border-surface-200 bg-white px-3 text-xs font-semibold text-surface-700 transition hover:bg-surface-50 dark:border-surface-700 dark:bg-[#141A23] dark:text-surface-200"
                            @click="resetComposer"
                        >
                            Batal
                        </button>

                        <button
                            type="submit"
                            :disabled="
                                !draft.trim() ||
                                sending ||
                                savingEdit ||
                                draft.length > MAX_BODY_LENGTH
                            "
                            class="grid h-11 shrink-0 place-items-center rounded-xl bg-surface-950 text-white transition hover:bg-[#2A6A58] active:scale-96 disabled:cursor-not-allowed disabled:opacity-45 dark:bg-[#47A389] dark:text-[#071A14] dark:hover:bg-[#58B499]"
                            :class="
                                isEditing
                                    ? 'px-4 text-xs font-semibold'
                                    : 'w-11'
                            "
                            :aria-label="
                                isEditing
                                    ? 'Simpan perubahan pesan'
                                    : 'Kirim pesan'
                            "
                            :title="
                                isEditing ? 'Simpan perubahan' : 'Kirim pesan'
                            "
                        >
                            <template v-if="isEditing">
                                {{ savingEdit ? 'Menyimpan...' : 'Simpan' }}
                            </template>
                            <template v-else>
                                <Send
                                    class="h-4 w-4"
                                    :class="sending ? 'animate-pulse' : ''"
                                    aria-hidden="true"
                                />
                            </template>
                        </button>
                    </div>
                </form>

                <!-- Footer Hint -->
                <div
                    class="mt-1.5 flex items-center justify-between px-1 text-[10.5px] text-surface-400 dark:text-surface-500"
                >
                    <span>
                        Enter kirim · Shift+Enter baris baru · @ sebut anggota
                    </span>
                    <span
                        v-if="draft.length > 1600"
                        class="font-mono tabular-nums"
                        :class="
                            draft.length >= MAX_BODY_LENGTH
                                ? 'font-semibold text-[#8A5D00] dark:text-[#FFD54F]'
                                : ''
                        "
                    >
                        {{ draft.length }}/{{ MAX_BODY_LENGTH }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <Modal
            :open="deleteOpen"
            title="Hapus pesan?"
            @close="closeDeleteModal"
        >
            <p
                class="text-sm leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Yakin ingin menghapus pesan ini? Tindakan tidak dapat
                dibatalkan.
            </p>
            <template #footer>
                <Button variant="secondary" @click="closeDeleteModal">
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
