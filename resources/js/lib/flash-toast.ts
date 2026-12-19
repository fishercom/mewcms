import { toast } from 'sonner';

export interface FlashMessages {
    id?: string | null;
    success?: string | null;
    error?: string | null;
    warning?: string | null;
    info?: string | null;
}

let lastFlashId: string | null = null;

/**
 * Displays server-flashed messages from Inertia shared props as Sonner toasts.
 * Deduplicates by `flash.id` so repeated identical saves still fire once per
 * request without ever double-rendering.
 */
export function showFlashToast(flash?: FlashMessages | null): void {
    if (!flash) {
        return;
    }

    const id = flash.id ?? null;
    if (id && id === lastFlashId) {
        return;
    }

    const hasAny = Boolean(flash.success || flash.error || flash.warning || flash.info);
    if (!hasAny) {
        return;
    }

    if (id) {
        lastFlashId = id;
    }

    if (flash.success) {
        toast.success(flash.success, id ? { id: `${id}-success` } : undefined);
    }

    if (flash.error) {
        toast.error(flash.error, { ...(id ? { id: `${id}-error` } : {}), duration: 6000 });
    }

    if (flash.warning) {
        toast.warning(flash.warning, { ...(id ? { id: `${id}-warning` } : {}), duration: 5000 });
    }

    if (flash.info) {
        toast.info(flash.info, id ? { id: `${id}-info` } : undefined);
    }
}
