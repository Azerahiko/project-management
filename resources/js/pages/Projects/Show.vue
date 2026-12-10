<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { router, usePage, Link } from '@inertiajs/vue3';
import projects from '@/routes/projects';
import tasks from '@/routes/tasks';
import penugasan from '@/routes/penugasan';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useProjects } from '@/composables/useProjects';
import { useToast } from '@/composables/useToast';
import { getIcon } from '@/components/sidebar/icons';
import Button from '@/components/ui/Button.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Modal from '@/components/ui/Modal.vue';
import Table from '@/components/ui/Table.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import DeadlineBadge from '@/components/tasks/DeadlineBadge.vue';
import {
    Archive,
    Calendar,
    Check,
    CheckSquare,
    Clock,
    Download,
    FileText,
    FolderKanban,
    MessageSquare,
    Pencil,
    Plus,
    Send,
    Trash2,
    Upload,
    UserMinus,
    UserPlus,
    Users,
    X,
} from '@lucide/vue';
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
const projectId = props.project.id;

type ProjectTab = 'overview' | 'members' | 'files' | 'comments';
const activeTab = ref<ProjectTab>('overview');

const canViewTasks = computed(() => {
    const userPerms = (page.props.auth?.user as any)?.permissions || [];
    return userPerms.includes('tasks.view');
});

