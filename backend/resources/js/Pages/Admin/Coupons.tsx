import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ShieldCheck, Tag } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { t, useLocale } from '../../lib/i18n';
import type { SharedProps } from '../../types';

type Coupon = {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    type: 'percentage' | 'fixed';
    value: string | number;
    min_order_amount?: string | number | null;
    max_discount_amount?: string | number | null;
    usage_limit?: number | null;
    per_user_limit?: number | null;
    used_count: number;
    starts_at?: string | null;
    expires_at?: string | null;
    is_active: boolean;
};

type Props = SharedProps & Record<string, unknown> & { coupons: Coupon[]; flash?: string };

type CouponForm = {
    code: string;
    name: string;
    description: string;
    type: 'percentage' | 'fixed';
    value: string;
    min_order_amount: string;
    max_discount_amount: string;
    usage_limit: string;
    per_user_limit: string;
    starts_at: string;
    expires_at: string;
    is_active: boolean;
};

const emptyForm: CouponForm = {
    code: '', name: '', description: '', type: 'percentage', value: '', min_order_amount: '',
    max_discount_amount: '', usage_limit: '', per_user_limit: '', starts_at: '', expires_at: '', is_active: true,
};

const toDateInput = (value?: string | null) => (value ? value.slice(0, 10) : '');

type CouponFormProps = {
    data: CouponForm;
    errors: Record<string, string>;
    setData: (key: keyof CouponForm, value: string | boolean) => void;
};

function CouponFields({ data, errors, setData }: CouponFormProps) {
    const [locale] = useLocale();
    const input = 'rounded-lg border-gray-300 text-sm';
    const set = (key: keyof CouponForm) => (event: { target: { value: string } }) => setData(key, event.target.value);
    return <>
        <input required placeholder={t(locale, 'couponCodeExample')} value={data.code} onChange={set('code')} className={input} />
        <input required placeholder={t(locale, 'name')} value={data.name} onChange={set('name')} className={input} />
        <input placeholder={t(locale, 'descriptionOptional')} value={data.description} onChange={set('description')} className={`${input} md:col-span-2`} />
        <select value={data.type} onChange={(event) => setData('type', event.target.value)} className={input} aria-label={t(locale, 'discountType')}>
            <option value="percentage">{t(locale, 'percentageOption')}</option>
            <option value="fixed">{t(locale, 'fixedAmountOption')}</option>
        </select>
        <input required type="number" min="0" step="0.01" placeholder={t(locale, 'valueLabel')} value={data.value} onChange={set('value')} className={input} />
        <input type="number" min="0" step="0.01" placeholder={t(locale, 'minOrderAmountOptional')} value={data.min_order_amount} onChange={set('min_order_amount')} className={input} />
        <input type="number" min="0" step="0.01" placeholder={t(locale, 'maxDiscountOptional')} value={data.max_discount_amount} onChange={set('max_discount_amount')} className={input} />
        <input type="number" min="1" placeholder={t(locale, 'usageLimitOptional')} value={data.usage_limit} onChange={set('usage_limit')} className={input} />
        <input type="number" min="1" placeholder={t(locale, 'perUserLimitOptional')} value={data.per_user_limit} onChange={set('per_user_limit')} className={input} />
        <label className="flex flex-col gap-1 text-xs font-semibold text-gray-500">{t(locale, 'startsAt')}<input type="date" value={data.starts_at} onChange={set('starts_at')} className={input} /></label>
        <label className="flex flex-col gap-1 text-xs font-semibold text-gray-500">{t(locale, 'expiresAt')}<input type="date" value={data.expires_at} onChange={set('expires_at')} className={input} /></label>
        <label className="flex items-center gap-2 text-sm font-semibold text-gray-700"><input type="checkbox" checked={data.is_active} onChange={(event) => setData('is_active', event.target.checked)} className="rounded border-gray-300" />{t(locale, 'active')}</label>
        {Object.values(errors).map((error) => <p key={error} className="text-sm text-red-600 md:col-span-2">{error}</p>)}
    </>;
}

/**
 * Admin coupons web UI. Validation rules are shared with the API
 * (Api/CouponController::storeRules/updateRules); this page only renders
 * the forms and posts to the web routes.
 */
