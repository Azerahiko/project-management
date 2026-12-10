<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useToast } from '@/composables/useToast';
import { useTaskComments } from '@/composables/useTaskComments';
import { getIcon } from '@/components/sidebar/icons';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Modal from '@/components/ui/Modal.vue';
import { REVIEW_STATUS_LABELS } from '@/lib/activity';
import { MessageSquare, Send } from '@lucide/vue';
import type { Task, TaskComment } from '@/types';

const props = defineProps<{
    task: Task;
}>();

const { success } = useToast();

const page = usePage();

const {
    comments,
    commentsMeta,
    commentsLoading,
    commentsError,
    fetchComments,
    createComment,
    updateComment,
    deleteComment,
    hasMoreComments,
    nextPage,
} = useTaskComments(props.task.id);

const newCommentContent = ref('');
const submittingComment = ref(false);
const editingCommentId = ref<number | null>(null);
const editingContent = ref('');
const savingEdit = ref(false);
const deleteConfirmModal = ref(false);
const commentToDelete = ref<TaskComment | null>(null);
const deletingComment = ref(false);

function resolveAvatar(
    user?: { avatar_url?: string | null; avatar?: string | null } | null,
): string | null {
    return user?.avatar_url ?? user?.avatar ?? null;
}

function formatRelativeTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'Baru saja';
    if (diffMins < 60) return `${diffMins} menit lalu`;
    if (diffHours < 24) return `${diffHours} jam lalu`;
    if (diffDays < 7) return `${diffDays} hari lalu`;

    return date.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formatFullDateTime(dateString: string): string {
    return new Date(dateString).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function decisionBadgeClass(decision: string): string {
    if (decision === 'approved') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#7AD4BA]';
    }
    if (decision === 'revision') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-300';
}

function startEdit(comment: TaskComment): void {
    editingCommentId.value = comment.id;
    editingContent.value = comment.content;
}

async function saveEdit(): Promise<void> {
    if (!editingCommentId.value || !editingContent.value.trim()) return;

    savingEdit.value = true;

    const result = await updateComment(
        editingCommentId.value,
        editingContent.value.trim(),
    );

    if (result) {
        success('Komentar diperbarui', 'Komentar telah diperbarui.');
        editingCommentId.value = null;
        editingContent.value = '';
    }

    savingEdit.value = false;
}

function cancelEdit(): void {
    editingCommentId.value = null;
    editingContent.value = '';
}

function confirmDelete(comment: TaskComment): void {
    commentToDelete.value = comment;
    deleteConfirmModal.value = true;
}

async function executeDelete(): Promise<void> {
    if (!commentToDelete.value) return;

    deletingComment.value = true;

    const result = await deleteComment(commentToDelete.value.id);

    if (result) {
        success('Komentar dihapus', 'Komentar telah dihapus.');
        deleteConfirmModal.value = false;
        commentToDelete.value = null;
    }

    deletingComment.value = false;
}

async function handleSubmit(): Promise<void> {
    if (!newCommentContent.value.trim()) return;

    submittingComment.value = true;

    const result = await createComment(newCommentContent.value.trim());

    if (result) {
        newCommentContent.value = '';
        success('Komentar dikirim', 'Komentar berhasil ditambahkan.');
    }

    submittingComment.value = false;
}

async function loadMoreComments(): Promise<void> {
    if (!hasMoreComments.value) return;

    await fetchComments(nextPage.value);
}

onMounted(() => void fetchComments());
</script>

