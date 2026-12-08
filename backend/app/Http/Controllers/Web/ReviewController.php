<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function index(Request $request): Response
    {
        // Load the complete product row rather than selecting legacy name/title
        // columns explicitly; older production databases may have only one of
        // those columns until the compatibility migration has run.
        $reviews = Review::query()->where('is_visible', true)->with(['product', 'user:id,name'])->latest()->limit(100)->get()->map(fn (Review $review) => [
            'id' => $review->id, 'rating' => $review->rating, 'body' => $review->body, 'product_id' => $review->product_id,
            'product_title' => $review->product?->title ?: $review->product?->name ?: 'Product', 'user_name' => $review->user?->name ?: 'Customer', 'created_at' => $review->created_at?->toDateString(),
        ]);
        $eligibleIds = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.buyer_id', $request->user()->id)->whereIn('orders.status', ['delivered', 'completed'])->whereNotExists(fn ($query) => $query->selectRaw('1')->from('reviews')->whereColumn('reviews.product_id', 'order_items.product_id')->where('reviews.user_id', $request->user()->id))->distinct()->pluck('order_items.product_id');
        $selectedProductId = $request->integer('product_id') ?: null;
        $eligibleProducts = Product::whereIn('id', $eligibleIds)->get();
        if ($selectedProductId && $eligibleProducts->contains('id', $selectedProductId)) {
            $eligibleProducts = $eligibleProducts->sortByDesc(fn (Product $product) => (int) $product->id === $selectedProductId)->values();
        }

        return Inertia::render('Reviews/Index', ['reviews' => $reviews, 'eligibleProducts' => $eligibleProducts, 'selectedProductId' => $selectedProductId]);
    }

    public function storeForOrder(Request $request, Order $order): RedirectResponse
    {
        abort_unless((int) $order->buyer_id === (int) $request->user()->id, 403);
        abort_unless(in_array($order->status, ['delivered', 'completed'], true), 403);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        if (($data['idempotency_key'] ?? null) && Cache::has($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']))) {
            return back()->with('success', 'Review submitted.');
        }
        $product = Product::findOrFail($data['product_id']);
        abort_unless($order->items()->where('product_id', $product->id)->exists(), 403);
        abort_if(Review::where('user_id', $request->user()->id)->where('product_id', $product->id)->exists(), 422, 'You already reviewed this product.');
        $review = ['order_id' => $order->id, 'user_id' => $request->user()->id, 'product_id' => $product->id, 'shop_id' => $product->shop_id, 'rating' => $data['rating'], 'body' => $data['body'] ?? null, 'is_visible' => true];
        if (Schema::hasColumn('reviews', 'buyer_id')) {
            $review['buyer_id'] = $request->user()->id;
        }
        $created = Review::create($review);
        if ($data['idempotency_key'] ?? null) {
            Cache::put($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']), $created->id, now()->addDay());
        }

        return back()->with('success', 'Review submitted.');
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'body' => ['nullable', 'string', 'max:2000'], 'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/']]);
        if (($data['idempotency_key'] ?? null) && Cache::has($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']))) {
            return back()->with('success', 'Review submitted.');
        }
        $orderId = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.buyer_id', $request->user()->id)->where('order_items.product_id', $product->id)->whereIn('orders.status', ['delivered', 'completed'])->value('orders.id');
        abort_unless($orderId, 403);
        abort_if(Review::where('user_id', $request->user()->id)->where('product_id', $product->id)->exists(), 422, 'You already reviewed this product.');
        $review = ['order_id' => $orderId, 'user_id' => $request->user()->id, 'product_id' => $product->id, 'shop_id' => $product->shop_id, 'rating' => $data['rating'], 'body' => $data['body'] ?? null, 'is_visible' => true];
        // Hostinger may still have the legacy reviews schema where buyer_id is
        // required. Keep the canonical user_id while satisfying that schema;
        // fresh Laravel installs do not have to carry the legacy column.
        if (Schema::hasColumn('reviews', 'buyer_id')) {
            $review['buyer_id'] = $request->user()->id;
        }
        $created = Review::create($review);
        if ($data['idempotency_key'] ?? null) {
            Cache::put($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']), $created->id, now()->addDay());
        }

        return back()->with('success', 'Review submitted.');
    }

    private function idempotencyCacheKey(int $userId, string $key): string
    {
        return 'web-review:'.$userId.':'.hash('sha256', $key);
    }
}
