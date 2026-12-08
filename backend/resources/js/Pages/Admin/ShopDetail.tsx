import { Link, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { formatDate } from '../../lib/format';
import { t, useLocale } from '../../lib/i18n';
import { runRowAction, statusLabel } from '../../lib/rowActions';
import type { SharedProps } from '../../types';

type Verification = { id: number; status: string; created_at: string; note?: string | null };
type DetailShop = {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    address?: string | null;
    phone?: string | null;
    verification_status: string;
    verified: boolean;
    status: string;
    created_at: string;
    owner?: { name: string; email: string } | null;
    products_count: number;
    orders_count: number;
    followers_count: number;
    verifications: Verification[];
};

type Props = SharedProps & Record<string, unknown> & { shop: DetailShop; flash?: string };

const statusTone = (status?: string) => {
    if (status === 'verified' || status === 'approved') return 'bg-emerald-50 text-emerald-700';
    if (status === 'pending') return 'bg-amber-50 text-amber-700';
    return 'bg-red-50 text-red-700';
};

/**
 * Admin shop detail page — the destination Admin/Shops rows link to.
 * Previously shop rows linked to the public shop page, which 404s for
 * pending/suspended shops, so admins could not open them at all.
 */
export default function AdminShopDetail() {
    const { shop, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const displayStatus = shop.status === 'suspended' ? 'suspended' : (shop.verified ? 'verified' : shop.verification_status);
    const actions = shop.verification_status === 'pending'
        ? [
            { label: 'Approve', href: `/admin/shops/${shop.id}/status/approved`, method: 'post' as const },
            { label: 'Reject', href: `/admin/shops/${shop.id}/status/rejected`, method: 'post' as const },
        ]
        : [{ label: shop.status === 'suspended' ? 'Unsuspend' : 'Suspend', href: `/admin/shops/${shop.id}/status/${shop.status === 'suspended' ? 'active' : 'suspended'}`, method: 'post' as const }];

    return <AdminLayout title={t(locale, 'shopDetails')}><section className="mx-auto max-w-5xl">
        <Link href="/admin/shops" className="text-sm font-bold text-primary-700">← {t(locale, 'backToShops')}</Link>
        <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'shopDetails')}</p>
                <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{shop.name}</h1>
                <p className="mt-2 text-sm text-gray-500">{shop.owner ? `${t(locale, 'shopOwnerLabel')} ${shop.owner.name} · ${shop.owner.email}` : ''}</p>
            </div>
            <span className={`h-fit rounded-full px-3 py-1 text-xs font-bold ${statusTone(displayStatus)}`}>{statusLabel(locale, displayStatus)}</span>
        </div>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        <div className="mt-6 grid gap-5 lg:grid-cols-[1fr_18rem]">
            <div className="space-y-5">
                <div className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 sm:p-6">
                    <h2 className="font-bold text-gray-900">{t(locale, 'shopDetails')}</h2>
                    <dl className="mt-4 space-y-3 text-sm">
                        <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'status')}</dt><dd className="font-medium text-gray-900">{statusLabel(locale, displayStatus)}</dd></div>
                        <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'phoneNumber')}</dt><dd className="font-medium text-gray-900">{shop.phone || '—'}</dd></div>
                        <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'address')}</dt><dd className="font-medium text-gray-900">{shop.address || '—'}</dd></div>
                        <div className="flex justify-between gap-4"><dt className="text-gray-500">{t(locale, 'memberSince')}</dt><dd className="font-medium text-gray-900">{formatDate(shop.created_at)}</dd></div>
                        {shop.description && <div><dt className="text-gray-500">{t(locale, 'shops')}</dt><dd className="mt-1 font-medium text-gray-900">{shop.description}</dd></div>}
                    </dl>
                    {shop.verified && shop.status === 'active' && <Link href={`/shops/${shop.id}`} className="mt-4 inline-block font-bold text-primary-700">{t(locale, 'viewDetails')}</Link>}
                </div>
                <div className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 sm:p-6">
                    <h2 className="font-bold text-gray-900">{t(locale, 'verifications')}</h2>
                    {shop.verifications.length === 0
                        ? <p className="mt-3 text-sm text-gray-500">{t(locale, 'nothingHere')}</p>
                        : <ul className="mt-3 space-y-2 text-sm">{shop.verifications.map((item) => <li key={item.id} className="flex justify-between gap-4 border-b border-gray-100 pb-2"><span className="font-medium text-gray-900">{statusLabel(locale, item.status)}</span><span className="text-gray-500">{formatDate(item.created_at)}</span></li>)}</ul>}
                </div>
            </div>
            <aside className="h-fit rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <h2 className="font-bold text-gray-900">{t(locale, 'products')}</h2>
                <p className="mt-2 text-3xl font-black text-gray-900">{shop.products_count}</p>
                <p className="mt-4 text-sm text-gray-500">{t(locale, 'orders')}: <span className="font-bold text-gray-900">{shop.orders_count}</span></p>
                <p className="mt-1 text-sm text-gray-500">{t(locale, 'followers')}: <span className="font-bold text-gray-900">{shop.followers_count}</span></p>
                <div className="mt-5 flex flex-wrap gap-2">
                    {actions.map((action) => <button key={action.href} type="button" onClick={() => runRowAction(action, locale)} className="inline-flex min-h-11 items-center rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700">{action.label}</button>)}
                </div>
            </aside>
        </div>
    </section></AdminLayout>;
}
