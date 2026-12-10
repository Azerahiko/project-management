<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { router, usePage, Link } from '@inertiajs/vue3';
import tasks from '@/routes/tasks';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useTasks, startWork, submitForReview } from '@/composables/useTasks';
import { useToast } from '@/composables/useToast';
import { getIcon } from '@/components/sidebar/icons';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import TaskComments from '@/components/tasks/TaskComments.vue';
import TaskActivity from '@/components/tasks/TaskActivity.vue';
import DeadlineBadge from '@/components/tasks/DeadlineBadge.vue';
import {
    Activity,
    Calendar,
    CheckSquare,
    Clock,
    FileText,
    FolderKanban,
    MessageSquare,
    Pencil,
    Play,
    Send,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserPlus,
} from '@lucide/vue';
import type {
    Task,
    TaskFilters,
    TaskActivity as TaskActivityItem,
    User,
} from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success, error: toastError } = useToast();
const { fetchAssignees } = useTasks({} as TaskFilters);

const task = ref<Task>({ ...(page.props.task as Task) });
const taskId = (page.props.task as Task).id;
const user = page.props.auth?.user as User | null;

const activeTab = ref<'comments' | 'activities'>('comments');
const reviewNote = ref('');
const reviewSubmitting = ref(false);
const commentsKey = ref(0);

watch(
    () => page.props.task as Task | undefined,
    (newTask) => {
        if (newTask) {
            task.value = { ...newTask };
        }
    },
    { deep: true },
);

const activities = ref<TaskActivityItem[]>([]);
const activitiesLoading = ref(false);
const activitiesError = ref<string | null>(null);

const isReviewer = computed(() => user?.roles?.includes('reviewer') ?? false);
const canViewProject = computed(
    () => page.props.auth.user?.permissions.includes('projects.view') ?? false,
);
const canReassign = computed(
    () =>
        task.value.can_update &&
        ['todo', 'in_progress'].includes(task.value.status),
);

const deleteModalOpen = ref(false);
const deleteLoading = ref(false);
const assigneeModalOpen = ref(false);
const assigneeOptions = ref<
    Array<{
        id: number;
        name: string;
        email: string;
        avatar: string | null;
        initials: string;
        roles?: string[];
        project_role?: string;
        project_role_label?: string;
        specialization?: string | null;
        specialization_label?: string;
        label?: string;
    }>
>([]);
const loadingAssignees = ref(false);
const newAssigneeId = ref('');
const assigningMember = ref(false);

function resolveAvatar(
    person?: { avatar_url?: string | null; avatar?: string | null } | null,
): string | null {
    return person?.avatar_url ?? person?.avatar ?? null;
}

async function loadAssignees(): Promise<void> {
    loadingAssignees.value = true;
    try {
        assigneeOptions.value = await fetchAssignees(task.value.project_id);
    } catch {
        toastError('Gagal memuat daftar anggota', 'Silakan coba lagi.');
    } finally {
        loadingAssignees.value = false;
    }
}

onMounted(() => {
    if (task.value.can_update) {
        void loadAssignees();
    }
    void fetchActivities();
});

async function fetchActivities(): Promise<void> {
    activitiesLoading.value = true;
    activitiesError.value = null;

    try {
        const { data: response } = await api.get<{ data: TaskActivityItem[] }>(
            `/tasks/${taskId}/activities`,
            { params: { limit: 50 } },
        );
        activities.value = response.data;
    } catch (err: any) {
        activitiesError.value =
            err?.response?.data?.message ?? 'Gagal memuat aktivitas.';
    } finally {
        activitiesLoading.value = false;
    }
}

function openAssigneeModal(): void {
    newAssigneeId.value = task.value.assignee_id
        ? String(task.value.assignee_id)
        : '';
    assigneeModalOpen.value = true;
    if (assigneeOptions.value.length === 0 && !loadingAssignees.value) {
        void loadAssignees();
    }
}

