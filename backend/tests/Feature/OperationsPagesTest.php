<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OperationsPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_verified_seller_orders_page_renders_dedicated_component_with_own_orders(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);
        $order = $this->makeOrder($buyer, $seller, 'ORD-OPS-1');
        [$otherSeller] = $this->sellerShopProduct('Other Shop', 'other-shop');
        $this->makeOrder($buyer, $otherSeller, 'ORD-OPS-2');

        $this->inertiaGet($seller, '/seller/orders')
            ->assertOk()
            ->assertJsonPath('component', 'Seller/Orders')
            ->assertJsonCount(1, 'props.rows')
            ->assertJsonPath('props.rows.0.title', '#ORD-OPS-1')
            ->assertJsonPath('props.rows.0.status', 'pending');

        $this->actingAs($seller)->post("/seller/orders/{$order->id}/status/confirmed")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'confirmed']);
    }

    public function test_seller_category_routes_are_gone_categories_are_admin_only(): void
    {
        [$seller] = $this->sellerShopProduct();
        $category = Category::create(['name' => 'Seller Ops', 'slug' => 'seller-ops', 'sort_order' => 1, 'is_active' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // No seller category route remains: list, create, edit, toggle, delete.
        $this->actingAs($seller)->get('/seller/categories')->assertNotFound();
        $this->actingAs($seller)->post('/seller/categories', ['name' => 'Nope', 'slug' => 'nope'])->assertNotFound();
        $this->actingAs($seller)->post("/seller/categories/{$category->id}/toggle")->assertNotFound();
        $this->actingAs($seller)->delete("/seller/categories/{$category->id}")->assertNotFound();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'is_active' => 1]);

        // Admin keeps full category management.
        $this->inertiaGet($admin, '/admin/categories')->assertOk()->assertJsonPath('component', 'Admin/Categories');
        $this->actingAs($admin)->post("/admin/categories/{$category->id}/toggle")->assertRedirect();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'is_active' => 0]);
    }

    public function test_admin_shops_products_and_categories_pages_render_dedicated_components(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct('Pending Shop', 'pending-shop', false);
        Category::create(['name' => 'Admin Ops', 'slug' => 'admin-ops', 'sort_order' => 1, 'is_active' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->inertiaGet($admin, '/admin/shops')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Shops')
            ->assertJsonPath('props.rows.0.title', 'Pending Shop')
            ->assertJsonPath('props.rows.0.status', 'pending');

        $this->inertiaGet($admin, '/admin/products')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Products/Index')
            ->assertJsonPath('props.rows.0.title', 'Web Product')
            ->assertJsonPath('props.rows.0.status', 'active');

        $this->inertiaGet($admin, '/admin/categories')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Categories')
            ->assertJsonPath('props.rows.0.title', 'Admin Ops');
    }

    public function test_wrong_roles_are_denied_the_dedicated_operations_pages(): void
    {
        [$seller] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($user)->get('/seller/orders')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/seller/categories')->assertNotFound();
        // Admins bypass the verified-seller gate on web seller pages.
        $this->actingAs($admin)->get('/seller/orders')->assertOk();
        $this->actingAs($admin)->get('/seller/categories')->assertNotFound();

        $this->actingAs($seller)->get('/admin/shops')->assertRedirect('/dashboard');
        $this->actingAs($seller)->get('/admin/products')->assertRedirect('/dashboard');
        $this->actingAs($seller)->get('/admin/categories')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/admin/shops')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/admin/products')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/admin/categories')->assertRedirect('/dashboard');
    }

    /**
     * Fetch a page the way the Inertia client does, so the response JSON
     * carries the rendered component name. The asset version is computed
     * the same way HandleInertiaRequests does (xxh128 of the Vite
     * manifest); sending X-Inertia without it is a 409.
     */
    private function inertiaGet(User $user, string $uri): TestResponse
    {
        $manifest = public_path('build/manifest.json');
        $headers = ['X-Inertia' => 'true'];
        if (file_exists($manifest)) {
            $headers['X-Inertia-Version'] = hash_file('xxh128', $manifest);
        }

        return $this->actingAs($user)->get($uri, $headers);
    }

    /** @return array{0: User, 1: Shop, 2: Product} */
    private function sellerShopProduct(string $name = 'Verified Shop', string $slug = 'verified-shop', bool $verified = true): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create([
            'owner_id' => $seller->id,
            'name' => $name,
            'slug' => $slug.'-'.$seller->id,
            'phone' => '+9591',
            'address' => 'Yangon',
            'verified' => $verified,
            'verification_status' => $verified ? 'approved' : 'pending',
        ]);
        $product = Product::create([
            'seller_id' => $seller->id,
            'shop_id' => $shop->id,
            'title' => 'Web Product',
            'name' => 'Web Product',
            'slug' => 'web-product-'.$seller->id,
            'price' => 1000,
            'cost_price' => 600,
            'stock' => 10,
            'condition' => 'new',
            'status' => 'active',
        ]);

        return [$seller, $shop, $product];
    }

    private function makeOrder(User $buyer, User $seller, string $number): Order
    {
        $shop = $seller->shop()->first() ?: Shop::create(['owner_id' => $seller->id, 'name' => 'Shop '.$seller->id, 'slug' => 'shop-'.$seller->id, 'verification_status' => 'approved', 'verified' => true]);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Test Product '.$seller->id, 'title' => 'Test Product '.$seller->id, 'slug' => 'test-product-'.$seller->id.'-'.uniqid(), 'description' => 'Test', 'price' => 100, 'cost_price' => 50, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);
        $order = Order::create(['order_number' => $number, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $shop->id, 'subtotal' => 100, 'delivery_fee' => 0, 'discount' => 0, 'total' => 100, 'payment_method' => 'cod', 'status' => 'pending', 'delivery_address' => ['name' => 'Test Buyer', 'phone' => '09999999999', 'address' => 'Test address'], 'idempotency_key' => 'ops-test-'.uniqid()]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);

        return $order;
    }
}
