import { Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { t, type I18nKey, type Locale } from './i18n';

/** A row action as served by the backend: the method is part of the data. */
export type RowAction = { label: string; href: string; method?: 'get' | 'post' | 'delete' };

/**
 * Run a server-defined row action with the method the server asked for.
 * Previously several row pages ignored `method` and always called
 * router.post(), so GET (edit) and DELETE actions hit POST routes and
 * failed or did the wrong thing.
 */
export function runRowAction(action: RowAction, locale: Locale): void {
    if (action.method === 'get') {
        router.get(action.href);
    } else if (action.method === 'delete') {
        if (window.confirm(t(locale, 'confirmDelete'))) router.delete(action.href);
    } else {
        router.post(action.href);
    }
}

const STATUS_KEYS: Record<string, I18nKey> = {
    active: 'statusActive',
    suspended: 'statusSuspended',
    banned: 'statusBanned',
    verified: 'statusVerified',
    approved: 'statusApproved',
    rejected: 'statusRejected',
    hidden: 'statusHidden',
    inactive: 'statusInactive',
    sold: 'statusSold',
    pending: 'statusPending',
    confirmed: 'statusConfirmed',
    preparing: 'statusPreparing',
    shipped: 'statusShipped',
    delivered: 'statusDelivered',
    completed: 'statusCompleted',
    cancelled: 'statusCancelled',
};

/** Translate a raw status string instead of rendering English in the UI. */
export function statusLabel(locale: Locale, status?: string | null): string {
    if (!status) return '';
    const key = STATUS_KEYS[status.toLowerCase()];
    return key ? t(locale, key) : status.replaceAll('_', ' ');
}

/**
 * A row title that is a real link only when the server gave one.
 * Rows without a detail page used to render `<Link href="#">`, a dead
 * link that scrolled to the top; they now render as plain text.
 */
export function RowLink({ href, className, children }: { href?: string; className?: string; children: ReactNode }) {
    if (!href) return <span className={className}>{children}</span>;
    return <Link href={href} className={className}>{children}</Link>;
}
