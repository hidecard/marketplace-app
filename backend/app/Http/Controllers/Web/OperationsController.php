<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Favorite;
use App\Models\MarketplaceNotification;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class OperationsController extends Controller
{
    public function user(Request $request, string $screen): Response
    {
        $user = $request->user();
        $props = ['kind' => 'user', 'screen' => $screen, 'title' => $this->title($screen), 'subtitle' => $this->subtitle($screen), 'rows' => [], 'cards' => [], 'products' => [], 'addresses' => [], 'flash' => session('success')];

        if ($screen === 'categories') {
            $props['rows'] = Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->name, 'meta' => 'Browse products', 'href' => '/products?category='.$item->slug])->all();
        } elseif ($screen === 'shops') {
            $props['rows'] = Shop::query()->where('verified', true)->where('status', 'active')->latest()->get(['id', 'name', 'address', 'slug'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->name, 'meta' => 'Verified shop · '.($item->address ?: 'Marketplace'), 'href' => '/shops/'.$item->id])->all();
        } elseif ($screen === 'favorites' && Schema::hasTable('favorites')) {
            $props['rows'] = DB::table('favorites')->join('products', 'products.id', '=', 'favorites.product_id')->where('favorites.user_id', $user->id)->latest('favorites.created_at')->get(['products.id', 'products.title', 'products.price', 'products.stock'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->title, 'meta' => number_format((float) $item->price).' MMK · '.$item->stock.' in stock', 'href' => '/products/'.$item->id, 'remove' => '/favorites/'.$item->id.'/toggle'])->all();
        } elseif ($screen === 'notifications') {
            $props['rows'] = MarketplaceNotification::query()->where('user_id', $user->id)->latest()->limit(50)->get()->map(fn ($item) => ['id' => $item->id, 'title' => $item->title, 'meta' => ($item->read_at ? 'Read' : 'Unread').' · '.($item->body ?: $item->type), 'href' => '#', 'unread' => ! $item->read_at])->all();
        } elseif ($screen === 'chats' && Schema::hasTable('conversations')) {
            $props['rows'] = Conversation::query()->where(fn ($query) => $query->where('participant_one_id', $user->id)->orWhere('participant_two_id', $user->id))->with(['participantOne:id,name', 'participantTwo:id,name', 'product:id,title'])->withCount('messages')->latest('last_message_at')->limit(50)->get()->map(function ($item) use ($user) {
                $other = (int) $item->participant_one_id === (int) $user->id ? $item->participantTwo : $item->participantOne;

                return ['id' => $item->id, 'title' => $other?->name ?: 'Conversation', 'meta' => ($item->product?->title ?: 'Marketplace chat').' · '.$item->messages_count.' messages', 'href' => '/chats/'.$item->id];
            })->all();
        } elseif ($screen === 'addresses' && Schema::hasTable('addresses')) {
            $props['addresses'] = DB::table('addresses')->where('user_id', $user->id)->latest()->get(['id', 'label', 'recipient_name', 'phone', 'address', 'city', 'region', 'is_default'])->all();
        } elseif ($screen === 'help') {
            $props['cards'] = [
                ['label' => 'Orders', 'value' => 'Track delivery, COD, and returns'],
                ['label' => 'Selling', 'value' => 'Create a shop and submit verification'],
                ['label' => 'Safety', 'value' => 'Use in-app chat and report suspicious activity'],
            ];
        }

        if ($screen === 'chats') {
            return Inertia::render('Chats/Index', ['rows' => $props['rows']]);
        }
        if ($screen === 'help') {
            return Inertia::render('Help/Index');
        }

        abort(404, 'Unknown screen.');
    }

    public function seller(Request $request, string $screen): Response
    {
        $sellerId = $request->user()->id;
        $props = ['kind' => 'seller', 'screen' => $screen, 'title' => $this->title($screen), 'subtitle' => $this->subtitle($screen), 'rows' => [], 'cards' => [], 'flash' => session('success')];
        $shop = Shop::query()->where('owner_id', $sellerId)->first();

        if ($screen === 'orders') {
            $props['rows'] = Order::query()->where('seller_id', $sellerId)->latest()->limit(100)->get(['id', 'order_number', 'buyer_id', 'total', 'status', 'created_at'])->map(fn ($item) => ['id' => $item->id, 'title' => '#'.$item->order_number, 'meta' => ucfirst($item->status).' · '.number_format((float) $item->total).' MMK', 'href' => '/orders/'.$item->id, 'status' => $item->status, 'actions' => $this->orderActions($item->status, false, $item->id)])->all();
        } elseif ($screen === 'customers') {
            $customerIds = Order::query()->where('seller_id', $sellerId)->pluck('buyer_id')->filter()->unique();
            $props['rows'] = User::query()->whereIn('id', $customerIds)->withCount(['orders as order_count' => fn ($query) => $query->where('seller_id', $sellerId)])->get(['id', 'name', 'email', 'phone_number'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->name, 'meta' => $this->maskEmail($item->email).' · '.$item->order_count.' orders'])->all();
        } elseif ($screen === 'analytics') {
            $orders = Order::query()->where('seller_id', $sellerId);
            $props['cards'] = [['label' => 'Orders', 'value' => (clone $orders)->count()], ['label' => 'Revenue', 'value' => number_format((float) (clone $orders)->whereNotIn('status', ['cancelled'])->sum('total')).' MMK'], ['label' => 'Pending', 'value' => (clone $orders)->whereIn('status', ['pending', 'processing'])->count()], ['label' => 'Customers', 'value' => Order::query()->where('seller_id', $sellerId)->distinct('buyer_id')->count('buyer_id')]];
            $props['rows'] = Order::query()->where('seller_id', $sellerId)->selectRaw('DATE(created_at) as day, COUNT(*) as orders, SUM(total) as revenue')->groupBy('day')->latest('day')->limit(14)->get()->map(fn ($item) => ['id' => $item->day, 'title' => $item->day, 'meta' => $item->orders.' orders · '.number_format((float) $item->revenue).' MMK', 'href' => '/seller/orders'])->all();
        }

        $props['shop'] = $shop ? ['name' => $shop->name, 'verified' => $shop->verified] : null;

        if ($screen === 'orders') {
            return Inertia::render('Seller/Orders', $props);
        }
        if ($screen === 'customers') {
            return Inertia::render('Seller/Customers', $props);
        }
        if ($screen === 'analytics') {
            return Inertia::render('Seller/Analytics', $props);
        }

        abort(404, 'Unknown screen.');
    }

    public function admin(Request $request, string $screen): Response
    {
        $props = ['kind' => 'admin', 'screen' => $screen, 'title' => $this->title($screen), 'subtitle' => $this->subtitle($screen), 'rows' => [], 'cards' => [], 'flash' => session('success')];
        $props['cards'] = [['label' => 'Users', 'value' => User::count()], ['label' => 'Shops', 'value' => Shop::count()], ['label' => 'Products', 'value' => Product::count()], ['label' => 'Pending verifications', 'value' => VerificationRequest::where('status', 'pending')->count()]];

        if ($screen === 'users') {
            $props['rows'] = User::query()->latest()->limit(100)->get(['id', 'name', 'email', 'phone_number', 'role', 'status', 'created_at'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->name, 'meta' => $item->email.' · '.$item->role.' · '.$item->status, 'href' => '/admin/users/'.$item->id, 'status' => $item->status, 'actions' => [['label' => 'Activate', 'href' => '/admin/users/'.$item->id.'/status/active', 'method' => 'post'], ['label' => 'Suspend', 'href' => '/admin/users/'.$item->id.'/status/suspended', 'method' => 'post'], ['label' => 'Ban', 'href' => '/admin/users/'.$item->id.'/status/banned', 'method' => 'post']]])->all();
        } elseif ($screen === 'shops') {
            $props['rows'] = Shop::query()->with('owner:id,name')->latest()->limit(100)->get(['id', 'name', 'owner_id', 'verification_status', 'verified', 'status'])->map(function ($item) {
                $displayStatus = $item->status === 'suspended' ? 'suspended' : ($item->verified ? 'verified' : $item->verification_status);
                $actions = $item->verification_status === 'pending'
                    ? [['label' => 'Approve', 'href' => '/admin/shops/'.$item->id.'/status/approved'], ['label' => 'Reject', 'href' => '/admin/shops/'.$item->id.'/status/rejected']]
                    : [['label' => $item->status === 'suspended' ? 'Unsuspend' : 'Suspend', 'href' => '/admin/shops/'.$item->id.'/status/'.($item->status === 'suspended' ? 'active' : 'suspended')]];

                return ['id' => $item->id, 'title' => $item->name, 'meta' => ($item->owner?->name ?: 'Owner').' · '.($item->verified ? 'Verified' : ucfirst($item->verification_status)).($item->status === 'suspended' ? ' · Suspended' : ''), 'href' => '/admin/shops/'.$item->id, 'status' => $displayStatus, 'actions' => array_map(fn ($action) => [...$action, 'method' => 'post'], $actions)];
            })->all();
        } elseif ($screen === 'products') {
            $props['rows'] = Product::query()->with('seller:id,name')->latest()->limit(100)->get(['id', 'title', 'seller_id', 'price', 'stock', 'status'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->title, 'meta' => ($item->seller?->name ?: 'Seller').' · '.number_format((float) $item->price).' MMK · '.$item->stock.' stock', 'href' => '/admin/products/'.$item->id.'/edit', 'status' => $item->status, 'actions' => [['label' => $item->status === 'hidden' ? 'Show' : 'Hide', 'href' => '/admin/products/'.$item->id.'/status/'.($item->status === 'hidden' ? 'active' : 'hidden'), 'method' => 'post'], ['label' => 'Delete', 'href' => '/admin/products/'.$item->id, 'method' => 'delete']]])->all();
        } elseif ($screen === 'orders') {
            $props['rows'] = Order::query()->with(['buyer:id,name', 'seller:id,name'])->latest()->limit(100)->get(['id', 'order_number', 'buyer_id', 'seller_id', 'total', 'status'])->map(fn ($item) => ['id' => $item->id, 'title' => '#'.$item->order_number, 'meta' => ($item->buyer?->name ?: 'Buyer').' → '.($item->seller?->name ?: 'Seller').' · '.ucfirst($item->status).' · '.number_format((float) $item->total).' MMK', 'href' => '/orders/'.$item->id, 'actions' => $this->orderActions($item->status, true, $item->id)])->all();
        } elseif ($screen === 'categories') {
            $props['rows'] = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'is_active'])->map(fn ($item) => ['id' => $item->id, 'title' => $item->name, 'meta' => $item->slug.' · '.($item->is_active ? 'Active' : 'Hidden'), 'href' => '/admin/categories', 'status' => $item->is_active ? 'active' : 'hidden', 'actions' => [['label' => 'Edit', 'href' => '/admin/categories/'.$item->id.'/edit', 'method' => 'get'], ['label' => $item->is_active ? 'Hide' : 'Activate', 'href' => '/admin/categories/'.$item->id.'/toggle', 'method' => 'post'], ['label' => 'Delete', 'href' => '/admin/categories/'.$item->id, 'method' => 'delete']]])->all();
        }

        if ($screen === 'users') {
            return Inertia::render('Admin/Users', $props);
        }
        if ($screen === 'shops') {
            return Inertia::render('Admin/Shops', $props);
        }
        if ($screen === 'products') {
            return Inertia::render('Admin/Products/Index', $props);
        }
        if ($screen === 'orders') {
            return Inertia::render('Admin/Orders', $props);
        }
        if ($screen === 'categories') {
            return Inertia::render('Admin/Categories', $props);
        }

        abort(404, 'Unknown screen.');
    }

    public function adminUserDetail(User $user): Response
    {
        $user->loadCount(['orders', 'favorites']);
        $shop = Shop::query()->where('owner_id', $user->id)->first(['id', 'name']);

        return Inertia::render('Admin/UserDetail', [
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'phone_number' => $user->phone_number, 'role' => $user->role, 'status' => $user->status,
                'phone_verified' => (bool) $user->phone_verified, 'created_at' => $user->created_at,
                'shop' => $shop ? ['id' => $shop->id, 'name' => $shop->name] : null,
                'orders_count' => $user->orders_count, 'favorites_count' => $user->favorites_count,
            ],
            'flash' => session('success'),
        ]);
    }

    public function adminShopDetail(Shop $shop): Response
    {
        $shop->load(['owner:id,name,email', 'verificationRequests:id,shop_id,status,note,created_at']);
        $shop->loadCount(['products', 'followers']);
        $ordersCount = Order::query()->where('shop_id', $shop->id)->count();

        return Inertia::render('Admin/ShopDetail', [
            'shop' => [
                'id' => $shop->id, 'name' => $shop->name, 'slug' => $shop->slug,
                'description' => $shop->description, 'address' => $shop->address, 'phone' => $shop->phone,
                'verification_status' => $shop->verification_status, 'verified' => (bool) $shop->verified,
                'status' => $shop->status, 'created_at' => $shop->created_at,
                'owner' => $shop->owner ? ['name' => $shop->owner->name, 'email' => $shop->owner->email] : null,
                'products_count' => $shop->products_count, 'orders_count' => $ordersCount,
                'followers_count' => $shop->followers_count,
                'verifications' => $shop->verificationRequests->map(fn ($item) => ['id' => $item->id, 'status' => $item->status, 'created_at' => $item->created_at, 'note' => $item->note])->all(),
            ],
            'flash' => session('success'),
        ]);
    }

    public function updateUserStatus(Request $request, User $user, string $status): RedirectResponse
    {
        abort_unless(in_array($status, ['active', 'suspended', 'banned'], true), 422);
        abort_if($user->is($request->user()), 422, 'You cannot change your own account status.');
        $user->update(['status' => $status]);

        return back()->with('success', __('messages.user_status_changed', ['status' => $status]));
    }

    public function toggleFavorite(Request $request, Product $product): RedirectResponse
    {
        $key = $request->string('idempotency_key')->toString();
        if ($key !== '' && Cache::has($this->idempotencyCacheKey($request->user()->id, 'favorite-'.$key))) {
            return back();
        }
        $favorite = Favorite::query()->where('user_id', $request->user()->id)->where('product_id', $product->id)->first();
        $favorite ? $favorite->delete() : Favorite::create(['user_id' => $request->user()->id, 'product_id' => $product->id]);
        if ($key !== '') {
            Cache::put($this->idempotencyCacheKey($request->user()->id, 'favorite-'.$key), $product->id, now()->addDay());
        }

        return back();
    }

    private function idempotencyCacheKey(int $userId, string $key): string
    {
        return 'web-idempotency:'.$userId.':'.hash('sha256', $key);
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:80'], 'recipient_name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:30'], 'address' => ['required', 'string', 'max:1000'], 'city' => ['nullable', 'string', 'max:120'], 'region' => ['nullable', 'string', 'max:120'], 'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/']]);
        $key = $data['idempotency_key'] ?? null;
        unset($data['idempotency_key']);
        if ($key && Cache::has($this->idempotencyCacheKey($request->user()->id, 'address-'.$key))) {
            return back()->with('success', __('messages.address_saved'));
        }
        $address = null;
        DB::transaction(function () use ($request, $data, &$address): void {
            if ($request->user()->addresses()->count() === 0) {
                $data['is_default'] = true;
            }
            $address = Address::create([...$data, 'user_id' => $request->user()->id]);
        });
        if ($key && $address) {
            Cache::put($this->idempotencyCacheKey($request->user()->id, 'address-'.$key), $address->id, now()->addDay());
        }

        return back()->with('success', __('messages.address_saved'));
    }

    public function deleteAddress(Request $request, Address $address): RedirectResponse
    {
        abort_unless((int) $address->user_id === (int) $request->user()->id, 403);
        $address->delete();

        return back()->with('success', __('messages.address_removed'));
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        MarketplaceNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'slug' => ['nullable', 'string', 'max:140', 'alpha_dash', 'unique:categories,slug'], 'icon_url' => ['nullable', 'url', 'max:2000'], 'sort_order' => ['nullable', 'integer', 'min:0'], 'is_active' => ['sometimes', 'boolean']]);
        $data['slug'] = $data['slug'] ?: str($data['name'])->slug()->toString();
        Category::create(['name' => $data['name'], 'slug' => $data['slug'], 'icon_url' => $data['icon_url'] ?? null, 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => $data['is_active'] ?? true]);

        return back()->with('success', __('messages.category_created'));
    }

    public function editCategory(Request $request, Category $category): Response
    {
        return Inertia::render('Categories/Form', ['category' => $category, 'kind' => str_starts_with($request->path(), 'admin/') ? 'admin' : 'seller']);
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'slug' => ['required', 'string', 'max:140', 'alpha_dash', 'unique:categories,slug,'.$category->id], 'icon_url' => ['nullable', 'url', 'max:2000'], 'sort_order' => ['required', 'integer', 'min:0'], 'is_active' => ['sometimes', 'boolean']]);
        $category->update([...$data, 'is_active' => $data['is_active'] ?? false]);

        return redirect('/admin/categories')->with('success', __('messages.category_updated'));
    }

    public function deleteCategory(Category $category): RedirectResponse
    {
        DB::table('products')->where('category_ref_id', $category->id)->update(['category_ref_id' => null]);
        DB::table('products')->where('category_id', (string) $category->id)->update(['category_id' => null]);
        $category->delete();

        return back()->with('success', __('messages.category_deleted'));
    }

    public function toggleCategory(Category $category): RedirectResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('success', __('messages.category_visibility_updated'));
    }

    public function updateProductStatus(Request $request, Product $product, string $status): RedirectResponse
    {
        abort_unless(in_array($status, ['active', 'hidden'], true), 422);
        $product->update(['status' => $status]);

        return back()->with('success', __('messages.product_status_changed', ['status' => $status]));
    }

    /**
     * Admin shop status actions.
     *
     * Suspension/reactivation (the separate `status` column) lives here.
     * Approve/reject is NOT a second verification path: it delegates to
     * the canonical RoleController::reviewVerification, which reviews the
     * shop's pending VerificationRequest and updates the shop from it.
     * A shop with no pending request cannot be approved/rejected this way
     * (use the verifications queue); the old direct shop update is gone.
     */
    public function updateShopStatus(Request $request, Shop $shop, string $status): RedirectResponse
    {
        abort_unless(in_array($status, ['approved', 'rejected', 'suspended', 'active'], true), 422);

        if ($status === 'approved' || $status === 'rejected') {
            $verification = VerificationRequest::query()
                ->where('shop_id', $shop->id)
                ->where('status', 'pending')
                ->latest()
                ->first();
            abort_unless($verification, 422, 'This shop has no pending verification request to review.');

            $request->merge(['decision' => $status, 'note' => $request->input('note')]);

            return app(RoleController::class)->reviewVerification($request, $verification);
        }

        if ($status === 'suspended') {
            // Suspension is a separate status: verification_status is preserved
            // so unsuspending restores the shop's prior verification state,
            // while verified=false immediately hides the shop and blocks
            // seller operations behind the verified-seller gates.
            $shop->update(['status' => 'suspended', 'verified' => false]);

            return back()->with('success', __('messages.shop_suspended'));
        }

        $shop->update(['status' => 'active', 'verified' => $shop->verification_status === 'approved']);

        return back()->with('success', __('messages.shop_reactivated'));
    }

    public function updateOrderStatus(Request $request, Order $order, string $status): RedirectResponse
    {
        abort_unless(in_array($status, ['confirmed', 'preparing', 'shipped', 'delivered', 'completed', 'cancelled'], true), 422);
        abort_unless($request->user()->isAdmin() || (int) $order->seller_id === (int) $request->user()->id, 403);
        abort_if($order->status === 'cancelled' && $status !== 'cancelled', 422, 'Cancelled orders cannot be reopened.');
        $updates = ['status' => $status];
        if ($status === 'delivered') {
            $updates['delivered_at'] = now();
        }
        if ($status === 'completed') {
            $updates['completed_at'] = now();
        }
        if ($status === 'cancelled') {
            $updates['cancelled_at'] = now();
        }
        $order->update($updates);

        return back()->with('success', __('messages.order_status_changed', ['status' => $status]));
    }

    private function maskEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return 'No email';
        }
        [$local, $domain] = explode('@', $email, 2);

        return substr($local, 0, 1).'***@'.$domain;
    }

    private function title(string $screen): string
    {
        return match ($screen) {
            'categories' => 'Categories', 'shops' => 'Explore Shops', 'favorites' => 'Favorites', 'notifications' => 'Notifications', 'chats' => 'Messages', 'addresses' => 'Saved Addresses', 'help' => 'Help & Support', 'orders' => 'Customer Orders', 'customers' => 'Customers', 'analytics' => 'Analytics', 'users' => 'Users', 'products' => 'Products', 'reports' => 'Reports', default => ucfirst($screen),
        };
    }

    private function subtitle(string $screen): string
    {
        return match ($screen) {
            'favorites' => 'Products you saved for later', 'notifications' => 'Order, offer, and marketplace updates', 'chats' => 'Chat with buyers and sellers', 'addresses' => 'Manage delivery addresses', 'help' => 'Frequently asked questions and support', 'orders' => 'Manage customer orders and fulfillment', 'customers' => 'Customers who purchased from your shop', 'analytics' => 'Sales and performance overview', 'users' => 'Search and manage marketplace accounts', 'reports' => 'Platform performance and moderation reports', default => 'Manage your Easy Zay Mm marketplace experience',
        };
    }

    private function orderActions(string $status, bool $admin, int $id): array
    {
        $next = match ($status) {
            'pending' => ['confirmed', 'cancelled'], 'confirmed' => ['preparing', 'cancelled'], 'preparing' => ['shipped', 'cancelled'], 'shipped' => ['delivered'], 'delivered' => ['completed'], default => [],
        };

        return array_map(fn ($value) => ['label' => ucfirst($value), 'href' => ($admin ? '/admin/orders/' : '/seller/orders/').$id.'/status/'.$value, 'method' => 'post'], $next);
    }
}
