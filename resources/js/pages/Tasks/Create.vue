<script setup lang="ts">
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import penugasan from '@/routes/penugasan';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import { useTasks } from '@/composables/useTasks';
import { useToast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import {
    Calendar,
    FileText,
    Info,
    PlusSquare,
    Save,
    Trash2,
    Upload,
    Users,
} from '@lucide/vue';
import type { TaskFilters } from '@/types';

defineOptions({
    layout: AppLayout,
});

const { success, error: toastError, warning } = useToast();
const { fetchAssignees } = useTasks({} as TaskFilters);

const priorityOptions = [
    { value: 'low', label: 'Rendah' },
    { value: 'medium', label: 'Sedang' },
    { value: 'high', label: 'Tinggi' },
    { value: 'urgent', label: 'Mendesak' },
];

const form = reactive({
    project_id: '' as string,
    title: '',
    description: '',
    priority: 'medium' as string,
    assignee_id: '' as string,
    start_date: '',
    due_date: '',
});

const errors = ref<Record<string, string[]>>({});
const processing = ref(false);
const projects = ref<Array<{ id: number; name: string }>>([]);
const assignees = ref<
    Array<{
        id: number;
        name: string;
        email: string;
        avatar: string | null;
        initials: string;
        label?: string;
    }>
>([]);
const loadingProjects = ref(false);
const loadingAssignees = ref(false);

const isDragging = ref(false);
const selectedFiles = ref<File[]>([]);
const fileErrors = ref<Record<number, string>>({});
const uploadingFiles = ref(false);
const uploadResults = ref<
    Record<number, { success: boolean; message: string }>
>({});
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

const selectedProjectName = computed(
    () =>
        projects.value.find((p) => String(p.id) === form.project_id)?.name ??
        'Belum dipilih',
);

const selectedAssigneeName = computed(() => {
    if (!form.assignee_id) return 'Belum dipilih';
    return (
        assignees.value.find((a) => String(a.id) === form.assignee_id)?.name ??
        '—'
    );
});

const selectedPriorityLabel = computed(
    () =>
        priorityOptions.find((p) => p.value === form.priority)?.label ??
        form.priority,
);

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function validateFile(file: File, index: number): boolean {
    if (file.size > MAX_FILE_SIZE) {
        fileErrors.value[index] = 'Ukuran berkas melebihi batas 25 MB.';
        return false;
    }
    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
    if (!ALLOWED_EXTENSIONS.includes(extension)) {
        fileErrors.value[index] = `Format .${extension} tidak didukung.`;
        return false;
    }
    delete fileErrors.value[index];
    return true;
}

function addFiles(incoming: FileList | null | undefined): void {
    const newFiles = Array.from(incoming ?? []);
    newFiles.forEach((file, i) => {
        const index = selectedFiles.value.length + i;
        validateFile(file, index);
    });
    selectedFiles.value.push(...newFiles);
}

function handleFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    addFiles(input.files);
    input.value = '';
}

function handleFileDrop(event: DragEvent): void {
    isDragging.value = false;
    addFiles(event.dataTransfer?.files);
}

function removeFile(index: number): void {
    selectedFiles.value.splice(index, 1);
    fileErrors.value = {};
    selectedFiles.value.forEach((file, i) => validateFile(file, i));
}

async function uploadFiles(projectId: number): Promise<void> {
    if (selectedFiles.value.length === 0) return;

    uploadingFiles.value = true;
    uploadResults.value = {};

    const validFiles = selectedFiles.value.filter((file, index) =>
        validateFile(file, index),
    );

    for (const file of validFiles) {
        const formData = new FormData();
        formData.append('file', file);

        try {
            const {
                data: { data: uploadData },
            } = await api.post<{ data: { original_name: string } }>(
                `/projects/${projectId}/files`,
                formData,
            );
            uploadResults.value[file.lastModified] = {
                success: true,
                message: `${uploadData.original_name} berhasil diunggah.`,
            };
        } catch (err: any) {
            uploadResults.value[file.lastModified] = {
                success: false,
                message:
                    err.response?.data?.errors?.file?.[0] ??
                    err.response?.data?.message ??
                    'Berkas gagal diunggah.',
            };
        }
    }

    uploadingFiles.value = false;
}

async function loadProjects(): Promise<void> {
    loadingProjects.value = true;
    try {
        const { data: response } = await api.get<{
            data: Array<{ id: number; name: string }>;
        }>('/projects', {
            params: {
                per_page: 100,
                sort_by: 'name',
                sort_direction: 'asc',
            },
        });
        projects.value = response.data;
    } catch {
        toastError('Gagal memuat daftar proyek', 'Silakan coba lagi.');
    } finally {
        loadingProjects.value = false;
    }
}

async function loadAssignees(): Promise<void> {
    if (!form.project_id) {
        assignees.value = [];
        return;
    }

    loadingAssignees.value = true;
    try {
        assignees.value = await fetchAssignees(Number(form.project_id));
    } catch {
        toastError('Gagal memuat daftar anggota', 'Silakan coba lagi.');
    } finally {
        loadingAssignees.value = false;
    }
}