const canCreateTask = computed(() => {
    const userPerms = (page.props.auth?.user as any)?.permissions || [];
    return userPerms.includes('tasks.create');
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

function resolveAvatar(
    person?: { avatar_url?: string | null; avatar?: string | null } | null,
): string | null {
    return person?.avatar_url ?? person?.avatar ?? null;
}

function canOpenTask(task: {
    assignee_id?: number | null;
    assignee?: { id: number } | null;
    status?: string;
}): boolean {
    if (!canViewTasks.value) return false;
    if (isAdminOrPm.value) return true;
    const assigneeId = task.assignee_id ?? task.assignee?.id;
    if (assigneeId !== currentUserId.value) return false;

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

const projectStatusForBadge = computed(() => {
    if (props.project.status === 'completed') return 'done';
    if (props.project.status === 'archived') return 'done';
    return 'todo';
});

const isProjectOverdue = computed(() =>
    Boolean(
        project.value.end_date &&
        new Date(project.value.end_date) < new Date() &&
        project.value.status !== 'completed',
    ),
);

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
    { key: 'user', label: 'Anggota', class: 'min-w-[200px]' },
    { key: 'role', label: 'Peran', class: 'min-w-[220px]' },
    { key: 'joined_at', label: 'Bergabung', class: 'whitespace-nowrap' },
    { key: 'actions', label: 'Aksi', class: 'w-[120px]' },
];

const taskColumns = [
    { key: 'title', label: 'Tugas', class: 'min-w-[200px]' },
    { key: 'status', label: 'Status', class: 'whitespace-nowrap' },
    { key: 'assignee', label: 'Assignee', class: 'min-w-[150px]' },
    { key: 'due_date', label: 'Tenggat', class: 'whitespace-nowrap' },
];

const fileColumns = [
    { key: 'name', label: 'Berkas', class: 'min-w-[220px]' },
    { key: 'size', label: 'Ukuran', class: 'whitespace-nowrap' },
    { key: 'uploader', label: 'Pengunggah', class: 'min-w-[140px]' },
    { key: 'created_at', label: 'Diunggah', class: 'whitespace-nowrap' },
    { key: 'actions', label: 'Aksi', class: 'w-[96px]' },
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
    member: ProjectMember;
    project_role: string;
    specialization: string | undefined;
} | null>(null);
const savingMemberRole = ref(false);

const memberToRemove = ref<ProjectMember | null>(null);
const removingMember = ref(false);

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

function fileExtension(name: string): string {
    const extension = name.split('.').pop();
    return extension && extension !== name ? extension.toUpperCase() : 'FILE';
}

onMounted(() => {
    void loadFiles();
    void loadComments();
});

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
    newMemberForm.project_role = 'developer';
    newMemberForm.specialization = 'fullstack';
    newMemberErrors.value = {};
    addMemberModalOpen.value = true;
    void loadAvailableUsers();
}

function onUserSelected(): void {
    if (newMemberErrorBag.value.user_id) {
        delete newMemberErrors.value.user_id;
    }
    const found = availableUsers.value.find(
        (u) => u.id === Number(newMemberForm.user_id),
    );
    if (found) {
        const userRoles = found.roles ?? [];
        if (userRoles.includes('reviewer')) {
            newMemberForm.project_role = 'reviewer';
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('client')) {
            newMemberForm.project_role = 'client';
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('project_manager')) {
            newMemberForm.project_role = 'manager';
            newMemberForm.specialization = undefined;
        } else if (userRoles.includes('developer')) {
            newMemberForm.project_role = 'developer';
            newMemberForm.specialization = 'fullstack';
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
            newMemberForm.project_role === 'developer'
                ? newMemberForm.specialization
                : undefined,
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

function startEditMemberRole(member: ProjectMember): void {
    if (member.is_owner) return;
    const role = member.project_role ?? member.role;
    editMemberRole.value = {
        member,
        project_role: role,
        specialization:
            role === 'developer'
                ? (member.specialization ?? 'fullstack')
                : undefined,
    };
}

function onInlineRoleChange(nextRole: string): void {
    if (!editMemberRole.value) return;
    editMemberRole.value.project_role = nextRole;
    editMemberRole.value.specialization =
        nextRole === 'developer'
            ? (editMemberRole.value.specialization ?? 'fullstack')
            : undefined;
}

async function saveMemberRole(): Promise<void> {
    if (!editMemberRole.value || savingMemberRole.value) return;

    const { member, project_role, specialization } = editMemberRole.value;
    savingMemberRole.value = true;

    try {
        await updateMember(
            projectId,
            member.user_id,
            project_role,
            project_role === 'developer' ? specialization : undefined,
        );
        success(
            'Peran diperbarui',
            `Peran ${member.user?.name ?? 'anggota'} telah diubah.`,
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

function confirmRemoveMember(member: ProjectMember): void {
    if (member.is_owner) {
        warning(
            'Tidak dapat dihapus',
            'Project Manager proyek tidak dapat dihapus dari anggota.',
        );
        return;
    }
    memberToRemove.value = member;
}

async function executeRemoveMember(): Promise<void> {
    if (!memberToRemove.value || removingMember.value) return;

    const target = memberToRemove.value;
    removingMember.value = true;

    try {
        await removeMember(projectId, target.user_id);
        success(
            'Anggota dihapus',
            `${target.user?.name ?? 'Anggota'} telah dihapus dari proyek.`,
        );
        memberToRemove.value = null;
        router.reload({ only: ['project'] });
    } catch (err: any) {
        if (err.response?.data?.message) {
            toastError('Gagal menghapus anggota', err.response.data.message);
        }
    } finally {
        removingMember.value = false;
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

function formatDateShort(dateString: string | null): string {
    if (!dateString) return '—';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function getProjectStatusBadgeClass(status: string | null | undefined): string {
    if (status === 'active') {
        return 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]';
    }
    if (status === 'completed') {
        return 'border-[#2A6A58]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]';
    }
    if (status === 'on_hold') {
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    }
    return 'border-surface-200/90 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300';
}

function getProjectStatusDotClass(status: string | null | undefined): string {
    if (status === 'active') return 'bg-[#47A389]';
    if (status === 'completed') return 'bg-[#2A6A58] dark:bg-[#58B499]';
    if (status === 'on_hold') return 'bg-[#FFC107]';
    return 'bg-surface-400 dark:bg-surface-500';
}

function getProjectPriorityBadgeClass(
    priority: string | null | undefined,
): string {
    if (priority === 'critical') {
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
</script>

<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <!-- Header with Dijital Code Illustration & Direct Visible Actions -->
        <PageHeader
            eyebrow="DETAIL PROYEK"
            :title="project.name"
            :description="project.description || 'Tidak ada deskripsi proyek.'"
            :icon="FolderKanban"
            tone="teal"
            banner="workspace"
            :back-href="projects.index.url()"
            back-label="Kembali ke Daftar Proyek"
        >
            <template #title-extra>
                <span
                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="getProjectStatusBadgeClass(project.status)"
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="getProjectStatusDotClass(project.status)"
                    />
                    <span>{{ project.status_label }}</span>
                </span>
                <span
                    class="inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold"
                    :class="getProjectPriorityBadgeClass(project.priority)"
                >
                    Prioritas: {{ project.priority_label }}
                </span>
            </template>

            <template
                v-if="
                    project.can_update ||
                    project.can_manage_members ||
                    canManageTrashedTasks ||
                    project.can_delete
                "
                #actions
            >
                <Link
                    v-if="project.can_update"
                    :href="projects.edit.url({ project: projectId })"
                    class="btn btn-secondary btn-sm"
                >
                    <Pencil class="h-3.5 w-3.5" />
                    Edit Proyek
                </Link>

                <Button
                    v-if="project.can_manage_members"
                    variant="secondary"
                    size="sm"
                    @click="openAddMemberModal"
                >
                    <UserPlus class="h-3.5 w-3.5" />
                    Tambah Anggota
                </Button>

                <Link
                    v-if="canManageTrashedTasks"
                    :href="tasks.trashed.url({ project: projectId })"
                    class="btn btn-secondary btn-sm"
                >
                    <Archive class="h-3.5 w-3.5" />
                    Tugas Dihapus
                </Link>

                <Button
                    v-if="project.can_delete"
                    variant="ghost"
                    size="sm"
                    class="!border !border-rose-200/90 !text-rose-600 hover:!border-rose-300 hover:!bg-rose-50 hover:!text-rose-700 dark:!border-rose-500/30 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                    @click="confirmDeleteProject"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    Hapus Proyek
                </Button>
            </template>
        </PageHeader>

        <!-- Unified Progress & Key Info Strip -->
        <section
            class="overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <!-- Top: Progress Rail & Timestamps -->
            <div
                class="border-b border-surface-100 p-5 dark:border-surface-800/90"
            >
                <div
                    class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span
                            class="text-xs font-semibold text-surface-700 tabular-nums dark:text-surface-200"
                        >
                            {{
                                canViewTasks
                                    ? `${project.completed_tasks_count ?? 0}/${project.tasks_count ?? 0} Tugas Selesai`
                                    : 'Progres Penyelesaian Proyek'
                            }}
                        </span>
                        <span
                            class="hidden text-surface-300 sm:inline dark:text-surface-700"
                            aria-hidden="true"
                            >·</span
                        >
                        <span
                            class="text-[11px] text-surface-500 tabular-nums dark:text-surface-400"
                        >
                            Dibuat {{ formatDateShort(project.created_at) }} ·
                            Diperbarui {{ formatDateShort(project.updated_at) }}
                        </span>
                    </div>
                    <span
                        class="font-mono text-sm font-bold text-[#1D5E4C] tabular-nums dark:text-[#7AD4BA]"
                    >
                        {{ project.progress_percent ?? 0 }}%
                    </span>
                </div>

                <div
                    class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                >
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-[#35836C] to-[#47A389] transition-all duration-300 dark:from-[#47A389] dark:to-[#7AD4BA]"
                        :style="{ width: `${project.progress_percent ?? 0}%` }"
                    />
                </div>
            </div>

            <!-- Bottom: Aligned 4-Metric Strip -->
            <div
                class="grid grid-cols-1 divide-y divide-surface-100 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x dark:divide-surface-800/90"
            >
                <!-- Project Manager -->
                <div
                    class="p-4 sm:border-r sm:border-b sm:border-surface-100 lg:border-r-0 lg:border-b-0 dark:sm:border-surface-800/90"
                >
                    <p
                        class="text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                    >
                        Project Manager
                    </p>
                    <div
                        v-if="project.owner"
                        class="mt-2 flex items-center gap-2.5"
                    >
                        <Avatar
                            :initials="project.owner.initials"
                            :src="resolveAvatar(project.owner)"
                            :alt="project.owner.name"
                            size="sm"
                        />
                        <div class="min-w-0">
                            <p
                                class="truncate text-sm font-semibold text-surface-950 dark:text-surface-50"
                            >
                                {{ project.owner.name }}
                            </p>
                            <p
                                class="truncate text-xs text-surface-500 dark:text-surface-400"
                            >
                                {{ project.owner.email }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-else
                        class="mt-2 text-sm text-surface-500 dark:text-surface-400"
                    >
                        —
                    </p>
                </div>

                <!-- Tanggal Mulai -->
                <div
                    class="p-4 sm:border-b sm:border-surface-100 lg:border-b-0 dark:sm:border-surface-800/90"
                >
                    <p
                        class="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                    >
                        <Calendar class="h-3.5 w-3.5" />
                        Tanggal Mulai
                    </p>
                    <p
                        class="mt-2.5 text-sm font-semibold text-surface-950 tabular-nums dark:text-surface-50"
                    >
                        {{ formatDate(project.start_date) }}
                    </p>
                </div>

                <!-- Deadline -->
                <div
                    class="p-4 sm:border-r sm:border-surface-100 lg:border-r-0 dark:sm:border-surface-800/90"
                >
                    <p
                        class="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                    >
                        <Clock class="h-3.5 w-3.5" />
                        Deadline
                    </p>
                    <div class="mt-2">
                        <DeadlineBadge
                            :due-date="project.end_date"
                            :status="projectStatusForBadge"
                            :is-overdue="isProjectOverdue"
                            size="md"
                        />
                    </div>
                </div>

                <!-- Total Anggota -->
                <button
                    type="button"
                    class="flex flex-col items-start p-4 text-left transition hover:bg-surface-50/70 dark:hover:bg-surface-800/35"
                    @click="activeTab = 'members'"
                >
                    <p
                        class="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-wider text-surface-500 uppercase dark:text-surface-400"
                    >
                        <Users class="h-3.5 w-3.5" />
                        Total Anggota
                    </p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span
                            class="font-mono text-2xl font-bold text-surface-950 tabular-nums dark:text-surface-50"
                        >
                            {{
                                project.members_count ??
                                project.members?.length ??
                                0
                            }}
                        </span>
                        <span
                            class="text-xs font-medium text-[#2A6A58] dark:text-[#7AD4BA]"
                        >
                            Lihat tim →
                        </span>
                    </div>
                </button>
            </div>
        </section>

        <!-- Structured Section Tabs -->
        <div
            class="no-scrollbar flex items-center gap-1 overflow-x-auto rounded-xl border border-surface-200/90 bg-white p-1 shadow-2xs dark:border-surface-800 dark:bg-[#11161C]"
            role="tablist"
            aria-label="Bagian detail proyek"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'overview'"
                class="inline-flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm"
                :class="
                    activeTab === 'overview'
                        ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                        : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                "
                @click="activeTab = 'overview'"
            >
                <CheckSquare class="h-4 w-4 shrink-0" />
                <span>Ringkasan & Tugas</span>
                <span
                    v-if="canViewTasks"
                    class="rounded-md bg-surface-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ project.tasks?.length ?? 0 }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'members'"
                class="inline-flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm"
                :class="
                    activeTab === 'members'
                        ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                        : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                "
                @click="activeTab = 'members'"
            >
                <Users class="h-4 w-4 shrink-0" />
                <span>Anggota</span>
                <span
                    class="rounded-md bg-surface-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ project.members?.length ?? 0 }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'files'"
                class="inline-flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm"
                :class="
                    activeTab === 'files'
                        ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                        : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                "
                @click="activeTab = 'files'"
            >
                <FileText class="h-4 w-4 shrink-0" />
                <span>Berkas</span>
                <span
                    v-if="!filesLoading && !filesError"
                    class="rounded-md bg-surface-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ files.length }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'comments'"
                class="inline-flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm"
                :class="
                    activeTab === 'comments'
                        ? 'bg-[#F2FAF7] text-[#1D5E4C] ring-1 ring-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA] dark:ring-[#47A389]/35'
                        : 'text-surface-600 hover:bg-surface-50 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800/60 dark:hover:text-surface-200'
                "
                @click="activeTab = 'comments'"
            >
                <MessageSquare class="h-4 w-4 shrink-0" />
                <span>Komentar</span>
                <span
                    class="rounded-md bg-surface-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-surface-600 tabular-nums dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ comments.length }}
                </span>
            </button>
        </div>

        <!-- TAB 1: RINGKASAN & TUGAS -->
        <div v-show="activeTab === 'overview'" class="space-y-6">
            <!-- Tugas Aktif & Antrean -->
            <section
                class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div class="mb-4 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Tugas Aktif & Antrean Proyek
                        </h2>
                        <span
                            v-if="
                                project.active_tasks &&
                                project.active_tasks.length > 0
                            "
                            class="inline-flex items-center rounded-md border border-[#47A389]/35 bg-[#F2FAF7] px-2 py-0.5 font-mono text-xs font-semibold text-[#1D5E4C] tabular-nums dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            {{ project.active_tasks.length }}
                        </span>
                    </div>
                </div>

                <div
                    v-if="
                        project.active_tasks && project.active_tasks.length > 0
                    "
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <div
                        v-for="task in project.active_tasks"
                        :key="task.id"
                        class="flex items-center justify-between gap-3 rounded-xl border border-surface-200/80 bg-surface-50/70 p-3.5 transition-colors hover:border-[#47A389]/45 dark:border-surface-800 dark:bg-[#0D1117] dark:hover:border-[#47A389]/40"
                    >
                        <div class="min-w-0 flex-1">
                            <span
                                class="mb-1.5 inline-flex shrink-0 items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                :class="getTaskStatusBadgeClass(task.status)"
                            >
                                {{ task.status_label }}
                            </span>
                            <component
                                :is="canOpenTask(task) ? Link : 'span'"
                                :href="
                                    canOpenTask(task)
                                        ? tasks.show.url({ task: task.id })
                                        : undefined
                                "
                                class="block truncate text-sm font-semibold text-surface-900 dark:text-surface-100"
                                :class="
                                    canOpenTask(task)
                                        ? 'transition-colors hover:text-[#2A6A58] hover:underline dark:hover:text-[#7AD4BA]'
                                        : ''
                                "
                            >
                                {{ task.title }}
                            </component>
                        </div>

                        <div
                            v-if="task.assignee"
                            class="flex shrink-0 items-center gap-2"
                            :title="task.assignee.name"
                        >
                            <Avatar
                                :initials="task.assignee.initials"
                                :src="resolveAvatar(task.assignee)"
                                :alt="task.assignee.name"
                                size="sm"
                            />
                            <span
                                class="hidden max-w-[92px] truncate text-xs font-medium text-surface-600 sm:inline dark:text-surface-300"
                            >
                                {{ task.assignee.name }}
                            </span>
                        </div>
                        <span v-else class="text-xs text-surface-400">—</span>
                    </div>
                </div>

                <div
                    v-else
                    class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 py-7 text-center text-xs text-surface-500 dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-400"
                >
                    Tidak ada tugas yang sedang dikerjakan saat ini.
                </div>
            </section>

            <!-- Daftar Tugas Proyek -->
            <section
                v-if="canViewTasks"
                class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-center gap-2.5">
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Daftar Tugas Proyek
                        </h2>
                        <span
                            class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-xs font-semibold text-surface-700 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                        >
                            {{ project.tasks?.length ?? 0 }}
                        </span>
                    </div>

                    <Link
                        v-if="canCreateTask"
                        :href="`${penugasan.create.url()}?project_id=${projectId}`"
                        class="btn btn-primary btn-sm self-start sm:self-auto"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Tambah Tugas
                    </Link>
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
                            class="font-semibold text-surface-900 transition-colors dark:text-surface-100"
                            :class="
                                canOpenTask(row)
                                    ? 'hover:text-[#2A6A58] hover:underline dark:hover:text-[#7AD4BA]'
                                    : ''
                            "
                        >
                            {{ row.title }}
                        </component>
                    </template>

                    <template #status="{ row }">
                        <span
                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                            :class="getTaskStatusBadgeClass(row.status)"
                        >
                            {{ row.status_label }}
                        </span>
                    </template>

                    <template #assignee="{ row }">
                        <div
                            v-if="row.assignee"
                            class="flex items-center gap-2"
                        >
                            <Avatar
                                :initials="row.assignee.initials"
                                :src="resolveAvatar(row.assignee)"
                                :alt="row.assignee.name"
                                size="sm"
                            />
                            <span
                                class="text-sm text-surface-700 dark:text-surface-300"
                            >
                                {{ row.assignee.name }}
                            </span>
                        </div>
                        <span v-else class="text-sm text-surface-400">—</span>
                    </template>

                    <template #due_date="{ row }">
                        <p
                            class="text-sm text-surface-600 tabular-nums dark:text-surface-400"
                        >
                            {{ formatDateShort(row.due_date) }}
                        </p>
                    </template>
                </Table>

                <div
                    v-else
                    class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 py-10 text-center text-sm text-surface-500 dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-400"
                >
                    <CheckSquare
                        class="mx-auto mb-2.5 h-9 w-9 text-surface-300 dark:text-surface-600"
                    />
                    <p>Belum ada tugas pada proyek ini.</p>
                </div>
            </section>
        </div>

        <!-- TAB 2: ANGGOTA PROYEK -->
        <section
            v-show="activeTab === 'members'"
            class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div
                class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <h2
                        class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                    >
                        Anggota Proyek
                    </h2>
                    <span
                        class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-xs font-semibold text-surface-700 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        {{ project.members?.length ?? 0 }}
                    </span>
                </div>
                <Button
                    v-if="project.can_manage_members"
                    size="sm"
                    class="self-start sm:self-auto"
                    @click="openAddMemberModal"
                >
                    <UserPlus class="h-4 w-4" />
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
                            :src="resolveAvatar(row.user)"
                            :alt="row.user?.name ?? ''"
                            size="md"
                        />
                        <div class="min-w-0">
                            <p
                                class="truncate font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ row.user?.name }}
                            </p>
                            <p
                                class="truncate text-xs text-surface-500 dark:text-surface-400"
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
                            editMemberRole.member.id === row.id
                        "
                        class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end"
                    >
                        <Select
                            :model-value="editMemberRole.project_role"
                            :options="projectRoleOptions"
                            label="Peran Proyek"
                            class="w-full sm:w-40"
                            @update:model-value="
                                (val) => onInlineRoleChange(String(val))
                            "
                        />
                        <Select
                            v-if="editMemberRole.project_role === 'developer'"
                            v-model="editMemberRole.specialization"
                            :options="specializationOptions"
                            label="Spesialisasi"
                            class="w-full sm:w-40"
                        />
                        <div class="flex items-center gap-1.5 pb-0.5">
                            <Button
                                size="sm"
                                variant="primary"
                                :loading="savingMemberRole"
                                @click="saveMemberRole"
                            >
                                <Check class="h-3.5 w-3.5" />
                                Simpan
                            </Button>
                            <Button
                                size="sm"
                                variant="secondary"
                                :disabled="savingMemberRole"
                                @click="cancelEditMemberRole"
                            >
                                <X class="h-3.5 w-3.5" />
                                Batal
                            </Button>
                        </div>
                    </div>

                    <div v-else class="flex flex-wrap items-center gap-1.5">
                        <span
                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold"
                            :class="
                                row.project_role === 'manager'
                                    ? 'border-[#47A389]/35 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]'
                                    : 'border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                            "
                        >
                            {{ row.project_role_label ?? row.role_label }}
                        </span>
                        <span
                            v-if="
                                row.project_role === 'developer' &&
                                row.specialization
                            "
                            class="inline-flex items-center rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-2 py-0.5 text-xs font-semibold text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]"
                        >
                            {{ row.specialization_label }}
                        </span>
                        <button
                            v-if="project.can_manage_members && !row.is_owner"
                            type="button"
                            class="btn btn-ghost btn-icon rounded-lg text-surface-500 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                            title="Ubah Peran"
                            aria-label="Ubah peran anggota"
                            @click="startEditMemberRole(row)"
                        >
                            <Pencil class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </template>

                <template #joined_at="{ row }">
                    <p
                        class="text-sm text-surface-600 tabular-nums dark:text-surface-400"
                    >
                        {{ formatDateShort(row.joined_at) }}
                    </p>
                </template>

                <template #actions="{ row }">
                    <button
                        v-if="project.can_manage_members && !row.is_owner"
                        type="button"
                        class="btn btn-ghost btn-icon rounded-lg !text-rose-600 hover:!bg-rose-50 hover:!text-rose-700 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                        title="Hapus Anggota"
                        aria-label="Hapus anggota proyek"
                        @click="confirmRemoveMember(row)"
                    >
                        <UserMinus class="h-4 w-4" />
                    </button>
                    <span
                        v-else-if="row.is_owner"
                        class="inline-flex items-center rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-2 py-0.5 text-xs font-semibold text-[#1D5E4C] dark:border-[#47A389]/25 dark:bg-[#47A389]/12 dark:text-[#7AD4BA]"
                    >
                        Pemilik
                    </span>
                </template>
            </Table>

            <div
                v-else
                class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 py-10 text-center text-sm text-surface-500 dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-400"
            >
                <Users
                    class="mx-auto mb-2.5 h-9 w-9 text-surface-300 dark:text-surface-600"
                />
                <p>Belum ada anggota proyek.</p>
                <Button
                    v-if="project.can_manage_members"
                    size="sm"
                    class="mt-3"
                    @click="openAddMemberModal"
                >
                    <UserPlus class="h-4 w-4" />
                    Tambah Anggota Pertama
                </Button>
            </div>
        </section>

        <!-- TAB 3: BERKAS PROYEK -->
        <section
            v-show="activeTab === 'files'"
            class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div
                class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <h2
                        class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                    >
                        Berkas Proyek
                    </h2>
                    <span
                        v-if="!filesLoading && !filesError"
                        class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-xs font-semibold text-surface-700 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                    >
                        {{ files.length }}
                    </span>
                </div>
                <Button
                    v-if="project.can_upload_files"
                    size="sm"
                    class="self-start sm:self-auto"
                    @click="openUploadModal"
                >
                    <Upload class="h-4 w-4" />
                    Unggah Berkas
                </Button>
            </div>

            <div v-if="filesLoading" class="space-y-2.5 py-2">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-14 animate-pulse rounded-lg bg-surface-100 dark:bg-surface-800"
                />
            </div>

            <div
                v-else-if="filesError"
                class="rounded-xl border border-rose-200 bg-rose-50/90 py-6 text-center text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
            >
                <p class="font-semibold">Gagal memuat daftar berkas.</p>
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
                class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 py-10 text-center text-sm text-surface-500 dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-400"
            >
                <FileText
                    class="mx-auto mb-2.5 h-9 w-9 text-surface-300 dark:text-surface-600"
                />
                <p>Belum ada berkas pada proyek ini.</p>
                <Button
                    v-if="project.can_upload_files"
                    size="sm"
                    class="mt-3"
                    @click="openUploadModal"
                >
                    <Upload class="h-4 w-4" />
                    Unggah Berkas Pertama
                </Button>
            </div>

            <Table v-else :columns="fileColumns" :data="files" row-key="id">
                <template #name="{ row }">
                    <div class="flex items-center gap-3">
                        <span
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-[#35836C] dark:border-surface-700 dark:bg-[#0D1117] dark:text-[#7AD4BA]"
                        >
                            <FileText class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="truncate font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ row.original_name }}
                            </p>
                            <p
                                class="font-mono text-[11px] text-surface-500 dark:text-surface-400"
                            >
                                {{ fileExtension(row.original_name) }} ·
                                {{ row.mime_type }}
                            </p>
                        </div>
                    </div>
                </template>

                <template #size="{ row }">
                    <p
                        class="font-mono text-xs text-surface-600 tabular-nums dark:text-surface-400"
                    >
                        {{ formatFileSize(row.size) }}
                    </p>
                </template>

                <template #uploader="{ row }">
                    <p class="text-sm text-surface-600 dark:text-surface-400">
                        {{ row.uploader?.name ?? '—' }}
                    </p>
                </template>

                <template #created_at="{ row }">
                    <p
                        class="text-sm text-surface-600 tabular-nums dark:text-surface-400"
                    >
                        {{ formatDateShort(row.created_at) }}
                    </p>
                </template>

                <template #actions="{ row }">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="btn btn-ghost btn-icon rounded-lg text-surface-500 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-400 dark:hover:bg-surface-800 dark:hover:text-surface-100"
                            title="Unduh berkas"
                            aria-label="Unduh berkas"
                            :disabled="downloadingFileId !== null"
                            @click="downloadFile(row)"
                        >
                            <Download class="h-4 w-4" />
                        </button>
                        <button
                            v-if="project.can_update"
                            type="button"
                            class="btn btn-ghost btn-icon rounded-lg !text-rose-600 hover:!bg-rose-50 hover:!text-rose-700 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                            title="Hapus berkas"
                            aria-label="Hapus berkas"
                            @click="confirmDeleteFile(row)"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </div>
                </template>
            </Table>
        </section>

        <!-- TAB 4: KOMENTAR PROYEK -->
        <section
            v-show="activeTab === 'comments'"
            class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div class="mb-4 flex items-center justify-between gap-2">
                <h2
                    class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                >
                    Komentar Proyek
                </h2>
                <span
                    class="inline-flex items-center rounded-md border border-surface-200/90 bg-surface-50 px-2.5 py-0.5 font-mono text-xs font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                >
                    {{ comments.length }} komentar
                </span>
            </div>

            <form class="mb-6" @submit.prevent="submitComment">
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
                            placeholder="Tulis catatan atau diskusi untuk seluruh anggota proyek..."
                            :loading="submittingComment"
                        />
                        <div class="flex justify-end">
                            <Button
                                type="submit"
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

            <div
                v-if="commentsError"
                class="mb-4 rounded-xl border border-rose-200 bg-rose-50/90 p-3.5 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                role="alert"
            >
                {{ commentsError }}
            </div>

            <div v-if="commentsLoading" class="space-y-3">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-16 animate-pulse rounded-xl bg-surface-100 dark:bg-surface-800"
                />
            </div>

            <div
                v-else-if="comments.length === 0"
                class="rounded-xl border border-dashed border-surface-200/90 bg-surface-50/50 py-10 text-center text-sm text-surface-500 dark:border-surface-800 dark:bg-[#0D1117]/60 dark:text-surface-400"
            >
                <MessageSquare
                    class="mx-auto mb-2.5 h-9 w-9 text-surface-300 dark:text-surface-600"
                />
                <p>Belum ada komentar pada proyek ini.</p>
            </div>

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
                            :initials="comment.author_initials"
                            :src="comment.author_avatar"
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
                                    {{ comment.author_name }}
                                </p>
                                <time
                                    class="text-xs whitespace-nowrap text-surface-500 tabular-nums dark:text-surface-400"
                                >
                                    {{ formatDateShort(comment.created_at) }}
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

                            <template v-if="editingCommentId === comment.id">
                                <div class="mt-2.5 space-y-2.5">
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
                                            :disabled="!editingContent.trim()"
                                            @click="saveEditComment"
                                        >
                                            Simpan
                                        </Button>
                                    </div>
                                </div>
                            </template>

                            <template v-else>
                                <p
                                    class="mt-1.5 text-sm leading-relaxed break-words whitespace-pre-wrap text-surface-700 dark:text-surface-300"
                                >
                                    {{ comment.content }}
                                </p>
                                <div
                                    v-if="
                                        comment.can_update || comment.can_delete
                                    "
                                    class="mt-2 flex flex-wrap gap-1"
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
                                        class="!text-rose-600 hover:!bg-rose-50 hover:!text-rose-700 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                                        @click="confirmDeleteComment(comment)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                        Hapus
                                    </Button>
                                </div>
                            </template>
                        </div>
                    </div>
                </article>
            </div>
        </section>
    </div>

    <!-- Remove Member Confirmation Modal -->
    <Modal
        :open="memberToRemove !== null"
        title="Hapus Anggota Proyek"
        @close="memberToRemove = null"
    >
        <p class="text-sm text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin mengeluarkan
            <strong class="text-surface-900 dark:text-surface-100">{{
                memberToRemove?.user?.name
            }}</strong>
            dari proyek ini?
        </p>
        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
            Anggota tersebut tidak akan lagi memiliki akses langsung ke proyek
            ini.
        </p>

        <template #footer>
            <Button variant="secondary" @click="memberToRemove = null">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="removingMember"
                @click="executeRemoveMember"
            >
                Keluarkan Anggota
            </Button>
        </template>
    </Modal>

    <!-- Delete Comment Modal -->
    <Modal
        :open="commentDeleteModalOpen"
        title="Hapus Komentar"
        @close="
            commentDeleteModalOpen = false;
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
                Hapus Komentar
            </Button>
        </template>
    </Modal>

    <!-- Add Member Modal -->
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
                            delete newMemberErrors.project_role;
                        newMemberForm.specialization =
                            newMemberForm.project_role === 'developer'
                                ? (newMemberForm.specialization ?? 'fullstack')
                                : undefined;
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
                :loading="addingMember"
                :disabled="!newMemberForm.user_id"
                @click="executeAddMember"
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
        <p class="text-sm text-surface-600 dark:text-surface-300">
            Apakah Anda yakin ingin menghapus proyek
            <strong class="text-surface-900 dark:text-surface-100">{{
                project.name
            }}</strong>
            ?
        </p>
        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
            Proyek yang dihapus akan dipindahkan ke daftar Proyek yang Dihapus
            dan dapat dipulihkan kembali oleh admin atau manajer proyek.
        </p>

        <template #footer>
            <Button variant="secondary" @click="deleteModalOpen = false">
                Batal
            </Button>
            <Button
                variant="destructive"
                :loading="deleteLoading"
                @click="executeDeleteProject"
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
            <p
                class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Format yang diterima: gambar (JPG, PNG, GIF, WEBP), PDF, dokumen
                Office (DOC, DOCX, XLS, XLSX, PPT, PPTX), teks (TXT, CSV), dan
                ZIP. Maksimal 25 MB per berkas.
            </p>

            <label
                class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-6 text-sm font-medium text-surface-600 transition dark:text-surface-400"
                :class="
                    isDragging
                        ? 'border-[#47A389] bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#58B499] dark:bg-[#47A389]/12 dark:text-[#7AD4BA]'
                        : 'border-surface-300 bg-surface-50/60 hover:border-[#47A389] hover:bg-[#F2FAF7]/50 dark:border-surface-700 dark:bg-[#0D1117] dark:hover:border-[#47A389]'
                "
                @dragenter.prevent="isDragging = true"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleFileDrop"
            >
                <span
                    class="pointer-events-none grid h-10 w-10 place-items-center rounded-lg border border-surface-200/90 bg-white text-[#35836C] shadow-2xs dark:border-surface-700 dark:bg-[#11161C] dark:text-[#7AD4BA]"
                >
                    <Upload class="h-5 w-5" />
                </span>
                <span class="pointer-events-none text-center break-all">
                    {{
                        selectedFile
                            ? selectedFile.name
                            : 'Klik atau seret berkas ke sini'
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
                class="font-mono text-xs text-surface-500 tabular-nums dark:text-surface-400"
            >
                Ukuran: {{ formatFileSize(selectedFile.size) }}
            </p>

            <p
                v-if="uploadError"
                class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                role="alert"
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
                Unggah Berkas
            </Button>
        </template>
    </Modal>

    <!-- Delete File Modal -->
    <Modal
        :open="fileToDelete !== null"
        title="Hapus Berkas"
        @close="fileToDelete = null"
    >
        <p class="text-sm text-surface-600 dark:text-surface-300">
            Hapus berkas
            <strong class="break-all text-surface-900 dark:text-surface-100">{{
                fileToDelete?.original_name
            }}</strong>
            dari daftar proyek?
        </p>
        <p class="mt-2 text-xs text-surface-500 dark:text-surface-400">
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
