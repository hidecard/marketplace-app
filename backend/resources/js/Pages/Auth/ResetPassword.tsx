import { Link, useForm } from '@inertiajs/react';
import { Lock, Mail, Store } from 'lucide-react';
import { t, useLocale } from '../../lib/i18n';

type ResetForm = { token: string; email: string; password: string; password_confirmation: string };

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const [locale] = useLocale();
    const form = useForm<ResetForm>({ token, email, password: '', password_confirmation: '' });

    const submit = (event: React.FormEvent) => { event.preventDefault(); form.post('/reset-password'); };

    return <main className="flex min-h-screen items-center justify-center bg-gray-50 p-4"><div className="w-full max-w-md"><div className="rounded-2xl bg-white p-6 shadow-lg sm:p-8"><div className="mb-6 text-center"><div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-primary-600"><Store className="text-white" size={32} /><span className="sr-only">Easy Zay Mm</span></div><h1 className="text-2xl font-bold text-gray-900">{t(locale, 'resetPassword')}</h1><p className="mt-2 text-gray-600">{t(locale, 'resetLinkEmail')}</p></div>
        <form onSubmit={submit} className="space-y-4"><label className="block text-sm font-medium text-gray-700">{t(locale, 'emailAddress')}<div className="relative mt-1"><Mail className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={20} /><input required type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} className="w-full rounded-lg border border-gray-300 py-3 pl-10 pr-4 focus:border-primary-500 focus:ring-primary-500" placeholder="you@example.com" autoComplete="email" /></div></label><label className="block text-sm font-medium text-gray-700">{t(locale, 'password')}<div className="relative mt-1"><Lock className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={20} /><input required type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} className="w-full rounded-lg border border-gray-300 py-3 pl-10 pr-4 focus:border-primary-500 focus:ring-primary-500" placeholder={t(locale, 'passwordPlaceholder')} autoComplete="new-password" /></div></label><label className="block text-sm font-medium text-gray-700">{t(locale, 'confirmPassword')}<div className="relative mt-1"><Lock className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={20} /><input required type="password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} className="w-full rounded-lg border border-gray-300 py-3 pl-10 pr-4 focus:border-primary-500 focus:ring-primary-500" placeholder={t(locale, 'passwordPlaceholder')} autoComplete="new-password" /></div></label>{Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600">{error}</p>)}<button disabled={form.processing} className="w-full rounded-lg bg-primary-600 py-3 font-semibold text-white hover:bg-primary-700 disabled:opacity-50">{form.processing ? t(locale, 'pleaseWait') : t(locale, 'resetPassword')}</button></form>
        <div className="mt-6 text-center"><Link href="/login" className="text-sm text-gray-500">{t(locale, 'backToSignIn')}</Link></div>
      </div><p className="mt-5 text-center text-xs text-gray-500">{t(locale, 'secureAccountNote')}</p></div></main>;
}
