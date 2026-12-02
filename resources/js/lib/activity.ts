const STATUS_LABELS: Record<string, string> = {
    todo: 'To Do',
    in_progress: 'Sedang Dikerjakan',
    review: 'Review',
    done: 'Selesai',
};

export const REVIEW_STATUS_LABELS: Record<string, string> = {
    approved: 'Disetujui',
    revision: 'Perlu Revisi',
    rejected: 'Ditolak',
};

export const ACTIVITY_LABELS: Record<string, string> = {
    'task.created': 'Tugas dibuat',
    'task.updated': 'Tugas diperbarui',
    'task.deleted': 'Tugas dihapus',
    'comment.created': 'Komentar ditambahkan',
    'comment.updated': 'Komentar diedit',
    'comment.deleted': 'Komentar dihapus',
    started: 'Pekerjaan dimulai',
    submitted_review: 'Dikirim untuk review',
    approved: 'Disetujui reviewer',
    revision_requested: 'Revisi diminta',
    rejected: 'Ditolak reviewer',
    'task.reassigned': 'Penugasan diubah',
    status_changed: 'Status diubah',
};

/** Label Bahasa Indonesia untuk jenis aktivitas; fallback ke slug asli. */
export function getActivityLabel(type: string): string {
    return ACTIVITY_LABELS[type] ?? type;
}

/** Decode literal "\u2192" (log lama) jadi → dan map slug status jadi label,
 *  hanya di dalam pola (status: ... → ...) agar tidak mengubah judul tugas. */
export function formatActivityText(text: string): string {
    return text
        .replace(/\\u2192/g, '→')
        .replace(
            /\b(todo|in_progress|review|done)\b/g,
            (slug) => STATUS_LABELS[slug] ?? slug,
        )
        .replace(/\breview_status\b/g, 'status review');
}

/** Hapus parenthetical (field: old → new) dari akhir description
 *  demi komponen yang sudah menampilkan detail perubahan terstruktur. */
export function activityDescription(text: string): string {
    return formatActivityText(text).replace(/\s*\([^()]*→[^()]*\)\s*$/, '');
}

/** Format nilai old/new: field=status → label Indonesia, field lain → decode arrow. */
export function formatActivityValue(
    field: string | null,
    value: string | null,
): string {
    if (!value) return '';

    if (field === 'status') {
        return STATUS_LABELS[value] ?? formatActivityText(value);
    }

    if (field === 'review_status') {
        return REVIEW_STATUS_LABELS[value] ?? value;
    }

    return formatActivityText(value);
}
