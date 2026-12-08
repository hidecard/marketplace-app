<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\BusinessController as ApiBusinessController;
use App\Http\Controllers\Api\ReportController as ApiReportController;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Shop;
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
        $shop = $this->scopedShop($request);
        $products = $shop
            ? $shop->products()->latest()->paginate(50)
            : Product::query()->latest()->paginate(50);

        return Inertia::render('Seller/Inventory', ['products' => $products]);
    }

    public function inventoryMovements(Request $request): Response
    {
        $shop = $this->scopedShop($request);
        $type = $request->string('type')->toString();
        $type = in_array($type, ApiBusinessController::MOVEMENT_TYPES, true) ? $type : null;
        $movements = InventoryMovement::query()
            ->when($shop, fn ($query) => $query->where('shop_id', $shop->id))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->with(['product:id,title', 'actor:id,name'])
            ->latest()
            ->paginate(min($request->integer('per_page', 30), 100))
            ->withQueryString();

        return Inertia::render('Seller/InventoryMovements', ['movements' => $movements, 'typeFilter' => $type]);
    }

    public function pos(Request $request): Response
    {
        $shop = $this->scopedShop($request);
        $lastSale = null;
        if ($request->filled('sale_id')) {
            $saleQuery = PosSale::query();
            if ($shop) {
                $saleQuery->where('shop_id', $shop->id);
            }
            $sale = $saleQuery->find($request->integer('sale_id'));
            if ($sale) {
                $lastSale = $sale->only(['id', 'subtotal', 'discount', 'tax', 'total', 'payment_method', 'items', 'created_at']) + ['shop_name' => $shop?->name ?? $sale->shop?->name ?? ''];
            }
        }
        $productsQuery = $shop ? $shop->products() : Product::query();
        // Server-side print queue (pending jobs) — the localStorage queue
        // in the POS page is only a fallback cache for these records.
        $pendingPrintJobs = PrintJob::query()
            ->where('status', PrintJob::STATUS_PENDING)
            ->when($shop, fn ($query) => $query->where('shop_id', $shop->id))
            ->when(! $shop && ! $request->user()->isAdmin(), fn ($query) => $query->where('seller_id', $request->user()->id))
            ->latest()
            ->limit(20)
            ->get(['id', 'pos_sale_id', 'payload', 'reason', 'attempts', 'created_at']);

        return Inertia::render('Seller/POS', [
            'products' => $productsQuery->where('status', 'active')->where('stock', '>', 0)->orderBy('title')->get(['id', 'title', 'price', 'stock']),
            'lastSale' => $lastSale,
            'pendingPrintJobs' => $pendingPrintJobs,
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
            'shop_id' => ['sometimes', 'integer', 'exists:shops,id'],
        ]);
        $items = $data['items'] ?? [['product_id' => $data['product_id'], 'quantity' => $data['quantity']]];
        $merge = [
            'items' => $items,
            'discount' => $data['discount'] ?? 0,
            'tax' => $data['tax'] ?? 0,
            'idempotency_key' => $data['idempotency_key'] ?? 'web-pos-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4)),
        ];
        if (isset($data['shop_id'])) {
            $merge['shop_id'] = $data['shop_id'];
        }
        $request->merge($merge);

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
        $shop = $this->scopedShop($request);
        $query = Expense::query();
        if ($shop) {
            $query->where('shop_id', $shop->id);
        }

        return Inertia::render('Seller/Expenses', ['expenses' => $query->latest('expense_date')->paginate(30)]);
    }

    public function expense(Request $request): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'category' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:5000'], 'expense_date' => ['required', 'date'], 'idempotency_key' => ['sometimes', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'], 'shop_id' => ['sometimes', 'integer', 'exists:shops,id']]);
        $merge = [...$data, 'idempotency_key' => $data['idempotency_key'] ?? 'web-expense-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4))];
        if (isset($data['shop_id'])) {
            $merge['shop_id'] = $data['shop_id'];
        }
        $request->merge($merge);
        /** @var JsonResponse $response */
        $response = app(ApiBusinessController::class)->createExpense($request);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', $response->getData(true)['message'] ?? 'Expense failed.');
        }

        return back()->with('success', 'Expense recorded.');
    }

    public function reports(Request $request): Response
    {
        $data = app(ApiReportController::class)->summary($request)->getData(true);

        return Inertia::render('Seller/Reports', ['summary' => $data]);
    }

    public function adjust(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || (int) $product->seller_id === (int) $request->user()->id, 403);
        $data = $request->validate(['quantity_delta' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'], 'reason' => ['required', 'string', 'max:80'], 'idempotency_key' => ['sometimes', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'], 'shop_id' => ['sometimes', 'integer', 'exists:shops,id']]);
        $merge = [...$data, 'product_id' => $product->id, 'idempotency_key' => $data['idempotency_key'] ?? 'web-stock-'.now()->format('YmdHis').'-'.bin2hex(random_bytes(4))];
        if (isset($data['shop_id'])) {
            $merge['shop_id'] = $data['shop_id'];
        }
        $request->merge($merge);
        /** @var JsonResponse $response */
        $response = app(ApiBusinessController::class)->adjustInventory($request);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', $response->getData(true)['message'] ?? 'Stock update failed.');
        }

        return back()->with('success', 'Stock updated.');
    }

    /**
     * The shop the current user manages. Admins bypass seller scoping and
     * see every shop unless they filter to one with ?shop_id=.
     */
    private function scopedShop(Request $request): ?Shop
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return $request->filled('shop_id') ? Shop::find($request->integer('shop_id')) : null;
        }

        return $user->shop;
    }
}
