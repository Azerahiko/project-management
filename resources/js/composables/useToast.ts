import { ref, type Ref } from 'vue';

export type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface ToastAction {
    label: string;
    onClick: () => void;
}

export interface ToastOptions {
    desktop?: boolean;
    tag?: string;
}

export interface Toast {
    id: number;
    type: ToastType;
    title: string;
    message?: string;
    duration?: number;
    action?: ToastAction;
    desktop?: boolean;
    tag?: string;
}

const toasts = ref<Toast[]>([]);
const timers = new Map<number, ReturnType<typeof setTimeout>>();
const startedAt = new Map<number, number>();
const remaining = new Map<number, number>();
const MAX_VISIBLE_TOASTS = 4;
let idCounter = 0;

function dispatchDesktopNotification(toast: Omit<Toast, 'id'>): void {
    if (toast.desktop === false) {
        return;
    }

    if (
        typeof window === 'undefined' ||
        !('Notification' in window) ||
        Notification.permission !== 'granted'
    ) {
        return;
    }

    try {
        const nativeNotif = new window.Notification(toast.title, {
            body: toast.message || undefined,
            icon: '/images/logo-mark.png',
            tag: toast.tag,
        });

        nativeNotif.onclick = () => {
            window.focus();
            nativeNotif.close();
            if (toast.action) {
                toast.action.onClick();
            }
        };
    } catch (e) {
        console.error('[WebNotification] Failed to show OS notification:', e);
    }
}

function startTimer(id: number, duration: number): void {
    startedAt.set(id, Date.now());
    remaining.set(id, duration);
    timers.set(
        id,
        setTimeout(() => removeToast(id), duration),
    );
}

function addToast(toast: Omit<Toast, 'id'>): number {
    const id = ++idCounter;
    const duration = toast.duration ?? 4200;

    while (toasts.value.length >= MAX_VISIBLE_TOASTS) {
        const oldest = toasts.value[0];
        if (!oldest) break;
        removeToast(oldest.id);
    }

    toasts.value.push({ ...toast, id, duration });

    if (duration > 0) {
        startTimer(id, duration);
    }

    dispatchDesktopNotification(toast);

    return id;
}

function removeToast(id: number): void {
    const timer = timers.get(id);
    if (timer !== undefined) {
        clearTimeout(timer);
    }

    timers.delete(id);
    startedAt.delete(id);
    remaining.delete(id);

    const idx = toasts.value.findIndex((t) => t.id === id);
    if (idx !== -1) toasts.value.splice(idx, 1);
}

function pauseToast(id: number): void {
    const timer = timers.get(id);
    if (timer === undefined) {
        return;
    }

    clearTimeout(timer);
    timers.delete(id);

    const started = startedAt.get(id) ?? Date.now();
    const left = Math.max(0, (remaining.get(id) ?? 0) - (Date.now() - started));

    remaining.set(id, left);
    startedAt.delete(id);
}

function resumeToast(id: number): void {
    const toast = toasts.value.find((item) => item.id === id);

    if (!toast || !toast.duration || toast.duration <= 0) {
        return;
    }

    const left = remaining.get(id) ?? toast.duration;

    if (left <= 0) {
        removeToast(id);
        return;
    }

    startTimer(id, left);
}

export function useToast() {
    function success(
        title: string,
        message?: string,
        duration?: number,
        action?: ToastAction,
        options?: ToastOptions,
    ): number {
        return addToast({
            type: 'success',
            title,
            message,
            duration,
            action,
            desktop: options?.desktop,
            tag: options?.tag,
        });
    }

    function error(
        title: string,
        message?: string,
        duration?: number,
        action?: ToastAction,
        options?: ToastOptions,
    ): number {
        return addToast({
            type: 'error',
            title,
            message,
            duration,
            action,
            desktop: options?.desktop,
            tag: options?.tag,
        });
    }

    function warning(
        title: string,
        message?: string,
        duration?: number,
        action?: ToastAction,
        options?: ToastOptions,
    ): number {
        return addToast({
            type: 'warning',
            title,
            message,
            duration,
            action,
            desktop: options?.desktop,
            tag: options?.tag,
        });
    }

    function info(
        title: string,
        message?: string,
        duration?: number,
        action?: ToastAction,
        options?: ToastOptions,
    ): number {
        return addToast({
            type: 'info',
            title,
            message,
            duration,
            action,
            desktop: options?.desktop,
            tag: options?.tag,
        });
    }

    function dismiss(id: number): void {
        removeToast(id);
    }

    function pause(id: number): void {
        pauseToast(id);
    }

    function resume(id: number): void {
        resumeToast(id);
    }

    return {
        toasts: toasts as Ref<Toast[]>,
        success,
        error,
        warning,
        info,
        dismiss,
        pause,
        resume,
    };
}
