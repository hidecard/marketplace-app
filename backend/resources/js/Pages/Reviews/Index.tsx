import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, MessageSquare, Star } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';
import { t, useLocale } from '../../lib/i18n';

type Review = {
    id: number;
    rating: number;
    body?: string | null;
    product_id: number;
    product_title: string;
    user_name: string;
    created_at?: string;
};
type Product = { id: number; title?: string; name?: string };
type Props = SharedProps & Record<string, unknown> & {
    reviews: Review[];
    eligibleProducts: Product[];
    selectedProductId?: number | null;
};

function Stars({ rating, large = false }: { rating: number; large?: boolean }) {
    return <span className={`inline-flex items-center gap-0.5 text-amber-500 ${large ? 'text-xl' : 'text-sm'}`} aria-label={`${rating} out of 5 stars`}>
        {Array.from({ length: 5 }, (_, index) => <Star key={index} size={large ? 20 : 15} fill={index < rating ? 'currentColor' : 'none'} />)}
    </span>;
}

function ReviewForm({ product }: { product: Product }) {
    const [locale] = useLocale();
    const form = useForm({ rating: 5, body: '' });
    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(`/products/${product.id}/reviews`, { preserveScroll: true });
    };
    return <form onSubmit={submit} className="rounded-2xl border border-primary-100 bg-primary-50 p-5 shadow-sm">
        <div className="flex items-start gap-3">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-600 text-white"><Star size={18} fill="currentColor" /></span>
            <div><p className="text-xs font-bold uppercase tracking-wider text-primary-700">{t(locale, 'yourPurchase')}</p><h2 className="mt-1 font-bold text-primary-950">{t(locale, 'reviewVerb')} {product.title || product.name || t(locale, 'thisProduct')}</h2></div>
        </div>
        <label className="mt-5 block text-sm font-semibold text-gray-700">{t(locale, 'yourRating')}</label>
        <div className="mt-2 flex items-center gap-3">
            <select value={form.data.rating} onChange={(event) => form.setData('rating', Number(event.target.value))} className="rounded-lg border-gray-200 bg-white text-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="5">5 · {t(locale, 'ratingExcellent')}</option><option value="4">4 · {t(locale, 'ratingGood')}</option><option value="3">3 · {t(locale, 'ratingOkay')}</option><option value="2">2 · {t(locale, 'ratingPoor')}</option><option value="1">1 · {t(locale, 'ratingBad')}</option>
            </select>
            <Stars rating={form.data.rating} />
        </div>
        <textarea value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} placeholder={t(locale, 'shareExperience')} className="mt-3 min-h-24 w-full rounded-xl border-gray-200 bg-white text-sm focus:border-primary-500 focus:ring-primary-500" maxLength={2000} />
        {form.errors.rating && <p className="mt-2 text-sm text-red-600">{form.errors.rating}</p>}
        {form.errors.body && <p className="mt-2 text-sm text-red-600">{form.errors.body}</p>}
        <button type="submit" disabled={form.processing} className="mt-3 rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-60">{form.processing ? t(locale, 'submitting') : t(locale, 'submitReview')}</button>
    </form>;
}

export default function Index() {
    const { reviews, eligibleProducts, selectedProductId, flash } = usePage<Props>().props;
    const [locale] = useLocale();
    return <AppLayout><section className="mx-auto max-w-5xl px-4 py-6 pb-28 sm:px-6 sm:py-8">
        <Link href="/profile" className="inline-flex items-center gap-1 text-sm font-semibold text-gray-500 hover:text-primary-700"><ArrowLeft size={16} /> {t(locale, 'backToProfile')}</Link>
        <div className="mt-5 flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-bold uppercase tracking-widest text-primary-700">{t(locale, 'communityTrust')}</p><h1 className="mt-2 text-3xl font-black text-gray-950">{t(locale, 'reviews')}</h1><p className="mt-2 text-gray-500">{t(locale, 'readFeedbackHint')}</p></div><div className="rounded-2xl bg-white px-4 py-3 text-right shadow-sm ring-1 ring-gray-100"><p className="text-2xl font-black text-primary-700">{reviews.length}</p><p className="text-xs font-semibold text-gray-500">{t(locale, 'recentReviews')}</p></div></div>
        {flash?.success && <p className="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-700">{flash.success}</p>}
        {flash?.error && <p className="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-medium text-red-700">{flash.error}</p>}
        {eligibleProducts.length > 0 && <section className="mt-8"><div className="mb-3 flex items-center gap-2"><MessageSquare size={19} className="text-primary-600" /><h2 className="text-xl font-bold text-gray-900">{t(locale, 'waitingReview')}</h2></div>{selectedProductId && eligibleProducts.some((product) => product.id === selectedProductId) && <p className="mb-4 rounded-xl border border-primary-100 bg-primary-50 p-3 text-sm font-semibold text-primary-800">{t(locale, 'showingOrderFirst')}</p>}<div className="grid gap-4 md:grid-cols-2">{eligibleProducts.map((product) => <ReviewForm key={product.id} product={product} />)}</div></section>}
        <section className="mt-8"><h2 className="text-xl font-bold text-gray-900">{t(locale, 'customerReviews')}</h2><div className="mt-4 space-y-4">{reviews.map((review) => <article key={review.id} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100"><div className="flex flex-wrap items-start justify-between gap-3"><div><h3 className="font-bold text-gray-900">{review.product_title}</h3><p className="mt-1 text-sm text-gray-500">{review.user_name} · {review.created_at || t(locale, 'recently')}</p></div><Stars rating={review.rating} /></div>{review.body && <p className="mt-4 whitespace-pre-line leading-6 text-gray-700">{review.body}</p>}</article>)}{reviews.length === 0 && <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center"><MessageSquare className="mx-auto text-gray-300" size={46} /><h3 className="mt-4 font-bold text-gray-900">{t(locale, 'noReviewsYet')}</h3><p className="mt-1 text-sm text-gray-500">{t(locale, 'completedPurchasesHint')}</p><Link href="/products" className="mt-5 inline-flex rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white">{t(locale, 'browseProducts')}</Link></div>}</div></section>
    </section></AppLayout>;
}
