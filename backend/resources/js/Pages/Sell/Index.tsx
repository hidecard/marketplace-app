import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';

type Product = { id: number; title: string; description?: string; price: string; cost_price?: string; stock: number; condition: string; status: string; images?: string[]; category_id?: string | null; category_ref_id?: number | null } | null;
type Listing = { id: number; title: string; price: string; stock: number; status: string; images?: string[] };
type Props = SharedProps & Record<string, unknown> & { product: Product; shop: { name: string } | null; categories: { id: number; name: string }[]; myListings: Listing[]; phoneVerified: boolean };
type FormData = { title: string; description: string; price: string; cost_price: string; stock: number; condition: string; status: string; category_id: string; image_urls: string; images: File[]; idempotency_key: string };

export default function SellIndex() {
    const { product, shop, categories, myListings, phoneVerified, flash } = usePage<Props>().props;
    const editing = Boolean(product);
    const form = useForm<FormData>({ title: product?.title || '', description: product?.description || '', price: product?.price || '', cost_price: product?.cost_price || '', stock: product?.stock || 0, condition: product?.condition || 'new', status: product?.status || 'active', category_id: String(product?.category_ref_id || product?.category_id || ''), image_urls: (product?.images || []).join('\n'), images: [], idempotency_key: editing ? '' : `${Date.now()}-${Math.random().toString(36).slice(2, 10)}` });
    const submit = (event: FormEvent) => { event.preventDefault(); const options = { forceFormData: true, onTransform: (data: FormData) => data }; editing ? form.put(`/sell/${product!.id}`, options) : form.post('/sell', options); };
    return <AppLayout><section className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <p className="mt-8 text-sm font-bold uppercase tracking-widest text-primary-700">{shop?.name || 'Sell an item'}</p>
        <h1 className="mt-2 text-4xl font-black">{editing ? 'Edit your listing' : 'Sell an item'}</h1>
        <p className="mt-3 text-slate-600">List a single item without opening a shop. A verified phone number is required, and the listing is yours — only you can edit it.</p>
        {flash?.success && <p className="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-700">{flash.success}</p>}
        {flash?.error && <p className="mt-5 rounded-xl bg-red-50 p-3 text-sm text-red-700">{flash.error}</p>}
        {!phoneVerified && <p className="mt-5 rounded-xl bg-amber-50 p-3 text-sm font-bold text-amber-800">Verify your phone number first: <Link href="/verify-phone" className="underline">Verify phone</Link></p>}
        <form onSubmit={submit} className="mt-8 space-y-5 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <label className="block text-sm font-bold">Title<input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300" /></label>
            <label className="block text-sm font-bold">Description<textarea value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="mt-2 min-h-28 w-full rounded-xl border-slate-300" /></label>
            <div className="grid gap-5 sm:grid-cols-3">
                <label className="block text-sm font-bold">Price<input type="number" min="0" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300" /></label>
                <label className="block text-sm font-bold">Cost price<input type="number" min="0" value={form.data.cost_price} onChange={(e) => form.setData('cost_price', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300" /></label>
                <label className="block text-sm font-bold">Stock<input type="number" min="0" value={form.data.stock} onChange={(e) => form.setData('stock', Number(e.target.value))} className="mt-2 w-full rounded-xl border-slate-300" /></label>
            </div>
            <div className="grid gap-5 sm:grid-cols-3">
                <label className="block text-sm font-bold">Condition<select value={form.data.condition} onChange={(e) => form.setData('condition', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300"><option value="new">New</option><option value="used">Used</option><option value="refurbished">Refurbished</option></select></label>
                <label className="block text-sm font-bold">Status<select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300"><option value="active">Active</option><option value="inactive">Inactive</option><option value="hidden">Hidden</option></select></label>
                <label className="block text-sm font-bold">Category<select value={form.data.category_id} onChange={(e) => form.setData('category_id', e.target.value)} className="mt-2 w-full rounded-xl border-slate-300"><option value="">Uncategorized</option>{categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}</select></label>
            </div>
            <label className="block text-sm font-bold">Upload product images<input type="file" accept="image/*" multiple onChange={(e) => form.setData('images', Array.from(e.target.files || []))} className="mt-2 block w-full rounded-xl border border-dashed border-slate-300 p-3 text-sm" /><span className="mt-1 block text-xs font-normal text-slate-500">Up to 10 images, 5 MB each. New uploads are stored by Laravel.</span></label>
            {(product?.images?.length || form.data.images.length) > 0 && <div className="grid grid-cols-4 gap-2">{product?.images?.map((image) => <img key={image} src={image} alt="Existing product" className="aspect-square rounded-lg object-cover ring-1 ring-slate-200" />)}{form.data.images.map((file) => <img key={file.name} src={URL.createObjectURL(file)} alt={file.name} className="aspect-square rounded-lg object-cover ring-2 ring-primary-500" />)}</div>}
            <label className="block text-sm font-bold">Existing/public image URLs<textarea value={form.data.image_urls} onChange={(e) => form.setData('image_urls', e.target.value)} placeholder="One public image URL per line (optional)" className="mt-2 min-h-24 w-full rounded-xl border-slate-300" /></label>
            {Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600">{error}</p>)}
            <button disabled={form.processing} className="w-full rounded-xl bg-primary-700 px-4 py-3 font-bold text-white disabled:opacity-60">{form.processing ? 'Saving…' : editing ? 'Save changes' : 'Create listing'}</button>
        </form>
        {myListings.length > 0 && <section className="mt-10"><h2 className="text-2xl font-black">Your listings</h2><ul className="mt-4 space-y-3">{myListings.map((listing) => <li key={listing.id} className="flex items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200"><div className="min-w-0"><p className="truncate font-bold">{listing.title}</p><p className="text-sm text-slate-500">{listing.price} MMK · {listing.stock} in stock · {listing.status}</p></div><div className="flex shrink-0 gap-2"><Link href={`/products/${listing.id}`} className="rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold">View</Link><Link href={`/sell/${listing.id}/edit`} className="rounded-lg bg-primary-700 px-3 py-2 text-sm font-bold text-white">Edit</Link></div></li>)}</ul></section>}
    </section></AppLayout>;
}