function setErrors(err: Record<string, string[]>): void {
    errors.value = err;
}

function clearError(field: string): void {
    if (errors.value[field]) {
        delete errors.value[field];
    }
}

async function handleSubmit(): Promise<void> {
    processing.value = true;
    errors.value = {};

    try {
        const projectId = Number(form.project_id);

        const payload = {
            project_id: projectId,
            title: form.title,
            description: form.description || null,
            priority: form.priority,
            assignee_id: form.assignee_id ? Number(form.assignee_id) : null,
            start_date: form.start_date || null,
            due_date: form.due_date || null,
        };

        await api.post('/tasks', payload);
        success('Tugas dibuat', 'Tugas baru telah ditambahkan.');

        if (selectedFiles.value.length > 0) {
            await uploadFiles(projectId);

            const failedUploads = Object.values(uploadResults.value).filter(
                (r) => !r.success,
            );
            if (failedUploads.length > 0) {
                if (failedUploads.length === selectedFiles.value.length) {
                    toastError(
                        'Tugas dibuat, tapi semua berkas gagal diunggah',
                        failedUploads.map((f) => f.message).join(', '),
                    );
                } else {
                    warning(
                        'Tugas dibuat, tapi beberapa berkas gagal diunggah',
                        failedUploads.map((f) => f.message).join(', '),
                    );
                }
            }
        }

        router.visit(penugasan.index.url());
    } catch (err: any) {
        if (err.response?.data?.errors) {
            setErrors(err.response.data.errors);
        } else if (err.response?.data?.message) {
            errors.value = { form: [err.response.data.message] };
        }
    } finally {
        processing.value = false;
    }
}

onMounted(async () => {
    await loadProjects();
    const urlParams = new URLSearchParams(window.location.search);
    const initialProjectId = urlParams.get('project_id');
    if (initialProjectId) {
        form.project_id = initialProjectId;
    }
});

