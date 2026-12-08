import { formatDateTime, formatNumber } from '../../lib/format';
import { Link, usePage } from '@inertiajs/react';
import { t, useLocale } from '../../lib/i18n';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';

type Movement = {
    id: number;
    quantity_delta: number;
    type?: string;
    reason: string;
    created_at: string;
    product: { title: string } | null;
    actor: { name: string } | null;
};

type Props = SharedProps & Record<string, unknown> & {
    movements: {
        data: Movement[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    typeFilter?: string | null;
    flash?: { success?: string };
};

const movementTypes = ['sale', 'purchase', 'adjustment', 'correction', 'return'] as const;

const typeLabel = (type?: string) => (type ? type.charAt(0).toUpperCase() + type.slice(1) : 'Adjustment');

export default function InventoryMovements() {
    const [locale] = useLocale();
    const { movements, typeFilter, flash } = usePage<Props>().props;

    return (
        <AppLayout>
            <section className="mx-auto max-w-5xl px-4 py-12">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-4xl font-black">{t(locale, 'inventoryMovementsTitle')}</h1>
                        <p className="mt-2 text-slate-600">{t(locale, 'inventoryMovementsIntro')}</p>
                    </div>
                    <Link href="/seller/inventory" className="font-bold text-primary-700">
                        ← {t(locale, 'backToInventory')}
                    </Link>
                </div>
                {flash?.success && (
                    <p className="mt-4 rounded-xl bg-emerald-50 p-4 text-emerald-700">{flash.success}</p>
                )}
                <div className="mt-6 flex flex-wrap gap-2" role="group" aria-label="Filter by movement type">
                    <Link
                        href="/seller/inventory/movements"
                        className={`rounded-full px-3 py-1.5 text-sm font-bold ${!typeFilter ? 'bg-primary-700 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200'}`}
                    >
                        All types
                    </Link>
                    {movementTypes.map((type) => (
                        <Link
                            key={type}
                            href={`/seller/inventory/movements?type=${type}`}
                            className={`rounded-full px-3 py-1.5 text-sm font-bold capitalize ${typeFilter === type ? 'bg-primary-700 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200'}`}
                        >
                            {type}
                        </Link>
                    ))}
                </div>
                {movements.data.length === 0 ? (
                    <p className="mt-8 rounded-2xl bg-white p-8 text-center text-slate-500 ring-1 ring-slate-200">
                        {t(locale, 'inventoryMovementsEmpty')}
                    </p>
                ) : (
                    <div className="mt-8 space-y-3">
                        {movements.data.map((movement) => (
                            <div
                                key={movement.id}
                                className="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-5 ring-1 ring-slate-200"
                            >
                                <span
                                    className={`rounded-full px-3 py-1 text-sm font-bold ${
                                        movement.quantity_delta > 0
                                            ? 'bg-emerald-100 text-emerald-700'
                                            : 'bg-red-100 text-red-700'
                                    }`}
                                >
                                    {movement.quantity_delta > 0 ? t(locale, 'inventoryStockIn') : t(locale, 'inventoryStockOut')} {formatNumber(movement.quantity_delta)}
                                </span>
                                <span className="rounded-full bg-slate-100 px-3 py-1 text-sm font-bold capitalize text-slate-600">
                                    {typeLabel(movement.type)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-black">{movement.product?.title || t(locale, 'inventoryUnknownProduct')}</p>
                                    <p className="text-sm text-slate-500">{movement.reason}</p>
                                </div>
                                <div className="text-right text-sm">
                                    <p className="font-bold">{movement.actor?.name || t(locale, 'inventoryUnknownActor')}</p>
                                    <p className="text-slate-500">{formatDateTime(movement.created_at)}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
                <div className="mt-6 flex flex-wrap gap-2">
                    {movements.links.map(
                        (link) =>
                            link.url && (
                                <Link
                                    key={link.label}
                                    href={link.url}
                                    className={`rounded-lg px-3 py-2 text-sm ${
                                        link.active ? 'bg-primary-700 text-white' : 'bg-white ring-1 ring-slate-200'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                    )}
                </div>
            </section>
        </AppLayout>
    );
}