<template>
    <div>
        <section
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div
                class="flex items-center justify-between gap-2 border-b border-surface-100 px-5 py-4 dark:border-surface-800/90"
            >
                <div class="flex items-center gap-2.5">
                    <span
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                    >
                        <MessageSquare class="h-4 w-4" />
                    </span>
                    <div>
                        <h3
                            class="text-sm font-bold tracking-tight text-surface-950 sm:text-base dark:text-surface-50"
                        >
                            Diskusi & Komentar
                        </h3>
                    </div>
                </div>
                <span
                    class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-0.5 font-mono text-xs font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ commentsMeta.total }} komentar
                </span>
            </div>

            <div class="p-5">
                <!-- Comment Form -->
                <form class="mb-6" @submit.prevent="handleSubmit">
                    <div class="flex items-start gap-3">
                        <Avatar
                            v-if="page.props.auth.user"
                            :initials="page.props.auth.user.initials"
                            :src="resolveAvatar(page.props.auth.user)"
                            size="md"
                            class="hidden sm:inline-flex"
                        />
                        <div class="min-w-0 flex-1 space-y-2.5">
                            <Input
                                v-model="newCommentContent"
                                type="textarea"
                                rows="3"
                                placeholder="Tulis pembaruan progres, catatan, atau pertanyaan..."
                                :loading="submittingComment"
                            />
                            <div class="flex items-center justify-end">
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="sm"
                                    :loading="submittingComment"
                                    :disabled="!newCommentContent.trim()"
                                >
                                    <Send class="h-3.5 w-3.5" />
                                    Kirim Komentar
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Error -->
                <div
                    v-if="commentsError"
                    class="mb-4 rounded-xl border border-rose-200 bg-rose-50/90 p-3.5 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                    role="alert"
                >
                    {{ commentsError }}
                </div>

                <!-- Loading Skeleton -->
                <div
                    v-if="commentsLoading && comments.length === 0"
                    class="space-y-3"
                >
                    <div
                        v-for="i in 3"
                        :key="i"
                        class="flex animate-pulse gap-3 rounded-xl border border-surface-100 p-3.5 dark:border-surface-800"
                    >
                        <div
                            class="h-8 w-8 shrink-0 rounded-full bg-surface-100 dark:bg-surface-800"
                        />
                        <div class="flex-1 space-y-2">
                            <div
                                class="h-3.5 w-40 rounded bg-surface-100 dark:bg-surface-800"
                            />
                            <div
                                class="h-3 w-full rounded bg-surface-100 dark:bg-surface-800"
                            />
                            <div
                                class="h-3 w-2/3 rounded bg-surface-100 dark:bg-surface-800"
                            />
                        </div>
                    </div>
                </div>

                <!-- Empty State -->
                <div
                    v-else-if="comments.length === 0"
                    class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 px-4 py-10 text-center dark:border-surface-800 dark:bg-[#0D1117]/60"
                >
                    <MessageSquare
                        class="mx-auto mb-2.5 h-8 w-8 text-surface-300 dark:text-surface-600"
                    />
                    <p
                        class="text-sm font-semibold text-surface-700 dark:text-surface-200"
                    >
                        Belum ada komentar
                    </p>
                    <p
                        class="mt-1 text-xs text-surface-500 dark:text-surface-400"
                    >
                        Mulai diskusi atau tinggalkan catatan untuk tim pada
                        tugas ini.
                    </p>
                </div>

                <!-- Comments List -->
                <div
                    v-else
                    class="divide-y divide-surface-100 dark:divide-surface-800/80"
                >
                    <article
                        v-for="comment in comments"
                        :key="comment.id"
                        class="py-4 first:pt-0 last:pb-0"
                    >
                        <div class="flex items-start gap-3">
                            <Avatar
                                :initials="comment.user?.initials || '?'"
                                :src="resolveAvatar(comment.user)"
                                size="sm"
                                class="mt-0.5 shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                >
                                    <p
                                        class="truncate text-sm font-semibold text-surface-950 dark:text-surface-50"
                                    >
                                        {{
                                            comment.user?.name ||
                                            'Pengguna tidak dikenal'
                                        }}
                                    </p>
                                    <span
                                        v-if="comment.decision_type"
                                        class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold tracking-wide uppercase"
                                        :class="
                                            decisionBadgeClass(
                                                comment.decision_type,
                                            )
                                        "
                                    >
                                        {{
                                            REVIEW_STATUS_LABELS[
                                                comment.decision_type
                                            ]
                                        }}
                                    </span>
                                    <time
                                        class="text-xs whitespace-nowrap text-surface-500 tabular-nums dark:text-surface-400"
                                        :title="
                                            formatFullDateTime(
                                                comment.created_at,
                                            )
                                        "
                                    >
                                        {{
                                            formatRelativeTime(
                                                comment.created_at,
                                            )
                                        }}
                                    </time>
                                    <span
                                        v-if="
                                            comment.updated_at !==
                                            comment.created_at
                                        "
                                        class="rounded border border-surface-200/80 bg-surface-50 px-1.5 py-0.5 text-[10px] font-medium text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
                                    >
                                        diedit
                                    </span>
                                </div>

                                <!-- Edit Mode (Replaces body cleanly without duplicating text) -->
                                <div
                                    v-if="editingCommentId === comment.id"
                                    class="mt-2.5 space-y-2.5"
                                >
                                    <Input
                                        v-model="editingContent"
                                        type="textarea"
                                        rows="3"
                                        :loading="savingEdit"
                                    />
                                    <div
                                        class="flex flex-wrap justify-end gap-2"
                                    >
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            :disabled="savingEdit"
                                            @click="cancelEdit"
                                        >
                                            Batal
                                        </Button>
                                        <Button
                                            variant="primary"
                                            size="sm"
                                            :loading="savingEdit"
                                            :disabled="!editingContent.trim()"
                                            @click="saveEdit"
                                        >
                                            Simpan
                                        </Button>
                                    </div>
                                </div>

                                <!-- Read Mode -->
                                <template v-else>
                                    <p
                                        class="mt-1.5 text-sm leading-relaxed break-words whitespace-pre-wrap text-surface-700 dark:text-surface-300"
                                    >
                                        {{ comment.content }}
                                    </p>

                                    <div
                                        v-if="
                                            comment.can_update ||
                                            comment.can_delete
                                        "
                                        class="mt-2 flex flex-wrap items-center gap-1"
                                    >
                                        <Button
                                            v-if="comment.can_update"
                                            variant="ghost"
                                            size="sm"
                                            @click="startEdit(comment)"
                                        >
                                            <component
                                                :is="getIcon('Edit')"
                                                class="h-3.5 w-3.5"
                                            />
                                            Edit
                                        </Button>
                                        <Button
                                            v-if="comment.can_delete"
                                            variant="ghost"
                                            size="sm"
                                            class="!text-rose-600 hover:!bg-rose-50 hover:!text-rose-700 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                                            @click="confirmDelete(comment)"
                                        >
                                            <component
                                                :is="getIcon('Trash2')"
                                                class="h-3.5 w-3.5"
                                            />
                                            Hapus
                                        </Button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </article>

                    <!-- Load More -->
                    <div v-if="hasMoreComments" class="pt-4 text-center">
                        <Button
                            variant="secondary"
                            size="sm"
                            :loading="commentsLoading"
                            @click="loadMoreComments"
                        >
                            Muat {{ commentsMeta.total - comments.length }}
                            komentar lainnya
                        </Button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Delete Confirmation Modal -->
        <Modal
            :open="deleteConfirmModal"
            title="Hapus Komentar"
            @close="
                deleteConfirmModal = false;
                commentToDelete = null;
            "
        >
            <p class="text-sm text-surface-600 dark:text-surface-300">
                Apakah Anda yakin ingin menghapus komentar ini?
            </p>
            <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
                Komentar akan dihapus permanen dan tidak dapat dipulihkan.
            </p>

            <template #footer>
                <Button
                    variant="secondary"
                    @click="
                        deleteConfirmModal = false;
                        commentToDelete = null;
                    "
                >
                    Batal
                </Button>
                <Button
                    variant="destructive"
                    :loading="deletingComment"
                    @click="executeDelete"
                >
                    Hapus Komentar
                </Button>
            </template>
        </Modal>
    </div>
</template>