watch(
    () => form.project_id,
    () => {
        form.assignee_id = '';
        void loadAssignees();
    },
);
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader
            eyebrow="TUGAS BARU"
            title="Tambah Tugas Baru"
            description="Lengkapi detail tugas, pilih pelaksana, dan lampirkan berkas pendukung jika diperlukan."
            :icon="PlusSquare"
            tone="teal"
            banner="workspace"
            :back-href="penugasan.index.url()"
            back-label="Kembali ke Penugasan"
        />

        <form
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]"
            @submit.prevent="handleSubmit"
            @dragover.prevent
            @drop.prevent
        >
            <!-- Left: Form Sections -->
            <div class="min-w-0 space-y-6">
                <!-- Section 1: Informasi Tugas -->
                <section
                    class="space-y-5 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Informasi Tugas
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Tentukan proyek induk, judul, dan deskripsi tugas.
                        </p>
                    </div>

                    <Select
                        v-model="form.project_id"
                        :options="[
                            { value: '', label: 'Pilih Proyek' },
                            ...(projects ?? []).map((p) => ({
                                value: String(p.id),
                                label: p.name,
                            })),
                        ]"
                        label="Proyek"
                        required
                        :error="errors.project_id?.[0]"
                        :loading="loadingProjects"
                        @change="clearError('project_id')"
                    >
                        <template #loading>
                            <option value="" disabled>Memuat proyek...</option>
                        </template>
                    </Select>

                    <Input
                        v-model="form.title"
                        label="Judul Tugas"
                        placeholder="Masukkan judul tugas yang spesifik"
                        required
                        :error="errors.title?.[0]"
                        autocomplete="off"
                        @input="clearError('title')"
                    />

                    <Input
                        v-model="form.description"
                        label="Deskripsi"
                        placeholder="Masukkan deskripsi atau kriteria selesai (opsional)"
                        type="textarea"
                        rows="4"
                        :error="errors.description?.[0]"
                        @input="clearError('description')"
                    />

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Select
                            v-model="form.priority"
                            :options="priorityOptions"
                            label="Prioritas"
                            required
                            :error="errors.priority?.[0]"
                            @change="clearError('priority')"
                        />

                        <Select
                            v-model="form.assignee_id"
                            :options="[
                                { value: '', label: 'Pilih Penugasan' },
                                ...assignees.map((a) => ({
                                    value: String(a.id),
                                    label: a.label ?? a.name,
                                })),
                            ]"
                            label="Penugasan"
                            required
                            :disabled="!form.project_id"
                            :loading="loadingAssignees"
                            :error="errors.assignee_id?.[0]"
                            @change="clearError('assignee_id')"
                        >
                            <template #loading>
                                <option value="" disabled>
                                    Memuat anggota...
                                </option>
                            </template>
                        </Select>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Input
                            v-model="form.start_date"
                            type="date"
                            label="Tanggal Mulai"
                            :error="errors.start_date?.[0]"
                            @input="clearError('start_date')"
                        />

                        <Input
                            v-model="form.due_date"
                            type="date"
                            label="Deadline"
                            :error="errors.due_date?.[0]"
                            @input="clearError('due_date')"
                        />
                    </div>
                </section>

                <!-- Section 2: Berkas Pendukung -->
                <section
                    class="space-y-4 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                    @dragover.prevent
                    @drop.prevent
                >
                    <div
                        class="border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Berkas Proyek (Opsional)
                        </h2>
                        <p
                            class="mt-0.5 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                        >
                            Berkas otomatis diunggah ke proyek yang dipilih
                            setelah tugas dibuat. Maks. 25 MB (JPG, PNG, GIF,
                            WEBP, PDF, Office, TXT, CSV, ZIP).
                        </p>
                    </div>

                    <label
                        class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-6 text-sm font-medium text-surface-600 transition dark:text-surface-400"
                        :class="
                            isDragging
                                ? 'border-[#47A389] bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#58B499] dark:bg-[#47A389]/12 dark:text-[#7AD4BA]'
                                : 'border-surface-300 bg-surface-50/60 hover:border-[#47A389] hover:bg-[#F2FAF7]/40 dark:border-surface-700 dark:bg-[#0D1117] dark:hover:border-[#47A389]'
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
                        <span
                            class="pointer-events-none text-center text-xs sm:text-sm"
                        >
                            {{
                                selectedFiles.length === 0
                                    ? 'Klik atau seret berkas ke sini'
                                    : `${selectedFiles.length} berkas dipilih`
                            }}
                        </span>
                        <input
                            type="file"
                            class="hidden"
                            accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
                            multiple
                            @change="handleFileChange"
                        />
                    </label>

                    <div
                        v-if="selectedFiles.length > 0"
                        class="max-h-60 space-y-2 overflow-y-auto"
                    >
                        <div
                            v-for="(file, index) in selectedFiles"
                            :key="`${file.name}-${index}`"
                            class="flex items-center justify-between gap-3 rounded-lg border border-surface-200/80 bg-surface-50/70 p-3 dark:border-surface-800 dark:bg-[#0D1117]"
                        >
                            <div class="flex min-w-0 flex-1 items-center gap-3">
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-white text-[#35836C] dark:border-surface-700 dark:bg-[#11161C] dark:text-[#7AD4BA]"
                                >
                                    <FileText class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-sm font-medium text-surface-900 dark:text-surface-100"
                                    >
                                        {{ file.name }}
                                    </p>
                                    <p
                                        class="font-mono text-xs text-surface-500 tabular-nums dark:text-surface-400"
                                    >
                                        {{ formatFileSize(file.size) }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span
                                    v-if="fileErrors[index]"
                                    class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/12 dark:text-rose-300"
                                >
                                    {{ fileErrors[index] }}
                                </span>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-icon rounded-lg !text-rose-600 hover:!bg-rose-50 hover:!text-rose-700 dark:!text-rose-400 dark:hover:!bg-rose-500/12 dark:hover:!text-rose-300"
                                    title="Hapus berkas"
                                    aria-label="Hapus berkas terpilih"
                                    @click="removeFile(index)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Form Error -->
                <div
                    v-if="errors.form"
                    class="rounded-xl border border-rose-200 bg-rose-50/90 p-4 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                    role="alert"
                >
                    {{ errors.form[0] }}
                </div>

                <!-- Actions -->
                <div
                    class="flex flex-wrap items-center justify-end gap-2.5 border-t border-surface-200/80 pt-4 dark:border-surface-800"
                >
                    <Link
                        :href="penugasan.index.url()"
                        class="btn btn-secondary"
                    >
                        Batal
                    </Link>
                    <Button
                        type="submit"
                        variant="primary"
                        :loading="processing || uploadingFiles"
                    >
                        <Save class="h-4 w-4" />
                        Simpan Tugas
                    </Button>
                </div>
            </div>

            <!-- Right: Sticky Live Preview -->
            <aside class="space-y-4 lg:sticky lg:top-20">
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-center gap-2">
                        <Info
                            class="h-4 w-4 text-[#35836C] dark:text-[#7AD4BA]"
                        />
                        <h3
                            class="text-xs font-bold tracking-wider text-surface-700 uppercase dark:text-surface-200"
                        >
                            Ringkasan Penugasan
                        </h3>
                    </div>

                    <dl class="mt-4 space-y-3 text-xs">
                        <div>
                            <dt class="text-surface-500 dark:text-surface-400">
                                Proyek Tujuan
                            </dt>
                            <dd
                                class="mt-0.5 truncate font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ selectedProjectName }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt
                                class="inline-flex items-center gap-1 text-surface-500 dark:text-surface-400"
                            >
                                <Users class="h-3.5 w-3.5" />
                                Pelaksana
                            </dt>
                            <dd
                                class="truncate font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ selectedAssigneeName }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Prioritas
                            </dt>
                            <dd
                                class="font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ selectedPriorityLabel }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt
                                class="inline-flex items-center gap-1 text-surface-500 dark:text-surface-400"
                            >
                                <Calendar class="h-3.5 w-3.5" />
                                Deadline
                            </dt>
                            <dd
                                class="font-mono font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ form.due_date || '—' }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Lampiran
                            </dt>
                            <dd
                                class="font-mono font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ selectedFiles.length }} berkas
                            </dd>
                        </div>
                    </dl>
                </div>
            </aside>
        </form>
    </div>
</template>
