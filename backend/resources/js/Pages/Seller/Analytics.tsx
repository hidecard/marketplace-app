import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, BarChart3 } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate, formatNumber } from '../../lib/format';
import { t, useLocale, type I18nKey } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Row = { id: number | string; title: string; meta?: string; href?: string };
type Card = { label: string; value: string | number };

type Props = SharedProps & Record<string, unknown> & { rows: Row[]; cards: Card[]; flash?: string };

const cardKey: Record<string, I18nKey> = {
    Orders: 'totalOrders',
    Revenue: 'totalRevenue',
    Pending: 'pendingOrders',
    Customers: 'totalCustomers',
};

/**
 * Dedicated seller analytics page. Previously served by the generic
 * Seller/Operations screen; the controller now renders this page with the
 * same summary cards and per-day rows.
 */
export default function Analytics() {
    const { rows, cards, flash } = usePage<Props>().props;
    const [locale] = useLocale();

    return <AppLayout><section className="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'sellerWorkspace')}</p>
        <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'analytics')}</h1>
        <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'salesOverview')}</p>
        {flash && <div className="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{flash}</div>}
        {cards.length > 0 && <div className="mt-7 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{cards.map((card, index) => <div key={card.label} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100"><div className="flex items-center justify-between"><p className="text-sm text-gray-500">{cardKey[card.label] ? t(locale, cardKey[card.label]) : card.label}</p><span className={`rounded-xl p-2 ${index % 2 ? 'bg-violet-50 text-violet-700' : 'bg-primary-50 text-primary-700'}`}><BarChart3 size={19} /></span></div><p className="mt-4 text-2xl font-black text-gray-950">{typeof card.value === 'number' ? formatNumber(card.value) : card.value}</p></div>)}</div>}
        <div className="mt-7 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <h2 className="font-bold text-gray-900">{t(locale, 'ordersByDay')}</h2>
                <p className="text-xs text-gray-500">{rows.length} {rows.length === 1 ? t(locale, 'recordAvailable') : t(locale, 'recordsAvailable')}</p>
            </div>
            {rows.length === 0 ? <div className="p-8 text-center sm:p-14"><BarChart3 className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{t(locale, 'nothingHere')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'newActivityHint')}</p></div> : <div className="divide-y divide-gray-100">{rows.map((row) => <Link key={String(row.id)} href={row.href || '/seller/orders'} className="flex items-center gap-3 px-5 py-4 transition hover:bg-gray-50"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><BarChart3 size={19} /></span><span className="min-w-0 flex-1"><span className="block truncate font-bold text-gray-900">{formatDate(String(row.id)) || row.title}</span><span className="mt-1 block truncate text-sm text-gray-500">{row.meta}</span></span><ArrowRight size={17} className="shrink-0 text-gray-300" /></Link>)}</div>}
        </div>
    </section></AppLayout>;
}
