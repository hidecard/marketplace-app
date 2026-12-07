import { Link, usePage } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import type { SharedProps } from '../types';

type Props = SharedProps & Record<string, unknown> & { status?: number };

const messages: Record<number, { title: string; body: string }> = {
    404: { title: 'Page not found', body: 'The page you are looking for does not exist or was moved.' },
    403: { title: 'Not allowed', body: 'You do not have permission to view this page.' },
    500: { title: 'Something went wrong', body: 'Please try again later.' },
};

export default function Error() {
    const { status } = usePage<Props>().props;
    const code = status || 404;
    const message = messages[code] || messages[500];

    return <AppLayout><main className="mx-auto max-w-xl px-4 py-16 pb-28 text-center sm:px-6">
        <p className="text-6xl font-black text-primary-700">{code}</p>
        <h1 className="mt-4 text-3xl font-black">{message.title}</h1>
        <p className="mt-3 text-slate-600">{message.body}</p>
        <div className="mt-8 flex justify-center gap-3">
            <Link href="/" className="rounded-xl bg-primary-700 px-4 py-3 font-bold text-white">Back to home</Link>
            <Link href="/products" className="rounded-xl border border-slate-200 px-4 py-3 font-bold text-slate-700">Browse products</Link>
        </div>
    </main></AppLayout>;
}
