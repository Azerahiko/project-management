<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import settingsRoutes from '@/routes/settings';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import FilterTabs, { type FilterTabItem } from '@/components/ui/FilterTabs.vue';
import { getIcon } from '@/components/sidebar/icons';
import {
    AlertCircle,
    Bell,
    BellRing,
    Camera,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    ChevronUp,
    Copy,
    Eye,
    EyeOff,
    HelpCircle,
    KeyRound,
    Keyboard,
    Lock,
    Mail,
    Monitor,
    Moon,
    Palette,
    Save,
    Settings,
    Shield,
    ShieldCheck,
    Sun,
    Trash2,
    User,
    X,
} from '@lucide/vue';
import { useTheme } from '@/composables/useTheme';
import { useToast } from '@/composables/useToast';

defineOptions({
    layout: AppLayout,
});

interface AccountInfo {
    name: string;
    email: string;
    is_active: boolean;
    email_verified: boolean;
    two_factor_enabled: boolean;
    member_since: string | null;
    roles: string[];
    avatar_url: string | null;
}

interface NotificationOption {
    label: string;
    description: string;
    group: string;
    icon: string;
}

type PanelKey =
    | 'profile'
    | 'appearance'
    | 'notifications'
    | 'security'
    | 'help';

interface NavItem {
    key: PanelKey;
    label: string;
    icon: typeof User;
    description: string;
}

const props = defineProps<{
    account: AccountInfo;
    notification_preferences: Record<string, boolean>;
    notification_options: Record<string, NotificationOption>;
}>();

const page = usePage();
const { currentTheme, resolvedTheme, setTheme } = useTheme();
const toast = useToast();

const activePanel = ref<PanelKey>('profile');
const copiedValue = ref<string | null>(null);

const user = computed(() => page.props.auth?.user);
const passwordMinLength = computed(
    () => (page.props.password_min_length as number | undefined) ?? 8,
);

const navItems: NavItem[] = [
    {
        key: 'profile',
        label: 'Profil & Foto',
        icon: User,
        description: 'Foto profil dan detail akun',
    },
    {
        key: 'appearance',
        label: 'Tampilan',
        icon: Palette,
        description: 'Mode terang, gelap, atau sistem',
    },
    {
        key: 'notifications',
        label: 'Notifikasi',
        icon: Bell,
        description: 'Preferensi pemberitahuan',
    },
    {
        key: 'security',
        label: 'Keamanan',
        icon: Shield,
        description: 'Kata sandi & perlindungan',
    },
    {
        key: 'help',
        label: 'Bantuan & Pintasan',
        icon: HelpCircle,
        description: 'Pintasan aktif & FAQ akun',
    },
];

const mobileNavTabs: FilterTabItem[] = [
    { value: 'profile', label: 'Profil & Foto', icon: User, tone: 'teal' },
    { value: 'appearance', label: 'Tampilan', icon: Palette, tone: 'teal' },
    { value: 'notifications', label: 'Notifikasi', icon: Bell, tone: 'teal' },
    { value: 'security', label: 'Keamanan', icon: Shield, tone: 'teal' },
    { value: 'help', label: 'Bantuan', icon: HelpCircle, tone: 'teal' },
];

const panelMeta = computed(() => {
    switch (activePanel.value) {
        case 'profile':
            return {
                eyebrow: 'PROFIL PENGGUNA',
                title: 'Profil & Foto Akun',
                description:
                    'Kelola foto profil dan tinjau detail identitas akun ruang kerja Anda.',
            };
        case 'appearance':
            return {
                eyebrow: 'PREFERENSI VISUAL',
                title: 'Tampilan Aplikasi',
                description:
                    'Pilih tema yang paling nyaman untuk mata Anda. Pilihan diterapkan seketika di perangkat ini.',
            };
        case 'notifications':
            return {
                eyebrow: 'PREFERENSI PEMBERITAHUAN',
                title: 'Pengaturan Notifikasi',
                description:
                    'Atur jenis pemberitahuan yang ingin diterima. Preferensi tersinkron ke akun Anda di semua perangkat.',
            };
        case 'security':
            return {
                eyebrow: 'PERLINDUNGAN AKUN',
                title: 'Keamanan & Kata Sandi',
                description:
                    'Perbarui kata sandi akun secara berkala dan tinjau status perlindungan keamanan Anda.',
            };
        default:
            return {
                eyebrow: 'PUSAT BANTUAN',
                title: 'Bantuan & Pintasan Keyboard',
                description:
                    'Daftar pintasan keyboard yang aktif di aplikasi serta jawaban atas pertanyaan umum.',
            };
    }
});

const roleDisplayNames: Record<string, string> = {
    administrator: 'Administrator',
    project_manager: 'Manajer Proyek',
    developer: 'Developer',
    reviewer: 'Reviewer',
    client: 'Klien',
};

const roleLabel = computed(
    () =>
        props.account.roles
            ?.map((role) => roleDisplayNames[role] ?? role)
            .join(', ') || 'Anggota ruang kerja',
);

const formattedMemberSince = computed(() => {
    if (!props.account.member_since) {
        return '—';
    }

    return new Date(props.account.member_since).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

/* ------------------------------------------------------------------ */
/* Profile Avatar (with accessible Modal confirmation)                 */
/* ------------------------------------------------------------------ */
const avatarInput = ref<HTMLInputElement | null>(null);
const avatarPreview = ref<string | null>(null);
const deleteAvatarModalOpen = ref(false);
const avatarForm = useForm<{ avatar: File | null }>({ avatar: null });
const deleteAvatarForm = useForm({});

const currentAvatar = computed(
    () => props.account.avatar_url ?? user.value?.avatar ?? null,
);
const hasAvatar = computed(() => Boolean(currentAvatar.value));
const avatarButtonLabel = computed(() =>
    hasAvatar.value ? 'Ganti Foto' : 'Unggah Foto',
);

function releaseAvatarPreview(): void {
    if (avatarPreview.value) {
        URL.revokeObjectURL(avatarPreview.value);
    }
    avatarPreview.value = null;
}

function chooseAvatar(): void {
    avatarInput.value?.click();
}

function onAvatarSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    releaseAvatarPreview();
    const file = input.files?.[0] ?? null;
    avatarForm.avatar = file;
    if (file) {
        avatarPreview.value = URL.createObjectURL(file);
    }
}

function cancelAvatarSelection(): void {
    avatarForm.reset('avatar');
    if (avatarInput.value) {
        avatarInput.value.value = '';
    }
    releaseAvatarPreview();
}

function submitAvatar(): void {
    if (!avatarForm.avatar) {
        return;
    }
    avatarForm.post(settingsRoutes.avatar.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            cancelAvatarSelection();
            toast.success(
                'Foto Profil Diperbarui',
                'Foto profil berhasil diunggah.',
            );
        },
        onError: () => {
            toast.error(
                'Gagal Mengunggah',
                'Foto profil gagal diunggah. Pastikan format JPG, PNG, atau WebP (maks. 2 MB).',
            );
        },
    });
}