async function executeAssign(): Promise<void> {
    assigningMember.value = true;

    try {
        const { data: response } = await api.put<{ data: Task }>(
            `/tasks/${taskId}`,
            {
                assignee_id: newAssigneeId.value
                    ? Number(newAssigneeId.value)
                    : null,
            },
        );

        if (response?.data) {
            task.value = { ...task.value, ...response.data };
        }

        success('Penugasan diperbarui', 'Penugasan tugas telah diubah.');
        assigneeModalOpen.value = false;
        void fetchActivities();
        router.reload({ only: ['task'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError(
                'Gagal memperbarui penugasan',
                err.response.data.message,
            );
        }
    } finally {
        assigningMember.value = false;
    }
}

const workflowSubmitting = ref(false);

async function startWorkTask(): Promise<void> {
    if (workflowSubmitting.value) return;
    workflowSubmitting.value = true;

    try {
        const updated = await startWork(taskId);
        task.value = { ...task.value, ...updated };
        success(
            'Pekerjaan dimulai',
            'Status tugas diubah menjadi Sedang Dikerjakan.',
        );
        void fetchActivities();
        router.reload({ only: ['task'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError('Gagal memulai pekerjaan', err.response.data.message);
        } else {
            toastError(
                'Gagal memulai pekerjaan',
                'Terjadi kesalahan jaringan.',
            );
        }
    } finally {
        workflowSubmitting.value = false;
    }
}

async function submitForReviewTask(): Promise<void> {
    if (workflowSubmitting.value) return;
    workflowSubmitting.value = true;

    try {
        const updated = await submitForReview(taskId);
        task.value = { ...task.value, ...updated };
        success(
            'Dikirim ke Review',
            'Tugas telah dikirim untuk keputusan reviewer.',
        );
        void fetchActivities();
        router.reload({ only: ['task'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError('Gagal mengirim ke review', err.response.data.message);
        } else {
            toastError(
                'Gagal mengirim ke review',
                'Terjadi kesalahan jaringan.',
            );
        }
    } finally {
        workflowSubmitting.value = false;
    }
}

async function submitReview(
    decision: 'approved' | 'revision' | 'rejected',
): Promise<void> {
    if (reviewSubmitting.value) return;

    if (
        (decision === 'revision' || decision === 'rejected') &&
        !reviewNote.value.trim()
    ) {
        toastError(
            'Catatan wajib',
            'Harap masukkan catatan reviewer sebelum mengirim keputusan.',
        );
        return;
    }

    reviewSubmitting.value = true;

    try {
        const { data: response } = await api.post<{ data: Task }>(
            `/tasks/${taskId}/review`,
            {
                decision,
                note:
                    decision === 'revision' || decision === 'rejected'
                        ? reviewNote.value
                        : '',
            },
        );

        if (response?.data) {
            task.value = { ...task.value, ...response.data };
        }

        success('Keputusan disimpan', 'Status tugas telah diperbarui.');
        reviewSubmitting.value = false;
        reviewNote.value = '';
        commentsKey.value++;
        void fetchActivities();
        router.reload({ only: ['task'] });
    } catch (err: any) {
        reviewSubmitting.value = false;
        if (err.response?.data?.message) {
            toastError('Gagal menyimpan keputusan', err.response.data.message);
        } else {
            toastError(
                'Gagal menyimpan keputusan',
                'Terjadi kesalahan jaringan.',
            );
        }
    }
}

function confirmDeleteTask(): void {
    deleteModalOpen.value = true;
}

async function executeDeleteTask(): Promise<void> {
    deleteLoading.value = true;

    try {
        await api.delete(`/tasks/${taskId}`);
        success('Tugas dihapus', 'Tugas telah berhasil dihapus.');
        router.visit(tasks.index.url());
    } catch {
        // Handled by api interceptor
    } finally {
        deleteLoading.value = false;
    }
}

function formatDate(dateString: string | null): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    });
}

function getTaskStatusBadgeClass(status: string | null | undefined): string {
    if (status === 'done') {
        return 'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]';
    }
    if (status === 'in_progress') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
    }
    if (status === 'review') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function getTaskStatusDotClass(status: string | null | undefined): string {
    if (status === 'done') return 'bg-[#2A6A58] dark:bg-[#58B499]';
    if (status === 'in_progress') return 'bg-[#47A389]';
    if (status === 'review') return 'bg-[#FFC107]';
    return 'bg-surface-400 dark:bg-surface-500';
}

function getTaskPriorityBadgeClass(
    priority: string | null | undefined,
): string {
    if (priority === 'urgent' || priority === 'critical') {
        return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/35 dark:bg-rose-500/12 dark:text-rose-300';
    }
    if (priority === 'high') {
        return 'border-[#FFC107]/50 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    if (priority === 'medium') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function getReviewBadgeClass(reviewStatus: string | null | undefined): string {
    if (reviewStatus === 'approved') {
        return 'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]';
    }
    if (reviewStatus === 'revision') {
        return 'border-[#FFC107]/50 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/35 dark:bg-rose-500/12 dark:text-rose-300';
}
</script>

<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <!-- Header with Dijital Code Illustration & Direct Visible Actions -->
        <PageHeader
            eyebrow="DETAIL TUGAS"
            :title="task.title"
            :description="
                task.project
                    ? `Bagian dari proyek ${task.project.name}`
                    : 'Rincian pelaksanaan, diskusi, dan riwayat tugas.'
            "
            :icon="CheckSquare"
            tone="teal"
            banner="workspace"
            :back-href="tasks.index.url()"
            back-label="Kembali ke Daftar Tugas"
        >
            <template #title-extra>
                <span
                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="getTaskStatusBadgeClass(task.status)"
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="getTaskStatusDotClass(task.status)"
                    />
                    <span>{{ task.status_label }}</span>
                </span>
                <span
                    class="inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="getTaskPriorityBadgeClass(task.priority)"
                >
                    Prioritas: {{ task.priority_label }}
                </span>
                <span
                    v-if="task.review_status"
                    class="inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="getReviewBadgeClass(task.review_status)"
                >
                    Review:
                    {{
                        task.review_status === 'approved'
                            ? 'Disetujui'
                            : task.review_status === 'revision'
                              ? 'Perlu Revisi'
                              : 'Ditolak'
                    }}
                </span>
            </template>

            <template
                v-if="
                    (task.can_update && !isReviewer) ||
                    canReassign ||
                    task.can_delete
                "
                #actions
            >
                <Link
                    v-if="task.can_update && !isReviewer"
                    :href="tasks.edit.url({ task: taskId })"
                    class="btn btn-secondary btn-sm"
                >
                    <Pencil class="h-3.5 w-3.5" />
                    Edit Tugas
                </Link>

                <Button
                    v-if="canReassign"
                    variant="secondary"
                    size="sm"
                    @click="openAssigneeModal"
                >
                    <component
                        :is="task.assignee_id ? UserCheck : UserPlus"
                        class="h-3.5 w-3.5"
                    />
                    {{
                        task.assignee_id ? 'Ubah Penugasan' : 'Tugaskan Anggota'
                    }}
                </Button>

                <Button
                    v-if="task.can_delete"
                    variant="ghost"
                    size="sm"
                    class="!border !border-rose-200/90 !text-rose-600 hover:!border-rose-300 hover:!bg-rose-50 hover:!text-rose-700 dark:!border-rose-500/30 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                    @click="confirmDeleteTask"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    Hapus Tugas
                </Button>
            </template>
        </PageHeader>

        <!-- Main 2-Column Workspace Layout -->
        <div
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_332px]"
        >
            <!-- Left Column: Workflow, Description, Discussion & Activity -->
            <div class="min-w-0 space-y-6">
                <!-- Aksi Cepat Alur Kerja (Assignee Aktif) -->
                <section
                    v-if="
                        task.can_start_work ||
                        task.can_submit_review ||
                        task.is_review_locked
                    "
                    class="rounded-xl border border-[#47A389]/30 bg-white p-5 shadow-card dark:border-[#47A389]/25 dark:bg-[#11161C]"
                >
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p
                                class="font-mono text-[10.5px] font-bold tracking-[0.12em] text-[#35836C] uppercase dark:text-[#7AD4BA]"
                            >
                                Alur Kerja Tugas
                            </p>
                            <p
                                class="mt-0.5 text-sm font-semibold text-surface-950 dark:text-surface-50"
                            >
                                <template v-if="task.can_start_work">
                                    Siap memulai pengerjaan tugas ini?
                                </template>
                                <template v-else-if="task.can_submit_review">
                                    Pekerjaan selesai? Kirim ke Reviewer untuk
                                    tinjauan.
                                </template>
                                <template v-else>
                                    Menunggu Keputusan Reviewer
                                </template>
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap gap-2">
                            <Button
                                v-if="task.can_start_work"
                                variant="primary"
                                size="sm"
                                :loading="workflowSubmitting"
                                @click="startWorkTask"
                            >
                                <Play class="h-3.5 w-3.5" />
                                Mulai Kerja
                            </Button>

                            <Button
                                v-else-if="task.can_submit_review"
                                variant="primary"
                                size="sm"
                                :loading="workflowSubmitting"
                                @click="submitForReviewTask"
                            >
                                <Send class="h-3.5 w-3.5" />
                                Kirim ke Review
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="task.is_review_locked"
                        class="mt-3 flex items-start gap-2.5 rounded-lg border border-[#FFC107]/45 bg-[#FFFDF2] px-3.5 py-2.5 text-xs font-medium text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
                    >
                        <component
                            :is="getIcon('Lock')"
                            class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#8A5D00] dark:text-[#FFC107]"
                        />
                        <span>
                            Tugas sedang ditinjau Reviewer. Perubahan status
                            dikunci sampai keputusan diberikan.
                        </span>
                    </div>
                </section>

                <!-- Panel Keputusan Reviewer -->
                <section
                    v-if="task.can_decide_review"
                    class="space-y-4 rounded-xl border border-[#FFC107]/50 bg-[#FFFDF2] p-5 shadow-card dark:border-[#FFC107]/30 dark:bg-[#1E1A0E]"
                >
                    <div class="flex items-center gap-2.5">
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#FFC107]/45 bg-[#FFF8DF] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/15 dark:text-[#FFD54F]"
                        >
                            <ShieldCheck class="h-4 w-4" />
                        </span>
                        <div>
                            <h3
                                class="text-sm font-bold text-[#6E4A00] sm:text-base dark:text-[#FFE082]"
                            >
                                Panel Keputusan Reviewer
                            </h3>
                            <p
                                class="text-xs text-[#8A5D00]/90 dark:text-[#FFD54F]/80"
                            >
                                Berikan persetujuan atau masukan revisi untuk
                                hasil pekerjaan ini.
                            </p>
                        </div>
                    </div>

                    <div>
                        <label
                            for="reviewer-decision-note"
                            class="mb-1.5 block text-xs font-semibold text-[#7A5200] dark:text-[#FFD54F]"
                        >
                            Catatan Reviewer (Wajib untuk Revisi atau Ditolak)
                        </label>
                        <textarea
                            id="reviewer-decision-note"
                            v-model="reviewNote"
                            rows="3"
                            placeholder="Masukkan masukan atau poin revisi yang jelas..."
                            class="w-full rounded-xl border border-[#FFC107]/40 bg-white p-3 text-sm text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-700 dark:bg-[#0D1117] dark:text-surface-100 dark:placeholder-surface-500"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            variant="primary"
                            size="sm"
                            :loading="reviewSubmitting"
                            @click="submitReview('approved')"
                        >
                            Setujui & Selesaikan
                        </Button>
                        <Button
                            variant="secondary"
                            size="sm"
                            class="!border-[#FFC107]/65 !bg-[#FFF8DF] !text-[#7A5200] hover:!border-[#FFC107] hover:!bg-[#FFC107]/25 dark:!border-[#FFC107]/40 dark:!bg-[#FFC107]/15 dark:!text-[#FFE082] dark:hover:!bg-[#FFC107]/25"
                            :loading="reviewSubmitting"
                            @click="submitReview('revision')"
                        >
                            Minta Revisi
                        </Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            :loading="reviewSubmitting"
                            @click="submitReview('rejected')"
                        >
                            Tolak Tugas
                        </Button>
                    </div>
                </section>

                <!-- Deskripsi Tugas -->
                <section
                    class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="flex items-center gap-2.5 border-b border-surface-100 px-5 py-4 dark:border-surface-800/90"
                    >
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                        >
                            <FileText class="h-4 w-4" />
                        </span>
                        <h2
                            class="text-sm font-bold tracking-tight text-surface-950 sm:text-base dark:text-surface-50"
                        >
                            Deskripsi Tugas
                        </h2>
                    </div>

                    <div class="p-5">
                        <p
                            v-if="task.description"
                            class="text-sm leading-relaxed break-words whitespace-pre-wrap text-surface-700 dark:text-surface-300"
                        >
                            {{ task.description }}
                        </p>
                        <p
                            v-else
                            class="text-sm text-surface-400 italic dark:text-surface-500"
                        >
                            Belum ada deskripsi rincian untuk tugas ini.
                        </p>
                    </div>
                </section>

                <!-- Segmented Switcher: Diskusi vs Riwayat Aktivitas -->
                <div class="space-y-4">
                    <div
                        class="inline-flex w-full rounded-xl border border-surface-200/90 bg-white p-1 shadow-2xs sm:w-auto dark:border-surface-800 dark:bg-[#11161C]"
                        role="tablist"
                        aria-label="Diskusi dan riwayat tugas"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'comments'"
                            class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:flex-initial sm:text-sm"
                            :class="
                                activeTab === 'comments'
                                    ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                                    : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                            "
                            @click="activeTab = 'comments'"
                        >
                            <MessageSquare class="h-4 w-4 shrink-0" />
                            <span>Komentar</span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'activities'"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold whitespace-nowrap transition sm:flex-initial sm:gap-2 sm:px-3.5 sm:text-sm"
                            :class="
                                activeTab === 'activities'
                                    ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                                    : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                            "
                            @click="activeTab = 'activities'"
                        >
                            <Activity class="h-4 w-4 shrink-0" />
                            <span>
                                <span class="hidden sm:inline">Riwayat </span
                                >Aktivitas
                            </span>
                            <span
                                class="rounded-md bg-surface-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                            >
                                {{ activities.length }}
                            </span>
                        </button>
                    </div>

                    <div v-show="activeTab === 'comments'">
                        <TaskComments :key="commentsKey" :task="task" />
                    </div>

                    <div v-show="activeTab === 'activities'">
                        <TaskActivity
                            :task="task"
                            :activities="activities"
                            :loading="activitiesLoading"
                        />
                    </div>
                </div>
            </div>

            <!-- Right Column: Sticky Metadata Sidebar -->
            <aside class="space-y-4 lg:sticky lg:top-20">
                <!-- Primary Details Card -->
                <div
                    class="divide-y divide-surface-100 rounded-xl border border-surface-200/90 bg-white shadow-card dark:divide-surface-800/90 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <!-- Proyek -->
                    <div class="p-4">
                        <p
                            class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                        >
                            Proyek
                        </p>
                        <div
                            v-if="task.project"
                            class="mt-2 flex items-center gap-2.5"
                        >
                            <span
                                class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                            >
                                <FolderKanban class="h-4 w-4" />
                            </span>
                            <Link
                                v-if="canViewProject"
                                :href="`/projects/${task.project.id}`"
                                class="truncate text-sm font-semibold text-[#2A6A58] transition hover:text-[#1D5E4C] hover:underline dark:text-[#7AD4BA] dark:hover:text-[#9BE3CD]"
                            >
                                {{ task.project.name }}
                            </Link>
                            <span
                                v-else
                                class="truncate text-sm font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ task.project.name }}
                            </span>
                        </div>
                        <p
                            v-else
                            class="mt-2 text-sm text-surface-500 dark:text-surface-400"
                        >
                            —
                        </p>
                    </div>

                    <!-- Penugasan -->
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2">
                            <p
                                class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                            >
                                Penugasan
                            </p>
                            <button
                                v-if="canReassign"
                                type="button"
                                class="text-xs font-semibold text-[#2A6A58] transition hover:underline dark:text-[#7AD4BA]"
                                @click="openAssigneeModal"
                            >
                                {{ task.assignee ? 'Ubah' : 'Tugaskan' }}
                            </button>
                        </div>

                        <div
                            v-if="task.assignee"
                            class="mt-2.5 flex items-center gap-3"
                        >
                            <Avatar
                                :initials="task.assignee.initials"
                                :src="resolveAvatar(task.assignee)"
                                :alt="task.assignee.name"
                                size="md"
                            />
                            <div class="min-w-0">
                                <p
                                    class="truncate text-sm font-semibold text-surface-950 dark:text-surface-50"
                                >
                                    {{ task.assignee.name }}
                                </p>
                                <p
                                    class="truncate text-xs text-surface-500 dark:text-surface-400"
                                >
                                    {{ task.assignee.email }}
                                </p>
                            </div>
                        </div>
                        <p
                            v-else
                            class="mt-2 text-sm text-surface-500 dark:text-surface-400"
                        >
                            Belum ditugaskan
                        </p>
                    </div>

                    <!-- Jadwal -->
                    <div class="space-y-3.5 p-4">
                        <p
                            class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                        >
                            Jadwal & Tenggat
                        </p>

                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                <Calendar class="h-3.5 w-3.5" />
                                Mulai
                            </span>
                            <span
                                class="text-xs font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ formatDate(task.start_date) }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center gap-1.5 text-xs text-surface-500 dark:text-surface-400"
                            >
                                <Clock class="h-3.5 w-3.5" />
                                Deadline
                            </span>
                            <DeadlineBadge
                                :due-date="task.due_date"
                                :status="task.status"
                                :is-overdue="task.is_overdue"
                                size="sm"
                            />
                        </div>
                    </div>
                </div>

                <!-- Record Metadata Card -->
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-4 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <p
                        class="mb-3 text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                    >
                        Informasi Pencatatan
                    </p>
                    <dl class="space-y-3 text-xs">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Dibuat oleh
                            </dt>
                            <dd
                                v-if="task.creator"
                                class="flex min-w-0 items-center gap-1.5 font-semibold text-surface-900 dark:text-surface-100"
                            >
                                <Avatar
                                    :initials="task.creator.initials"
                                    :src="resolveAvatar(task.creator)"
                                    :alt="task.creator.name"
                                    size="xs"
                                />
                                <span class="truncate">{{
                                    task.creator.name
                                }}</span>
                            </dd>
                            <dd
                                v-else
                                class="font-medium text-surface-900 dark:text-surface-100"
                            >
                                —
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Dibuat
                            </dt>
                            <dd
                                class="font-medium text-surface-800 tabular-nums dark:text-surface-200"
                            >
                                {{ formatDate(task.created_at) }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Diperbarui
                            </dt>
                            <dd
                                class="font-medium text-surface-800 tabular-nums dark:text-surface-200"
                            >
                                {{ formatDate(task.updated_at) }}
                            </dd>
                        </div>

                        <div
                            v-if="task.completed_at"
                            class="flex items-center justify-between gap-3"
                        >
                            <dt class="text-surface-500 dark:text-surface-400">
                                Diselesaikan
                            </dt>
                            <dd
                                class="font-semibold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                            >
                                {{ formatDate(task.completed_at) }}
                            </dd>
                        </div>

                        <div
                            v-if="task.deleted_at"
                            class="flex items-center justify-between gap-3"
                        >
                            <dt class="text-surface-500 dark:text-surface-400">
                                Dihapus
                            </dt>
                            <dd
                                class="font-semibold text-rose-600 tabular-nums dark:text-rose-400"
                            >
                                {{ formatDate(task.deleted_at) }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </aside>
        </div>
    </div>

    <!-- Assignee Modal -->
    <Modal
        :open="assigneeModalOpen"
        :title="task.assignee_id ? 'Ubah Penugasan' : 'Tugaskan Anggota'"
        @close="assigneeModalOpen = false"
    >
        <div class="space-y-4">
            <Select
                v-model="newAssigneeId"
                :options="[
                    { value: '', label: 'Hapus Penugasan' },
                    ...assigneeOptions.map((a) => ({
                        value: String(a.id),
                        label: a.label ?? a.name,
                    })),
                ]"
                label="Anggota"
                :loading="loadingAssignees"
            >
                <template #loading>
                    <option value="" disabled>Memuat anggota...</option>
                </template>
            </Select>
        </div>

        <template #footer>
            <Button variant="secondary" @click="assigneeModalOpen = false">
                Batal
            </Button>
            <Button
                variant="primary"
                :loading="assigningMember"
                @click="executeAssign"
            >
                Simpan Penugasan
            </Button>
        </template>
    </Modal>

    <!-- Delete Task Modal -->
    <Modal
        :open="deleteModalOpen"
        title="Hapus Tugas"
        @close="deleteModalOpen = false"
    >
        <p class="text-sm text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus tugas
            <strong class="text-surface-900 dark:text-surface-100">{{
                task.title
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
            Tugas yang dihapus dapat dipulihkan kembali melalui halaman Tugas
            yang Dihapus.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="deleteLoading"
                @click="executeDeleteTask"
            >
                Hapus Tugas
            </Button>
        </template>
    </Modal>
</template>
