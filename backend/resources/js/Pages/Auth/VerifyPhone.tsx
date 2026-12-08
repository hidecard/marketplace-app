import { Link, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Props = SharedProps & Record<string, unknown> & { user: { name: string; phone_number?: string | null; phone_verified?: boolean } };

export default function VerifyPhone() {
    const { user, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const otpRequest = useForm({ phone_number: user.phone_number ?? '' });
    const otpVerify = useForm({ challenge_id: '', code: '' });
    // The challenge ID is not secret, so it may be filled in automatically.
    // The verification code itself is never displayed on screen or auto-filled:
    // it is delivered out-of-band only (SMS / verification provider) and the
    // user types it in below.
    useEffect(() => {
        if (flash?.otp_challenge_id) otpVerify.setData('challenge_id', String(flash.otp_challenge_id));
    }, [flash?.otp_challenge_id]);

    return <AppLayout><main className="mx-auto max-w-xl px-4 py-12 pb-28 sm:px-6">
        <p className="text-sm font-bold uppercase tracking-widest text-primary-700">{t(locale, 'phoneVerificationHeading')}</p>
        <h1 className="mt-2 text-3xl font-black sm:text-4xl">{t(locale, 'verifyPhoneTitle')}</h1>
        <p className="mt-3 text-slate-600">{t(locale, 'verifyBeforeHint')}</p>
        {flash?.success && <p className="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700">{flash.success}</p>}
        {flash?.error && <p className="mt-5 rounded-xl bg-red-50 p-3 text-sm text-red-700">{flash.error}</p>}
        <section className="mt-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            {user.phone_verified
                ? <p className="font-bold text-emerald-700">{t(locale, 'phoneVerified')}{user.phone_number ? ` (${user.phone_number})` : ''}.</p>
                : <>
                    <form onSubmit={(e) => { e.preventDefault(); otpRequest.post('/profile/phone/request'); }} className="mt-4 flex gap-2">
                        <input value={otpRequest.data.phone_number} onChange={(e) => otpRequest.setData('phone_number', e.target.value)} placeholder="09xxxxxxxxx" className="min-w-0 flex-1 rounded-xl border-slate-300" />
                        <button disabled={otpRequest.processing} className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white">{t(locale, 'sendCode')}</button>
                    </form>
                    {flash?.otp_challenge_id && <p className="mt-2 text-xs text-slate-500">{t(locale, 'challengeAdded1')} {flash.otp_challenge_id} {t(locale, 'challengeAdded2')}</p>}
                    <form onSubmit={(e) => { e.preventDefault(); otpVerify.post('/profile/phone/verify'); }} className="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                        <input value={otpVerify.data.challenge_id} onChange={(e) => otpVerify.setData('challenge_id', e.target.value)} placeholder={t(locale, 'challengeId')} className="rounded-xl border-slate-300" />
                        <input value={otpVerify.data.code} onChange={(e) => otpVerify.setData('code', e.target.value)} placeholder={t(locale, 'sixDigitCode')} className="rounded-xl border-slate-300" />
                        <button disabled={otpVerify.processing} className="rounded-xl border border-primary-700 px-4 py-2 font-bold text-primary-700">{t(locale, 'verify')}</button>
                    </form>
                    {Object.values({ ...otpRequest.errors, ...otpVerify.errors }).map((error) => <p key={error} className="mt-2 text-sm text-red-600">{error}</p>)}
                </>}
        </section>
        <p className="mt-5 text-sm text-slate-600"><Link href="/profile/complete" className="font-bold text-primary-700">{t(locale, 'completeProfile')}</Link> · <Link href="/sell" className="font-bold text-primary-700">{t(locale, 'sellAnItem')}</Link></p>
    </main></AppLayout>;
}
