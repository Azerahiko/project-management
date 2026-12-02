<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePage, Link } from '@inertiajs/vue3';
import tasks from '@/routes/tasks';

import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useTasks, startWork, submitForReview } from '@/composables/useTasks';
import { useToast } from '@/composables/useToast';
import { getIcon } from '@/components/sidebar/icons';
import Button from '@/components/ui/Button.vue';
import Dropdown from '@/components/ui/Dropdown.vue';
import Select from '@/components/ui/Select.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Modal from '@/components/ui/Modal.vue';
import TaskComments from '@/components/tasks/TaskComments.vue';
import TaskActivity from '@/components/tasks/TaskActivity.vue';
import DeadlineBadge from '@/components/tasks/DeadlineBadge.vue';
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
const { success, error: toastError, warning } = useToast();
const { fetchAssignees } = useTasks({} as TaskFilters);

const task = ref<Task>({ ...(page.props.task as Task) });
const taskId = (page.props.task as Task).id;
const user = page.props.auth?.user as User | null;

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
        loadAssignees();
    }
    fetchActivities();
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
        fetchActivities();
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
        fetchActivities();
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
        fetchActivities();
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

    // Catatan wajib untuk revision/ditolak
    if (
        (decision === 'revision' || decision === 'rejected') &&
        !reviewNote.value.trim()
    ) {
        toastError(
            'Catatan wajib',
            'Harap masukkan catatan reviewer sebelum menyetujui tindakan.',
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

        success('Keputusan disimpan', 'Status tugas telah diupdate.');
        reviewSubmitting.value = false;
        reviewNote.value = '';
        commentsKey.value++;
        fetchActivities();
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
        // Error handled by api interceptor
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

function formatDateShort(dateString: string | null): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex-1">
                <Link :href="tasks.index.url()" class="btn-ghost btn-sm mb-2">
                    <component
                        :is="getIcon('ArrowLeft')"
                        class="mr-1 h-4 w-4"
                    />
                    Kembali ke Daftar
                </Link>
                <h1
                    class="text-2xl font-semibold tracking-tight text-surface-950 dark:text-surface-50"
                >
                    {{ task.title }}
                </h1>
                <p
                    class="mt-1 text-sm leading-6 text-surface-700 dark:text-surface-200"
                >
                    {{ task.description || 'Tidak ada deskripsi' }}
                </p>
            </div>

            <!-- Clean Calm System status & priority indicators (NO pill badges) -->
            <div
                class="flex flex-wrap items-center gap-2.5 text-xs font-medium text-surface-600 dark:text-surface-300"
            >
                <div
                    class="inline-flex items-center gap-1.5 rounded-lg border border-surface-200/80 bg-surface-50 px-2.5 py-1 dark:border-surface-700 dark:bg-surface-800/60"
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full bg-primary-700 dark:bg-primary-300"
                    />
                    <span>{{ task.status_label }}</span>
                </div>
                <div
                    class="inline-flex items-center gap-1.5 rounded-lg border border-surface-200/80 bg-surface-50 px-2.5 py-1 text-surface-500 dark:border-surface-700 dark:bg-surface-800/60 dark:text-surface-400"
                >
                    <span>Prioritas: {{ task.priority_label }}</span>
                </div>
                <div
                    v-if="task.review_status"
                    class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold"
                    :class="{
                        'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/40 dark:bg-emerald-950/20 dark:text-emerald-400':
                            task.review_status === 'approved',
                        'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/40 dark:bg-amber-950/20 dark:text-amber-400':
                            task.review_status === 'revision',
                        'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/40 dark:bg-rose-950/20 dark:text-rose-400':
                            task.review_status === 'rejected',
                    }"
                >
                    <span
                        >Review:
                        {{
                            task.review_status === 'approved'
                                ? 'Disetujui'
                                : task.review_status === 'revision'
                                  ? 'Perlu Revisi'
                                  : 'Ditolak'
                        }}</span
                    >
                </div>
            </div>

            <Dropdown
                v-if="task.can_update || task.can_delete"
                triggerClass="btn-ghost"
            >
                <template #trigger>
                    <Button variant="ghost" size="sm">
                        <component
                            :is="getIcon('MoreHorizontal')"
                            class="h-4 w-4"
                        />
                    </Button>
                </template>

                <template #content>
                    <div v-if="!isReviewer" class="dropdown-item">
                        <component
                            :is="getIcon('Pencil')"
                            class="mr-2 h-4 w-4"
                        />
                        <Link
                            :href="tasks.edit.url({ task: taskId })"
                            class="flex-1"
                        >
                            Edit Tugas
                        </Link>
                    </div>

                    <div
                        v-if="
                            task.can_update &&
                            task.assignee_id === null &&
                            ['todo', 'in_progress'].includes(task.status)
                        "
                        class="dropdown-item"
                        @click="openAssigneeModal"
                    >
                        <component
                            :is="getIcon('UserPlus')"
                            class="mr-2 h-4 w-4"
                        />
                        Tugaskan Anggota
                    </div>

                    <div
                        v-if="
                            task.can_update &&
                            task.assignee_id !== null &&
                            ['todo', 'in_progress'].includes(task.status)
                        "
                        class="dropdown-item"
                        @click="openAssigneeModal"
                    >
                        <component
                            :is="getIcon('UserCheck')"
                            class="mr-2 h-4 w-4"
                        />
                        Ubah Penugasan
                    </div>

                    <button
                        v-if="task.can_delete"
                        class="dropdown-item text-accent-700 dark:text-accent-300"
                        @click="confirmDeleteTask"
                    >
                        <component
                            :is="getIcon('Trash2')"
                            class="mr-2 h-4 w-4"
                        />
                        Hapus Tugas
                    </button>
                </template>
            </Dropdown>
        </div>

        <!-- Info Grid -->
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Proyek
                </h3>
                <div v-if="task.project" class="mt-2">
                    <Link
                        :href="
                            page.props.auth.user?.permissions.includes(
                                'projects.view',
                            )
                                ? '/projects/' + task.project.id
                                : '#'
                        "
                        class="font-medium text-primary-600 hover:text-primary-800 dark:text-primary-400 dark:hover:text-primary-300"
                    >
                        {{ task.project.name }}
                    </Link>
                </div>
                <p v-else class="mt-2 text-surface-500 dark:text-surface-400">
                    —
                </p>
            </div>

            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Penugasan
                </h3>
                <div v-if="task.assignee" class="mt-2 flex items-center gap-3">
                    <Avatar
                        :initials="task.assignee.initials"
                        :src="task.assignee.avatar"
                        size="md"
                    />
                    <div>
                        <p
                            class="font-medium text-surface-900 dark:text-surface-100"
                        >
                            {{ task.assignee.name }}
                        </p>
                        <p
                            class="text-sm text-surface-500 dark:text-surface-400"
                        >
                            {{ task.assignee.email }}
                        </p>
                    </div>
                </div>
                <p v-else class="mt-2 text-surface-500 dark:text-surface-400">
                    Belum ditugaskan
                </p>
            </div>

            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Tanggal Mulai
                </h3>
                <p
                    class="mt-2 font-medium text-surface-900 dark:text-surface-100"
                >
                    {{ formatDate(task.start_date) }}
                </p>
            </div>

            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Deadline
                </h3>
                <p class="mt-2">
                    <DeadlineBadge
                        :due-date="task.due_date"
                        :status="task.status"
                        :is-overdue="task.is_overdue"
                        size="md"
                    />
                </p>
            </div>
        </div>

        <!-- Detail -->
        <div class="card">
            <h3
                class="mb-4 text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Detail
            </h3>
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <dt class="text-surface-500 dark:text-surface-400">
                    Dibuat oleh
                </dt>
                <dd
                    v-if="task.creator"
                    class="flex items-center gap-2 font-medium text-surface-900 dark:text-surface-100"
                >
                    <Avatar
                        :initials="task.creator.initials"
                        :src="task.creator.avatar"
                        size="sm"
                    />
                    {{ task.creator.name }}
                </dd>
                <dd
                    v-else
                    class="font-medium text-surface-900 dark:text-surface-100"
                >
                    —
                </dd>

                <dt class="text-surface-500 dark:text-surface-400">Dibuat</dt>
                <dd class="font-medium text-surface-900 dark:text-surface-100">
                    {{ formatDate(task.created_at) }}
                </dd>

                <dt class="text-surface-500 dark:text-surface-400">
                    Diperbarui
                </dt>
                <dd class="font-medium text-surface-900 dark:text-surface-100">
                    {{ formatDate(task.updated_at) }}
                </dd>

                <dt
                    v-if="task.completed_at"
                    class="text-surface-500 dark:text-surface-400"
                >
                    Diselesaikan
                </dt>
                <dd
                    v-if="task.completed_at"
                    class="font-medium text-primary-600 text-surface-900 dark:text-surface-100"
                >
                    {{ formatDate(task.completed_at) }}
                </dd>

                <dt
                    v-if="task.deleted_at"
                    class="text-surface-500 dark:text-surface-400"
                >
                    Dihapus
                </dt>
                <dd
                    v-if="task.deleted_at"
                    class="text-accent-700 font-medium text-surface-900 dark:text-surface-100"
                >
                    {{ formatDate(task.deleted_at) }}
                </dd>
            </dl>
        </div>

        <!-- Aksi Cepat (hanya assignee aktif, berdasarkan flag backend) -->
        <div
            v-if="
                task.can_start_work ||
                task.can_submit_review ||
                task.is_review_locked
            "
            class="card"
        >
            <div class="mb-4 flex items-center justify-between">
                <h3
                    class="text-lg font-semibold text-surface-900 dark:text-surface-100"
                >
                    Aksi Cepat
                </h3>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="task.can_start_work"
                    variant="primary"
                    size="sm"
                    :loading="workflowSubmitting"
                    @click="startWorkTask"
                >
                    Mulai Kerja
                </Button>
                <Button
                    v-else-if="task.can_submit_review"
                    variant="primary"
                    size="sm"
                    :loading="workflowSubmitting"
                    @click="submitForReviewTask"
                >
                    Kirim ke Review
                </Button>
                <div
                    v-else-if="task.is_review_locked"
                    class="inline-flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-700 dark:border-amber-900/40 dark:bg-amber-950/20 dark:text-amber-400"
                >
                    <component :is="getIcon('Lock')" class="h-3.5 w-3.5" />
                    <span
                        >Tugas sedang ditinjau Reviewer. Aksi dikunci sampai
                        keputusan diberikan.</span
                    >
                </div>
            </div>
        </div>

        <!-- Panel Keputusan Reviewer -->
        <div
            v-if="task.can_decide_review"
            class="card space-y-4 border-amber-200 bg-amber-50/30 dark:border-amber-900/40 dark:bg-amber-950/10"
        >
            <h3
                class="mb-4 text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Panel Keputusan Reviewer
            </h3>

            <div>
                <label
                    class="mb-1 block text-xs font-medium text-surface-700 dark:text-surface-300"
                >
                    Catatan Reviewer (Wajib untuk Revisi/Ditolak):
                </label>
                <textarea
                    v-model="reviewNote"
                    rows="3"
                    placeholder="Masukkan masukan/catatan revisi..."
                    class="w-full rounded-lg border border-surface-200 bg-white p-2.5 text-xs text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100"
                ></textarea>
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
                    class="!bg-amber-600 !text-white hover:!bg-amber-700"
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
        </div>

        <!-- Comments Section -->
        <TaskComments :task="task" :key="commentsKey" />

        <!-- Activity Section -->
        <TaskActivity
            :task="task"
            :activities="activities"
            :loading="activitiesLoading"
        />
    </div>

    <!-- Assignee Modal -->
    <Modal
        :open="assigneeModalOpen"
        title="Tugaskan Anggota"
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
                @click="executeAssign"
                :loading="assigningMember"
            >
                Simpan
            </Button>
        </template>
    </Modal>

    <!-- Delete Task Modal -->
    <Modal
        :open="deleteModalOpen"
        title="Hapus Tugas"
        @close="deleteModalOpen = false"
    >
        <p class="text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus tugas
            <strong class="text-surface-900 dark:text-surface-100">{{
                task.title
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Tindakan ini tidak dapat dibatalkan.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                @click="executeDeleteTask"
                :loading="deleteLoading"
            >
                Hapus Tugas
            </Button>
        </template>
    </Modal>
</template>
