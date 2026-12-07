import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { BarChart3, Flag, ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { formatDate, formatNumber } from '../../lib/format';
import { t, useLocale, type I18nKey } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Card = { label: string; value: string | number };

type ReportRow = {
    id: number;
    reason: string;
    description?: string | null;
    status: string;
    created_at: string;
    resolution_note?: string | null;
    reporter: { name: string };
    product?: { id: number; title: string } | null;
    shop?: { id: number; name: string } | null;
    reported_user?: { id: number; name: string } | null;
    order?: { id: number; order_number: string } | null;
};

type Props = SharedProps & Record<string, unknown> & {
    cards: Card[];
    counts: { pending: number; resolved: number; dismissed: number };
    reports: { data: ReportRow[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { status: string; type: string };
};

const cardKey: Record<string, I18nKey> = {
    Orders: 'totalOrders',
    GMV: 'gmv',
    'Active users': 'activeUsers',
    'Verified shops': 'verifiedShops',
};

function reportTarget(row: ReportRow): { type: string; label: string } {
    if (row.product) return { type: 'product', label: row.product.title };
    if (row.shop) return { type: 'shop', label: row.shop.name };
    if (row.order) return { type: 'order', label: `#${row.order.order_number}` };
    return { type: 'user', label: row.reported_user?.name ?? 'Unknown user' };
}

function statusTone(status: string): string {
    if (status === 'resolved') return 'bg-emerald-50 text-emerald-700';
    if (status === 'dismissed') return 'bg-gray-100 text-gray-600';
    return 'bg-amber-50 text-amber-700';
}

function ReviewForm({ report }: { report: ReportRow }) {
    const form = useForm({ decision: 'resolved', note: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/reports/${report.id}/review`);
    };
    return <form onSubmit={submit} className="mt-4 border-t border-gray-100 pt-4">
        <div className="grid gap-3 sm:grid-cols-[10rem_1fr_auto]">
            <select value={form.data.decision} onChange={(e) => form.setData('decision', e.target.value)} className="rounded-lg border-gray-300 text-sm">
                <option value="resolved">Resolve</option>
                <option value="dismissed">Dismiss</option>
            </select>
            <input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Resolution note (optional)" className="rounded-lg border-gray-300 text-sm" />
            <button disabled={form.processing} className="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-50">Save review</button>
        </div>
        {Object.values(form.errors).map((error) => <p key={error} className="mt-2 text-sm text-red-600">{error}</p>)}
    </form>;
}

/**
 * Dedicated admin reports page: platform summary cards plus the abuse
 * report moderation queue, filterable by status and reported type.
 */
export default function AdminReports() {
    const { cards, counts, reports, filters, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [status, setStatus] = useState(filters.status);
    const [type, setType] = useState(filters.type);
    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        const query: Record<string, string> = {};
        if (status !== 'all') query.status = status;
        if (type !== 'all') query.type = type;
        router.get('/admin/reports', query, { preserveState: true, replace: true });
    };

    return <AdminLayout title={t(locale, 'reports')}><section className="mx-auto max-w-7xl">
        <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'adminControl')}</p>
        <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'reports')}</h1>
        <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'platformReports')}</p>
        {flash?.success && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash.success}</div>}
        {cards.length > 0 && <div className="mt-7 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{cards.map((card, index) => <div key={card.label} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100"><div className="flex items-center justify-between"><p className="text-sm text-gray-500">{cardKey[card.label] ? t(locale, cardKey[card.label]) : card.label}</p><span className={`rounded-xl p-2 ${index % 2 ? 'bg-violet-50 text-violet-700' : 'bg-primary-50 text-primary-700'}`}><BarChart3 size={19} /></span></div><p className="mt-4 text-2xl font-black text-gray-950">{typeof card.value === 'number' ? formatNumber(card.value) : card.value}</p></div>)}</div>}

        <div className="mt-10 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 className="flex items-center gap-2 text-xl font-black text-gray-950"><Flag size={20} className="text-red-600" />Abuse reports</h2>
                <p className="mt-1 text-sm text-gray-500">{counts.pending} pending · {counts.resolved} resolved · {counts.dismissed} dismissed</p>
            </div>
            <form onSubmit={applyFilters} className="flex flex-wrap items-center gap-2">
                <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Filter by status" className="rounded-lg border-gray-300 text-sm">
                    <option value="all">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="resolved">Resolved</option>
                    <option value="dismissed">Dismissed</option>
                </select>
                <select value={type} onChange={(e) => setType(e.target.value)} aria-label="Filter by type" className="rounded-lg border-gray-300 text-sm">
                    <option value="all">All types</option>
                    <option value="product">Product</option>
                    <option value="shop">Shop</option>
                    <option value="user">User</option>
                    <option value="order">Order</option>
                </select>
                <button className="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Apply</button>
            </form>
        </div>

        <div className="mt-5 space-y-4">
            {reports.data.map((report) => {
                const target = reportTarget(report);
                return <article key={report.id} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 sm:p-6">
                    <div className="flex flex-wrap justify-between gap-4">
                        <div>
                            <h3 className="font-bold text-gray-900"><span className="capitalize text-gray-500">{target.type}:</span> {target.label}</h3>
                            <p className="mt-1 text-sm text-gray-500">Reported by {report.reporter.name}{report.reported_user && target.type !== 'user' ? ` · Against ${report.reported_user.name}` : ''} · {formatDate(report.created_at)}</p>
                        </div>
                        <span className={`h-fit rounded-full px-3 py-1 text-xs font-semibold capitalize ${statusTone(report.status)}`}>{report.status}</span>
                    </div>
                    <p className="mt-3 text-sm font-semibold text-gray-700">Reason: <span className="font-normal capitalize">{report.reason.replaceAll('_', ' ')}</span></p>
                    {report.description && <p className="mt-1 text-sm text-gray-600">{report.description}</p>}
                    {report.resolution_note && <p className="mt-2 rounded-lg bg-gray-50 p-3 text-sm text-gray-600">Resolution: {report.resolution_note}</p>}
                    {report.status === 'pending' && <ReviewForm report={report} />}
                </article>;
            })}
            {reports.data.length === 0 && <div className="rounded-2xl bg-white p-14 text-center shadow-sm ring-1 ring-gray-100"><Flag className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{t(locale, 'nothingHere')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'newActivityHint')}</p></div>}
        </div>
        <div className="mt-6 flex flex-wrap gap-2">{reports.links.map((link) => link.url && <a key={link.label} href={link.url} className={`rounded-lg px-3 py-2 text-sm ${link.active ? 'bg-primary-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200'}`} dangerouslySetInnerHTML={{ __html: link.label }} />)}</div>
        <div className="mt-5 flex items-center gap-2 rounded-2xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-800"><ShieldCheck size={18} /><span>{t(locale, 'adminNote')}</span></div>
    </section></AdminLayout>;
}
