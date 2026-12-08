import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { formatDate } from '../../lib/format';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Verification = {
    id: number;
    status: string;
    evidence: string[] | null;
    note?: string | null;
    created_at: string;
    reviewed_at?: string | null;
    shop: { id: number; name: string; verification_status: string; verified: boolean; owner?: { name: string; email: string } | null };
    submitter: { name: string; email: string };
    reviewer?: { name: string } | null;
};
type HistoryItem = { event: string; label: string; at: string; note?: string | null };
type Props = SharedProps & Record<string, unknown> & { verification: Verification; history: HistoryItem[] };

function statusTone(status: string): string {
    if (status === 'approved') return 'bg-emerald-50 text-emerald-700';
    if (status === 'rejected') return 'bg-red-50 text-red-700';
    return 'bg-amber-50 text-amber-700';
}

export default function VerificationDetail() {
    const { verification, history, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const form = useForm({ decision: 'approved', note: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/verifications/${verification.id}/review`);
    };
    const evidence = verification.evidence ?? [];

    return <AdminLayout title={t(locale, 'verificationDetails')}><section className="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-8">
        <Link href="/admin/verifications" className="text-sm font-bold text-primary-700">← {t(locale, 'allVerifications')}</Link>
        <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-primary-600">{t(locale, 'adminModeration')}</p>
                <h1 className="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">{verification.shop.name}</h1>
                <p className="mt-1 text-sm text-gray-500">{verification.submitter.name} · {verification.submitter.email}</p>
                {verification.shop.owner && <p className="mt-1 text-sm text-gray-500">{t(locale, 'shopOwnerLabel')} {verification.shop.owner.name} · {verification.shop.owner.email}</p>}
            </div>
            <span className={`h-fit rounded-full px-3 py-1 text-xs font-semibold capitalize ${statusTone(verification.status)}`}>{verification.status}</span>
        </div>
        {flash?.success && <div className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{flash.success}</div>}

        <div className="mt-6 grid gap-6 lg:grid-cols-[1.2fr_.8fr]">
            <div className="space-y-6">
                <section className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                    <h2 className="text-lg font-semibold text-gray-900">{t(locale, 'evidenceHeading')}</h2>
                    {evidence.length === 0 && <p className="mt-3 text-sm text-gray-500">{t(locale, 'noEvidence')}</p>}
                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                        {evidence.map((url) => <a key={url} href={url} target="_blank" rel="noreferrer" className="group overflow-hidden rounded-xl ring-1 ring-gray-200">
                            <img src={url} alt={t(locale, 'evidenceAlt')} className="aspect-[4/3] w-full object-cover transition group-hover:opacity-90" loading="lazy" />
                            <span className="block truncate bg-gray-50 px-3 py-2 text-xs font-semibold text-primary-700">{url}</span>
                        </a>)}
                    </div>
                </section>

                {verification.status === 'pending' && <section className="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                    <h2 className="text-lg font-semibold text-gray-900">{t(locale, 'reviewRequest')}</h2>
                    <form onSubmit={submit} className="mt-4 space-y-3">
                        <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                            <select value={form.data.decision} onChange={(e) => form.setData('decision', e.target.value)} className="rounded-lg border-gray-300 text-sm">
                                <option value="approved">{t(locale, 'approve')}</option>
                                <option value="rejected">{t(locale, 'reject')}</option>
                            </select>
                            <input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder={t(locale, 'reviewNote')} className="rounded-lg border-gray-300 text-sm" />
                        </div>
                        {Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600">{error}</p>)}
                        <button disabled={form.processing} className="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-50">{t(locale, 'saveReview')}</button>
                    </form>
                </section>}
            </div>

            <section className="h-fit rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 className="text-lg font-semibold text-gray-900">{t(locale, 'statusHistory')}</h2>
                <ol className="mt-4 space-y-4 border-l-2 border-gray-100 pl-4">
                    {history.map((item) => <li key={`${item.event}-${item.at}`} className="relative">
                        <span className={`absolute -left-[1.4rem] top-1 h-3 w-3 rounded-full ring-4 ring-white ${item.event === 'approved' ? 'bg-emerald-500' : item.event === 'rejected' ? 'bg-red-500' : 'bg-amber-500'}`} />
                        <p className="text-sm font-semibold text-gray-900">{item.label}</p>
                        <p className="text-xs text-gray-500">{formatDate(item.at)}</p>
                        {item.note && <p className="mt-1 text-sm text-gray-600">{item.note}</p>}
                    </li>)}
                </ol>
                <div className="mt-5 border-t border-gray-100 pt-4 text-sm text-gray-600">
                    <p>{t(locale, 'shopStatus')} <span className="font-semibold capitalize">{verification.shop.verification_status}</span>{verification.shop.verified ? ` · ${t(locale, 'verified')}` : ''}</p>
                    {verification.reviewer && <p className="mt-1">{t(locale, 'reviewedBy')} {verification.reviewer.name}{verification.reviewed_at ? ` · ${formatDate(verification.reviewed_at)}` : ''}</p>}
                </div>
            </section>
        </div>
    </section></AdminLayout>;
}
