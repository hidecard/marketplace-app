import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Search, Users } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Row = { id: number | string; title: string; meta?: string; href?: string };

type Props = SharedProps & Record<string, unknown> & { rows: Row[]; flash?: string };

/**
 * Dedicated seller customers page. Previously served by the generic
 * Seller/Operations screen; the controller now renders this page with the
 * same rows (buyers with an order count in `meta`).
 */
export default function Customers() {
    const { rows, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [query, setQuery] = useState('');
    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        if (!needle) return rows;
        return rows.filter((row) => `${row.title} ${row.meta ?? ''}`.toLowerCase().includes(needle));
    }, [rows, query]);

    return <AppLayout><section className="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'sellerWorkspace')}</p>
        <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'customers')}</h1>
        <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'customerListHint')}</p>
        {flash && <div className="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{flash}</div>}
        <div className="mt-6 flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2.5 shadow-sm">
            <Search size={18} className="shrink-0 text-gray-400" />
            <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t(locale, 'searchPlaceholder')} className="w-full border-0 text-sm outline-none" aria-label={t(locale, 'search')} />
        </div>
        <div className="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <h2 className="font-bold text-gray-900">{t(locale, 'customers')}</h2>
                <p className="text-xs text-gray-500">{filtered.length} {filtered.length === 1 ? t(locale, 'recordAvailable') : t(locale, 'recordsAvailable')}</p>
            </div>
            {filtered.length === 0 ? <div className="p-14 text-center"><Users className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{query ? t(locale, 'noMatchingRecords') : t(locale, 'nothingHere')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'newActivityHint')}</p></div> : <div className="divide-y divide-gray-100">{filtered.map((row) => <div key={String(row.id)} className="flex items-center gap-3 px-5 py-4 hover:bg-gray-50"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><Users size={19} /></span><Link href={row.href || '#'} className="min-w-0 flex-1"><span className="block truncate font-bold text-gray-900">{row.title}</span><span className="mt-1 block truncate text-sm text-gray-500">{row.meta}</span></Link></div>)}</div>}
        </div>
    </section></AppLayout>;
}
