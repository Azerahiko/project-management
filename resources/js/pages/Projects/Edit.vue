<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue';
import { router, usePage, Link } from '@inertiajs/vue3';
import projects from '@/routes/projects';
import api from '@/lib/api';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { useToast } from '@/composables/useToast';
import { useProjects } from '@/composables/useProjects';
import { Calendar, FolderKanban, Info, Pencil, Save } from '@lucide/vue';
import type { Project, ProjectFilters } from '@/types';

defineOptions({
    layout: AppLayout,
});

const { success, error: toastError } = useToast();
const { fetchManagers, fetchClients, clients, fetchReviewers, reviewers } =
    useProjects({} as ProjectFilters);
const loadingReviewers = ref(false);

const page = usePage();
const initialProject = page.props.project as Project;
const currentUser = page.props.auth?.user;
const canChangeOwner = computed(
    () =>
        initialProject.owner_id === currentUser?.id ||
        currentUser?.roles.includes('administrator') === true,
);

const statusOptions = [
    { value: 'draft', label: 'Draft' },
    { value: 'active', label: 'Aktif' },
    { value: 'on_hold', label: 'Ditahan' },
    { value: 'completed', label: 'Selesai' },
    { value: 'archived', label: 'Arsip' },
];

const priorityOptions = [
    { value: 'low', label: 'Rendah' },
    { value: 'medium', label: 'Sedang' },
    { value: 'high', label: 'Tinggi' },
    { value: 'critical', label: 'Kritis' },
];

const form = reactive({
    name: '',
    description: '',
    status: 'draft' as string,
    priority: 'medium' as string,
    start_date: '',
    end_date: '',
    owner_id: '' as string,
    client_id: '' as string,
    reviewer_id: '' as string,
});

const originalData = reactive({
    name: '',
    description: '',
    status: 'draft',
    priority: 'medium',
    start_date: '',
    end_date: '',
    owner_id: '',
    client_id: '',
    reviewer_id: '',
});

const errors = ref<Record<string, string[]>>({});
const processing = ref(false);
const managers = ref<
    Array<{
        id: number;
        name: string;
        email: string;
        avatar: string | null;
        initials: string;
    }>
>([]);
const loadingManagers = ref(false);
const loadingClients = ref(false);

function loadProject(): void {
    const existingClient = initialProject.members?.find(
        (m) => (m.project_role ?? m.role) === 'client',
    );
    const startDate = initialProject.start_date
        ? initialProject.start_date.split('T')[0]
        : '';
    const endDate = initialProject.end_date
        ? initialProject.end_date.split('T')[0]
        : '';
    const ownerId = String(initialProject.owner_id);
    const clientId = existingClient ? String(existingClient.user_id) : '';
    const reviewerId = initialProject.reviewer_id
        ? String(initialProject.reviewer_id)
        : '';

    form.name = initialProject.name;
    form.description = initialProject.description || '';
    form.status = initialProject.status;
    form.priority = initialProject.priority;
    form.start_date = startDate;
    form.end_date = endDate;
    form.owner_id = ownerId;
    form.client_id = clientId;
    form.reviewer_id = reviewerId;

    originalData.name = form.name;
    originalData.description = form.description;
    originalData.status = form.status;
    originalData.priority = form.priority;
    originalData.start_date = startDate;
    originalData.end_date = endDate;
    originalData.owner_id = ownerId;
    originalData.client_id = clientId;
    originalData.reviewer_id = reviewerId;
}

async function loadManagers(): Promise<void> {
    loadingManagers.value = true;
    try {
        managers.value = await fetchManagers(initialProject.id);
    } catch {
        toastError('Gagal memuat daftar manager', 'Silakan coba lagi.');
    } finally {
        loadingManagers.value = false;
    }
}

async function loadClients(): Promise<void> {
    loadingClients.value = true;
    try {
        await fetchClients();
    } catch {
        toastError('Gagal memuat daftar klien', 'Silakan coba lagi.');
    } finally {
        loadingClients.value = false;
    }
}

async function loadReviewers(): Promise<void> {
    loadingReviewers.value = true;
    try {
        await fetchReviewers();
    } catch {
        toastError('Gagal memuat daftar reviewer', 'Silakan coba lagi.');
    } finally {
        loadingReviewers.value = false;
    }
}

