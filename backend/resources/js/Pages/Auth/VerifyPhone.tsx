import { Link, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';

type Props = SharedProps & Record<string, unknown> & { user: { name: string; phone_number?: string | null; phone_verified?: boolean } };

export default function VerifyPhone() {
    const { user, flash } = usePage<Props>().props;
    const otpRequest = useForm({ phone_number: user.phone_number ?? '' });
    const otpVerify = useForm({ challenge_id: '', code: '' });
    useEffect(() => {
        if (flash?.otp_challenge_id) otpVerify.setData('challenge_id', String(flash.otp_challenge_id));
        if (flash?.otp_code) otpVerify.setData('code', flash.otp_code);
    }, [flash?.otp_challenge_id, flash?.otp_code]);

    return <AppLayout><main className="mx-auto max-w-xl px-4 py-12 pb-28 sm:px-6">
        <p className="text-sm font-bold uppercase tracking-widest text-primary-700">Phone verification</p>
        <h1 className="mt-2 text-4xl font-black">Verify your phone</h1>
        <p className="mt-3 text-slate-600">Verify your phone number before ordering, chatting, reviewing, or listing products.</p>
        {flash?.success && <p className="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700">{flash.success}</p>}
        {flash?.error && <p className="mt-5 rounded-xl bg-red-50 p-3 text-sm text-red-700">{flash.error}</p>}
        <section className="mt-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            {user.phone_verified
                ? <p className="font-bold text-emerald-700">Phone verified{user.phone_number ? ` (${user.phone_number})` : ''}.</p>
                : <>
                    <form onSubmit={(e) => { e.preventDefault(); otpRequest.post('/profile/phone/request'); }} className="mt-4 flex gap-2">
                        <input value={otpRequest.data.phone_number} onChange={(e) => otpRequest.setData('phone_number', e.target.value)} placeholder="09xxxxxxxxx" className="min-w-0 flex-1 rounded-xl border-slate-300" />
                        <button disabled={otpRequest.processing} className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white">Send code</button>
                    </form>
                    {flash?.otp_challenge_id && <p className="mt-2 text-xs text-slate-500">Challenge ID {flash.otp_challenge_id} was added automatically.</p>}
                    {flash?.otp_code && <p className="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-bold text-amber-800">Your verification code: <span className="font-black tracking-[0.25em]">{flash.otp_code}</span></p>}
                    <form onSubmit={(e) => { e.preventDefault(); otpVerify.post('/profile/phone/verify'); }} className="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                        <input value={otpVerify.data.challenge_id} onChange={(e) => otpVerify.setData('challenge_id', e.target.value)} placeholder="Challenge ID" className="rounded-xl border-slate-300" />
                        <input value={otpVerify.data.code} onChange={(e) => otpVerify.setData('code', e.target.value)} placeholder="6-digit code" className="rounded-xl border-slate-300" />
                        <button disabled={otpVerify.processing} className="rounded-xl border border-primary-700 px-4 py-2 font-bold text-primary-700">Verify</button>
                    </form>
                    {Object.values({ ...otpRequest.errors, ...otpVerify.errors }).map((error) => <p key={error} className="mt-2 text-sm text-red-600">{error}</p>)}
                </>}
        </section>
        <p className="mt-5 text-sm text-slate-600"><Link href="/profile/complete" className="font-bold text-primary-700">Complete your profile</Link> · <Link href="/sell" className="font-bold text-primary-700">Sell an item</Link></p>
    </main></AppLayout>;
}
