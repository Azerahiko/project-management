<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePage, Link } from '@inertiajs/vue3';
import projects from '@/routes/projects';
import tasks from '@/routes/tasks';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useProjects } from '@/composables/useProjects';
import { useToast } from '@/composables/useToast';
import { getIcon } from '@/components/sidebar/icons';
import Button from '@/components/ui/Button.vue';
import Dropdown from '@/components/ui/Dropdown.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Modal from '@/components/ui/Modal.vue';
import Table from '@/components/ui/Table.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import DeadlineBadge from '@/components/tasks/DeadlineBadge.vue';
import type {
    Project,
    ProjectComment,
    ProjectMember,
    ProjectFile,
    ProjectFilters,
} from '@/types';

defineOptions({
    layout: AppLayout,
});

const page = usePage();
const { success, error: toastError, warning } = useToast();
const { fetchAvailableUsers, addMember, updateMember, removeMember } =
    useProjects({} as ProjectFilters);

const props = defineProps<{
    project: Project;
}>();

const project = computed(() => props.project);

const canViewTrashedTasks = computed(() => {
    const userPerms = (page.props.auth?.user as any)?.permissions || [];
    return userPerms.includes('tasks.view');
});

const canViewTasks = computed(() => {
    const userPerms = (page.props.auth?.user as any)?.permissions || [];
    return userPerms.includes('tasks.view');
});

const currentUserId = computed(() => page.props.auth?.user?.id);
const isAdminOrPm = computed(() => {
    const userRoles = page.props.auth?.user?.roles ?? [];
    return (
        userRoles.some((r: string) =>
            ['administrator', 'project_manager'].includes(r),
        ) || props.project.owner_id === currentUserId.value
    );
});

function canOpenTask(task: {
    assignee_id?: number | null;
    assignee?: { id: number } | null;
    status?: string;
}): boolean {
    if (!canViewTasks.value) return false;
    if (isAdminOrPm.value) return true;
    const assigneeId = task.assignee_id ?? task.assignee?.id;
    if (assigneeId !== currentUserId.value) return false;

    // Reviewer can open own tasks unless status is 'todo' (selaras TaskPolicy@view)
    const userRoles = page.props.auth?.user?.roles ?? [];
    if (
        userRoles.includes('reviewer') &&
        !userRoles.includes('administrator') &&
        !userRoles.includes('project_manager')
    ) {
        return (task.status ?? 'todo') === 'review';
    }

    return true;
}

const canManageTrashedTasks = computed(() => {
    const userRoles = page.props.auth?.user?.roles ?? [];
    const userPerms = page.props.auth?.user?.permissions ?? [];
    return (
        userRoles.some((r: string) =>
            ['administrator', 'project_manager'].includes(r),
        ) || userPerms.includes('tasks.delete')
    );
});
const projectId = props.project.id;

const projectStatusForBadge = computed(() => {
    if (props.project.status === 'completed') return 'done';
    if (props.project.status === 'archived') return 'done';
    return 'todo';
});

const projectRoleOptions = [
    { value: 'manager', label: 'Manajer' },
    { value: 'developer', label: 'Developer' },
    { value: 'reviewer', label: 'Reviewer' },
    { value: 'client', label: 'Client' },
];

const specializationOptions = [
    { value: 'frontend', label: 'Frontend' },
    { value: 'backend', label: 'Backend' },
    { value: 'fullstack', label: 'Fullstack' },
    { value: 'ui_ux', label: 'UI/UX' },
];

const memberColumns = [
    { key: 'user', label: 'Anggota', class: 'max-w-xs' },
    { key: 'role', label: 'Peran', class: 'max-w-xs' },
    { key: 'joined_at', label: 'Bergabung', class: 'max-w-xs' },
    { key: 'actions', label: 'Aksi' },
];

const taskColumns = [
    { key: 'title', label: 'Tugas', class: 'max-w-xs' },
    { key: 'status', label: 'Status', class: 'max-w-xs' },
    { key: 'assignee', label: 'Assignee', class: 'max-w-xs' },
    { key: 'due_date', label: 'Tenggat', class: 'max-w-xs' },
];

const availableUsers = ref<
    Array<{
        id: number;
        name: string;
        email: string;
        avatar: string | null;
        initials: string;
        roles?: string[];
    }>
>([]);
const loadingAvailableUsers = ref(false);

const addMemberModalOpen = ref(false);
const newMemberForm = reactive({
    user_id: '' as string,
    project_role: 'developer' as string,
    specialization: undefined as string | undefined,
});
const newMemberErrors = ref<Record<string, string[]>>({});
const newMemberErrorBag = computed(() => newMemberErrors.value);
const addingMember = ref(false);

const deleteModalOpen = ref(false);
const deleteLoading = ref(false);

const editMemberRole = ref<{
    frontend: ProjectMember;
    project_role: string;
    specialization: string | undefined;
} | null>(null);
const savingMemberRole = ref(false);

const fileColumns = [
    { key: 'name', label: 'Berkas', class: 'max-w-xs' },
    { key: 'size', label: 'Ukuran', class: 'max-w-xs' },
    { key: 'uploader', label: 'Pengunggah', class: 'max-w-xs' },
    { key: 'created_at', label: 'Diunggah', class: 'max-w-xs' },
    { key: 'actions', label: 'Aksi' },
];

const files = ref<ProjectFile[]>([]);
const filesLoading = ref(true);
const filesError = ref(false);

const uploadModalOpen = ref(false);
const selectedFile = ref<File | null>(null);
const uploadError = ref<string | null>(null);
const uploading = ref(false);
const isDragging = ref(false);

