import type { ChatUser } from '@/types';

export interface MessageTextSegment {
    type: 'text' | 'mention' | 'self' | 'link';
    text: string;
    href?: string;
}

export const QUICK_EMOJIS = [
    '👍',
    '✅',
    '🎉',
    '🚀',
    '💡',
    '🙏',
    '👀',
    '🔥',
    '📌',
    '⚡',
    '🙌',
    '👌',
] as const;

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export function formatClockTime(iso: string): string {
    try {
        return new Date(iso).toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return '';
    }
}

export function formatDateKey(iso: string): string {
    const d = new Date(iso);
    return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`;
}

export function formatDateDivider(iso: string): string {
    const d = new Date(iso);
    const today = new Date();
    const yesterday = new Date(today);
    yesterday.setDate(yesterday.getDate() - 1);

    const isSameDay = (a: Date, b: Date): boolean =>
        a.getDate() === b.getDate() &&
        a.getMonth() === b.getMonth() &&
        a.getFullYear() === b.getFullYear();

    if (isSameDay(d, today)) return 'Hari Ini';
    if (isSameDay(d, yesterday)) return 'Kemarin';

    return d.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function tokenizeLinks(text: string): MessageTextSegment[] {
    const urlPattern = /(https?:\/\/[^\s<>"']+)/gi;
    const segments: MessageTextSegment[] = [];
    let lastIndex = 0;

    for (const match of text.matchAll(urlPattern)) {
        const index = match.index ?? 0;
        let rawUrl = match[0];

        const trailingMatch = rawUrl.match(/[.,!?;:)\]]+$/);
        let trailing = '';
        if (trailingMatch) {
            trailing = trailingMatch[0];
            rawUrl = rawUrl.slice(0, -trailing.length);
        }

        if (index > lastIndex) {
            segments.push({ type: 'text', text: text.slice(lastIndex, index) });
        }

        if (rawUrl) {
            segments.push({ type: 'link', text: rawUrl, href: rawUrl });
        }

        if (trailing) {
            segments.push({ type: 'text', text: trailing });
        }

        lastIndex = index + match[0].length;
    }

    if (lastIndex < text.length) {
        segments.push({ type: 'text', text: text.slice(lastIndex) });
    }

    return segments.length ? segments : [{ type: 'text', text }];
}

export function parseMessageSegments(
    body: string,
    mentionIds: number[],
    mentionableUsers: ChatUser[],
    currentUserId: number | null,
): MessageTextSegment[] {
    const users = [...mentionableUsers]
        .filter((user) => mentionIds.includes(user.id))
        .sort((a, b) => b.name.length - a.name.length);

    if (!users.length) {
        return tokenizeLinks(body);
    }

    const pattern = new RegExp(
        `@(${users.map((user) => escapeRegExp(user.name)).join('|')})`,
        'g',
    );
    const segments: MessageTextSegment[] = [];
    let lastIndex = 0;

    for (const match of body.matchAll(pattern)) {
        const index = match.index ?? 0;

        if (index > lastIndex) {
            segments.push(...tokenizeLinks(body.slice(lastIndex, index)));
        }

        const matchedUser = users.find((item) => item.name === match[1]);
        segments.push({
            type: matchedUser?.id === currentUserId ? 'self' : 'mention',
            text: match[0],
        });

        lastIndex = index + match[0].length;
    }

    if (lastIndex < body.length) {
        segments.push(...tokenizeLinks(body.slice(lastIndex)));
    }

    return segments;
}
