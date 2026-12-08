import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Package, Plus, Search, ShieldCheck } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import { t, useLocale } from '../../../lib/i18n';
import type { SharedProps } from '../../../types';

type Action = { label: string; href: string; method?: 'get' | 'post' | 'delete' };
type Row = { id: number | string; title: string; meta?: string; href?: string; actions?: Action[]; status?: string };

type Props = SharedProps & Record<string, unknown> & { rows: Row[]; flash?: string };

const statusTone = (status?: string) => {
    if (!status) return 'bg-gray-100 text-gray-600';
    if (status === 'active') return 'bg-emerald-50 text-emerald-700';
    if (status === 'hidden') return 'bg-amber-50 text-amber-700';
    return 'bg-red-50 text-red-700';
};

const runAction = (action: Action, locale: 'en' | 'my') => {
    if (action.method === 'get') {
        router.get(action.href);
    } else if (action.method === 'delete') {
        if (window.confirm(t(locale, 'confirmDelete'))) router.delete(action.href);
    } else {
        router.post(action.href);
    }
};

/**
 * Dedicated admin products page. Previously served by the generic
 * Admin/Operations screen; the controller now renders this page with the
 * same rows (title, seller, price, stock, status) and the existing
 * Hide/Show status and Delete actions, plus search and a link to the
 * existing Admin/Products/Form create page.
 */
export default function AdminProducts() {
    const { rows, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [query, setQuery] = useState('');
    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        if (!needle) return rows;
        return rows.filter((row) => `${row.title} ${row.meta ?? ''}`.toLowerCase().includes(needle));
    }, [rows, query]);

    return <AdminLayout title={t(locale, 'products')}><section className="mx-auto max-w-7xl">
        <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'adminControl')}</p>
            <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'products')}</h1>
            <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'manageProducts')}</p></div>
            <Link href="/admin/products/create" className="inline-flex items-center gap-2 rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700"><Plus size={16} />{t(locale, 'addProduct')}</Link>
        </div>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        <div className="mt-6 flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2.5 shadow-sm">
            <Search size={18} className="shrink-0 text-gray-400" />
            <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t(locale, 'searchPlaceholder')} className="w-full border-0 text-sm outline-none" aria-label={t(locale, 'search')} />
        </div>
        <div className="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <h2 className="font-bold text-gray-900">{t(locale, 'products')}</h2>
                <p className="text-xs text-gray-500">{filtered.length} {filtered.length === 1 ? t(locale, 'recordAvailable') : t(locale, 'recordsAvailable')}</p>
            </div>
            {filtered.length === 0 ? <div className="p-8 text-center sm:p-14"><Package className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{query ? t(locale, 'noMatchingRecords') : t(locale, 'nothingHere')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'newActivityHint')}</p></div> : <div className="divide-y divide-gray-100">{filtered.map((row) => <div key={String(row.id)} className="flex flex-col gap-3 px-5 py-4 transition hover:bg-gray-50 sm:flex-row sm:items-center"><Link href={row.href || '#'} className="flex min-w-0 flex-1 items-center gap-3"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><Package size={19} /></span><span className="min-w-0"><span className="block truncate font-bold text-gray-900">{row.title}</span><span className="mt-1 block truncate text-sm text-gray-500">{row.meta}</span></span></Link><div className="flex flex-wrap items-center gap-2 pl-14 sm:pl-0">{row.status && <span className={`rounded-full px-2.5 py-1 text-xs font-bold capitalize ${statusTone(row.status)}`}>{row.status}</span>}{row.actions?.map((action) => <button key={action.href} onClick={() => runAction(action, locale)} className="inline-flex min-h-11 items-center rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700">{action.label}</button>)}</div></div>)}</div>}
        </div>
        <div className="mt-5 flex items-center gap-2 rounded-2xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-800"><ShieldCheck size={18} /><span>{t(locale, 'adminNote')}</span></div>
    </section></AdminLayout>;
}
