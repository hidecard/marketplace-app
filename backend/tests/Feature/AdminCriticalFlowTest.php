<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCriticalFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_admin_can_list_verifications_and_approve_from_web(): void
    {
        [$seller, $shop, $verificationId] = $this->pendingVerification();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/admin/verifications')->assertOk();
        $this->actingAs($admin)->post("/admin/verifications/{$verificationId}/review", ['decision' => 'approved'])
            ->assertRedirect();

        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'verified' => true, 'verification_status' => 'approved']);
        $this->assertDatabaseHas('verification_requests', ['id' => $verificationId, 'status' => 'approved']);
        $this->assertSame(User::ROLE_SELLER, $seller->fresh()->role);
    }

    public function test_admin_can_reject_with_note_from_web_and_seller_can_resubmit(): void
    {
        [$seller, $shop, $verificationId] = $this->pendingVerification();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/verifications/{$verificationId}/review", ['decision' => 'rejected', 'note' => 'Blurry document.'])
            ->assertRedirect();

        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'verified' => false, 'verification_status' => 'rejected', 'rejection_note' => 'Blurry document.']);
        $this->assertDatabaseHas('verification_requests', ['id' => $verificationId, 'status' => 'rejected', 'note' => 'Blurry document.']);

        $this->actingAs($seller)->post('/seller/verification', ['evidence' => ['https://example.com/evidence.jpg'], 'note' => 'Resubmitted.'])
            ->assertRedirect();
        $this->assertDatabaseHas('verification_requests', ['shop_id' => $shop->id, 'status' => 'pending', 'note' => 'Resubmitted.']);
    }

    public function test_admin_review_via_api_rejects_double_review_and_non_admin_review(): void
    {
        [, , $verificationId] = $this->pendingVerification();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Sanctum::actingAs($seller);
        $this->postJson("/api/admin/verifications/{$verificationId}/review", ['decision' => 'approved'])
            ->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/verifications')->assertOk()->assertJsonPath('data.0.id', $verificationId);
        $this->postJson("/api/admin/verifications/{$verificationId}/review", ['decision' => 'approved'])->assertOk();
        $this->postJson("/api/admin/verifications/{$verificationId}/review", ['decision' => 'rejected', 'note' => 'Too late.'])
            ->assertStatus(422);
        $this->assertDatabaseHas('verification_requests', ['id' => $verificationId, 'status' => 'approved']);
    }

    public function test_admin_reports_api_supports_date_range_and_seller_is_denied_admin_summary(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $recentOrder = $this->makeOrder($buyer, $seller, 'ORD-ADMIN-REPORT-RECENT');
        $oldOrder = $this->makeOrder($buyer, $seller, 'ORD-ADMIN-REPORT-OLD');
        DB::table('orders')->where('id', $oldOrder->id)->update(['created_at' => now()->subMonths(2), 'updated_at' => now()->subMonths(2)]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/reports/summary')->assertOk()->assertJsonPath('marketplace_orders.count', 1);
        $this->getJson('/api/admin/reports/summary?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('marketplace_orders.count', 1)
            ->assertJsonPath('marketplace_orders.revenue', 100);
        $this->getJson('/api/admin/reports/summary?from='.now()->subMonths(3)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('marketplace_orders.count', 2);

        Sanctum::actingAs($seller);
        $this->getJson('/api/admin/reports/summary')->assertForbidden();
    }

    public function test_admin_can_list_orders_and_change_status_but_cancelled_orders_stay_cancelled(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $order = $this->makeOrder($buyer, $seller);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/admin/orders')->assertOk();
        $this->actingAs($admin)->post("/admin/orders/{$order->id}/status/shipped")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
        $this->actingAs($admin)->post("/admin/orders/{$order->id}/status/not-a-status")->assertUnprocessable();
        $this->actingAs($admin)->post("/admin/orders/{$order->id}/status/cancelled")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->actingAs($admin)->post("/admin/orders/{$order->id}/status/confirmed")->assertUnprocessable();
    }

    public function test_admin_can_suspend_ban_and_reactivate_users_but_not_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->post("/admin/users/{$user->id}/status/suspended")->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'suspended']);
        $this->actingAs($admin)->post("/admin/users/{$user->id}/status/banned")->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'banned']);
        $this->actingAs($admin)->post("/admin/users/{$user->id}/status/active")->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'active']);

        $this->actingAs($admin)->post("/admin/users/{$user->id}/status/deleted")->assertUnprocessable();
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/status/suspended")->assertUnprocessable();

        $regularUser = User::factory()->create();
        $this->actingAs($regularUser)->post("/admin/users/{$user->id}/status/suspended")->assertRedirect('/dashboard');
    }

    public function test_admin_can_create_edit_hide_and_delete_products_from_web(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/admin/products')->assertOk();
        $this->actingAs($admin)->get('/admin/products/create')->assertOk();
        $this->actingAs($admin)->post('/admin/products', [
            'title' => 'Admin Created Product',
            'price' => 5000,
            'stock' => 3,
            'condition' => 'new',
            'seller_id' => $seller->id,
            'shop_id' => $shop->id,
        ])->assertRedirect('/admin/products');
        $created = Product::where('title', 'Admin Created Product')->firstOrFail();

        $this->actingAs($admin)->get("/admin/products/{$created->id}/edit")->assertOk();
        $this->actingAs($admin)->put("/admin/products/{$created->id}", [
            'title' => 'Admin Created Product',
            'price' => 6500,
            'stock' => 3,
            'condition' => 'new',
            'seller_id' => $seller->id,
        ])->assertRedirect('/admin/products');
        $this->assertDatabaseHas('products', ['id' => $created->id, 'price' => 6500]);

        $this->actingAs($admin)->post("/admin/products/{$product->id}/status/hidden")->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'status' => 'hidden']);
        $this->actingAs($admin)->delete("/admin/products/{$created->id}")->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $created->id]);

        $this->actingAs($seller)->delete("/admin/products/{$product->id}")->assertRedirect('/dashboard');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_seller_customers_and_analytics_pages_render_dedicated_pages(): void
    {
        [$seller] = $this->sellerShopProduct();

        $this->actingAs($seller)->get('/seller/customers')->assertOk();
        $this->actingAs($seller)->get('/seller/analytics')->assertOk();
    }

    public function test_admin_reports_and_categories_pages_load(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Category::create(['name' => 'Electronics', 'slug' => 'electronics', 'sort_order' => 1, 'is_active' => true]);

        $this->actingAs($admin)->get('/admin/reports')->assertOk();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->get('/admin/shops')->assertOk();
    }

    /** @return array{0: User, 1: Shop, 2: int} */
    private function pendingVerification(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create([
            'owner_id' => $seller->id,
            'name' => 'Admin Flow Shop',
            'slug' => 'admin-flow-shop-'.$seller->id,
            'phone' => '+9591',
            'address' => 'Yangon',
            'verified' => false,
            'verification_status' => 'pending',
        ]);
        Sanctum::actingAs($seller);
        $this->postJson('/api/seller/verification', [
            'business_license_url' => 'https://example.com/license.jpg',
            'nrc_front_url' => 'https://example.com/nrc_front.jpg',
            'nrc_back_url' => 'https://example.com/nrc_back.jpg',
            'selfie_url' => 'https://example.com/selfie.jpg',
            'note' => 'Please review.',
        ])->assertCreated();

        return [$seller, $shop, (int) $shop->verificationRequests()->firstOrFail()->id];
    }

    /** @return array{0: User, 1: Shop, 2: Product} */
    private function sellerShopProduct(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create([
            'owner_id' => $seller->id,
            'name' => 'Verified Shop',
            'slug' => 'verified-shop-'.$seller->id,
            'phone' => '+9591',
            'address' => 'Yangon',
            'verified' => true,
            'verification_status' => 'approved',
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

    private function makeOrder(User $buyer, User $seller, ?string $number = null): Order
    {
        $shop = $seller->shop()->first() ?: Shop::create(['owner_id' => $seller->id, 'name' => 'Shop '.$seller->id, 'slug' => 'shop-'.$seller->id, 'verification_status' => 'approved', 'verified' => true]);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Test Product '.$seller->id, 'title' => 'Test Product '.$seller->id, 'slug' => 'test-product-'.$seller->id.'-'.uniqid(), 'description' => 'Test', 'price' => 100, 'cost_price' => 50, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);
        $order = Order::create(['order_number' => $number ?: 'ORD-'.strtoupper(uniqid()), 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $shop->id, 'subtotal' => 100, 'delivery_fee' => 0, 'discount' => 0, 'total' => 100, 'payment_method' => 'cod', 'status' => 'pending', 'delivery_address' => ['name' => 'Test Buyer', 'phone' => '09999999999', 'address' => 'Test address'], 'idempotency_key' => 'admin-test-'.uniqid()]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);

        return $order;
    }
}
