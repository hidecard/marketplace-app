import { formatDateTime, formatNumber } from './../../lib/format';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { t, useLocale, type I18nKey } from '../../lib/i18n';

type Product = { id: number; title: string; price: string; stock: number }; type Summary = { range: { from: string; to: string }; pos: { revenue: number; gross_profit: number; count: number }; marketplace_orders: { revenue: number; count: number }; expenses: { total: number }; net_profit: number };
export function Inventory() { const [locale] = useLocale(); const { products, flash } = usePage<{ products: { data: Product[] }; flash?: { success?: string } }>().props; return <AppLayout><section className="mx-auto max-w-5xl px-4 py-12"><div className="flex flex-wrap items-end justify-between gap-4"><h1 className="text-3xl font-black sm:text-4xl">{t(locale, 'inventory')}</h1><Link href="/seller/inventory/movements" className="font-bold text-primary-700">{t(locale, 'movementHistory')} →</Link></div>{flash?.success && <p className="mt-4 rounded-xl bg-emerald-50 p-4 text-emerald-700">{flash.success}</p>}<div className="mt-8 space-y-3">{products.data.map((product) => <InventoryRow key={product.id} product={product} />)}</div></section></AppLayout>; }
function InventoryRow({ product }: { product: Product }) { const [locale] = useLocale(); const form = useForm({ quantity_delta: 1, reason: 'Manual adjustment' }); return <form onSubmit={(e) => { e.preventDefault(); form.post(`/seller/inventory/${product.id}/adjust`); }} className="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-5 ring-1 ring-slate-200"><div className="min-w-0 flex-1"><p className="truncate font-black">{product.title}</p><p className="text-sm text-slate-500">{product.price} MMK</p></div><span className="shrink-0 font-bold">{product.stock} {t(locale, 'units')}</span><input type="number" value={form.data.quantity_delta} onChange={(e) => form.setData('quantity_delta', Number(e.target.value))} className="min-h-11 w-24 rounded-xl border-slate-300" /><button className="min-h-11 rounded-xl bg-primary-700 px-3 py-2.5 font-bold text-white">{t(locale, 'adjust')}</button>{Object.values(form.errors).map((error) => <p key={error} className="w-full text-sm text-red-600">{error}</p>)}</form>; }
type CartLine = { product_id: number; title: string; price: number; stock: number; quantity: number };
type PosSaleItem = { product_id: number; name: string; quantity: number; unit_price: string | number; line_total: string | number };
type LastSale = { id: number; subtotal: string | number; discount: string | number; tax: string | number; total: string | number; payment_method: string; items: PosSaleItem[]; created_at: string; shop_name?: string };
type PrintJob = { type: 'pos_receipt'; saleId: number; shopId: number | null; payload: LastSale; reason: string; status: 'pending'; createdAt: string; serverId?: number };
type ServerPrintJob = { id: number; pos_sale_id: number; payload: LastSale; reason?: string | null; attempts: number; created_at: string };
const PRINT_QUEUE_KEY = 'pendingPrintJobs';
const PRINT_QUEUE_MAX = 20;