function askRemoveAvatar(): void {
    deleteAvatarModalOpen.value = true;
}

function confirmRemoveAvatar(): void {
    deleteAvatarForm.delete(settingsRoutes.avatar.destroy.url(), {
        preserveScroll: true,
        onSuccess: () => {
            deleteAvatarModalOpen.value = false;
            cancelAvatarSelection();
            toast.success(
                'Foto Profil Dihapus',
                'Avatar kembali menampilkan inisial nama Anda.',
            );
        },
        onError: () => {
            toast.error(
                'Gagal Menghapus',
                'Foto profil gagal dihapus. Silakan coba lagi.',
            );
        },
    });
}

onUnmounted(releaseAvatarPreview);

/* ------------------------------------------------------------------ */
/* Appearance                                                          */
/* ------------------------------------------------------------------ */
const themeOptions = computed(() => [
    {
        value: 'light' as const,
        label: 'Mode Terang',
        description:
            'Latar terang kontras tinggi untuk ruangan dengan pencahayaan baik.',
        icon: Sun,
        active: currentTheme.value === 'light',
    },
    {
        value: 'dark' as const,
        label: 'Mode Gelap',
        description:
            'Latar gelap lembut yang mengurangi silau saat bekerja di malam hari.',
        icon: Moon,
        active: currentTheme.value === 'dark',
    },
    {
        value: 'system' as const,
        label: 'Ikuti Sistem',
        description:
            'Menyesuaikan preferensi tema sistem operasi secara otomatis.',
        icon: Monitor,
        active: currentTheme.value === 'system',
    },
]);

function selectTheme(theme: 'light' | 'dark' | 'system'): void {
    setTheme(theme);
    toast.success(
        'Tema Diperbarui',
        `Tampilan beralih ke ${theme === 'dark' ? 'mode gelap' : theme === 'light' ? 'mode terang' : 'tema sistem'}.`,
    );
}

const activeThemeLabel = computed(() =>
    currentTheme.value === 'system'
        ? `Ikuti Sistem (saat ini ${resolvedTheme.value === 'dark' ? 'Gelap' : 'Terang'})`
        : currentTheme.value === 'dark'
          ? 'Mode Gelap'
          : 'Mode Terang',
);

/* ------------------------------------------------------------------ */
/* Notifications                                                       */
/* ------------------------------------------------------------------ */
const fallbackNotificationOptions: Record<string, NotificationOption> = {
    task_updates: {
        label: 'Pembaruan tugas',
        description: 'Kabar saat status, tenggat, atau detail tugas berubah.',
        group: 'Aktivitas Utama',
        icon: 'Bell',
    },
    deadline_reminders: {
        label: 'Pengingat tenggat waktu',
        description: 'Peringatan saat tugas mendekati batas akhir pengerjaan.',
        group: 'Aktivitas Utama',
        icon: 'Clock',
    },
    daily_digest: {
        label: 'Ringkasan harian',
        description: 'Rangkuman progres pekerjaan harian di ruang kerja.',
        group: 'Aktivitas Utama',
        icon: 'FileText',
    },
    mentions: {
        label: 'Sebutan (@mention)',
        description:
            'Pemberitahuan saat rekan tim menandai atau membalas Anda.',
        group: 'Interaksi & Suara',
        icon: 'AtSign',
    },
    comments: {
        label: 'Aktivitas kolaborasi tim',
        description:
            'Diskusi dan aktivitas terbaru pada proyek yang Anda ikuti.',
        group: 'Interaksi & Suara',
        icon: 'MessageSquare',
    },
    sound: {
        label: 'Bunyi notifikasi',
        description: 'Mainkan suara lembut saat pemberitahuan baru diterima.',
        group: 'Interaksi & Suara',
        icon: 'Volume2',
    },
};

const notificationOptions = computed<Record<string, NotificationOption>>(() =>
    Object.keys(props.notification_options ?? {}).length > 0
        ? props.notification_options
        : fallbackNotificationOptions,
);

const defaultNotificationValues = computed<Record<string, boolean>>(() => {
    const values: Record<string, boolean> = {};

    for (const key of Object.keys(notificationOptions.value)) {
        values[key] = props.notification_preferences?.[key] ?? true;
    }

    return values;
});

const notificationBaseline = ref<Record<string, boolean>>({
    ...defaultNotificationValues.value,
});

const notificationForm = useForm({
    preferences: { ...defaultNotificationValues.value },
});

watch(
    () => props.notification_preferences,
    () => {
        const values = { ...defaultNotificationValues.value };
        notificationBaseline.value = values;
        notificationForm.preferences = { ...values };
    },
    { deep: true },
);

const notificationGroups = computed(() => {
    const groups = new Map<
        string,
        Array<{ key: string; option: NotificationOption }>
    >();

    for (const [key, option] of Object.entries(notificationOptions.value)) {
        const group = option.group || 'Lainnya';
        const items = groups.get(group) ?? [];
        items.push({ key, option });
        groups.set(group, items);
    }

    return Array.from(groups.entries()).map(([label, items]) => ({
        label,
        items,
    }));
});

const hasNotificationChanges = computed(
    () =>
        JSON.stringify(notificationForm.preferences) !==
        JSON.stringify(notificationBaseline.value),
);

const enabledNotificationCount = computed(
    () => Object.values(notificationForm.preferences).filter(Boolean).length,
);

const totalNotificationCount = computed(
    () => Object.keys(notificationForm.preferences).length,
);

function submitNotifications(): void {
    notificationForm.put(settingsRoutes.notifications.update.url(), {
        preserveScroll: true,
        onSuccess: () => {
            notificationBaseline.value = {
                ...notificationForm.preferences,
            };
            toast.success(
                'Preferensi Disimpan',
                'Pengaturan notifikasi berhasil diperbarui di akun Anda.',
            );
        },
        onError: () => {
            toast.error(
                'Gagal Menyimpan',
                'Preferensi notifikasi tidak dapat disimpan. Coba lagi.',
            );
        },
    });
}

function resetNotificationChanges(): void {
    notificationForm.preferences = { ...notificationBaseline.value };
}

/* ------------------------------------------------------------------ */
/* Security                                                            */
/* ------------------------------------------------------------------ */
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const showCurrentPassword = ref(false);
const showNewPassword = ref(false);
const showConfirmPassword = ref(false);

const passwordStrength = computed(() => {
    const value = passwordForm.password;
    let score = 0;

    if (value.length >= 8) score += 1;
    if (value.length >= 12) score += 1;
    if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score += 1;
    if (/\d/.test(value)) score += 1;
    if (/[^A-Za-z0-9]/.test(value)) score += 1;

    return Math.min(score, 4);
});

