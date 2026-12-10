import type { Notification } from '@/types';

export interface NotificationPresentation {
    title: string;
    description: string;
    quote?: string | null;
    contextBadge?: string | null;
    statusTransition?: { from: string; to: string } | null;
    category: string;
    icon: string;
    tone: 'teal' | 'gold' | 'neutral';
}

export interface NotificationDateGroup {
    key: 'today' | 'yesterday' | 'week' | 'older';
    label: string;
    items: Notification[];
}

const TASK_STATUS_LABELS: Record<string, string> = {
    todo: 'Belum Mulai',
    in_progress: 'Sedang Proses',
    review: 'Peninjauan',
    done: 'Selesai',
};

const PROJECT_ROLE_LABELS: Record<string, string> = {
    owner: 'Pemilik',
    manager: 'Manajer',
    developer: 'Developer',
    frontend: 'Frontend',
    backend: 'Backend',
    fullstack: 'Fullstack',
    ui_ux: 'UI/UX',
    reviewer: 'Reviewer',
    client: 'Klien',
};

export function formatTaskStatusLabel(status?: string): string {
    if (!status) return 'Diperbarui';
    return (
        TASK_STATUS_LABELS[status.toLowerCase()] ??
        status.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
    );
}

export function formatProjectRoleLabel(role?: string): string {
    if (!role) return 'Anggota';
    return (
        PROJECT_ROLE_LABELS[role.toLowerCase()] ??
        role.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
    );
}

export function getNotificationPresentation(
    notification: Notification,
): NotificationPresentation {
    const data = notification.data;

    switch (data.action) {
        case 'assigned':
            return {
                title: data.task_title || 'Tugas Baru Ditugaskan',
                description: data.project_name
                    ? `Tugas baru pada proyek ${data.project_name} ditugaskan kepada Anda.`
                    : 'Anda mendapatkan penugasan baru di ruang kerja.',
                contextBadge: data.project_name || null,
                category: 'Penugasan',
                icon: 'CheckSquare',
                tone: 'teal',
            };

        case 'comment':
            return {
                title: `${data.author_name || 'Rekan tim'} mengomentari "${data.task_title || 'Tugas'}"`,
                description: data.project_name
                    ? `Diskusi baru pada proyek ${data.project_name}.`
                    : 'Komentar baru pada tugas yang Anda ikuti.',
                quote: data.comment_preview || null,
                contextBadge: data.project_name || null,
                category: 'Komentar',
                icon: 'MessageSquare',
                tone: 'teal',
            };

        case 'status_changed': {
            const fromLabel = data.old_status
                ? formatTaskStatusLabel(data.old_status)
                : null;
            const toLabel = data.new_status
                ? formatTaskStatusLabel(data.new_status)
                : null;
            const isReview = data.new_status === 'review';

            return {
                title: data.task_title || 'Status Tugas Diperbarui',
                description: data.project_name
                    ? `Status alur kerja pada proyek ${data.project_name} telah berubah.`
                    : 'Status alur kerja tugas telah diperbarui.',
                statusTransition:
                    fromLabel && toLabel && fromLabel !== toLabel
                        ? { from: fromLabel, to: toLabel }
                        : null,
                contextBadge: data.project_name || null,
                category: 'Alur Kerja',
                icon: 'RefreshCw',
                tone: isReview ? 'gold' : 'teal',
            };
        }

        case 'project_member_added': {
            const roleText = formatProjectRoleLabel(data.role);
            return {
                title: `Ditambahkan ke proyek "${data.project_name || 'Proyek'}"`,
                description: data.added_by_name
                    ? `${data.added_by_name} menambahkan Anda sebagai ${roleText}.`
                    : `Anda resmi bergabung sebagai ${roleText}.`,
                contextBadge: roleText,
                category: 'Proyek',
                icon: 'FolderKanban',
                tone: 'teal',
            };
        }

        case 'project_ownership_transferred': {
            const isNewOwner = data.role === 'new_owner';
            return {
                title: `Kepemilikan proyek "${data.project_name || 'Proyek'}" dialihkan`,
                description: isNewOwner
                    ? `${data.transferred_by_name || 'Administrator'} menetapkan Anda sebagai pemilik baru proyek ini.`
                    : `Kepemilikan proyek dialihkan kepada ${data.new_owner_name || 'pemilik baru'}.`,
                contextBadge: isNewOwner ? 'Pemilik Baru' : 'Alih Kepemilikan',
                category: 'Proyek',
                icon: 'Users',
                tone: 'gold',
            };
        }

        case 'user_updated':
            return {
                title: 'Informasi akun Anda diperbarui',
                description: data.changed_fields
                    ? `${data.updated_by_name || 'Administrator'} memperbarui ${data.changed_fields}.`
                    : `${data.updated_by_name || 'Administrator'} memperbarui detail akun Anda.`,
                contextBadge: 'Akun',
                category: 'Sistem',
                icon: 'Shield',
                tone: 'neutral',
            };

        default:
            return {
                title: 'Pemberitahuan Sistem',
                description:
                    'Aktivitas terbaru tercatat pada akun ruang kerja Anda.',
                category: 'Sistem',
                icon: 'Bell',
                tone: 'neutral',
            };
    }
}

export function formatNotificationTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = Math.max(0, now.getTime() - date.getTime());
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'Baru saja';
    if (diffMins < 60) return `${diffMins} menit lalu`;
    if (diffHours < 24) return `${diffHours} jam lalu`;
    if (diffDays === 1) return 'Kemarin';
    if (diffDays < 7) return `${diffDays} hari lalu`;

    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export function formatNotificationClock(dateString: string): string {
    try {
        return new Date(dateString).toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return '';
    }
}

export function groupNotificationsByDate(
    items: Notification[],
): NotificationDateGroup[] {
    const now = new Date();
    const startOfToday = new Date(
        now.getFullYear(),
        now.getMonth(),
        now.getDate(),
    ).getTime();
    const startOfYesterday = startOfToday - 86400000;
    const startOfWeek = startOfToday - 6 * 86400000;

    const buckets: Record<NotificationDateGroup['key'], NotificationDateGroup> =
        {
            today: { key: 'today', label: 'Hari Ini', items: [] },
            yesterday: { key: 'yesterday', label: 'Kemarin', items: [] },
            week: { key: 'week', label: '7 Hari Terakhir', items: [] },
            older: { key: 'older', label: 'Lebih Lama', items: [] },
        };

    for (const item of items) {
        const ts = new Date(item.created_at).getTime();
        if (ts >= startOfToday) {
            buckets.today.items.push(item);
        } else if (ts >= startOfYesterday) {
            buckets.yesterday.items.push(item);
        } else if (ts >= startOfWeek) {
            buckets.week.items.push(item);
        } else {
            buckets.older.items.push(item);
        }
    }

    return (['today', 'yesterday', 'week', 'older'] as const)
        .map((key) => buckets[key])
        .filter((group) => group.items.length > 0);
}