function generateIdempotencyKey(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return `web-pos-${crypto.randomUUID()}`;
    }
    return `web-pos-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function escapeHtml(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

type ReceiptLabels = { date: string; receipt: string; subtotal: string; discount: string; tax: string; total: string; payment: string; thankYou: string };

function buildReceiptHtml(sale: LastSale, shopName: string, labels: ReceiptLabels): string {
    const itemsHtml = sale.items.map((item) => `
      <div class="row"><span>${escapeHtml(item.name)}</span></div>
      <div class="row"><span>${item.quantity} x ${formatNumber(item.unit_price)} MMK</span><span>${formatNumber(item.line_total)} MMK</span></div>`).join('');
    return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${escapeHtml(labels.receipt)} ${sale.id}</title><style>body{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;width:80mm;margin:0 auto;padding:12px;color:#000}.center{text-align:center}.line{border-top:1px dashed #000;margin:10px 0}.row{display:flex;justify-content:space-between;gap:8px}.bold{font-weight:700}h2{margin:0;font-size:18px}p{margin:2px 0;font-size:13px}</style></head><body><div class="center"><h2>${escapeHtml(shopName)}</h2></div><div class="line"></div><p>${escapeHtml(labels.date)}: ${escapeHtml(formatDateTime(sale.created_at))}</p><p>${escapeHtml(labels.receipt)}: #${sale.id}</p><div class="line"></div>${itemsHtml}<div class="line"></div><div class="row"><span>${escapeHtml(labels.subtotal)}:</span><span>${formatNumber(sale.subtotal)} MMK</span></div>${Number(sale.discount) > 0 ? `<div class="row"><span>${escapeHtml(labels.discount)}:</span><span>-${formatNumber(sale.discount)} MMK</span></div>` : ''}${Number(sale.tax) > 0 ? `<div class="row"><span>${escapeHtml(labels.tax)}:</span><span>${formatNumber(sale.tax)} MMK</span></div>` : ''}<div class="row bold"><span>${escapeHtml(labels.total)}:</span><span>${formatNumber(sale.total)} MMK</span></div><div class="line"></div><p>${escapeHtml(labels.payment)}: ${escapeHtml(sale.payment_method.toUpperCase())}</p><div class="line"></div><div class="center"><p>${escapeHtml(labels.thankYou)}</p></div></body></html>`;
}

