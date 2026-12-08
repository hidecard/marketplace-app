import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ShieldCheck, ShoppingBag } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Action = { label: string; href: string; method?: 'get' | 'post' | 'delete' };
type Row = { id: number | string; title: string; meta?: string; href?: string; actions?: Action[]; status?: string };

type Props = SharedProps & Record<string, unknown> & { rows: Row[]; shop?: { name: string; verified: boolean } | null; flash?: string };

const statusTone = (status?: string) => {
    if (!status) return 'bg-gray-100 text-gray-600';
    if (['delivered', 'completed'].includes(status)) return 'bg-emerald-50 text-emerald-700';
    if (['pending', 'confirmed', 'preparing', 'shipped'].includes(status)) return 'bg-amber-50 text-amber-700';
    return 'bg-red-50 text-red-700';
};

/**
 * Dedicated seller orders page. Previously served by the generic
 * Seller/Operations screen; the controller now renders this page with the
 * same rows (order number, total, status) and the server-defined
 * next-status actions, plus a client-side status filter.
 */
export default function SellerOrders() {
    const { rows, shop, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [status, setStatus] = useState('all');
    const statuses = useMemo(() => Array.from(new Set(rows.map((row) => row.status).filter((value): value is string => Boolean(value)))), [rows]);
    const filtered = status === 'all' ? rows : rows.filter((row) => row.status === status);

    return <AppLayout><section className="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'sellerWorkspace')}</p>
            <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'customerOrders')}</h1>
            <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'manageOrders')}</p></div>
            {shop && <div className="rounded-2xl bg-white px-4 py-3 text-right shadow-sm ring-1 ring-gray-100"><p className="text-xs font-semibold uppercase tracking-wider text-gray-400">{t(locale, 'currentShop')}</p><p className="mt-1 font-bold text-gray-900">{shop.name}</p><span className={`mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-bold ${shop.verified ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>{shop.verified ? t(locale, 'verified') : t(locale, 'verificationRequired')}</span></div>}
        </div>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        {statuses.length > 0 && <div className="mt-6 flex flex-wrap gap-2">
            <button onClick={() => setStatus('all')} className={`rounded-full px-3 py-1.5 text-xs font-bold ${status === 'all' ? 'bg-primary-600 text-white' : 'border border-gray-200 bg-white text-gray-600 hover:border-primary-200 hover:text-primary-700'}`}>{t(locale, 'allStatuses')}</button>
            {statuses.map((value) => <button key={value} onClick={() => setStatus(value)} className={`rounded-full px-3 py-1.5 text-xs font-bold capitalize ${status === value ? 'bg-primary-600 text-white' : 'border border-gray-200 bg-white text-gray-600 hover:border-primary-200 hover:text-primary-700'}`}>{value}</button>)}
        </div>}
        <div className="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <h2 className="font-bold text-gray-900">{t(locale, 'customerOrders')}</h2>
                <p className="text-xs text-gray-500">{filtered.length} {filtered.length === 1 ? t(locale, 'recordAvailable') : t(locale, 'recordsAvailable')}</p>
            </div>
            {filtered.length === 0 ? <div className="p-8 text-center sm:p-14"><ShoppingBag className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{t(locale, 'nothingHere')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'newActivityHint')}</p></div> : <div className="divide-y divide-gray-100">{filtered.map((row) => <div key={String(row.id)} className="flex flex-col gap-3 px-5 py-4 transition hover:bg-gray-50 sm:flex-row sm:items-center"><Link href={row.href || '#'} className="flex min-w-0 flex-1 items-center gap-3"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><ShoppingBag size={19} /></span><span className="min-w-0"><span className="block truncate font-bold text-gray-900">{row.title}</span><span className="mt-1 block truncate text-sm text-gray-500">{row.meta}</span></span></Link><div className="flex flex-wrap items-center gap-2 pl-14 sm:pl-0">{row.status && <span className={`rounded-full px-2.5 py-1 text-xs font-bold capitalize ${statusTone(row.status)}`}>{row.status}</span>}{row.actions?.map((action) => <button key={action.href} onClick={() => router.post(action.href)} className="inline-flex min-h-11 items-center rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700">{action.label}</button>)}</div></div>)}</div>}
        </div>
    </section></AppLayout>;
}
