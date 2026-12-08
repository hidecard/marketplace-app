import { Link, usePage } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import { t, useLocale, type I18nKey } from '../lib/i18n';
import type { SharedProps } from '../types';

type Props = SharedProps & Record<string, unknown> & { status?: number };

const messageKeys: Record<number, { title: I18nKey; body: I18nKey }> = {
    404: { title: 'errorNotFoundTitle', body: 'errorNotFoundBody' },
    403: { title: 'errorForbiddenTitle', body: 'errorForbiddenBody' },
    500: { title: 'errorGenericTitle', body: 'errorGenericBody' },
};

export default function Error() {
    const { status } = usePage<Props>().props;
    const [locale] = useLocale();
    const code = status || 404;
    const message = messageKeys[code] || messageKeys[500];

    return <AppLayout><main className="mx-auto max-w-xl px-4 py-16 pb-28 text-center sm:px-6">
        <p className="text-6xl font-black text-primary-700">{code}</p>
        <h1 className="mt-4 text-3xl font-black">{t(locale, message.title)}</h1>
        <p className="mt-3 text-slate-600">{t(locale, message.body)}</p>
        <div className="mt-8 flex justify-center gap-3">
            <Link href="/" className="rounded-xl bg-primary-700 px-4 py-3 font-bold text-white">{t(locale, 'backToHome')}</Link>
            <Link href="/products" className="rounded-xl border border-slate-200 px-4 py-3 font-bold text-slate-700">{t(locale, 'browseProducts')}</Link>
        </div>
    </main></AppLayout>;
}
