import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ShieldCheck, Truck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type DeliveryFee = {
    id: number;
    name: string;
    amount: string | number;
    free_shipping_threshold?: string | number | null;
    is_active: boolean;
    regions?: string[] | null;
};

type Props = SharedProps & Record<string, unknown> & { deliveryFees: DeliveryFee[]; flash?: string };

type FeeForm = {
    name: string;
    amount: string;
    free_shipping_threshold: string;
    regions: string;
    is_active: boolean;
};

const emptyForm: FeeForm = { name: '', amount: '', free_shipping_threshold: '', regions: '', is_active: true };

const regionsLabel = (regions?: string[] | null) => (regions?.length ? regions.join(', ') : 'All regions');

function FeeFields({ data, errors, setData }: {
    data: FeeForm;
    errors: Record<string, string>;
    setData: (key: keyof FeeForm, value: string | boolean) => void;
}) {
    const input = 'rounded-lg border-gray-300 text-sm';
    const set = (key: keyof FeeForm) => (event: { target: { value: string } }) => setData(key, event.target.value);
    return <>
        <input required placeholder="Name (e.g. Standard delivery)" value={data.name} onChange={set('name')} className={input} />
        <input required type="number" min="0" step="0.01" placeholder="Amount (MMK)" value={data.amount} onChange={set('amount')} className={input} />
        <input type="number" min="0" step="0.01" placeholder="Free shipping threshold (optional)" value={data.free_shipping_threshold} onChange={set('free_shipping_threshold')} className={input} />
        <input placeholder="Regions, comma-separated (optional, blank = all)" value={data.regions} onChange={set('regions')} className={input} />
        <label className="flex items-center gap-2 text-sm font-semibold text-gray-700"><input type="checkbox" checked={data.is_active} onChange={(event) => setData('is_active', event.target.checked)} className="rounded border-gray-300" />Active (deactivates the current active fee)</label>
        {Object.values(errors).map((error) => <p key={error} className="text-sm text-red-600 md:col-span-2">{error}</p>)}
    </>;
}

/**
 * Admin delivery fees web UI. Validation rules are shared with the API
 * (Api/DeliveryFeeController::storeRules/updateRules), including the
 * single-active-fee behaviour; this page only renders the forms and
 * posts to the web routes.
 */
export default function AdminDeliveryFees() {
    const { deliveryFees, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [editingId, setEditingId] = useState<number | null>(null);
    const form = useForm<FeeForm>(emptyForm);
    const editForm = useForm<FeeForm>(emptyForm);

    const submitCreate = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/delivery-fees', { onSuccess: () => form.reset() });
    };

    const startEdit = (fee: DeliveryFee) => {
        setEditingId(fee.id);
        editForm.setData({
            name: fee.name, amount: String(fee.amount),
            free_shipping_threshold: fee.free_shipping_threshold == null ? '' : String(fee.free_shipping_threshold),
            regions: fee.regions?.join(', ') ?? '', is_active: fee.is_active,
        });
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();
        if (editingId === null) return;
        router.put(`/admin/delivery-fees/${editingId}`, editForm.data, { onSuccess: () => setEditingId(null) });
    };

    const deactivate = (fee: DeliveryFee) => {
        router.put(`/admin/delivery-fees/${fee.id}`, { is_active: false });
    };

    const remove = (fee: DeliveryFee) => {
        if (window.confirm(`Delete delivery fee ${fee.name}?`)) router.delete(`/admin/delivery-fees/${fee.id}`);
    };

    return <AdminLayout title={t(locale, 'deliveryFees')}><section className="mx-auto max-w-7xl">
        <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'adminControl')}</p>
        <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'deliveryFees')}</h1>
        <p className="mt-2 max-w-2xl text-sm text-gray-500">Manage platform delivery fees. Only one fee can be active at a time.</p>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        <form onSubmit={submitCreate} className="mt-6 grid gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 md:grid-cols-2">
            <FeeFields data={form.data} errors={form.errors} setData={(key, value) => form.setData(key, value as never)} />
            <button disabled={form.processing} className="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50 md:col-span-2">Create delivery fee</button>
        </form>
        <div className="mt-6 space-y-3">
            {deliveryFees.map((fee) => <article key={fee.id} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><Truck size={19} /></span>
                        <div>
                            <p className="font-bold text-gray-900">{fee.name}</p>
                            <p className="mt-0.5 text-sm text-gray-500">
                                {fee.amount} MMK
                                {fee.free_shipping_threshold ? ` · free over ${fee.free_shipping_threshold} MMK` : ''}
                                {` · ${regionsLabel(fee.regions)}`}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${fee.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'}`}>{fee.is_active ? 'Active' : 'Inactive'}</span>
                        {editingId !== fee.id && <>
                            <button onClick={() => startEdit(fee)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:text-primary-700">Edit</button>
                            {fee.is_active && <button onClick={() => deactivate(fee)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-amber-200 hover:text-amber-700">Deactivate</button>}
                            <button onClick={() => remove(fee)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-red-200 hover:text-red-700">Delete</button>
                        </>}
                    </div>
                </div>
                {editingId === fee.id && <form onSubmit={submitEdit} className="mt-4 grid gap-3 border-t border-gray-100 pt-4 md:grid-cols-2">
                    <FeeFields data={editForm.data} errors={editForm.errors} setData={(key, value) => editForm.setData(key, value as never)} />
                    <div className="flex gap-2 md:col-span-2">
                        <button disabled={editForm.processing} className="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50">Save changes</button>
                        <button type="button" onClick={() => setEditingId(null)} className="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-bold text-gray-600">Cancel</button>
                    </div>
                </form>}
            </article>)}
            {deliveryFees.length === 0 && <div className="rounded-2xl bg-white p-14 text-center shadow-sm ring-1 ring-gray-100"><Truck className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">No delivery fees yet</p><p className="mt-1 text-sm text-gray-500">Create your first delivery fee with the form above.</p></div>}
        </div>
    </section></AdminLayout>;
}
