<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RowActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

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
            'owner_id' => $seller->id, 'name' => $name, 'slug' => $slug.'-'.$seller->id,
            'phone' => '+9591', 'address' => 'Yangon', 'verified' => $verified,
            'verification_status' => $verified ? 'approved' : 'pending',
        ]);
        $product = Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop->id, 'title' => 'Web Product', 'name' => 'Web Product',
            'slug' => 'web-product-'.$seller->id, 'price' => 1000, 'cost_price' => 600,
            'stock' => 10, 'condition' => 'new', 'status' => 'active',
        ]);

        return [$seller, $shop, $product];
    }

    private function makeOrder(User $buyer, User $seller, string $number): Order
    {
        $shop = $seller->shop()->firstOrFail();

        return Order::create([
            'order_number' => $number, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $shop->id,
            'subtotal' => 100, 'delivery_fee' => 0, 'discount' => 0, 'total' => 100, 'payment_method' => 'cod',
            'status' => 'pending', 'delivery_address' => ['name' => 'Test Buyer', 'phone' => '09999999999', 'address' => 'Test address'],
            'idempotency_key' => 'row-test-'.uniqid(),
        ]);
    }

    public function test_admin_user_rows_link_to_a_real_detail_page_and_actions_carry_the_post_method(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $target = User::factory()->create(['name' => 'Row User']);

        $this->inertiaGet($admin, '/admin/users')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Users')
            // Rows share a created_at second in tests, so order is not
            // stable; assert the target row exists anywhere in the list.
            ->assertJsonFragment(['href' => '/admin/users/'.$target->id])
            ->assertJsonFragment(['href' => '/admin/users/'.$target->id.'/status/active', 'method' => 'post']);

        $this->inertiaGet($admin, '/admin/users/'.$target->id)
            ->assertOk()
            ->assertJsonPath('component', 'Admin/UserDetail')
            ->assertJsonPath('props.user.name', 'Row User')
            ->assertJsonPath('props.user.orders_count', 0);
    }

    public function test_admin_shop_rows_link_to_the_admin_detail_not_the_public_page(): void
    {
        [$seller, $shop] = $this->sellerShopProduct('Pending Shop', 'pending-shop', false);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // The public shop page 404s for a pending shop, so it was a dead link.
        $this->actingAs($admin)->get('/shops/'.$shop->id)->assertNotFound();

        $this->inertiaGet($admin, '/admin/shops')
            ->assertOk()
            ->assertJsonPath('props.rows.0.href', '/admin/shops/'.$shop->id)
            ->assertJsonPath('props.rows.0.actions.0.method', 'post');

        $this->inertiaGet($admin, '/admin/shops/'.$shop->id)
            ->assertOk()
            ->assertJsonPath('component', 'Admin/ShopDetail')
            ->assertJsonPath('props.shop.name', 'Pending Shop')
            ->assertJsonPath('props.shop.owner.name', $seller->name);
    }

    public function test_admin_and_seller_order_rows_carry_post_methods_and_real_detail_links(): void
    {
        [$seller] = $this->sellerShopProduct();
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);
        $order = $this->makeOrder($buyer, $seller, 'ORD-ROW-1');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->inertiaGet($admin, '/admin/orders')
            ->assertOk()
            ->assertJsonPath('props.rows.0.href', '/orders/'.$order->id)
            ->assertJsonPath('props.rows.0.actions.0.method', 'post');

        $this->inertiaGet($seller, '/seller/orders')
            ->assertOk()
            ->assertJsonPath('props.rows.0.href', '/orders/'.$order->id)
            ->assertJsonPath('props.rows.0.actions.0.method', 'post');
    }

    public function test_non_admin_cannot_open_admin_detail_pages(): void
    {
        $target = User::factory()->create();
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($user)->get('/admin/users/'.$target->id)->assertRedirect('/dashboard');
    }

    public function test_admin_user_status_change_uses_the_localised_flash_message(): void
    {
        $target = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post('/admin/users/'.$target->id.'/status/suspended')
            ->assertRedirect()
            ->assertSessionHas('success', 'User status changed to suspended.');
        $this->assertSame('suspended', $target->fresh()->status);
    }
}
