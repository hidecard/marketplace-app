import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { t, useLocale } from '../../lib/i18n';

/**
 * Inline create-category form shared by the seller and admin category
 * pages. Previously rendered by the generic RoleOperationsPage screen;
 * it posts to the same store route the generic screen used.
 */
export default function CategoryForm({ path }: { path: string }) {
    const [locale] = useLocale();
    const form = useForm({ name: '', slug: '', sort_order: 0 });

    return <form onSubmit={(event) => { event.preventDefault(); form.post(path, { onSuccess: () => form.reset() }); }} className="mt-6 grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-100 sm:grid-cols-[1fr_1fr_7rem_auto]">
        <input required placeholder={t(locale, 'categoryName')} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className="rounded-xl border-gray-200 text-sm" />
        <input placeholder={t(locale, 'slugOptional')} value={form.data.slug} onChange={(event) => form.setData('slug', event.target.value)} className="rounded-xl border-gray-200 text-sm" />
        <input type="number" min="0" placeholder={t(locale, 'sortOrder')} value={form.data.sort_order} onChange={(event) => form.setData('sort_order', Number(event.target.value))} className="rounded-xl border-gray-200 text-sm" />
        <button disabled={form.processing} className="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50"><Plus size={16} />{form.processing ? 'Saving' : t(locale, 'addCategory')}</button>
        {Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600 sm:col-span-4">{error}</p>)}
    </form>;
}