export default function AdminCoupons() {
    const { coupons, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    const [editingId, setEditingId] = useState<number | null>(null);
    const form = useForm<CouponForm>(emptyForm);
    const editForm = useForm<CouponForm>(emptyForm);

    const submitCreate = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/coupons', { onSuccess: () => form.reset() });
    };

    const startEdit = (coupon: Coupon) => {
        setEditingId(coupon.id);
        editForm.setData({
            code: coupon.code, name: coupon.name, description: coupon.description ?? '', type: coupon.type,
            value: String(coupon.value), min_order_amount: coupon.min_order_amount == null ? '' : String(coupon.min_order_amount),
            max_discount_amount: coupon.max_discount_amount == null ? '' : String(coupon.max_discount_amount),
            usage_limit: coupon.usage_limit == null ? '' : String(coupon.usage_limit),
            per_user_limit: coupon.per_user_limit == null ? '' : String(coupon.per_user_limit),
            starts_at: toDateInput(coupon.starts_at), expires_at: toDateInput(coupon.expires_at), is_active: coupon.is_active,
        });
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();
        if (editingId === null) return;
        // Code is immutable after creation (API update rules exclude it).
        const { code: _code, ...data } = editForm.data;
        void _code;
        router.put(`/admin/coupons/${editingId}`, data, { onSuccess: () => setEditingId(null) });
    };

    const deactivate = (coupon: Coupon) => {
        router.put(`/admin/coupons/${coupon.id}`, { is_active: false });
    };

    const remove = (coupon: Coupon) => {
        if (window.confirm(`${t(locale, 'deleteCoupon')} ${coupon.code}?`)) router.delete(`/admin/coupons/${coupon.id}`);
    };

    return <AdminLayout title={t(locale, 'coupons')}><section className="mx-auto max-w-7xl">
        <p className="text-xs font-black uppercase tracking-[0.18em] text-primary-700">{t(locale, 'adminControl')}</p>
        <h1 className="mt-2 text-3xl font-black tracking-tight text-gray-950">{t(locale, 'coupons')}</h1>
        <p className="mt-2 max-w-2xl text-sm text-gray-500">{t(locale, 'couponIntro')}</p>
        {flash && <div className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800"><ShieldCheck size={17} />{flash}</div>}
        <form onSubmit={submitCreate} className="mt-6 grid gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 md:grid-cols-2">
            <CouponFields data={form.data} errors={form.errors} setData={(key, value) => form.setData(key, value as never)} />
            <button disabled={form.processing} className="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50 md:col-span-2">{t(locale, 'createCoupon')}</button>
        </form>
        <div className="mt-6 space-y-3">
            {coupons.map((coupon) => <article key={coupon.id} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-50 text-primary-700"><Tag size={19} /></span>
                        <div>
                            <p className="font-bold text-gray-900">{coupon.code} <span className="font-normal text-gray-500">· {coupon.name}</span></p>
                            <p className="mt-0.5 text-sm text-gray-500">
                                {coupon.type === 'percentage' ? `${coupon.value}% ${t(locale, 'offWord')}` : `${coupon.value} ${t(locale, 'mmkOff')}`}
                                {coupon.min_order_amount ? ` · ${t(locale, 'minWord')} ${coupon.min_order_amount} MMK` : ''}
                                {` · ${t(locale, 'usedWord')} ${coupon.used_count}${coupon.usage_limit ? `/${coupon.usage_limit}` : ''}`}
                                {coupon.expires_at ? ` · ${t(locale, 'expiresWord')} ${toDateInput(coupon.expires_at)}` : ''}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${coupon.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'}`}>{coupon.is_active ? t(locale, 'active') : t(locale, 'inactive')}</span>
                        {editingId !== coupon.id && <>
                            <button onClick={() => startEdit(coupon)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-primary-200 hover:text-primary-700">{t(locale, 'edit')}</button>
                            {coupon.is_active && <button onClick={() => deactivate(coupon)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-amber-200 hover:text-amber-700">{t(locale, 'deactivate')}</button>}
                            <button onClick={() => remove(coupon)} className="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-gray-600 hover:border-red-200 hover:text-red-700">{t(locale, 'delete')}</button>
                        </>}
                    </div>
                </div>
                {editingId === coupon.id && <form onSubmit={submitEdit} className="mt-4 grid gap-3 border-t border-gray-100 pt-4 md:grid-cols-2">
                    <CouponFields data={editForm.data} errors={editForm.errors} setData={(key, value) => editForm.setData(key, value as never)} />
                    <div className="flex gap-2 md:col-span-2">
                        <button disabled={editForm.processing} className="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50">{t(locale, 'saveChanges')}</button>
                        <button type="button" onClick={() => setEditingId(null)} className="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-bold text-gray-600">{t(locale, 'cancel')}</button>
                    </div>
                </form>}
            </article>)}
            {coupons.length === 0 && <div className="rounded-2xl bg-white p-14 text-center shadow-sm ring-1 ring-gray-100"><Tag className="mx-auto text-gray-300" size={42} /><p className="mt-4 font-bold text-gray-900">{t(locale, 'noCouponsYet')}</p><p className="mt-1 text-sm text-gray-500">{t(locale, 'createFirstCouponHint')}</p></div>}
        </div>
    </section></AdminLayout>;
}