onMounted(() => {
    loadProject();
    void loadManagers();
    void loadClients();
    void loadReviewers();
});

function setErrors(err: Record<string, string[]>): void {
    errors.value = err;
}

function clearError(field: string): void {
    if (errors.value[field]) {
        delete errors.value[field];
    }
}

const isDirty = computed(
    () =>
        form.name !== originalData.name ||
        form.description !== originalData.description ||
        form.status !== originalData.status ||
        form.priority !== originalData.priority ||
        form.start_date !== originalData.start_date ||
        form.end_date !== originalData.end_date ||
        form.owner_id !== originalData.owner_id ||
        form.client_id !== originalData.client_id ||
        form.reviewer_id !== originalData.reviewer_id,
);

const statusLabel = computed(
    () =>
        statusOptions.find((s) => s.value === form.status)?.label ??
        form.status,
);

const priorityLabel = computed(
    () =>
        priorityOptions.find((p) => p.value === form.priority)?.label ??
        form.priority,
);

async function handleSubmit(): Promise<void> {
    if (!isDirty.value) {
        router.visit(projects.show.url({ project: initialProject.id }));
        return;
    }

    processing.value = true;
    errors.value = {};

    try {
        const payload: Record<string, any> = {
            name: form.name,
            description: form.description || null,
            status: form.status,
            priority: form.priority,
            start_date: form.start_date || null,
            end_date: form.end_date || null,
            owner_id: form.owner_id || undefined,
            client_ids: form.client_id ? [form.client_id] : [],
            reviewer_id: form.reviewer_id ? Number(form.reviewer_id) : null,
        };

        await api.put(`/projects/${initialProject.id}`, payload);
        success('Proyek diperbarui', 'Perubahan telah disimpan.');
        router.visit(projects.show.url({ project: initialProject.id }));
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
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader
            eyebrow="UBAH PROYEK"
            title="Edit Proyek"
            :description="`Perbarui informasi, status, jadwal, dan pemangku kepentingan proyek ${initialProject.name}.`"
            :icon="Pencil"
            tone="teal"
            banner="workspace"
            :back-href="projects.show.url({ project: initialProject.id })"
            back-label="Kembali ke Detail Proyek"
        />

        <form
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]"
            @submit.prevent="handleSubmit"
        >
            <!-- Left: Structured Form Sections -->
            <div class="min-w-0 space-y-6">
                <!-- Section 1: Informasi Proyek -->
                <section
                    class="space-y-5 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Informasi Proyek
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Identitas, deskripsi ruang lingkup, status, dan
                            prioritas proyek.
                        </p>
                    </div>

                    <Input
                        v-model="form.name"
                        label="Nama Proyek"
                        placeholder="Masukkan nama proyek"
                        required
                        :error="errors.name?.[0]"
                        autocomplete="off"
                        @input="clearError('name')"
                    />

                    <Input
                        v-model="form.description"
                        label="Deskripsi"
                        placeholder="Masukkan deskripsi proyek (opsional)"
                        type="textarea"
                        rows="4"
                        :error="errors.description?.[0]"
                        @input="clearError('description')"
                    />

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Select
                            v-model="form.status"
                            :options="statusOptions"
                            label="Status"
                            required
                            :error="errors.status?.[0]"
                            @change="clearError('status')"
                        />

                        <Select
                            v-model="form.priority"
                            :options="priorityOptions"
                            label="Prioritas"
                            required
                            :error="errors.priority?.[0]"
                            @change="clearError('priority')"
                        />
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
                            v-model="form.end_date"
                            type="date"
                            label="Deadline"
                            :error="errors.end_date?.[0]"
                            @input="clearError('end_date')"
                        />
                    </div>
                </section>

                <!-- Section 2: Pemangku Kepentingan -->
                <section
                    class="space-y-5 rounded-xl border border-surface-200/90 bg-white p-5 shadow-card sm:p-6 dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div
                        class="border-b border-surface-100 pb-3.5 dark:border-surface-800/90"
                    >
                        <h2
                            class="text-base font-bold tracking-tight text-surface-950 dark:text-surface-50"
                        >
                            Tim & Pemangku Kepentingan
                        </h2>
                        <p
                            class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                        >
                            Penanggung jawab proyek, klien, dan reviewer hasil
                            kerja.
                        </p>
                    </div>

                    <Select
                        v-model="form.owner_id"
                        :options="[
                            { value: '', label: 'Pilih Project Manager' },
                            ...managers.map((m) => ({
                                value: String(m.id),
                                label: `${m.name} (${m.email})`,
                            })),
                        ]"
                        label="Project Manager"
                        :loading="loadingManagers"
                        :disabled="!canChangeOwner"
                        :error="errors.owner_id?.[0]"
                        @change="clearError('owner_id')"
                    >
                        <template #loading>
                            <option value="" disabled>Memuat manager...</option>
                        </template>
                    </Select>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <Select
                            v-model="form.client_id"
                            :options="[
                                { value: '', label: 'Pilih Klien' },
                                ...clients.map((c) => ({
                                    value: String(c.id),
                                    label: c.email
                                        ? `${c.name} (${c.email})`
                                        : c.name,
                                })),
                            ]"
                            label="Klien (Client)"
                            :loading="loadingClients"
                            :error="
                                errors.client_id?.[0] ?? errors.client_ids?.[0]
                            "
                            @change="clearError('client_id')"
                        >
                            <template #loading>
                                <option value="" disabled>
                                    Memuat klien...
                                </option>
                            </template>
                        </Select>

                        <Select
                            v-model="form.reviewer_id"
                            :options="[
                                { value: '', label: 'Pilih Reviewer' },
                                ...reviewers.map((r) => ({
                                    value: String(r.id),
                                    label: r.email
                                        ? `${r.name} (${r.email})`
                                        : r.name,
                                })),
                            ]"
                            label="Reviewer"
                            required
                            :loading="loadingReviewers"
                            :error="errors.reviewer_id?.[0]"
                            @change="clearError('reviewer_id')"
                        >
                            <template #loading>
                                <option value="" disabled>
                                    Memuat reviewer...
                                </option>
                            </template>
                        </Select>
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
                        :href="
                            projects.show.url({ project: initialProject.id })
                        "
                        class="btn btn-secondary"
                    >
                        Batal
                    </Link>
                    <Button
                        type="submit"
                        variant="primary"
                        :loading="processing"
                        :disabled="!isDirty"
                    >
                        <Save class="h-4 w-4" />
                        Simpan Perubahan
                    </Button>
                </div>
            </div>

            <!-- Right: Sticky Live Summary -->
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
                            Ringkasan Perubahan
                        </h3>
                    </div>

                    <dl class="mt-4 space-y-3 text-xs">
                        <div>
                            <dt class="text-surface-500 dark:text-surface-400">
                                Nama Proyek
                            </dt>
                            <dd
                                class="mt-0.5 font-semibold break-words text-surface-900 dark:text-surface-100"
                            >
                                {{ form.name || '—' }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt
                                class="inline-flex items-center gap-1 text-surface-500 dark:text-surface-400"
                            >
                                <FolderKanban class="h-3.5 w-3.5" />
                                Status
                            </dt>
                            <dd
                                class="font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ statusLabel }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Prioritas
                            </dt>
                            <dd
                                class="font-semibold text-surface-900 dark:text-surface-100"
                            >
                                {{ priorityLabel }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt
                                class="inline-flex items-center gap-1 text-surface-500 dark:text-surface-400"
                            >
                                <Calendar class="h-3.5 w-3.5" />
                                Jadwal
                            </dt>
                            <dd
                                class="font-mono text-[11px] font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                            >
                                {{ form.start_date || '—' }} →
                                {{ form.end_date || '—' }}
                            </dd>
                        </div>
                    </dl>

                    <div
                        class="mt-4 rounded-lg border px-3 py-2 text-[11px] font-medium"
                        :class="
                            isDirty
                                ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]'
                                : 'border-surface-200/80 bg-surface-50/70 text-surface-500 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-400'
                        "
                    >
                        {{
                            isDirty
                                ? 'Ada perubahan yang belum disimpan.'
                                : 'Belum ada perubahan pada formulir.'
                        }}
                    </div>
                </div>
            </aside>
        </form>
    </div>
</template>
