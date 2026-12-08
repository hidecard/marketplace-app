<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ShopController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Shop::query()->where('verified', true)->withCount(['products as active_products_count' => fn ($builder) => $builder->where('status', 'active')]);
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->toString().'%';
            $query->where(fn ($builder) => $builder->where('name', 'like', $term)->orWhere('address', 'like', $term)->orWhere('description', 'like', $term));
        }

        return response()->json($query->latest()->paginate(min($request->integer('per_page', 24), 100)));
    }

    public function show(Shop $shop): JsonResponse
    {
        abort_unless($shop->verified, 404);

        return response()->json(['shop' => $shop->load(['owner:id,name', 'products' => fn ($query) => $query->where('status', 'active')->latest()])]);
    }

    public function showMine(Request $request): JsonResponse
    {
        $shop = $request->user()->shop()->with('verificationRequests')->first();

        return response()->json(['shop' => $shop]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            'facebook_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'instagram_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'tiktok_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'website_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'logo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'cover_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
        ]);

        $shop = DB::transaction(function () use ($request, $data): Shop {
            $owner = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if ($owner->shop()->exists()) {
                abort(409, 'This account already has a shop.');
            }

            $slug = $this->uniqueSlug($data['name']);
            $shop = Shop::create([
                ...$data,
                'owner_id' => $owner->id,
                'slug' => $slug,
                'verification_status' => 'pending',
                'verified' => false,
            ]);
            if (! $owner->isAdmin()) {
                $owner->update(['role' => User::ROLE_SELLER]);
            }

            return $shop;
        });

        return response()->json(['shop' => $shop->load('owner:id,name,email')], 201);
    }

    public function updateMine(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        abort_unless($shop, 404, 'Create a shop before editing it.');

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'phone' => ['sometimes', 'required', 'string', 'max:30'],
            'address' => ['sometimes', 'required', 'string', 'max:1000'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            'facebook_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'instagram_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'tiktok_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'website_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'logo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'cover_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
        ]);
        $shop->update($data);

        return response()->json(['shop' => $shop->fresh()]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'shop';
        $slug = $base;
        $counter = 2;
        while (Shop::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