const MAX_FILE_SIZE = 25 * 1024 * 1024;
const ALLOWED_EXTENSIONS = [
    'jpg',
    'jpeg',
    'png',
    'gif',
    'webp',
    'pdf',
    'doc',
    'docx',
    'xls',
    'xlsx',
    'ppt',
    'pptx',
    'txt',
    'csv',
    'zip',
];

const fileToDelete = ref<ProjectFile | null>(null);
const deletingFile = ref(false);
const downloadingFileId = ref<number | null>(null);

async function loadFiles(): Promise<void> {
    filesLoading.value = true;
    filesError.value = false;

    try {
        const {
            data: { data: filesData },
        } = await api.get<{ data: ProjectFile[] }>(
            `/projects/${projectId}/files`,
            {
                params: { per_page: 100 },
            },
        );
        files.value = filesData;
    } catch {
        filesError.value = true;
    } finally {
        filesLoading.value = false;
    }
}
async function loadComments(): Promise<void> {
    commentsLoading.value = true;
    commentsError.value = null;

    try {
        const { data } = await api.get<{ data: ProjectComment[] }>(
            `/projects/${projectId}/comments`,
        );
        comments.value = data.data;
    } catch {
        commentsError.value = 'Gagal memuat komentar. Silakan coba lagi.';
    } finally {
        commentsLoading.value = false;
    }
}

async function submitComment(): Promise<void> {
    const content = newCommentContent.value.trim();
    if (!content || submittingComment.value) return;

    submittingComment.value = true;

    try {
        const { data } = await api.post<{ data: ProjectComment }>(
            `/projects/${projectId}/comments`,
            { content },
        );
        comments.value.unshift(data.data);
        newCommentContent.value = '';
        success('Komentar dikirim', 'Komentar berhasil ditambahkan.');
    } catch (err: any) {
        toastError(
            'Gagal mengirim komentar',
            err.response?.data?.errors?.content?.[0] ??
                err.response?.data?.message ??
                'Silakan coba lagi.',
        );
    } finally {
        submittingComment.value = false;
    }
}

function startEditComment(comment: ProjectComment): void {
    editingCommentId.value = comment.id;
    editingContent.value = comment.content;
}

function cancelEditComment(): void {
    editingCommentId.value = null;
    editingContent.value = '';
}

async function saveEditComment(): Promise<void> {
    const commentId = editingCommentId.value;
    const content = editingContent.value.trim();

    if (!commentId || !content) return;

    savingEdit.value = true;

    try {
        const { data } = await api.put<{ data: ProjectComment }>(
            `/project-comments/${commentId}`,
            { content },
        );

        const index = comments.value.findIndex((c) => c.id === commentId);
        if (index !== -1) {
            comments.value[index] = data.data;
        }

        editingCommentId.value = null;
        editingContent.value = '';
        success('Komentar diperbarui', 'Komentar telah diperbarui.');
    } catch (err: any) {
        toastError(
            'Gagal memperbarui komentar',
            err.response?.data?.errors?.content?.[0] ??
                err.response?.data?.message ??
                'Silakan coba lagi.',
        );
    } finally {
        savingEdit.value = false;
    }
}

function confirmDeleteComment(comment: ProjectComment): void {
    commentToDelete.value = comment;
    commentDeleteModalOpen.value = true;
}

async function executeDeleteComment(): Promise<void> {
    const target = commentToDelete.value;
    if (!target) return;

    deletingComment.value = true;

    try {
        await api.delete(`/project-comments/${target.id}`);
        comments.value = comments.value.filter((c) => c.id !== target.id);
        commentDeleteModalOpen.value = false;
        commentToDelete.value = null;
        success('Komentar dihapus', 'Komentar telah dihapus.');
    } catch (err: any) {
        toastError(
            'Gagal menghapus komentar',
            err.response?.data?.message ?? 'Silakan coba lagi.',
        );
    } finally {
        deletingComment.value = false;
    }
}

function openUploadModal(): void {
    selectedFile.value = null;
    uploadError.value = null;
    isDragging.value = false;
    uploadModalOpen.value = true;
}

function closeUploadModal(): void {
    uploadModalOpen.value = false;
    isDragging.value = false;
}

function processFile(file: File | null | undefined): void {
    uploadError.value = null;

    if (!file) {
        selectedFile.value = null;
        return;
    }

    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

    if (!ALLOWED_EXTENSIONS.includes(extension)) {
        selectedFile.value = null;
        uploadError.value = `Format .${extension} tidak didukung.`;
        return;
    }

    if (file.size > MAX_FILE_SIZE) {
        selectedFile.value = null;
        uploadError.value = 'Ukuran berkas melebihi batas 25 MB.';
        return;
    }

    selectedFile.value = file;
}

function handleFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    processFile(input.files?.[0]);
    input.value = '';
}

function handleFileDrop(event: DragEvent): void {
    isDragging.value = false;
    processFile(event.dataTransfer?.files?.[0]);
}

async function submitUpload(): Promise<void> {
    if (!selectedFile.value || uploading.value) return;

    if (selectedFile.value.size > MAX_FILE_SIZE) {
        uploadError.value = 'Ukuran berkas melebihi batas 25 MB.';
        return;
    }

    uploading.value = true;
    uploadError.value = null;

    const formData = new FormData();
    formData.append('file', selectedFile.value);

    try {
        const { data } = await api.post<{ data: ProjectFile }>(
            `/projects/${projectId}/files`,
            formData,
        );
        files.value.unshift(data.data);
        closeUploadModal();
        success(
            'Berkas diunggah',
            `${data.data.original_name} berhasil diunggah.`,
        );
    } catch (err: any) {
        uploadError.value =
            err.response?.data?.errors?.file?.[0] ??
            err.response?.data?.message ??
            'Berkas gagal diunggah.';
    } finally {
        uploading.value = false;
    }
}

