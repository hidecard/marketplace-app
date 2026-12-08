import { Link, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { formatDate } from '../../lib/format';
import { t, useLocale } from '../../lib/i18n';
import { runRowAction, statusLabel } from '../../lib/rowActions';
import type { SharedProps } from '../../types';

type DetailUser = {
    id: number;
    name: string;
    email: string;
    phone_number?: string | null;
    role: string;
    status: string;
    phone_verified: boolean;
    created_at: string;
    shop?: { id: number; name: string } | null;
    orders_count: number;
    favorites_count: number;
};

type Props = SharedProps & Record<string, unknown> & { user: DetailUser; flash?: string };

const statusTone = (status?: string) => {
    if (status === 'active') return 'bg-emerald-50 text-emerald-700';
    if (status === 'suspended') return 'bg-amber-50 text-amber-700';
    return 'bg-red-50 text-red-700';
};

/**
 * Admin user detail page — the destination Admin/Users rows link to.
 * Previously user rows had no detail link at all.
 */
export default function AdminUserDetail() {
    const { user, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const actions = [
        { label: 'Activate', href: `/admin/users/${user.id}/status/active`, method: 'post' as const },
        { label: 'Suspend', href: `/admin/users/${user.id}/status/suspended`, method: 'post' as const },
        { label: 'Ban', href: `/admin/users/${user.id}/status/banned`, method: 'post' as const },
    ];

    return <AdminLayout title={t(locale, 'userDetails')}><section className="mx-auto max-w-5xl">
        <Link href="/admin/users" className="text-sm font-bold text-primary-700">← {t(locale, 'backToUsers')}</Link>
        <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'userDetails')}</p>
                <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{user.name}</h1>
                <p className="mt-2 text-sm text-gray-500">{user.email}</p>
            </div>
            <span className={`h-fit rounded-full px-3 py-1 text-xs font-bold ${statusTone(user.status)}`}>{statusLabel(locale, user.status)}</span>
        </div>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        <div className="mt-6 grid gap-5 lg:grid-cols-[1fr_18rem]">
            <div className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 sm:p-6">
                <h2 className="font-bold text-gray-900">{t(locale, 'accountStatus')}</h2>
                <dl className="mt-4 space-y-3 text-sm">
                    <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'emailAddress')}</dt><dd className="font-medium text-gray-900">{user.email}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'phoneNumber')}</dt><dd className="font-medium text-gray-900">{user.phone_number || '—'}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'phoneVerification')}</dt><dd className="font-medium text-gray-900">{user.phone_verified ? t(locale, 'phoneVerified') : t(locale, 'notCompleted')}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'roleLabel')}</dt><dd className="font-medium capitalize text-gray-900">{user.role}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'memberSince')}</dt><dd className="font-medium text-gray-900">{formatDate(user.created_at)}</dd></div>
                    {user.shop && <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'shops')}</dt><dd><Link href={`/admin/shops/${user.shop.id}`} className="font-bold text-primary-700">{user.shop.name}</Link></dd></div>}
                </dl>
            </div>
            <aside className="h-fit rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <h2 className="font-bold text-gray-900">{t(locale, 'orders')}</h2>
                <p className="mt-2 text-3xl font-black text-gray-900">{user.orders_count}</p>
                <p className="mt-4 text-sm text-gray-500">{t(locale, 'favorites')}: <span className="font-bold text-gray-900">{user.favorites_count}</span></p>
                <div className="mt-5 flex flex-wrap gap-2">
                    {actions.map((action) => <button key={action.href} type="button" onClick={() => runRowAction(action, locale)} className="inline-flex min-h-11 items-center rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700">{action.label}</button>)}
                </div>
            </aside>
        </div>
    </section></AdminLayout>;
}