function readPrintQueue(): PrintJob[] {
    try {
        const stored = window.localStorage.getItem(PRINT_QUEUE_KEY);
        const parsed = stored ? JSON.parse(stored) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function POS() {
    const [locale] = useLocale();
    const { products, flash, lastSale, shop, pendingPrintJobs } = usePage<{ products: Product[]; flash?: { success?: string; error?: string }; lastSale?: LastSale | null; shop?: { id: number; name: string } | null; pendingPrintJobs?: ServerPrintJob[] }>().props;
    const [cart, setCart] = useState<CartLine[]>([]);
    const [selectedId, setSelectedId] = useState<number>(products[0]?.id || 0);
    const [addQuantity, setAddQuantity] = useState<number>(1);
    const [discount, setDiscount] = useState<number>(0);
    const [tax, setTax] = useState<number>(0);
    const [paymentMethod, setPaymentMethod] = useState<string>('cash');
    const [idempotencyKey, setIdempotencyKey] = useState<string>(() => generateIdempotencyKey());
    const [submitting, setSubmitting] = useState<boolean>(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [printError, setPrintError] = useState<string | null>(null);
    const [queuedJobs, setQueuedJobs] = useState<PrintJob[]>([]);

    // Server-side print queue is the record; localStorage is only a
    // fallback cache for jobs created before the server round-trip.
    // Server jobs win when the same sale is in both queues.
    useEffect(() => {
        const serverJobs: PrintJob[] = (pendingPrintJobs || []).map((job) => ({ type: 'pos_receipt' as const, saleId: job.pos_sale_id, shopId: shop?.id ?? null, payload: job.payload, reason: job.reason || '', status: 'pending' as const, createdAt: job.created_at, serverId: job.id }));
        const serverSaleIds = new Set(serverJobs.map((job) => job.saleId));
        setQueuedJobs([...serverJobs, ...readPrintQueue().filter((job) => !serverSaleIds.has(job.saleId))]);
    }, [pendingPrintJobs]);

    const subtotal = useMemo(() => cart.reduce((sum, line) => sum + line.price * line.quantity, 0), [cart]);
    const estimatedTotal = useMemo(() => Math.max(0, subtotal - discount + tax), [subtotal, discount, tax]);
    const shopName = lastSale?.shop_name || shop?.name || '';
    const receiptLabels: ReceiptLabels = { date: t(locale, 'receiptDate'), receipt: t(locale, 'receipt'), subtotal: t(locale, 'subtotal'), discount: t(locale, 'posDiscount'), tax: t(locale, 'posTax'), total: t(locale, 'receiptTotal'), payment: t(locale, 'payment'), thankYou: t(locale, 'posReceiptThankYou') };

    const addToCart = () => {
        const product = products.find((p) => p.id === selectedId);
        if (!product || addQuantity < 1) return;
        const price = Number(product.price);
        setCart((prev) => {
            const existing = prev.find((line) => line.product_id === product.id);
            const quantity = Math.min((existing?.quantity || 0) + addQuantity, product.stock);
            if (existing) return prev.map((line) => line.product_id === product.id ? { ...line, quantity } : line);
            return [...prev, { product_id: product.id, title: product.title, price, stock: product.stock, quantity }];
        });
    };
    const updateQuantity = (productId: number, quantity: number) => {
        setCart((prev) => prev.map((line) => line.product_id === productId ? { ...line, quantity: Math.max(1, Math.min(quantity, line.stock)) } : line));
    };
    const removeFromCart = (productId: number) => { setCart((prev) => prev.filter((line) => line.product_id !== productId)); };

    const completeSale = () => {
        if (cart.length === 0 || submitting) return;
        setSubmitting(true);
        setSubmitError(null);
        setPrintError(null);
        router.post('/seller/pos', {
            items: cart.map((line) => ({ product_id: line.product_id, quantity: line.quantity })),
            discount, tax, payment_method: paymentMethod, idempotency_key: idempotencyKey,
        }, {
            preserveScroll: true,
            onSuccess: () => { setCart([]); setDiscount(0); setTax(0); setIdempotencyKey(generateIdempotencyKey()); },
            onError: (errors) => { setSubmitError(Object.values(errors)[0] || t(locale, 'posSaleFailed')); },
            onFinish: () => { setSubmitting(false); },
        });
    };

    const queueFailedPrint = (sale: LastSale, reason: string) => {
        try {
            const queue = [...readPrintQueue(), { type: 'pos_receipt' as const, saleId: sale.id, shopId: shop?.id ?? null, payload: sale, reason, status: 'pending' as const, createdAt: new Date().toISOString() }];
            const bounded = queue.slice(-PRINT_QUEUE_MAX);
            window.localStorage.setItem(PRINT_QUEUE_KEY, JSON.stringify(bounded));
            setQueuedJobs(bounded);
        } catch (err) {
            console.error('Failed to queue print job:', err);
        }
        // Record the failed print server-side too (firstOrCreate by sale,
        // so a repeat failure re-queues the same row, not a duplicate).
        router.post('/seller/print-jobs', { pos_sale_id: sale.id, reason }, { preserveState: true, preserveScroll: true });
    };

    const markServerPrinted = (serverId?: number) => {
        if (!serverId) return;
        router.post(`/seller/print-jobs/${serverId}/printed`, {}, { preserveState: true, preserveScroll: true });
    };

    const tryPrint = (sale: LastSale): boolean => {
        const receiptWindow = window.open('', '_blank');
        if (!receiptWindow) return false;
        receiptWindow.document.open();
        receiptWindow.document.write(buildReceiptHtml(sale, shopName, receiptLabels));
        receiptWindow.document.close();
        receiptWindow.focus();
        try {
            receiptWindow.print();
            return true;
        } catch {
            return false;
        }
    };

    const printSale = (sale: LastSale) => {
        if (tryPrint(sale)) {
            const job = queuedJobs.find((queued) => queued.saleId === sale.id);
            if (job?.serverId) markServerPrinted(job.serverId);
            return true;
        }
        queueFailedPrint(sale, t(locale, 'posPrintFailedReason'));
        setPrintError(t(locale, 'posPrintFailed'));
        return false;
    };

    const retryQueuedPrints = () => {
        const remaining = queuedJobs.filter((job) => {
            const printed = tryPrint(job.payload);
            if (printed && job.serverId) markServerPrinted(job.serverId);
            return !printed;
        });
        const bounded = remaining.slice(-PRINT_QUEUE_MAX);
        window.localStorage.setItem(PRINT_QUEUE_KEY, JSON.stringify(bounded));
        setQueuedJobs(bounded);
        if (remaining.length === 0) setPrintError(null);
        else setPrintError(`${remaining.length} ${remaining.length > 1 ? t(locale, 'posReceiptsStillQueued') : t(locale, 'posReceiptStillQueued')}`);
    };

    const downloadReceipt = (sale: LastSale) => {
        const blob = new Blob([buildReceiptHtml(sale, shopName, receiptLabels)], { type: 'text/html' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `receipt-${sale.id}.html`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    };

    return <AppLayout><section className="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-12"><h1 className="text-3xl font-black sm:text-4xl">{t(locale, 'pointOfSale')}</h1>
        {flash?.success && <p className="mt-4 rounded-xl bg-emerald-50 p-4 text-emerald-700">{flash.success}</p>}
        {flash?.error && <p className="mt-4 rounded-xl bg-red-50 p-4 text-red-700">{flash.error}</p>}
        {submitError && <p className="mt-4 rounded-xl bg-red-50 p-4 text-red-700">{submitError}</p>}
        {queuedJobs.length > 0 && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 p-4 text-amber-800"><span>{queuedJobs.length} {queuedJobs.length > 1 ? t(locale, 'posReceiptsWaiting') : t(locale, 'posReceiptWaiting')}</span><button type="button" onClick={retryQueuedPrints} className="rounded-xl bg-amber-700 px-4 py-2 font-bold text-white">{t(locale, 'posRetryQueuedPrints')}</button></div>}

        {lastSale && <div className="mt-8 rounded-3xl bg-white p-6 ring-1 ring-slate-200"><div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-xl font-black">{t(locale, 'receipt')} #{lastSale.id}</h2><p className="mt-1 text-sm text-slate-500">{formatDateTime(lastSale.created_at)} · {shopName}</p></div><span className="rounded-full bg-emerald-100 px-3 py-1 text-sm font-bold text-emerald-700">{lastSale.payment_method.toUpperCase()}</span></div>
            <div className="mt-4 space-y-2">{lastSale.items.map((item) => <div key={item.product_id} className="flex justify-between gap-4 text-sm"><span>{item.name} · {item.quantity} × {formatNumber(item.unit_price)} MMK</span><b>{formatNumber(item.line_total)} MMK</b></div>)}</div>
            <div className="mt-4 space-y-1 border-t border-slate-100 pt-4 text-sm"><div className="flex justify-between"><span className="text-slate-500">{t(locale, 'subtotal')}</span><span>{formatNumber(lastSale.subtotal)} MMK</span></div>{Number(lastSale.discount) > 0 && <div className="flex justify-between"><span className="text-slate-500">{t(locale, 'posDiscount')}</span><span>-{formatNumber(lastSale.discount)} MMK</span></div>}{Number(lastSale.tax) > 0 && <div className="flex justify-between"><span className="text-slate-500">{t(locale, 'posTax')}</span><span>{formatNumber(lastSale.tax)} MMK</span></div>}<div className="flex justify-between text-lg font-black"><span>{t(locale, 'posTotalServer')}</span><span className="text-primary-700">{formatNumber(lastSale.total)} MMK</span></div></div>
            <div className="mt-5 flex flex-wrap gap-3"><button type="button" onClick={() => printSale(lastSale)} className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white">{t(locale, 'posPrintReceipt')}</button><button type="button" onClick={() => downloadReceipt(lastSale)} className="rounded-xl bg-white px-4 py-2 font-bold ring-1 ring-slate-300">{t(locale, 'posDownloadReceipt')}</button></div>
            {printError && <p className="mt-3 text-sm text-amber-700">{printError}</p>}
        </div>}

        <div className="mt-8 rounded-3xl bg-white p-6 ring-1 ring-slate-200">
            <h2 className="text-lg font-black">{t(locale, 'addToCart')}</h2>
            <div className="mt-4 flex flex-wrap gap-3"><select value={selectedId} onChange={(e) => setSelectedId(Number(e.target.value))} className="min-w-0 flex-1 rounded-xl border-slate-300">{products.map((p) => <option key={p.id} value={p.id}>{p.title} · {p.stock} {t(locale, 'left')} · {formatNumber(p.price)} MMK</option>)}</select><input type="number" min="1" value={addQuantity} onChange={(e) => setAddQuantity(Math.max(1, Number(e.target.value) || 1))} className="min-h-11 w-24 rounded-xl border-slate-300" aria-label={t(locale, 'quantity')} /><button type="button" onClick={addToCart} disabled={products.length === 0} className="min-h-11 rounded-xl bg-slate-900 px-3 py-2.5 font-bold text-white disabled:opacity-50">{t(locale, 'add')}</button></div>

            {cart.length === 0 ? <p className="mt-6 text-sm text-slate-500">{t(locale, 'posCartEmpty')}</p> : <div className="mt-6 space-y-3">{cart.map((line) => <div key={line.product_id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 p-4"><div className="min-w-0 flex-1"><p className="truncate font-bold">{line.title}</p><p className="text-sm text-slate-500">{formatNumber(line.price)} MMK {t(locale, 'each')} · {line.stock} {t(locale, 'inStock')}</p></div><input type="number" min="1" max={line.stock} value={line.quantity} onChange={(e) => updateQuantity(line.product_id, Number(e.target.value) || 1)} className="min-h-11 w-20 rounded-xl border-slate-300" aria-label={`${t(locale, 'quantity')} · ${line.title}`} /><b className="w-28 shrink-0 text-right">{formatNumber(line.price * line.quantity)} MMK</b><button type="button" onClick={() => removeFromCart(line.product_id)} className="font-bold text-red-600">{t(locale, 'remove')}</button></div>)}</div>}

            <div className="mt-6 grid gap-4 sm:grid-cols-3"><label className="block font-bold">{t(locale, 'posDiscountLabel')}<input type="number" min="0" value={discount} onChange={(e) => setDiscount(Math.max(0, Number(e.target.value) || 0))} className="mt-2 w-full rounded-xl border-slate-300" /></label><label className="block font-bold">{t(locale, 'posTaxLabel')}<input type="number" min="0" value={tax} onChange={(e) => setTax(Math.max(0, Number(e.target.value) || 0))} className="mt-2 w-full rounded-xl border-slate-300" /></label><label className="block font-bold">{t(locale, 'payment')}<select value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value)} className="mt-2 w-full rounded-xl border-slate-300"><option value="cash">{t(locale, 'cash')}</option><option value="kbzpay">{t(locale, 'kbzpay')}</option><option value="wavepay">{t(locale, 'wavepay')}</option><option value="bank_transfer">{t(locale, 'bankTransfer')}</option></select></label></div>

            <div className="mt-6 space-y-1 border-t border-slate-100 pt-4 text-sm"><div className="flex justify-between"><span className="text-slate-500">{t(locale, 'posSubtotalEstimate')}</span><span>{formatNumber(subtotal)} MMK</span></div><div className="flex justify-between text-lg font-black"><span>{t(locale, 'posEstimatedTotal')}</span><span className="text-primary-700">{formatNumber(estimatedTotal)} MMK</span></div><p className="text-xs text-slate-500">{t(locale, 'posServerTotalNote')}</p></div>
            <button type="button" onClick={completeSale} disabled={cart.length === 0 || submitting} className="mt-5 w-full rounded-xl bg-primary-700 px-4 py-3 font-bold text-white disabled:opacity-50">{submitting ? t(locale, 'processing') : `${t(locale, 'completeSale')} · ${formatNumber(estimatedTotal)} MMK`}</button>
        </div>
    </section></AppLayout>;
}
export function Expenses() { const [locale] = useLocale(); const { expenses, flash } = usePage<{ expenses: { data: { id: number; amount: string; category: string; description?: string; expense_date: string }[] }; flash?: { success?: string } }>().props; const form = useForm({ amount: '', category: '', description: '', expense_date: new Date().toISOString().slice(0, 10) }); return <AppLayout><section className="mx-auto max-w-5xl px-4 py-12"><h1 className="text-3xl font-black sm:text-4xl">{t(locale, 'expenses')}</h1><form onSubmit={(e) => { e.preventDefault(); form.post('/seller/expenses'); }} className="mt-8 grid gap-3 rounded-3xl bg-white p-6 ring-1 ring-slate-200 sm:grid-cols-4"><input placeholder={t(locale, 'amount')} type="number" min="0.01" required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} className="rounded-xl border-slate-300" /><input placeholder={t(locale, 'category')} required value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} className="rounded-xl border-slate-300" /><input placeholder={t(locale, 'description')} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="rounded-xl border-slate-300" /><input type="date" required value={form.data.expense_date} onChange={(e) => form.setData('expense_date', e.target.value)} className="rounded-xl border-slate-300" /><button disabled={form.processing} className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white disabled:opacity-50">{form.processing ? t(locale, 'savingEllipsis') : t(locale, 'addExpense')}</button>{Object.values(form.errors).map((error) => <p key={error} className="text-sm text-red-600 sm:col-span-4">{error}</p>)}</form>{flash?.success && <p className="mt-4 rounded-xl bg-emerald-50 p-4 text-emerald-700">{flash.success}</p>}{expenses.data.length === 0 ? <p className="mt-8 rounded-2xl bg-white p-8 text-center text-slate-500 ring-1 ring-slate-200">{t(locale, 'noExpensesYet')}</p> : <div className="mt-8 space-y-3">{expenses.data.map((expense) => <div key={expense.id} className="flex justify-between rounded-2xl bg-white p-5 ring-1 ring-slate-200"><span className="min-w-0 truncate"><b className="truncate">{expense.category}</b><small className="ml-3 text-slate-500">{expense.description}</small></span><b className="shrink-0">{formatNumber(expense.amount)} MMK</b></div>)}</div>}</section></AppLayout>; }
export function Reports() { const [locale] = useLocale(); const { summary } = usePage<{ summary: Summary }>().props; const [from, setFrom] = useState(summary.range.from); const [to, setTo] = useState(summary.range.to); const cards: [I18nKey, number][] = [['posRevenue', summary.pos.revenue], ['grossProfit', summary.pos.gross_profit], ['marketplaceOrders', summary.marketplace_orders.revenue], ['expenses', summary.expenses.total], ['netProfit', summary.net_profit]]; const applyRange = (e: FormEvent) => { e.preventDefault(); router.get('/seller/reports', { from, to }, { preserveState: true, replace: true }); }; return <AppLayout><section className="mx-auto max-w-6xl px-4 py-12"><h1 className="text-3xl font-black sm:text-4xl">{t(locale, 'businessReports')}</h1><form onSubmit={applyRange} className="mt-6 flex flex-wrap items-end gap-3 rounded-3xl bg-white p-5 ring-1 ring-slate-200"><label className="text-sm font-bold">{t(locale, 'from')}<input type="date" required value={from} max={to} onChange={(e) => setFrom(e.target.value)} className="mt-2 block rounded-xl border-slate-300" /></label><label className="text-sm font-bold">{t(locale, 'to')}<input type="date" required value={to} min={from} onChange={(e) => setTo(e.target.value)} className="mt-2 block rounded-xl border-slate-300" /></label><button className="rounded-xl bg-primary-700 px-4 py-2 font-bold text-white">{t(locale, 'apply')}</button><p className="w-full text-sm text-slate-500">{t(locale, 'showing')} {summary.range.from} {t(locale, 'to')} {summary.range.to}.</p></form><div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">{cards.map(([label, value]) => <div key={label} className="rounded-2xl bg-white p-5 ring-1 ring-slate-200"><p className="text-sm text-slate-500">{t(locale, label)}</p><p className="mt-2 text-2xl font-black text-primary-700">{formatNumber(value)} MMK</p></div>)}</div><Link href="/seller/products" className="mt-8 inline-block font-bold text-primary-700">{t(locale, 'sellerManageProducts')} →</Link></section></AppLayout>; }
