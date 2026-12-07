<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\ProductImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SellController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $redirect = $this->requireVerifiedPhone($request);
        if ($redirect) {
            return $redirect;
        }

        return Inertia::render('Sell/Index', $this->formProps($request, null));
    }

    public function store(Request $request): RedirectResponse
    {
        $redirect = $this->requireVerifiedPhone($request);
        if ($redirect) {
            return $redirect;
        }

        $user = $request->user();
        $idempotencyKey = $request->string('idempotency_key')->toString() ?: null;
        if ($idempotencyKey) {
            $existingId = Cache::get($this->idempotencyCacheKey($user->id, $idempotencyKey));
            if ($existingId && ($existing = Product::find($existingId))) {
                return redirect('/products/'.$existing->id)->with('success', 'Listing created successfully.');
            }
        }

        $data = $this->validated($request);
        $data['seller_id'] = $user->id;
        $shop = $user->shop;
        $data['shop_id'] = $shop && $shop->verified ? $shop->id : null;
        $data['is_individual_listing'] = $data['shop_id'] === null;
        $data['slug'] = $this->slug($data['title']);
        $product = Product::create($data);
        if ($idempotencyKey) {
            Cache::put($this->idempotencyCacheKey($user->id, $idempotencyKey), $product->id, now()->addDay());
        }

        return redirect('/products/'.$product->id)->with('success', 'Listing created successfully.');
    }

    public function edit(Request $request, Product $product): Response|RedirectResponse
    {
        abort_unless((int) $product->seller_id === (int) $request->user()->id, 403);
        $redirect = $this->requireVerifiedPhone($request);
        if ($redirect) {
            return $redirect;
        }

        return Inertia::render('Sell/Index', $this->formProps($request, $product));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless((int) $product->seller_id === (int) $request->user()->id, 403);
        $redirect = $this->requireVerifiedPhone($request);
        if ($redirect) {
            return $redirect;
        }

        $data = $this->validated($request, true);
        if (isset($data['title']) && $data['title'] !== $product->title) {
            $data['slug'] = $this->slug($data['title'], $product->id);
        }
        unset($data['shop_id'], $data['seller_id']);
        $product->update($data);

        return redirect('/products/'.$product->id)->with('success', 'Listing updated successfully.');
    }

    private function requireVerifiedPhone(Request $request): ?RedirectResponse
    {
        if ($request->user()->phone_verified) {
            return null;
        }

        return redirect()->route('verify.phone')->with('error', 'Verify your phone number before listing an item.');
    }

    private function formProps(Request $request, ?Product $product): array
    {
        $listings = Product::where('seller_id', $request->user()->id)->latest()->limit(20)->get();
        $listings->each(fn (Product $listing) => $listing->setAttribute('images', ProductImages::normalize($listing->images)));

        return [
            'product' => $product,
            'shop' => $request->user()->shop,
            'categories' => Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'myListings' => $listings,
            'phoneVerified' => (bool) $request->user()->phone_verified,
        ];
    }

    private function idempotencyCacheKey(int $userId, string $key): string
    {
        return 'sell-listing:'.$userId.':'.hash('sha256', $key);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'title' => [$required, 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'price' => [$required, 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'stock' => [$required, 'integer', 'min:0', 'max:1000000'],
            'condition' => [$required, 'in:new,used,refurbished'],
            'status' => ['nullable', 'in:active,inactive,sold,hidden'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['file', 'image', 'max:5120'],
            'image_urls' => ['nullable', 'string', 'max:20000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $urls = collect(preg_split('/\s*,\s*|\r?\n/', (string) ($data['image_urls'] ?? '')))->filter()->filter(fn ($url) => filter_var($url, FILTER_VALIDATE_URL))->values()->all();
        $uploaded = collect($request->file('images', []))->map(fn ($file) => '/media/'.ltrim($file->store('products', 'public'), '/'))->all();
        unset($data['image_urls'], $data['idempotency_key']);
        if ($urls || $uploaded || ! $partial) {
            $data['images'] = array_values(array_slice(array_merge($urls, $uploaded), 0, 10));
        } else {
            unset($data['images']);
        }
        if (array_key_exists('category_id', $data)) {
            $data['category_ref_id'] = $data['category_id'];
        }
        if (array_key_exists('title', $data)) {
            $data['name'] = $data['title'];
        }

        return $data;
    }

    private function slug(string $title, ?int $ignore = null): string
    {
        $base = Str::slug($title) ?: 'product';
        $slug = $base;
        $number = 2;
        while (Product::where('slug', $slug)->when($ignore, fn ($query) => $query->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.($number++);
        }

        return $slug;
    }
}
