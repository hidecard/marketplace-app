import { useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';
import { t, useLocale } from '../../lib/i18n';

type Props = SharedProps & { user: { name: string; region?: string | null; phone_number?: string | null; phone_verified?: boolean }; flash?: SharedProps['flash'] & { otp_challenge_id?: number; otp_code?: string } };

export default function ProfileComplete() {
    const { user, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const profile = useForm({ name: user.name ?? '', region: user.region ?? '' });
    const otpRequest = useForm({ phone_number: user.phone_number ?? '' });
    const otpVerify = useForm({ challenge_id: '', code: '' });
    useEffect(() => {
        if (flash?.otp_challenge_id) otpVerify.setData('challenge_id', String(flash.otp_challenge_id));
        if (flash?.otp_code) otpVerify.setData('code', flash.otp_code);
    }, [flash?.otp_challenge_id, flash?.otp_code]);

    return <AppLayout><main className="mx-auto max-w-xl px-4 py-12 pb-28 sm:px-6">
        <p className="text-sm font-bold uppercase tracking-widest text-primary-700">{t(locale, 'finishOnboarding')}</p>
        <h1 className="mt-2 text-4xl font-black">{t(locale, 'completeProfile')}</h1>
        <p className="mt-3 text-slate-600">{t(locale, 'verifyBeforeHint')}</p>
        {flash?.success && <p className="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700">{flash.success}</p>}
        <section className="mt-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h2 className="text-xl font-black">{t(locale, 'phoneVerificationStep')}</h2>
            {!user.phone_verified && <>
                <form onSubmit={(e) => { e.preventDefault(); otpRequest.post('/profile/phone/request'); }} className="mt-4 flex gap-2">
                    <input value={otpRequest.data.phone_number} onChange={(e) => otpRequest.setData('phone_number', e.target.value)} placeholder="09xxxxxxxxx" className="min-w-0 flex-1 rounded-xl border-slate-300" />
                    <button disabled={otpRequest.processing} className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white">{t(locale, 'sendCode')}</button>
                </form>
                {flash?.otp_challenge_id && <p className="mt-2 text-xs text-slate-500">{t(locale, 'challengeAdded1')} {flash.otp_challenge_id} {t(locale, 'challengeAdded2')}</p>}
                {flash?.otp_code && <p className="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-bold text-amber-800">{t(locale, 'yourVerificationCode')} <span className="font-black tracking-[0.25em]">{flash.otp_code}</span></p>}
                <form onSubmit={(e) => { e.preventDefault(); otpVerify.post('/profile/phone/verify'); }} className="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                    <input value={otpVerify.data.challenge_id} onChange={(e) => otpVerify.setData('challenge_id', e.target.value)} placeholder={t(locale, 'challengeId')} className="rounded-xl border-slate-300" />
                    <input value={otpVerify.data.code} onChange={(e) => otpVerify.setData('code', e.target.value)} placeholder={t(locale, 'sixDigitCode')} className="rounded-xl border-slate-300" />
                    <button disabled={otpVerify.processing} className="rounded-xl border border-primary-700 px-4 py-2 font-bold text-primary-700">{t(locale, 'verify')}</button>
                </form>
            </>}
            {user.phone_verified && <p className="mt-4 font-bold text-emerald-700">{t(locale, 'phoneVerified')}</p>}
        </section>
        <section className="mt-5 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h2 className="text-xl font-black">{t(locale, 'profileDetailsStep')}</h2>
            <form onSubmit={(e) => { e.preventDefault(); profile.post('/profile/complete'); }} className="mt-4 space-y-4">
                <label className="block text-sm font-bold">{t(locale, 'name')}<input value={profile.data.name} onChange={(e) => profile.setData('name', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300" /></label>
                <label className="block text-sm font-bold">{t(locale, 'regionCity')}<input value={profile.data.region} onChange={(e) => profile.setData('region', e.target.value)} placeholder="Yangon" className="mt-2 w-full rounded-xl border-slate-300" /></label>
                {Object.values({ ...profile.errors, ...otpRequest.errors, ...otpVerify.errors }).map((error) => <p key={error} className="text-sm text-red-600">{error}</p>)}
                <button disabled={profile.processing || !user.phone_verified} className="w-full rounded-xl bg-slate-900 px-4 py-3 font-bold text-white disabled:opacity-40">{t(locale, 'saveAndContinue')}</button>
            </form>
        </section>
    </main></AppLayout>;
}