const passwordStrengthLabel = computed(() => {
    switch (passwordStrength.value) {
        case 0:
            return 'Belum diisi';
        case 1:
            return 'Lemah';
        case 2:
            return 'Cukup';
        case 3:
            return 'Kuat';
        default:
            return 'Sangat kuat';
    }
});

const passwordStrengthColor = computed(() => {
    switch (passwordStrength.value) {
        case 1:
            return 'bg-[#FFC107]';
        case 2:
            return 'bg-[#E0A800] dark:bg-[#FFD54F]';
        case 3:
            return 'bg-[#47A389]';
        case 4:
            return 'bg-[#2A6A58] dark:bg-[#7AD4BA]';
        default:
            return 'bg-surface-200 dark:bg-surface-700';
    }
});

function submitPassword(): void {
    passwordForm.put(settingsRoutes.password.update.url(), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            showCurrentPassword.value = false;
            showNewPassword.value = false;
            showConfirmPassword.value = false;
            toast.success(
                'Kata Sandi Diperbarui',
                'Kata sandi baru langsung berlaku untuk sesi berikutnya.',
            );
        },
        onError: () => {
            toast.error(
                'Gagal Mengubah Kata Sandi',
                'Periksa kata sandi saat ini dan konfirmasi kata sandi baru.',
            );
        },
    });
}

const securityStatus = computed(() => [
    {
        icon: Lock,
        title: 'Kata Sandi Akun',
        description:
            'Gunakan kombinasi huruf besar, huruf kecil, angka, dan simbol agar akun tetap terlindungi.',
        status: 'Dapat diubah',
        tone: 'emerald' as const,
    },
    {
        icon: Mail,
        title: 'Verifikasi Email',
        description: props.account.email_verified
            ? 'Alamat email akun Anda sudah tercatat sebagai terverifikasi.'
            : 'Email belum diverifikasi. Hubungi administrator ruang kerja untuk proses verifikasi.',
        status: props.account.email_verified
            ? 'Terverifikasi'
            : 'Belum terverifikasi',
        tone: props.account.email_verified
            ? ('emerald' as const)
            : ('amber' as const),
    },
    {
        icon: Shield,
        title: 'Autentikasi Dua Faktor (2FA)',
        description: props.account.two_factor_enabled
            ? 'Akun Anda sudah dikonfigurasi dengan autentikasi dua faktor.'
            : 'Pendaftaran 2FA belum dibuka pada antarmuka ini agar akun tidak berisiko terkunci.',
        status: props.account.two_factor_enabled ? 'Aktif' : 'Belum tersedia',
        tone: props.account.two_factor_enabled
            ? ('emerald' as const)
            : ('surface' as const),
    },
]);

/* ------------------------------------------------------------------ */
/* Help (Strictly verified active shortcuts & accurate FAQs)           */
/* ------------------------------------------------------------------ */
const shortcuts = [
    {
        keys: ['Ctrl / ⌘', 'K'],
        label: 'Fokus pencarian global',
        description:
            'Langsung mengarahkan kursor ke kolom pencarian bilah atas.',
    },
    {
        keys: ['Esc'],
        label: 'Tutup dialog & menu',
        description:
            'Menutup modal, popover, atau dropdown yang sedang terbuka.',
    },
    {
        keys: ['Ctrl / ⌘', 'F'],
        label: 'Cari pesan chat',
        description:
            'Membuka kolom pencarian riwayat pesan di halaman Global Chat.',
    },
    {
        keys: ['Enter'],
        label: 'Kirim pesan chat',
        description: 'Mengirim pesan langsung dari kolom tulis Global Chat.',
    },
    {
        keys: ['Shift', 'Enter'],
        label: 'Baris baru di chat',
        description:
            'Menambahkan baris baru di Global Chat tanpa mengirim pesan.',
    },
    {
        keys: ['Tab'],
        label: 'Navigasi fokus keyboard',
        description: 'Berpindah antar tombol, tab filter, dan kolom formulir.',
    },
];

const faqs = [
    {
        question: 'Apakah preferensi notifikasi berlaku di semua perangkat?',
        answer: 'Ya. Preferensi notifikasi disimpan langsung pada akun Anda di server, sehingga pengaturan yang sama otomatis aktif saat Anda masuk dari perangkat lain.',
    },
    {
        question: 'Bagaimana cara mengubah nama, email, atau peran akun?',
        answer: 'Demi menjaga konsistensi jejak audit, perubahan nama lengkap, alamat email, dan peran ruang kerja hanya dapat dilakukan oleh Administrator melalui menu Anggota Tim.',
    },
    {
        question: 'Bagaimana cara mengganti atau menghapus foto profil?',
        answer: 'Buka tab Profil & Foto lalu unggah gambar berformat JPG, PNG, atau WebP dengan ukuran maksimal 2 MB. Jika foto dihapus, avatar akan otomatis kembali menampilkan inisial nama Anda.',
    },
    {
        question: 'Mengapa tombol aktivasi 2FA belum tersedia di halaman ini?',
        answer: 'Alur pendaftaran autentikasi dua faktor belum diaktifkan di halaman ini agar pengguna tidak berisiko terkunci dari akun sebelum mekanisme pemulihan penuh siap.',
    },
];

const openedFaq = ref<number | null>(0);

function toggleFaq(index: number): void {
    openedFaq.value = openedFaq.value === index ? null : index;
}

function openPanel(panel: PanelKey): void {
    activePanel.value = panel;
}

async function copyText(value: string, label: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(value);
        copiedValue.value = label;
        toast.success('Tersalin', `${label} disalin ke clipboard.`);
        setTimeout(() => {
            if (copiedValue.value === label) {
                copiedValue.value = null;
            }
        }, 2500);
    } catch {
        toast.error('Gagal Menyalin', 'Silakan salin teks secara manual.');
    }
}

