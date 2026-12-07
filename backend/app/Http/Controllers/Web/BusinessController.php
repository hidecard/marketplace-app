<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\BusinessController as ApiBusinessController;
use App\Http\Controllers\Api\ReportController as ApiReportController;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    public function dashboard(Request $request): Response|RedirectResponse
    {
        $shop = $request->user()->shop;
        if (! $shop) {
            return redirect('/seller/shop/create');
        }
        $orders = Order::where('seller_id', $request->user()->id);
        $products = $shop->products();

        return Inertia::render('Seller/Dashboard', [
            'shop' => ['name' => $shop->name, 'verification_status' => $shop->verification_status],
            'stats' => [
                'products' => (clone $products)->count(),
                'low_stock' => (clone $products)->where('stock', '<=', 5)->count(),
                'orders' => (clone $orders)->count(),
                'revenue' => (float) (clone $orders)->whereIn('status', ['confirmed', 'processing', 'shipped', 'delivered'])->sum('total'),
            ],
            'recentOrders' => (clone $orders)->with('buyer:id,name')->latest()->limit(6)->get(['id', 'order_number', 'buyer_id', 'total', 'status', 'created_at']),
        ]);
    }

    public function inventory(Request $request): Response
    {
        return Inertia::render('Seller/Inventory', ['products' => $request->user()->shop->products()->latest()->paginate(50)]);
    }

    public function inventoryMovements(Request $request): Response
    {
        $shop = $request->user()->shop;
        $movements = InventoryMovement::query()
            ->where('shop_id', $shop->id)
            ->with(['product:id,title', 'actor:id,name'])
            ->latest()
            ->paginate(min($request->integer('per_page', 30), 100));

        return Inertia::render('Seller/InventoryMovements', ['movements' => $movements]);
    }

    public function pos(Request $request): Response
    {
        $shop = $request->user()->shop;
        $lastSale = null;
        if ($request->filled('sale_id')) {
            $sale = PosSale::query()->where('shop_id', $shop->id)->find($request->integer('sale_id'));
            if ($sale) {
                $lastSale = $sale->only(['id', 'subtotal', 'discount', 'tax', 'total', 'payment_method', 'items', 'created_at']) + ['shop_name' => $shop->name];
            }
        }

        return Inertia::render('Seller/POS', [
            'products' => $shop->products()->where('status', 'active')->where('stock', '>', 0)->orderBy('title')->get(['id', 'title', 'price', 'stock']),
            'lastSale' => $lastSale,
        ]);
    }

    public function sale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required_without:product_id', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required_with:items', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:1000'],
            // Legacy single-product form payload, kept for backwards compatibility.
            'product_id' => ['required_without:items', 'integer', 'exists:products,id'],
            'quantity' => ['required_without:items', 'integer', 'min:1', 'max:1000'],
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'tax' => ['sometimes', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,kbzpay,wavepay,bank_transfer'],
            'idempotency_key' => ['sometimes', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $items = $data['items'] ?? [['product_id' => $data['product_id'], 'quantity' => $data['quantity']]];
        $request->merge([
            'items' => $items,
            'discount' => $data['discount'] ?? 0,
            'tax' => $data['tax'] ?? 0,
            'idempotency_key' => $data['idempotency_key'] ?? 'web-pos-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)),
        ]);

        /** @var JsonResponse $response */
        $response = app(ApiBusinessController::class)->posSale($request);
        $payload = $response->getData(true);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', $payload['message'] ?? 'POS sale failed.');
        }

        return redirect()->route('seller.pos', ['sale_id' => $payload['sale']['id']])
            ->with('success', 'POS sale completed.');
    }

    public function expenses(Request $request): Response
    {
        return Inertia::render('Seller/Expenses', ['expenses' => app(Expense::class)->where('shop_id', $request->user()->shop->id)->latest('expense_date')->paginate(30)]);
    }

    public function expense(Request $request): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'category' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:5000'], 'expense_date' => ['required', 'date']]);
        $request->merge([...$data, 'idempotency_key' => 'web-expense-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4))]);
        app(ApiBusinessController::class)->createExpense($request);

        return back()->with('success', 'Expense recorded.');
    }

    public function reports(Request $request): Response
    {
        $data = app(ApiReportController::class)->summary($request)->getData(true);

        return Inertia::render('Seller/Reports', ['summary' => $data]);
    }

    public function adjust(Request $request, Product $product): RedirectResponse
    {
        abort_unless((int) $product->seller_id === (int) $request->user()->id, 403);
        $data = $request->validate(['quantity_delta' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'], 'reason' => ['required', 'string', 'max:80']]);
        $request->merge([...$data, 'product_id' => $product->id, 'idempotency_key' => 'web-stock-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4))]);
        app(ApiBusinessController::class)->adjustInventory($request);

        return back()->with('success', 'Stock updated.');
    }
}
