import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Flag } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { t, useLocale, type I18nKey } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Target = { type: string; id: number; label: string; meta: string; href: string | null };
type Props = SharedProps & Record<string, unknown> & { target: Target; reasons: string[] };

const reasonKeys: Record<string, I18nKey> = {
    spam: 'reportReasonSpam',
    fraud: 'reportReasonFraud',
    counterfeit: 'reportReasonCounterfeit',
    harassment: 'reportReasonHarassment',
    inappropriate_content: 'reportReasonInappropriate',
    other: 'reportReasonOther',
};

export default function CreateReport() {
    const { target, reasons, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const form = useForm({ reportable_type: target.type, reportable_id: target.id, reason: reasons[0] ?? 'other', details: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/reports');
    };

    return <AppLayout><section className="mx-auto max-w-2xl px-4 py-12 sm:px-6">
        <p className="text-sm font-bold uppercase tracking-widest text-primary-700">{t(locale, 'reportAbuse')}</p>
        <h1 className="mt-2 text-3xl font-black text-gray-950 sm:text-4xl">{t(locale, 'reportThis')} {target.type}</h1>
        <div className="mt-4 flex items-start gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <span className="rounded-xl bg-red-50 p-2 text-red-600"><Flag size={19} /></span>
            <div className="min-w-0"><p className="truncate font-bold text-gray-900">{target.label}</p><p className="mt-1 text-sm text-slate-500">{target.meta}</p></div>
        </div>
        {flash?.success && <p className="mt-6 rounded-xl bg-emerald-50 p-4 text-emerald-700">{flash.success}</p>}
        <form onSubmit={submit} className="mt-6 space-y-5 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <label className="block text-sm font-bold text-gray-900">{t(locale, 'reportReasonLabel')}
                <select value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300">
                    {reasons.map((reason) => <option key={reason} value={reason}>{reasonKeys[reason] ? t(locale, reasonKeys[reason]) : reason}</option>)}
                </select>
            </label>
            <label className="block text-sm font-bold text-gray-900">{t(locale, 'reportDetails')} <span className="font-normal text-slate-400">{t(locale, 'optional')}</span>
                <textarea value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} placeholder={t(locale, 'reportDetailsPlaceholder')} className="mt-2 min-h-28 w-full rounded-xl border-slate-300" />
            </label>
            {Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600">{error}</p>)}
            <button disabled={form.processing} className="w-full rounded-xl bg-primary-700 px-4 py-3 font-bold text-white disabled:opacity-50">{form.processing ? t(locale, 'submitting') : t(locale, 'reportSubmit')}</button>
        </form>
        {target.href && <Link href={target.href} className="mt-6 inline-block font-bold text-primary-700">← {t(locale, 'back')}</Link>}
    </section></AppLayout>;
}