onMounted(() => {
    const flash = page.props.flash as unknown as
        | { success?: string | null; error?: string | null }
        | undefined;

    if (flash?.success) {
        toast.success('Berhasil', flash.success);
    }

    if (flash?.error) {
        toast.error('Gagal', flash.error);
    }
});
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-12">
        <!-- 1. Branded Page Header (Illustration preserved 100%, clean without static filler pills) -->
        <PageHeader
            banner="workspace"
            eyebrow="PREFERENSI AKUN"
            title="Pengaturan Akun"
            description="Kelola foto profil, preferensi tampilan, pengaturan notifikasi, dan keamanan kata sandi akun Anda."
            :icon="Settings"
            tone="teal"
        />

        <!-- 2. Mobile Tab Navigation -->
        <div class="lg:hidden">
            <FilterTabs
                :model-value="activePanel"
                :items="mobileNavTabs"
                aria-label="Navigasi pengaturan akun"
                @update:model-value="(val) => openPanel(val as PanelKey)"
            />
        </div>

        <!-- 3. Main 2-Column Workspace (Single Identity Rail + Focused Panel) -->
        <div
            class="grid gap-5 lg:grid-cols-[288px_minmax(0,1fr)] lg:items-start"
        >
            <!-- Left Rail: Single Source of Truth Identity Card + Section Nav -->
            <aside class="hidden space-y-4 lg:sticky lg:top-20 lg:block">
                <div
                    class="rounded-xl border border-surface-200/90 bg-white p-5 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="flex items-center gap-3.5">
                        <Avatar
                            :src="avatarPreview ?? currentAvatar"
                            :initials="user?.initials"
                            :alt="account.name"
                            size="md"
                        />
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-sm font-semibold text-surface-950 dark:text-surface-50"
                            >
                                {{ account.name }}
                            </p>
                            <p
                                class="truncate text-xs text-surface-500 dark:text-surface-400"
                            >
                                {{ account.email }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-3.5 flex flex-wrap items-center gap-1.5">
                        <span
                            class="inline-flex items-center rounded-md border border-[#47A389]/30 bg-[#F2FAF7] px-2 py-0.5 text-[10px] font-bold tracking-wide text-[#1D5E4C] uppercase dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                        >
                            {{ roleLabel }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                            :class="
                                account.is_active
                                    ? 'border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]'
                                    : 'border-surface-200 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    account.is_active
                                        ? 'bg-[#47A389]'
                                        : 'bg-surface-400'
                                "
                            />
                            {{ account.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <dl
                        class="mt-4 space-y-2 border-t border-surface-100 pt-3.5 text-[11px] dark:border-surface-800"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-surface-500 dark:text-surface-400">
                                Bergabung
                            </dt>
                            <dd
                                class="font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                            >
                                {{ formattedMemberSince }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-surface-500 dark:text-surface-400">
                                ID Akun
                            </dt>
                            <dd class="flex items-center gap-1">
                                <span
                                    class="font-mono font-semibold text-surface-800 tabular-nums dark:text-surface-200"
                                >
                                    #{{ user?.id }}
                                </span>
                                <button
                                    type="button"
                                    class="grid h-6 w-6 place-items-center rounded-md text-surface-400 transition hover:bg-surface-100 hover:text-surface-700 dark:hover:bg-surface-800 dark:hover:text-surface-200"
                                    aria-label="Salin ID akun"
                                    @click="
                                        copyText(
                                            String(user?.id ?? ''),
                                            'ID akun',
                                        )
                                    "
                                >
                                    <Check
                                        v-if="copiedValue === 'ID akun'"
                                        class="h-3 w-3 text-[#35836C] dark:text-[#7AD4BA]"
                                        aria-hidden="true"
                                    />
                                    <Copy
                                        v-else
                                        class="h-3 w-3"
                                        aria-hidden="true"
                                    />
                                </button>
                            </dd>
                        </div>
                    </dl>
                </div>

                <nav
                    aria-label="Menu pengaturan akun"
                    class="rounded-xl border border-surface-200/90 bg-white p-2 shadow-card dark:border-surface-800 dark:bg-[#11161C]"
                >
                    <div class="space-y-1">
                        <button
                            v-for="item in navItems"
                            :key="item.key"
                            type="button"
                            class="group flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-xs font-semibold transition"
                            :class="
                                activePanel === item.key
                                    ? 'bg-[#35836C] text-white shadow-xs dark:bg-[#47A389] dark:text-[#071A14]'
                                    : 'text-surface-700 hover:bg-surface-50 hover:text-surface-950 dark:text-surface-300 dark:hover:bg-surface-800/60 dark:hover:text-surface-50'
                            "
                            @click="openPanel(item.key)"
                        >
                            <component
                                :is="item.icon"
                                class="h-4 w-4 shrink-0"
                                :class="
                                    activePanel === item.key
                                        ? 'text-white dark:text-[#071A14]'
                                        : 'text-surface-400 group-hover:text-surface-600 dark:text-surface-500 dark:group-hover:text-surface-300'
                                "
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate">{{
                                    item.label
                                }}</span>
                                <span
                                    class="mt-0.5 block truncate text-[10.5px] font-normal"
                                    :class="
                                        activePanel === item.key
                                            ? 'text-white/80 dark:text-[#071A14]/75'
                                            : 'text-surface-500 dark:text-surface-400'
                                    "
                                >
                                    {{ item.description }}
                                </span>
                            </span>
                            <ChevronRight
                                class="h-3.5 w-3.5 shrink-0 transition-transform"
                                :class="
                                    activePanel === item.key
                                        ? 'translate-x-0.5 text-white/80 dark:text-[#071A14]/75'
                                        : 'text-surface-300 dark:text-surface-600'
                                "
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </nav>
            </aside>

            <!-- Right Panel: Active Settings Section -->
            <section
                class="min-w-0 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
            >
                <div
                    class="border-b border-surface-200/80 px-5 py-4 sm:px-6 sm:py-5 dark:border-surface-800"
                >
                    <p
                        class="text-[10px] font-bold tracking-[0.14em] text-[#2A6A58] uppercase dark:text-[#7AD4BA]"
                    >
                        {{ panelMeta.eyebrow }}
                    </p>
                    <h2
                        class="mt-1 text-lg font-semibold tracking-tight text-surface-950 sm:text-xl dark:text-surface-50"
                    >
                        {{ panelMeta.title }}
                    </h2>
                    <p
                        class="mt-1 max-w-2xl text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                    >
                        {{ panelMeta.description }}
                    </p>
                </div>

                <div class="p-5 sm:p-6">
                    <!-- TAB 1: PROFILE & PHOTO -->
                    <div v-if="activePanel === 'profile'" class="space-y-6">
                        <!-- Unified Photo Management Card (Zero duplicate identity block) -->
                        <div
                            class="rounded-xl border border-surface-200/90 bg-surface-50/50 p-4 sm:p-5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                        >
                            <div
                                class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div
                                    class="flex items-start gap-4 sm:items-center"
                                >
                                    <Avatar
                                        :src="avatarPreview ?? currentAvatar"
                                        :initials="user?.initials"
                                        :alt="account.name"
                                        size="lg"
                                        class="shrink-0"
                                    />
                                    <div class="min-w-0">
                                        <p
                                            class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                                        >
                                            Foto Profil
                                        </p>
                                        <p
                                            class="mt-0.5 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                                        >
                                            Format JPG, PNG, atau WebP (maks. 2
                                            MB). Tanpa foto, avatar menampilkan
                                            inisial nama.
                                        </p>
                                        <p
                                            v-if="avatarForm.errors.avatar"
                                            class="mt-1.5 text-xs font-medium text-[#8A5D00] dark:text-[#FFD54F]"
                                            role="alert"
                                        >
                                            {{ avatarForm.errors.avatar }}
                                        </p>
                                        <p
                                            v-else-if="avatarForm.avatar"
                                            class="mt-1.5 font-mono text-[11px] text-[#1D5E4C] dark:text-[#7AD4BA]"
                                        >
                                            Siap diunggah:
                                            {{ avatarForm.avatar.name }}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    class="flex flex-wrap items-center gap-2 sm:shrink-0"
                                >
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="chooseAvatar"
                                    >
                                        <Camera
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        {{ avatarButtonLabel }}
                                    </Button>
                                    <Button
                                        v-if="avatarForm.avatar"
                                        type="button"
                                        size="sm"
                                        :loading="avatarForm.processing"
                                        @click="submitAvatar"
                                    >
                                        <Save
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        Simpan Foto
                                    </Button>
                                    <Button
                                        v-if="avatarForm.avatar"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :disabled="avatarForm.processing"
                                        @click="cancelAvatarSelection"
                                    >
                                        <X
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        Batal
                                    </Button>
                                    <Button
                                        v-if="hasAvatar && !avatarForm.avatar"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        :loading="deleteAvatarForm.processing"
                                        @click="askRemoveAvatar"
                                    >
                                        <Trash2
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        Hapus Foto
                                    </Button>
                                </div>
                            </div>

                            <input
                                ref="avatarInput"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="hidden"
                                @change="onAvatarSelected"
                            />
                        </div>

                        <!-- Aligned Read-Only Account Identity Details -->
                        <div class="space-y-4">
                            <h3
                                class="text-[10.5px] font-bold tracking-[0.1em] text-surface-500 uppercase dark:text-surface-400"
                            >
                                Informasi Akun
                            </h3>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label
                                        for="profile-name"
                                        class="mb-1.5 block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Nama Lengkap
                                    </label>
                                    <input
                                        id="profile-name"
                                        :value="props.account.name"
                                        type="text"
                                        disabled
                                        autocomplete="off"
                                        class="h-10 w-full cursor-not-allowed rounded-lg border border-surface-200/90 bg-surface-50/80 px-3 text-sm text-surface-700 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300"
                                    />
                                </div>

                                <div>
                                    <label
                                        for="profile-email"
                                        class="mb-1.5 block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Alamat Email
                                    </label>
                                    <input
                                        id="profile-email"
                                        :value="props.account.email"
                                        type="email"
                                        disabled
                                        autocomplete="off"
                                        class="h-10 w-full cursor-not-allowed rounded-lg border border-surface-200/90 bg-surface-50/80 px-3 text-sm text-surface-700 dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300"
                                    />
                                </div>

                                <div
                                    class="flex items-center justify-between gap-3 rounded-lg border border-surface-200/90 bg-surface-50/50 px-3.5 py-3 dark:border-surface-800 dark:bg-[#0D1117]/60"
                                >
                                    <span
                                        class="text-xs font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        Peran Ruang Kerja
                                    </span>
                                    <span
                                        class="text-xs font-semibold text-surface-900 dark:text-surface-100"
                                    >
                                        {{ roleLabel }}
                                    </span>
                                </div>

                                <div
                                    class="flex items-center justify-between gap-3 rounded-lg border border-surface-200/90 bg-surface-50/50 px-3.5 py-3 dark:border-surface-800 dark:bg-[#0D1117]/60"
                                >
                                    <span
                                        class="text-xs font-medium text-surface-500 dark:text-surface-400"
                                    >
                                        Status Email
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10.5px] font-semibold"
                                        :class="
                                            account.email_verified
                                                ? 'border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]'
                                                : 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]'
                                        "
                                    >
                                        <CheckCircle2
                                            v-if="account.email_verified"
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                        <AlertCircle
                                            v-else
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                        {{
                                            account.email_verified
                                                ? 'Terverifikasi'
                                                : 'Belum terverifikasi'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <!-- Single concise administrative note -->
                            <div
                                class="flex items-start gap-3 rounded-xl border border-[#FFC107]/45 bg-[#FFFDF2] px-4 py-3.5 text-xs text-[#7A5200] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFE082]"
                            >
                                <Lock
                                    class="mt-0.5 h-4 w-4 shrink-0 text-[#8A5D00] dark:text-[#FFD54F]"
                                    aria-hidden="true"
                                />
                                <p class="leading-relaxed">
                                    Nama, alamat email, dan peran akun hanya
                                    dapat diubah oleh Administrator melalui menu
                                    <strong>Anggota Tim</strong> untuk menjaga
                                    keutuhan jejak audit.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: APPEARANCE -->
                    <div
                        v-else-if="activePanel === 'appearance'"
                        class="space-y-5"
                    >
                        <div class="grid gap-4 sm:grid-cols-3">
                            <button
                                v-for="option in themeOptions"
                                :key="option.value"
                                type="button"
                                class="group relative flex flex-col justify-between rounded-xl border p-4 text-left transition-all"
                                :class="
                                    option.active
                                        ? 'border-[#47A389] bg-[#F2FAF7]/70 ring-2 ring-[#47A389]/20 dark:border-[#47A389] dark:bg-[#47A389]/12'
                                        : 'border-surface-200/90 bg-white hover:border-surface-300 dark:border-surface-800 dark:bg-[#0D1117]/50 dark:hover:border-surface-700'
                                "
                                :aria-pressed="option.active"
                                @click="selectTheme(option.value)"
                            >
                                <!-- Mini Theme Surface Swatch -->
                                <div
                                    class="mb-4 h-16 w-full overflow-hidden rounded-lg border border-surface-200/80 dark:border-surface-700/80"
                                    aria-hidden="true"
                                >
                                    <div
                                        v-if="option.value === 'light'"
                                        class="flex h-full bg-[#F8FAFC] p-2"
                                    >
                                        <div
                                            class="w-7 rounded-sm bg-white shadow-2xs"
                                        />
                                        <div
                                            class="ml-1.5 flex-1 space-y-1.5 rounded-sm bg-white p-1.5 shadow-2xs"
                                        >
                                            <div
                                                class="h-1.5 w-1/2 rounded-full bg-[#47A389]"
                                            />
                                            <div
                                                class="h-1.5 w-4/5 rounded-full bg-surface-200"
                                            />
                                            <div
                                                class="h-1.5 w-2/3 rounded-full bg-surface-100"
                                            />
                                        </div>
                                    </div>
                                    <div
                                        v-else-if="option.value === 'dark'"
                                        class="flex h-full bg-[#090D12] p-2"
                                    >
                                        <div
                                            class="w-7 rounded-sm bg-[#11161C]"
                                        />
                                        <div
                                            class="ml-1.5 flex-1 space-y-1.5 rounded-sm bg-[#11161C] p-1.5"
                                        >
                                            <div
                                                class="h-1.5 w-1/2 rounded-full bg-[#47A389]"
                                            />
                                            <div
                                                class="h-1.5 w-4/5 rounded-full bg-surface-700"
                                            />
                                            <div
                                                class="h-1.5 w-2/3 rounded-full bg-surface-800"
                                            />
                                        </div>
                                    </div>
                                    <div v-else class="grid h-full grid-cols-2">
                                        <div
                                            class="flex flex-col justify-center gap-1 bg-[#F8FAFC] p-2"
                                        >
                                            <div
                                                class="h-1.5 w-3/4 rounded-full bg-[#47A389]"
                                            />
                                            <div
                                                class="h-1.5 w-full rounded-full bg-surface-200"
                                            />
                                        </div>
                                        <div
                                            class="flex flex-col justify-center gap-1 bg-[#0D1117] p-2"
                                        >
                                            <div
                                                class="h-1.5 w-3/4 rounded-full bg-[#47A389]"
                                            />
                                            <div
                                                class="h-1.5 w-full rounded-full bg-surface-700"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <div class="flex items-center gap-2">
                                            <component
                                                :is="option.icon"
                                                class="h-4 w-4"
                                                :class="
                                                    option.active
                                                        ? 'text-[#1D5E4C] dark:text-[#7AD4BA]'
                                                        : 'text-surface-500 dark:text-surface-400'
                                                "
                                                aria-hidden="true"
                                            />
                                            <h3
                                                class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                                            >
                                                {{ option.label }}
                                            </h3>
                                        </div>
                                        <span
                                            v-if="option.active"
                                            class="inline-flex items-center gap-1 rounded-md bg-[#35836C] px-2 py-0.5 text-[10px] font-bold text-white dark:bg-[#47A389] dark:text-[#071A14]"
                                        >
                                            <Check
                                                class="h-3 w-3"
                                                aria-hidden="true"
                                            />
                                            Aktif
                                        </span>
                                    </div>
                                    <p
                                        class="mt-1.5 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                                    >
                                        {{ option.description }}
                                    </p>
                                </div>
                            </button>
                        </div>

                        <div
                            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-surface-200/90 bg-surface-50/60 px-4 py-3.5 text-xs dark:border-surface-800 dark:bg-[#0D1117]/60"
                        >
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="grid h-8 w-8 place-items-center rounded-lg border border-surface-200/80 bg-white text-[#2A6A58] shadow-2xs dark:border-surface-700 dark:bg-surface-800 dark:text-[#7AD4BA]"
                                    aria-hidden="true"
                                >
                                    <Palette class="h-4 w-4" />
                                </span>
                                <div>
                                    <p
                                        class="font-semibold text-surface-900 dark:text-surface-100"
                                    >
                                        Tema Aktif Saat Ini
                                    </p>
                                    <p
                                        class="text-surface-500 dark:text-surface-400"
                                    >
                                        {{ activeThemeLabel }}
                                    </p>
                                </div>
                            </div>
                            <span
                                class="rounded-md border border-surface-200/90 bg-white px-2.5 py-1 text-[10.5px] font-semibold text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                            >
                                Tersimpan di browser
                            </span>
                        </div>
                    </div>

                    <!-- TAB 3: NOTIFICATIONS -->
                    <div
                        v-else-if="activePanel === 'notifications'"
                        class="space-y-5"
                    >
                        <div
                            class="flex flex-col gap-3 rounded-xl border border-surface-200/90 bg-surface-50/60 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-surface-800 dark:bg-[#0D1117]/60"
                        >
                            <div class="flex items-center gap-3">
                                <span
                                    class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-white text-[#2A6A58] shadow-2xs dark:border-surface-700 dark:bg-surface-800 dark:text-[#7AD4BA]"
                                    aria-hidden="true"
                                >
                                    <BellRing class="h-4 w-4" />
                                </span>
                                <div>
                                    <p
                                        class="font-mono text-xs font-semibold text-surface-900 tabular-nums dark:text-surface-100"
                                    >
                                        {{ enabledNotificationCount }}/{{
                                            totalNotificationCount
                                        }}
                                        notifikasi aktif
                                    </p>
                                    <p
                                        class="text-[11px] text-surface-500 dark:text-surface-400"
                                    >
                                        Tersimpan pada akun Anda di server.
                                    </p>
                                </div>
                            </div>
                            <span
                                v-if="hasNotificationChanges"
                                class="inline-flex w-fit items-center gap-1.5 rounded-md border border-[#FFC107]/45 bg-[#FFFDF2] px-2.5 py-1 text-[10.5px] font-bold text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]"
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full bg-[#FFC107]"
                                />
                                Belum disimpan
                            </span>
                            <span
                                v-else
                                class="inline-flex w-fit items-center gap-1 rounded-md border border-[#47A389]/35 bg-[#EAF6F2] px-2.5 py-1 text-[10.5px] font-bold text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]"
                            >
                                <Check class="h-3 w-3" aria-hidden="true" />
                                Tersimpan
                            </span>
                        </div>

                        <div class="space-y-5">
                            <div
                                v-for="group in notificationGroups"
                                :key="group.label"
                                class="space-y-2.5"
                            >
                                <h3
                                    class="text-[10.5px] font-bold tracking-[0.1em] text-surface-500 uppercase dark:text-surface-400"
                                >
                                    {{ group.label }}
                                </h3>

                                <div
                                    class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white dark:divide-surface-800/80 dark:border-surface-800 dark:bg-[#0D1117]/40"
                                >
                                    <div
                                        v-for="item in group.items"
                                        :key="item.key"
                                        class="flex items-center gap-3.5 px-4 py-3.5 transition-colors"
                                        :class="
                                            notificationForm.preferences[
                                                item.key
                                            ]
                                                ? 'bg-[#F2FAF7]/45 dark:bg-[#47A389]/6'
                                                : ''
                                        "
                                    >
                                        <span
                                            class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border transition-colors"
                                            :class="
                                                notificationForm.preferences[
                                                    item.key
                                                ]
                                                    ? 'border-[#47A389]/25 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/18 dark:text-[#7AD4BA]'
                                                    : 'border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400'
                                            "
                                            aria-hidden="true"
                                        >
                                            <component
                                                :is="getIcon(item.option.icon)"
                                                class="h-4 w-4"
                                            />
                                        </span>

                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="text-xs font-semibold text-surface-950 sm:text-[13px] dark:text-surface-50"
                                            >
                                                {{ item.option.label }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                                            >
                                                {{ item.option.description }}
                                            </p>
                                        </div>

                                        <Toggle
                                            v-model="
                                                notificationForm.preferences[
                                                    item.key
                                                ]
                                            "
                                            :label="item.option.label"
                                            :disabled="
                                                notificationForm.processing
                                            "
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="flex flex-col gap-3 border-t border-surface-100 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-surface-800"
                        >
                            <p
                                class="text-xs text-surface-500 dark:text-surface-400"
                            >
                                Pemberitahuan keamanan penting tetap dikirim
                                demi keselamatan akun Anda.
                            </p>
                            <div class="flex items-center gap-2">
                                <Button
                                    v-if="hasNotificationChanges"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    :disabled="notificationForm.processing"
                                    @click="resetNotificationChanges"
                                >
                                    Batalkan
                                </Button>
                                <Button
                                    type="button"
                                    variant="primary"
                                    size="sm"
                                    :loading="notificationForm.processing"
                                    :disabled="!hasNotificationChanges"
                                    @click="submitNotifications"
                                >
                                    <Save
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    Simpan Preferensi
                                </Button>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 4: SECURITY -->
                    <div
                        v-else-if="activePanel === 'security'"
                        class="space-y-6"
                    >
                        <form
                            class="rounded-xl border border-surface-200/90 bg-surface-50/40 p-4 sm:p-5 dark:border-surface-800 dark:bg-[#0D1117]/50"
                            @submit.prevent="submitPassword"
                        >
                            <input
                                type="text"
                                name="username"
                                :value="account.email"
                                autocomplete="username"
                                readonly
                                tabindex="-1"
                                aria-hidden="true"
                                class="hidden"
                            />
                            <div class="flex items-start gap-3">
                                <span
                                    class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-[#47A389]/25 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]"
                                    aria-hidden="true"
                                >
                                    <KeyRound class="h-4 w-4" />
                                </span>
                                <div>
                                    <h3
                                        class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                                    >
                                        Ubah Kata Sandi
                                    </h3>
                                    <p
                                        class="mt-0.5 text-xs text-surface-500 dark:text-surface-400"
                                    >
                                        Masukkan kata sandi saat ini untuk
                                        memverifikasi perubahan.
                                    </p>
                                </div>
                            </div>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <label
                                        for="current-password"
                                        class="mb-1.5 block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Kata Sandi Saat Ini
                                        <span
                                            class="text-[#C98E00] dark:text-[#FFC107]"
                                            >*</span
                                        >
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="current-password"
                                            v-model="
                                                passwordForm.current_password
                                            "
                                            :type="
                                                showCurrentPassword
                                                    ? 'text'
                                                    : 'password'
                                            "
                                            required
                                            autocomplete="current-password"
                                            placeholder="Masukkan kata sandi saat ini"
                                            class="h-10 w-full rounded-lg border border-surface-200/90 bg-white pr-11 pl-3 text-sm text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center px-3 text-surface-400 transition hover:text-surface-700 dark:hover:text-surface-200"
                                            :aria-label="
                                                showCurrentPassword
                                                    ? 'Sembunyikan kata sandi saat ini'
                                                    : 'Tampilkan kata sandi saat ini'
                                            "
                                            @click="
                                                showCurrentPassword =
                                                    !showCurrentPassword
                                            "
                                        >
                                            <EyeOff
                                                v-if="showCurrentPassword"
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                            <Eye
                                                v-else
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <p
                                        v-if="
                                            passwordForm.errors.current_password
                                        "
                                        class="mt-1 text-[11px] font-medium text-[#8A5D00] dark:text-[#FFD54F]"
                                        role="alert"
                                    >
                                        {{
                                            passwordForm.errors.current_password
                                        }}
                                    </p>
                                </div>

                                <div>
                                    <label
                                        for="new-password"
                                        class="mb-1.5 block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Kata Sandi Baru
                                        <span
                                            class="text-[#C98E00] dark:text-[#FFC107]"
                                            >*</span
                                        >
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="new-password"
                                            v-model="passwordForm.password"
                                            :type="
                                                showNewPassword
                                                    ? 'text'
                                                    : 'password'
                                            "
                                            required
                                            autocomplete="new-password"
                                            :placeholder="`Minimal ${passwordMinLength} karakter`"
                                            class="h-10 w-full rounded-lg border border-surface-200/90 bg-white pr-11 pl-3 text-sm text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center px-3 text-surface-400 transition hover:text-surface-700 dark:hover:text-surface-200"
                                            :aria-label="
                                                showNewPassword
                                                    ? 'Sembunyikan kata sandi baru'
                                                    : 'Tampilkan kata sandi baru'
                                            "
                                            @click="
                                                showNewPassword =
                                                    !showNewPassword
                                            "
                                        >
                                            <EyeOff
                                                v-if="showNewPassword"
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                            <Eye
                                                v-else
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <div class="mt-2 flex items-center gap-2">
                                        <div
                                            class="flex h-1.5 flex-1 gap-1 overflow-hidden"
                                        >
                                            <span
                                                v-for="index in 4"
                                                :key="index"
                                                class="h-full flex-1 rounded-full transition-colors"
                                                :class="
                                                    index <= passwordStrength
                                                        ? passwordStrengthColor
                                                        : 'bg-surface-200 dark:bg-surface-700'
                                                "
                                            />
                                        </div>
                                        <span
                                            class="w-20 text-right text-[10.5px] font-semibold text-surface-500 dark:text-surface-400"
                                        >
                                            {{ passwordStrengthLabel }}
                                        </span>
                                    </div>
                                    <p
                                        v-if="passwordForm.errors.password"
                                        class="mt-1 text-[11px] font-medium text-[#8A5D00] dark:text-[#FFD54F]"
                                        role="alert"
                                    >
                                        {{ passwordForm.errors.password }}
                                    </p>
                                </div>

                                <div>
                                    <label
                                        for="confirm-password"
                                        class="mb-1.5 block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Konfirmasi Kata Sandi Baru
                                        <span
                                            class="text-[#C98E00] dark:text-[#FFC107]"
                                            >*</span
                                        >
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="confirm-password"
                                            v-model="
                                                passwordForm.password_confirmation
                                            "
                                            :type="
                                                showConfirmPassword
                                                    ? 'text'
                                                    : 'password'
                                            "
                                            required
                                            autocomplete="new-password"
                                            placeholder="Ulangi kata sandi baru"
                                            class="h-10 w-full rounded-lg border border-surface-200/90 bg-white pr-11 pl-3 text-sm text-surface-900 placeholder-surface-400 transition focus:border-[#47A389] focus:ring-2 focus:ring-[#47A389]/15 focus:outline-hidden dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-100 dark:placeholder-surface-500 dark:focus:border-[#47A389]"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center px-3 text-surface-400 transition hover:text-surface-700 dark:hover:text-surface-200"
                                            :aria-label="
                                                showConfirmPassword
                                                    ? 'Sembunyikan konfirmasi kata sandi'
                                                    : 'Tampilkan konfirmasi kata sandi'
                                            "
                                            @click="
                                                showConfirmPassword =
                                                    !showConfirmPassword
                                            "
                                        >
                                            <EyeOff
                                                v-if="showConfirmPassword"
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                            <Eye
                                                v-else
                                                class="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <p
                                        v-if="
                                            passwordForm.password_confirmation &&
                                            passwordForm.password !==
                                                passwordForm.password_confirmation
                                        "
                                        class="mt-1 text-[11px] font-medium text-[#8A5D00] dark:text-[#FFD54F]"
                                        role="alert"
                                    >
                                        Konfirmasi belum sama dengan kata sandi
                                        baru.
                                    </p>
                                </div>
                            </div>

                            <div class="mt-5 flex justify-end">
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="sm"
                                    :loading="passwordForm.processing"
                                    :disabled="
                                        !passwordForm.current_password ||
                                        !passwordForm.password ||
                                        !passwordForm.password_confirmation
                                    "
                                >
                                    <ShieldCheck
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    Perbarui Kata Sandi
                                </Button>
                            </div>
                        </form>

                        <div class="space-y-2.5">
                            <h3
                                class="text-[10.5px] font-bold tracking-[0.1em] text-surface-500 uppercase dark:text-surface-400"
                            >
                                Status Perlindungan Akun
                            </h3>
                            <div
                                class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white dark:divide-surface-800/80 dark:border-surface-800 dark:bg-[#0D1117]/40"
                            >
                                <div
                                    v-for="item in securityStatus"
                                    :key="item.title"
                                    class="flex items-start gap-3.5 px-4 py-3.5"
                                >
                                    <span
                                        class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                                        aria-hidden="true"
                                    >
                                        <component
                                            :is="item.icon"
                                            class="h-4 w-4"
                                        />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-2"
                                        >
                                            <p
                                                class="text-xs font-semibold text-surface-950 sm:text-sm dark:text-surface-50"
                                            >
                                                {{ item.title }}
                                            </p>
                                            <span
                                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                                :class="
                                                    item.tone === 'emerald'
                                                        ? 'border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]'
                                                        : item.tone === 'amber'
                                                          ? 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]'
                                                          : 'border-surface-200/90 bg-surface-100 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300'
                                                "
                                            >
                                                {{ item.status }}
                                            </span>
                                        </div>
                                        <p
                                            class="mt-1 text-xs leading-relaxed text-surface-500 dark:text-surface-400"
                                        >
                                            {{ item.description }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 5: HELP & REAL ACTIVE SHORTCUTS -->
                    <div v-else class="space-y-6">
                        <div
                            class="rounded-xl border border-surface-200/90 bg-surface-50/50 p-4 sm:p-5 dark:border-surface-800 dark:bg-[#0D1117]/60"
                        >
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-surface-200/80 bg-white text-[#35836C] shadow-2xs dark:border-surface-700 dark:bg-surface-800 dark:text-[#7AD4BA]"
                                    aria-hidden="true"
                                >
                                    <Keyboard class="h-4 w-4" />
                                </span>
                                <div>
                                    <h3
                                        class="text-sm font-semibold text-surface-950 dark:text-surface-50"
                                    >
                                        Pintasan Keyboard Aktif
                                    </h3>
                                    <p
                                        class="text-xs text-surface-500 dark:text-surface-400"
                                    >
                                        Daftar pintasan yang dapat langsung
                                        digunakan di ruang kerja saat ini.
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
                                <div
                                    v-for="shortcut in shortcuts"
                                    :key="shortcut.label"
                                    class="flex items-center justify-between gap-3 rounded-lg border border-surface-200/80 bg-white p-3 dark:border-surface-800 dark:bg-[#11161C]"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="text-xs font-semibold text-surface-900 dark:text-surface-100"
                                        >
                                            {{ shortcut.label }}
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11px] leading-snug text-surface-500 dark:text-surface-400"
                                        >
                                            {{ shortcut.description }}
                                        </p>
                                    </div>
                                    <div
                                        class="flex shrink-0 items-center gap-1 font-mono text-[10px]"
                                    >
                                        <template
                                            v-for="(
                                                key, index
                                            ) in shortcut.keys"
                                            :key="key"
                                        >
                                            <span
                                                v-if="index > 0"
                                                class="text-surface-400"
                                            >
                                                +
                                            </span>
                                            <kbd
                                                class="rounded-md border border-surface-200/90 bg-surface-50 px-1.5 py-0.5 font-bold whitespace-nowrap text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200"
                                            >
                                                {{ key }}
                                            </kbd>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <h3
                                class="mb-3 text-[10.5px] font-bold tracking-[0.1em] text-surface-500 uppercase dark:text-surface-400"
                            >
                                Pertanyaan yang Sering Diajukan
                            </h3>
                            <div
                                class="divide-y divide-surface-100 overflow-hidden rounded-xl border border-surface-200/90 bg-white dark:divide-surface-800/80 dark:border-surface-800 dark:bg-[#0D1117]/40"
                            >
                                <div
                                    v-for="(faq, index) in faqs"
                                    :key="faq.question"
                                >
                                    <button
                                        type="button"
                                        class="flex w-full items-center justify-between gap-3 px-4 py-3.5 text-left transition hover:bg-surface-50/70 dark:hover:bg-surface-800/30"
                                        :aria-expanded="openedFaq === index"
                                        @click="toggleFaq(index)"
                                    >
                                        <span
                                            class="text-xs font-semibold text-surface-950 sm:text-[13px] dark:text-surface-50"
                                        >
                                            {{ faq.question }}
                                        </span>
                                        <ChevronUp
                                            v-if="openedFaq === index"
                                            class="h-4 w-4 shrink-0 text-surface-400"
                                            aria-hidden="true"
                                        />
                                        <ChevronDown
                                            v-else
                                            class="h-4 w-4 shrink-0 text-surface-400"
                                            aria-hidden="true"
                                        />
                                    </button>
                                    <div
                                        v-show="openedFaq === index"
                                        class="border-t border-surface-100 bg-surface-50/40 px-4 py-3 text-xs leading-relaxed text-surface-600 dark:border-surface-800/80 dark:bg-[#0D1117]/70 dark:text-surface-300"
                                    >
                                        {{ faq.answer }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Delete Avatar Confirmation Modal (Replaces browser window.confirm) -->
        <Modal
            :open="deleteAvatarModalOpen"
            title="Hapus Foto Profil?"
            size="sm"
            @close="deleteAvatarModalOpen = false"
        >
            <p
                class="text-xs leading-relaxed text-surface-600 dark:text-surface-300"
            >
                Foto profil Anda akan dihapus secara permanen dan avatar akan
                kembali menampilkan inisial nama.
            </p>

            <template #footer>
                <Button
                    variant="secondary"
                    size="sm"
                    :disabled="deleteAvatarForm.processing"
                    @click="deleteAvatarModalOpen = false"
                >
                    Batal
                </Button>
                <Button
                    variant="destructive"
                    size="sm"
                    :loading="deleteAvatarForm.processing"
                    @click="confirmRemoveAvatar"
                >
                    Ya, Hapus Foto
                </Button>
            </template>
        </Modal>
    </div>
</template>