function filenameFromDisposition(header?: string): string | null {
    if (!header) return null;

    const encoded = /filename\*=utf-8''([^;]+)/i.exec(header);
    if (encoded?.[1]) {
        try {
            return decodeURIComponent(encoded[1]);
        } catch {
            return null;
        }
    }

    return /filename="?([^";]+)"?/i.exec(header)?.[1] ?? null;
}

async function downloadFile(file: ProjectFile): Promise<void> {
    if (downloadingFileId.value !== null) return;

    downloadingFileId.value = file.id;

    try {
        const response = await api.get(
            `/projects/${projectId}/files/${file.id}/download`,
            { responseType: 'blob' },
        );
        const blobData = response.data as Blob;
        const url = URL.createObjectURL(blobData);
        const link = document.createElement('a');
        link.href = url;
        link.download = file.original_name ?? 'download.bin';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    } catch {
        toastError('Gagal mengunduh berkas', 'Silakan coba lagi.');
    } finally {
        downloadingFileId.value = null;
    }
}

function confirmDeleteFile(file: ProjectFile): void {
    fileToDelete.value = file;
}

async function executeDeleteFile(): Promise<void> {
    if (!fileToDelete.value || deletingFile.value) return;

    const file = fileToDelete.value;
    deletingFile.value = true;

    try {
        await api.delete(`/projects/${projectId}/files/${file.id}`);
        files.value = files.value.filter((item) => item.id !== file.id);
        fileToDelete.value = null;
        success(
            'Berkas dihapus',
            `${file.original_name} dihapus dari daftar proyek.`,
        );
    } catch {
        toastError('Gagal menghapus berkas', 'Silakan coba lagi.');
    } finally {
        deletingFile.value = false;
    }
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

const comments = ref<ProjectComment[]>([]);
const commentsLoading = ref(true);
const commentsError = ref<string | null>(null);
const newCommentContent = ref('');
const submittingComment = ref(false);
const editingCommentId = ref<number | null>(null);
const editingContent = ref('');
const savingEdit = ref(false);
const commentDeleteModalOpen = ref(false);
const commentToDelete = ref<ProjectComment | null>(null);
const deletingComment = ref(false);

function fileExtension(name: string): string {
    const extension = name.split('.').pop();
    return extension && extension !== name ? extension.toUpperCase() : 'FILE';
}

onMounted(loadFiles);
onMounted(loadComments);

async function loadAvailableUsers(): Promise<void> {
    loadingAvailableUsers.value = true;
    try {
        availableUsers.value = await fetchAvailableUsers(projectId);
    } catch {
        toastError('Gagal memuat daftar pengguna', 'Silakan coba lagi.');
    } finally {
        loadingAvailableUsers.value = false;
    }
}

function openAddMemberModal(): void {
    newMemberForm.user_id = '';
    newMemberForm.project_role = 'developer' as string;
    newMemberForm.specialization = undefined;
    newMemberErrors.value = {};
    addMemberModalOpen.value = true;
    void loadAvailableUsers();
}

function onUserSelected(): void {
    if (newMemberErrorBag.value.user_id) {
        delete newMemberErrors.value.user_id;
    }
    const userIndex = availableUsers.value.findIndex(
        (u) => u.id === Number(newMemberForm.user_id),
    );
    if (userIndex >= 0) {
        const userRoles = availableUsers.value[userIndex].roles ?? [];
        if (userRoles.includes('reviewer')) {
            newMemberForm.project_role = 'reviewer' as string;
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('client')) {
            newMemberForm.project_role = 'client' as string;
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('project_manager')) {
            newMemberForm.project_role = 'manager' as string;
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('developer')) {
            newMemberForm.project_role = 'developer' as string;
            newMemberForm.specialization = 'fullstack' as string;
        }
    }
}
async function executeAddMember(): Promise<void> {
    if (!newMemberForm.user_id) return;

    addingMember.value = true;
    newMemberErrors.value = {};

    try {
        await addMember(
            projectId,
            Number(newMemberForm.user_id),
            newMemberForm.project_role,
            newMemberForm.specialization,
        );
        success('Anggota ditambahkan', 'Pengguna telah ditambahkan ke proyek.');
        addMemberModalOpen.value = false;
        router.reload({ only: ['project'] });
    } catch (err: any) {
        if (err.response?.data?.errors) {
            newMemberErrors.value = err.response.data.errors;
        } else if (err.response?.data?.message) {
            toastError('Gagal menambah anggota', err.response.data.message);
        }
    } finally {
        addingMember.value = false;
    }
}

function startEditMemberRole(frontend: ProjectMember): void {
    // Don't allow editing owner
    if (frontend.is_owner) return;
    editMemberRole.value = {
        frontend,
        project_role: frontend.project_role ?? frontend.role,
        specialization: frontend.specialization ?? undefined,
    };
}

async function saveMemberRole(): Promise<void> {
    if (!editMemberRole.value || savingMemberRole.value) return;

    const { frontend, project_role, specialization } = editMemberRole.value;

    savingMemberRole.value = true;

    try {
        await updateMember(
            projectId,
            frontend.user_id,
            project_role,
            specialization,
        );
        success(
            'Peran diperbarui',
            `Peran ${frontend.user?.name} telah diubah.`,
        );
        editMemberRole.value = null;
        router.reload({ only: ['project'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError('Gagal memperbarui peran', err.response.data.message);
        }
    } finally {
        savingMemberRole.value = false;
    }
}

function cancelEditMemberRole(): void {
    editMemberRole.value = null;
}

async function confirmRemoveMember(frontend: ProjectMember): Promise<void> {
    if (frontend.is_owner) {
        warning(
            'Tidak dapat dihapus',
            'Project Manager proyek tidak dapat dihapus dari anggota.',
        );
        return;
    }

    try {
        await removeMember(projectId, frontend.user_id);
        success(
            'Anggota dihapus',
            `${frontend.user?.name} telah dihapus dari proyek.`,
        );
        router.reload({ only: ['project'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError('Gagal menghapus anggota', err.response.data.message);
        }
    }
}

function confirmDeleteProject(): void {
    deleteModalOpen.value = true;
}

async function executeDeleteProject(): Promise<void> {
    deleteLoading.value = true;

    try {
        await api.delete(`/projects/${projectId}`);
        success('Proyek dihapus', 'Proyek telah berhasil dihapus.');
        router.visit(projects.index.url());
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
                <Link
                    :href="projects.index.url()"
                    class="btn-ghost btn-sm mb-2"
                >
                    <component
                        :is="getIcon('ArrowLeft')"
                        class="mr-1 h-4 w-4"
                    />
                    Kembali ke Daftar
                </Link>
                <h1
                    class="text-2xl font-semibold tracking-tight text-surface-950 dark:text-surface-50"
                >
                    {{ project.name }}
                </h1>
                <p
                    class="mt-1 text-sm leading-6 text-surface-700 dark:text-surface-200"
                >
                    {{ project.description || 'Tidak ada deskripsi' }}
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
                    <span>{{ project.status_label }}</span>
                </div>
                <div
                    class="inline-flex items-center gap-1.5 rounded-lg border border-surface-200/80 bg-surface-50 px-2.5 py-1 text-surface-500 dark:border-surface-700 dark:bg-surface-800/60 dark:text-surface-400"
                >
                    <span>Prioritas: {{ project.priority_label }}</span>
                </div>
            </div>

            <Dropdown
                v-if="
                    project.can_update ||
                    project.can_delete ||
                    project.can_manage_members
                "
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
                    <Link
                        v-if="project.can_update"
                        :href="projects.edit.url({ project: projectId })"
                        class="dropdown-item"
                    >
                        <component
                            :is="getIcon('Pencil')"
                            class="mr-2 h-4 w-4"
                        />
                        Edit Proyek
                    </Link>

                    <Link
                        v-if="canManageTrashedTasks"
                        :href="tasks.trashed.url({ project: projectId })"
                        class="dropdown-item"
                    >
                        <component
                            :is="getIcon('Archive')"
                            class="mr-2 h-4 w-4"
                        />
                        Tugas yang Dihapus
                    </Link>

                    <button
                        v-if="project.can_manage_members"
                        class="dropdown-item"
                        @click="openAddMemberModal"
                    >
                        <component
                            :is="getIcon('UserPlus')"
                            class="mr-2 h-4 w-4"
                        />
                        Tambah Anggota
                    </button>

                    <button
                        v-if="project.can_delete"
                        class="dropdown-item text-accent-700 dark:text-accent-300"
                        @click="confirmDeleteProject"
                    >
                        <component
                            :is="getIcon('Trash2')"
                            class="mr-2 h-4 w-4"
                        />
                        Hapus Proyek
                    </button>
                </template>
            </Dropdown>
        </div>

        <!-- Progress -->
        <div class="card">
            <div
                class="flex items-center justify-between text-xs text-surface-500 dark:text-surface-400"
            >
                <span>
                    {{
                        canViewTasks
                            ? `${project.completed_tasks_count ?? 0}/${project.tasks_count ?? 0} Tugas`
                            : 'Progres'
                    }}
                </span>
                <span class="font-bold text-surface-900 dark:text-surface-100">
                    {{ project.progress_percent ?? 0 }}%
                </span>
            </div>
            <div
                class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
            >
                <div
                    class="h-full bg-primary-600 transition-all duration-300 dark:bg-primary-400"
                    :style="{ width: `${project.progress_percent ?? 0}%` }"
                />
            </div>
        </div>

        <!-- Tugas Aktif & Antrean Proyek Section -->
        <div class="card">
            <div class="mb-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h3
                        class="text-base font-semibold text-surface-900 dark:text-surface-100"
                    >
                        Tugas Aktif & Antrean Proyek
                    </h3>
                    <span
                        v-if="
                            project.active_tasks &&
                            project.active_tasks.length > 0
                        "
                        class="rounded-full bg-primary-100 px-2 py-0.5 text-xs font-semibold text-primary-700 dark:bg-primary-900/30 dark:text-primary-300"
                    >
                        {{ project.active_tasks.length }}
                    </span>
                </div>
            </div>

            <div
                v-if="project.active_tasks && project.active_tasks.length > 0"
                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
            >
                <div
                    v-for="task in project.active_tasks"
                    :key="task.id"
                    class="flex items-center justify-between gap-3 rounded-lg border border-surface-200 bg-surface-50/50 p-3 dark:border-surface-700/80 dark:bg-surface-800/40"
                >
                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex items-center gap-2">
                            <span
                                class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-medium"
                                :class="task.status_color"
                            >
                                {{ task.status_label }}
                            </span>
                        </div>
                        <component
                            :is="canOpenTask(task) ? Link : 'span'"
                            :href="
                                canOpenTask(task)
                                    ? tasks.show.url({ task: task.id })
                                    : undefined
                            "
                            class="block truncate text-sm font-medium text-surface-900 dark:text-surface-100"
                            :class="
                                canOpenTask(task)
                                    ? 'hover:text-primary-600 hover:underline dark:hover:text-primary-400'
                                    : ''
                            "
                        >
                            {{ task.title }}
                        </component>
                    </div>

                    <div
                        v-if="task.assignee"
                        class="flex items-center gap-2"
                        :title="task.assignee.name"
                    >
                        <Avatar
                            :initials="task.assignee.initials"
                            :src="task.assignee.avatar"
                            size="sm"
                        />
                        <span
                            class="max-w-[100px] truncate text-xs text-surface-600 dark:text-surface-300"
                        >
                            {{ task.assignee.name }}
                        </span>
                    </div>
                    <span v-else class="text-xs text-surface-400">—</span>
                </div>
            </div>

            <div
                v-else
                class="py-4 text-center text-xs text-surface-500 dark:text-surface-400"
            >
                Tidak ada tugas yang sedang dikerjakan saat ini.
            </div>
        </div>

        <!-- Info Grid -->
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Project Manager
                </h3>
                <div v-if="project.owner" class="mt-2 flex items-center gap-3">
                    <Avatar
                        :initials="project.owner.initials"
                        :src="project.owner.avatar"
                        size="md"
                    />
                    <div>
                        <p
                            class="font-medium text-surface-900 dark:text-surface-100"
                        >
                            {{ project.owner.name }}
                        </p>
                        <p
                            class="text-sm text-surface-500 dark:text-surface-400"
                        >
                            {{ project.owner.email }}
                        </p>
                    </div>
                </div>
                <p v-else class="mt-2 text-surface-500 dark:text-surface-400">
                    —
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
                    {{ formatDate(project.start_date) }}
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
                        :due-date="project.end_date"
                        :status="projectStatusForBadge"
                        :is-overdue="
                            Boolean(
                                project.end_date &&
                                new Date(project.end_date) < new Date() &&
                                project.status !== 'completed',
                            )
                        "
                        size="md"
                    />
                </p>
            </div>

            <div class="card">
                <h3
                    class="text-sm font-medium text-surface-500 dark:text-surface-400"
                >
                    Total Anggota
                </h3>
                <p
                    class="mt-2 font-medium text-surface-900 dark:text-surface-100"
                >
                    {{ project.members_count ?? project.members?.length ?? 0 }}
                </p>
            </div>
        </div>

        <!-- Project Tasks Section -->
        <div v-if="canViewTasks" class="card">
            <div
                class="mb-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2">
                    <h3
                        class="text-lg font-semibold text-surface-900 dark:text-surface-100"
                    >
                        Daftar Tugas Proyek
                    </h3>
                    <span
                        class="rounded-md bg-surface-100 px-2 py-0.5 text-xs font-medium text-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        {{ project.tasks?.length ?? 0 }}
                    </span>
                </div>
            </div>

            <Table
                v-if="project.tasks && project.tasks.length > 0"
                :columns="taskColumns"
                :data="project.tasks"
                row-key="id"
            >
                <template #title="{ row }">
                    <component
                        :is="canOpenTask(row) ? Link : 'span'"
                        :href="
                            canOpenTask(row)
                                ? tasks.show.url({ task: row.id })
                                : undefined
                        "
                        class="font-medium text-surface-900 transition-colors dark:text-surface-100"
                        :class="
                            canOpenTask(row)
                                ? 'hover:text-primary-600 dark:hover:text-primary-400'
                                : ''
                        "
                    >
                        {{ row.title }}
                    </component>
                </template>

                <template #status="{ row }">
                    <span
                        class="rounded px-2 py-0.5 text-[10px] font-semibold"
                        :class="row.status_color"
                    >
                        {{ row.status_label }}
                    </span>
                </template>

                <template #assignee="{ row }">
                    <div v-if="row.assignee" class="flex items-center gap-2">
                        <Avatar
                            :initials="row.assignee.initials"
                            :src="row.assignee.avatar"
                            size="sm"
                        />
                        <span
                            class="text-sm text-surface-600 dark:text-surface-300"
                        >
                            {{ row.assignee.name }}
                        </span>
                    </div>
                    <span v-else class="text-sm text-surface-500">—</span>
                </template>

                <template #due_date="{ row }">
                    <p class="text-sm text-surface-500 dark:text-surface-400">
                        {{ formatDateShort(row.due_date) }}
                    </p>
                </template>
            </Table>

            <div
                v-else
                class="py-8 text-center text-surface-500 dark:text-surface-400"
            >
                <component
                    :is="getIcon('CheckSquare')"
                    class="mx-auto mb-3 h-12 w-12 text-surface-200 dark:text-surface-700"
                />
                <p>Belum ada tugas pada proyek ini</p>
            </div>
        </div>

        <!-- Dates Detail -->
        <div class="card">
            <h3
                class="mb-4 text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Detail Tanggal
            </h3>
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <dt class="text-surface-500 dark:text-surface-400">Dibuat</dt>
                <dd class="font-medium text-surface-900 dark:text-surface-100">
                    {{ formatDate(project.created_at) }}
                </dd>
                <dt class="text-surface-500 dark:text-surface-400">
                    Diperbarui
                </dt>
                <dd class="font-medium text-surface-900 dark:text-surface-100">
                    {{ formatDate(project.updated_at) }}
                </dd>
                <dt
                    v-if="project.deleted_at"
                    class="text-surface-500 dark:text-surface-400"
                >
                    Dihapus
                </dt>
                <dd
                    v-if="project.deleted_at"
                    class="text-accent-700 font-medium text-surface-900 dark:text-surface-100"
                >
                    {{ formatDate(project.deleted_at) }}
                </dd>
            </dl>
        </div>

        <!-- Developers Section -->
        <div class="card">
            <div
                class="mb-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <h3
                    class="text-lg font-semibold text-surface-900 dark:text-surface-100"
                >
                    Anggota Proyek
                </h3>
                <Button
                    v-if="project.can_manage_members"
                    size="sm"
                    @click="openAddMemberModal"
                >
                    <component :is="getIcon('UserPlus')" class="mr-1 h-4 w-4" />
                    Tambah Anggota
                </Button>
            </div>

            <Table
                v-if="project.members && project.members.length > 0"
                :columns="memberColumns"
                :data="project.members"
                row-key="id"
            >
                <template #user="{ row }">
                    <div class="flex items-center gap-3">
                        <Avatar
                            :initials="row.user?.initials ?? ''"
                            :src="row.user?.avatar"
                            size="md"
                        />
                        <div class="min-w-0">
                            <p
                                class="truncate font-medium text-surface-900 dark:text-surface-100"
                            >
                                {{ row.user?.name }}
                            </p>
                            <p
                                class="truncate text-sm text-surface-500 dark:text-surface-400"
                            >
                                {{ row.user?.email }}
                            </p>
                        </div>
                    </div>
                </template>

                <template #role="{ row }">
                    <div
                        v-if="
                            editMemberRole &&
                            editMemberRole.frontend.id === row.id
                        "
                        class="flex flex-col gap-2 sm:flex-row sm:items-start"
                    >
                        <Select
                            v-model="editMemberRole.project_role"
                            :options="projectRoleOptions"
                            label="Peran Proyek"
                            class="w-48"
                            @change="
                                editMemberRole.specialization =
                                    $event === 'developer'
                                        ? 'fullstack'
                                        : undefined;
                                saveMemberRole();
                            "
                        />
                        <Select
                            v-if="editMemberRole.project_role === 'developer'"
                            v-model="editMemberRole.specialization"
                            :options="specializationOptions"
                            label="Spesialisasi"
                            class="w-48"
                        />
                    </div>
                    <div v-else class="flex flex-wrap items-center gap-3">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium"
                            :class="
                                row.project_role === 'manager'
                                    ? 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-400'
                                    : 'bg-surface-100 text-surface-700 dark:bg-surface-800 dark:text-surface-300'
                            "
                        >
                            {{ row.project_role_label ?? row.role_label }}
                        </span>
                        <span
                            v-if="
                                row.project_role === 'developer' &&
                                row.specialization
                            "
                            class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-950/20 dark:text-amber-400"
                        >
                            {{ row.specialization_label }}
                        </span>
                        <button
                            v-if="project.can_manage_members && !row.is_owner"
                            class="btn-ghost btn-icon text-surface-500 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800"
                            @click="startEditMemberRole(row)"
                            title="Ubah Peran"
                        >
                            <component
                                :is="getIcon('Pencil')"
                                class="h-3.5 w-3.5"
                            />
                        </button>
                    </div>
                </template>

                <template #joined_at="{ row }">
                    <p class="text-sm text-surface-500 dark:text-surface-400">
                        {{ formatDateShort(row.joined_at) }}
                    </p>
                </template>

                <template #actions="{ row }">
                    <button
                        v-if="project.can_manage_members && !row.is_owner"
                        class="btn-ghost btn-icon text-accent-700 hover:bg-accent-50 dark:hover:bg-accent-900/20"
                        @click="confirmRemoveMember(row)"
                        title="Hapus Anggota"
                    >
                        <component :is="getIcon('UserMinus')" class="h-4 w-4" />
                    </button>
                    <span
                        v-else-if="row.is_owner"
                        class="text-xs text-surface-600 dark:text-surface-300"
                    >
                        Project Manager
                    </span>
                </template>
            </Table>

            <div
                v-else
                class="py-8 text-center text-surface-500 dark:text-surface-400"
            >
                <component
                    :is="getIcon('Users')"
                    class="mx-auto mb-3 h-12 w-12 text-surface-200 dark:text-surface-700"
                />
                <p>Belum ada anggota proyek</p>
                <Button
                    v-if="project.can_manage_members"
                    size="sm"
                    class="mt-3"
                    @click="openAddMemberModal"
                >
                    <component :is="getIcon('UserPlus')" class="mr-1 h-4 w-4" />
                    Tambah Anggota Pertama
                </Button>
            </div>
        </div>

        <!-- Project Files Section -->
        <div class="card">
            <div
                class="mb-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2">
                    <h3
                        class="text-lg font-semibold text-surface-900 dark:text-surface-100"
                    >
                        Berkas Proyek
                    </h3>
                    <span
                        v-if="!filesLoading && !filesError"
                        class="rounded-md bg-surface-100 px-2 py-0.5 text-xs font-medium text-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        {{ files.length }}
                    </span>
                </div>
                <Button
                    v-if="project.can_upload_files"
                    size="sm"
                    @click="openUploadModal"
                >
                    <component :is="getIcon('Plus')" class="mr-1 h-4 w-4" />
                    Unggah Berkas
                </Button>
            </div>

            <div
                v-if="filesLoading"
                class="py-8 text-center text-sm text-surface-500 dark:text-surface-400"
            >
                Memuat berkas...
            </div>

            <div
                v-else-if="filesError"
                class="py-8 text-center text-surface-500 dark:text-surface-400"
            >
                <p>Gagal memuat berkas.</p>
                <Button
                    size="sm"
                    variant="secondary"
                    class="mt-3"
                    @click="loadFiles"
                >
                    Coba Lagi
                </Button>
            </div>

            <div
                v-else-if="files.length === 0"
                class="py-8 text-center text-surface-500 dark:text-surface-400"
            >
                <component
                    :is="getIcon('FileText')"
                    class="mx-auto mb-3 h-12 w-12 text-surface-200 dark:text-surface-700"
                />
                <p>Belum ada berkas pada proyek ini</p>
                <Button
                    v-if="project.can_update"
                    size="sm"
                    class="mt-3"
                    @click="openUploadModal"
                >
                    <component :is="getIcon('Plus')" class="mr-1 h-4 w-4" />
                    Unggah Berkas Pertama
                </Button>
            </div>

            <Table v-else :columns="fileColumns" :data="files" row-key="id">
                <template #name="{ row }">
                    <div class="flex items-center gap-3">
                        <component
                            :is="getIcon('FileText')"
                            class="h-4 w-4 shrink-0 text-surface-400"
                        />
                        <div class="min-w-0">
                            <p
                                class="truncate font-medium text-surface-900 dark:text-surface-100"
                            >
                                {{ row.original_name }}
                            </p>
                            <p
                                class="text-xs text-surface-500 dark:text-surface-400"
                            >
                                {{ fileExtension(row.original_name) }} ·
                                {{ row.mime_type }}
                            </p>
                        </div>
                    </div>
                </template>

                <template #size="{ row }">
                    <p class="text-sm text-surface-500 dark:text-surface-400">
                        {{ formatFileSize(row.size) }}
                    </p>
                </template>

                <template #uploader="{ row }">
                    <p class="text-sm text-surface-500 dark:text-surface-400">
                        {{ row.uploader?.name ?? '—' }}
                    </p>
                </template>

                <template #created_at="{ row }">
                    <p class="text-sm text-surface-500 dark:text-surface-400">
                        {{ formatDateShort(row.created_at) }}
                    </p>
                </template>

                <template #actions="{ row }">
                    <div class="flex items-center gap-1">
                        <button
                            class="btn-ghost btn-icon text-surface-500 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800"
                            title="Unduh"
                            :disabled="downloadingFileId !== null"
                            @click="downloadFile(row)"
                        >
                            <component
                                :is="getIcon('Download')"
                                class="h-4 w-4"
                            />
                        </button>
                        <button
                            v-if="project.can_update"
                            class="btn-ghost btn-icon text-accent-700 hover:bg-accent-50 dark:hover:bg-accent-900/20"
                            title="Hapus"
                            @click="confirmDeleteFile(row)"
                        >
                            <component
                                :is="getIcon('Trash2')"
                                class="h-4 w-4"
                            />
                        </button>
                    </div>
                </template>
            </Table>
        </div>

        <!-- Project Comments Section -->
        <div class="card">
            <div class="mb-4 flex items-center justify-between">
                <h3
                    class="text-lg font-semibold text-surface-900 dark:text-surface-100"
                >
                    Komentar Proyek
                </h3>
                <span class="text-sm text-surface-500 dark:text-surface-400">
                    {{ comments.length }} komentar
                </span>
            </div>

            <form class="mb-6 space-y-3" @submit.prevent="submitComment">
                <div class="flex gap-3">
                    <Avatar
                        v-if="page.props.auth.user"
                        :initials="page.props.auth.user.initials"
                        :src="page.props.auth.user.avatar"
                        size="md"
                    />
                    <div class="flex-1">
                        <Input
                            v-model="newCommentContent"
                            type="textarea"
                            rows="3"
                            placeholder="Tulis komentar..."
                            :loading="submittingComment"
                        />
                        <div class="mt-2 flex justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                :loading="submittingComment"
                                :disabled="!newCommentContent.trim()"
                            >
                                Kirim
                            </Button>
                        </div>
                    </div>
                </div>
            </form>

            <div
                v-if="commentsError"
                class="bg-accent-50 text-accent-700 dark:bg-accent-900/30 dark:text-accent-300 mb-4 rounded-lg p-3 text-sm"
            >
                {{ commentsError }}
            </div>

            <div
                v-if="commentsLoading"
                class="py-8 text-center text-sm text-surface-500 dark:text-surface-400"
            >
                Memuat komentar...
            </div>

            <div
                v-else-if="comments.length === 0"
                class="py-8 text-center text-surface-500 dark:text-surface-400"
            >
                <component
                    :is="getIcon('MessageSquare')"
                    class="mx-auto mb-3 h-12 w-12 text-surface-200 dark:text-surface-700"
                />
                <p>Belum ada komentar</p>
            </div>

            <div v-else class="space-y-4">
                <div
                    v-for="comment in comments"
                    :key="comment.id"
                    class="border-t border-surface-200 pt-4 first:border-0 first:pt-0 dark:border-surface-700"
                >
                    <div class="flex gap-3">
                        <Avatar
                            :initials="comment.author_initials"
                            :src="comment.author_avatar"
                            size="sm"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <p
                                    class="truncate font-medium text-surface-900 dark:text-surface-100"
                                >
                                    {{ comment.author_name }}
                                </p>
                                <time
                                    class="text-xs whitespace-nowrap text-surface-500 dark:text-surface-400"
                                >
                                    {{ formatDateShort(comment.created_at) }}
                                </time>
                                <span
                                    v-if="
                                        comment.updated_at !==
                                        comment.created_at
                                    "
                                    class="text-xs text-surface-600 dark:text-surface-300"
                                >
                                    (diedit)
                                </span>
                            </div>

                            <template v-if="editingCommentId === comment.id">
                                <Input
                                    v-model="editingContent"
                                    type="textarea"
                                    rows="3"
                                    :loading="savingEdit"
                                />
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        :disabled="savingEdit"
                                        @click="cancelEditComment"
                                    >
                                        Batal
                                    </Button>
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        :loading="savingEdit"
                                        @click="saveEditComment"
                                    >
                                        Simpan
                                    </Button>
                                </div>
                            </template>

                            <template v-else>
                                <p
                                    class="mt-1 whitespace-pre-wrap text-surface-700 dark:text-surface-300"
                                >
                                    {{ comment.content }}
                                </p>
                                <div
                                    v-if="
                                        comment.can_update || comment.can_delete
                                    "
                                    class="mt-2 flex gap-2"
                                >
                                    <Button
                                        v-if="comment.can_update"
                                        variant="ghost"
                                        size="sm"
                                        @click="startEditComment(comment)"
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
                                        class="text-accent-700 dark:text-accent-300"
                                        @click="confirmDeleteComment(comment)"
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
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Comment Modal -->
    <Modal
        :open="commentDeleteModalOpen"
        title="Hapus Komentar"
        @close="
            commentDeleteModalOpen = false;
            commentToDelete = null;
        "
    >
        <p class="text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus komentar ini?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Komentar akan dihapus permanen dan tidak dapat dipulihkan.
        </p>

        <template #footer>
            <Button
                variant="secondary"
                @click="
                    commentDeleteModalOpen = false;
                    commentToDelete = null;
                "
            >
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="deletingComment"
                @click="executeDeleteComment"
            >
                Hapus
            </Button>
        </template>
    </Modal>

    <!-- Add Developer Modal -->
    <Modal
        :open="addMemberModalOpen"
        title="Tambah Anggota Proyek"
        :close-on-backdrop="false"
        @close="addMemberModalOpen = false"
    >
        <div class="space-y-4">
            <Select
                v-model="newMemberForm.user_id"
                :options="[
                    { value: '', label: 'Pilih Pengguna' },
                    ...availableUsers.map((user) => ({
                        value: String(user.id),
                        label: `${user.name} (${user.email})`,
                    })),
                ]"
                label="Pengguna *"
                required
                :error="newMemberErrorBag.user_id?.[0]"
                :loading="loadingAvailableUsers"
                @change="onUserSelected"
            >
                <template #loading>
                    <option value="" disabled>Memuat pengguna...</option>
                </template>
            </Select>

            <Select
                v-model="newMemberForm.project_role"
                :options="projectRoleOptions"
                label="Peran Proyek *"
                required
                :error="newMemberErrorBag.project_role?.[0]"
                @change="
                    () => {
                        if (newMemberErrorBag.project_role)
                            delete newMemberErrorBag.project_role;
                    }
                "
            />
            <Select
                v-if="newMemberForm.project_role === 'developer'"
                v-model="newMemberForm.specialization"
                :options="specializationOptions"
                label="Spesialisasi"
                :error="newMemberErrorBag.specialization?.[0]"
            />
        </div>

        <template #footer>
            <Button variant="secondary" @click="addMemberModalOpen = false">
                Batal
            </Button>
            <Button
                variant="primary"
                @click="executeAddMember"
                :loading="addingMember"
            >
                Tambah Anggota
            </Button>
        </template>
    </Modal>

    <!-- Delete Project Modal -->
    <Modal
        :open="deleteModalOpen"
        title="Hapus Proyek"
        @close="deleteModalOpen = false"
    >
        <p class="text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus proyek
            <strong class="text-surface-900 dark:text-surface-100">{{
                project.name
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Tindakan ini tidak dapat dibatalkan. Semua data anggota proyek juga
            akan dihapus.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                @click="executeDeleteProject"
                :loading="deleteLoading"
            >
                Hapus Proyek
            </Button>
        </template>
    </Modal>

    <!-- Upload File Modal -->
    <Modal
        :open="uploadModalOpen"
        title="Unggah Berkas"
        @close="closeUploadModal"
    >
        <div class="space-y-4" @dragover.prevent @drop.prevent>
            <p class="text-sm text-surface-600 dark:text-surface-300">
                Format yang diterima: gambar (JPG, PNG, GIF, WEBP), PDF, dokumen
                Office (DOC, DOCX, XLS, XLSX, PPT, PPTX), teks (TXT, CSV), dan
                ZIP. Maksimal 25 MB per berkas.
            </p>

            <label
                class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-6 text-sm font-medium text-surface-600 transition dark:text-surface-400"
                :class="
                    isDragging
                        ? 'border-primary-500 bg-primary-50/40 dark:border-primary-400 dark:bg-primary-950/30'
                        : 'border-surface-300 bg-surface-50/40 hover:border-primary-500 hover:bg-surface-50 dark:border-surface-700 dark:bg-surface-950/20'
                "
                @dragenter.prevent="isDragging = true"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleFileDrop"
            >
                <component
                    :is="getIcon('Plus')"
                    class="pointer-events-none h-5 w-5 text-surface-400"
                />
                <span class="pointer-events-none text-center">
                    {{
                        selectedFile
                            ? selectedFile.name
                            : 'Pilih berkas untuk diunggah'
                    }}
                </span>
                <input
                    type="file"
                    class="hidden"
                    accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
                    @change="handleFileChange"
                />
            </label>

            <p
                v-if="selectedFile"
                class="text-xs text-surface-500 dark:text-surface-400"
            >
                Ukuran: {{ formatFileSize(selectedFile.size) }}
            </p>

            <p
                v-if="uploadError"
                class="text-accent-700 dark:text-accent-300 text-sm"
            >
                {{ uploadError }}
            </p>
        </div>

        <template #footer>
            <Button variant="secondary" @click="closeUploadModal">
                Batal
            </Button>
            <Button
                variant="primary"
                :loading="uploading"
                :disabled="!selectedFile"
                @click="submitUpload"
            >
                Unggah
            </Button>
        </template>
    </Modal>

    <!-- Delete File Modal -->
    <Modal
        :open="fileToDelete !== null"
        title="Hapus Berkas"
        @close="fileToDelete = null"
    >
        <p class="text-surface-600 dark:text-surface-300">
            Hapus berkas
            <strong class="text-surface-900 dark:text-surface-100">{{
                fileToDelete?.original_name
            }}</strong>
            dari daftar proyek?
        </p>
        <p class="mt-2 text-sm text-surface-500 dark:text-surface-400">
            Berkas akan dihapus dari daftar proyek ini dan tidak lagi
            ditampilkan.
        </p>

        <template #footer>
            <Button variant="secondary" @click="fileToDelete = null">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="deletingFile"
                @click="executeDeleteFile"
            >
                Hapus Berkas
            </Button>
        </template>
    </Modal>
</template>
