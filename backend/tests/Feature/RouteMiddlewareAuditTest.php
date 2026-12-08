<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\DeliveryFee;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteMiddlewareAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /** @return array{0: User, 1: Shop} */
    private function verifiedSeller(bool $phoneVerified = true): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER, 'phone_verified' => $phoneVerified]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Verified Shop '.$seller->id, 'slug' => 'verified-shop-'.$seller->id, 'phone' => '+9591', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved']);

        return [$seller, $shop];
    }

    private function unverifiedSeller(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER, 'phone_verified' => true]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Pending Shop '.$seller->id, 'slug' => 'pending-shop-'.$seller->id, 'phone' => '+9591', 'address' => 'Yangon', 'verified' => false, 'verification_status' => 'pending']);

        return [$seller, $shop];
    }

    private function productFor(User $seller, ?Shop $shop = null): Product
    {
        return Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop?->id, 'name' => 'Audit Product '.$seller->id, 'title' => 'Audit Product '.$seller->id,
            'slug' => 'audit-product-'.$seller->id.'-'.uniqid(), 'price' => 1000, 'cost_price' => 600, 'stock' => 10, 'condition' => 'new', 'status' => 'active',
        ]);
    }

    public function test_seller_cannot_manage_global_categories_but_admin_can(): void
    {
        [$seller] = $this->verifiedSeller();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($seller)->post('/seller/categories', ['name' => 'Seller Cat', 'slug' => 'seller-cat'])->assertNotFound();
        $this->assertDatabaseMissing('categories', ['slug' => 'seller-cat']);

        $this->actingAs($admin)->post('/admin/categories', ['name' => 'Admin Cat', 'slug' => 'admin-cat'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['slug' => 'admin-cat']);
    }

    public function test_unknown_category_slug_returns_404(): void
    {
        Category::create(['name' => 'Real', 'slug' => 'real', 'sort_order' => 1, 'is_active' => true]);

        $this->get('/categories/does-not-exist')->assertNotFound();
        $this->get('/categories/real')->assertOk();
        $this->get('/categories')->assertOk();
    }

    public function test_admin_product_post_delete_route_is_gone_but_delete_route_remains(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $product = $this->productFor($seller, $shop);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/products/{$product->id}/delete")->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $this->actingAs($admin)->delete("/admin/products/{$product->id}")->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_api_seller_products_require_a_verified_shop(): void
    {
        [$seller, $shop] = $this->unverifiedSeller();
        Sanctum::actingAs($seller);
        $payload = ['name' => 'Nope', 'price' => 100, 'stock' => 1, 'condition' => 'new'];
        $this->postJson('/api/seller/products', $payload)->assertForbidden();
        $this->postJson('/api/seller/products', [...$payload, 'shop_id' => $shop->id])->assertForbidden();

        [$verified] = $this->verifiedSeller();
        Sanctum::actingAs($verified);
        $this->postJson('/api/seller/products', $payload)->assertCreated();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/seller/products', ['name' => 'Admin Product', 'price' => 100, 'stock' => 1, 'condition' => 'new'])->assertCreated();
    }

    public function test_api_shop_creation_is_limited_to_user_and_admin_roles(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        Sanctum::actingAs($seller);
        $this->postJson('/api/shop', ['name' => 'Seller Shop', 'phone' => '+9591', 'address' => 'Yangon'])->assertForbidden();

        // Sellers can still read and update their own shop.
        [$verified, $shop] = $this->verifiedSeller();
        Sanctum::actingAs($verified);
        $this->getJson('/api/shop/me')->assertOk()->assertJsonPath('shop.id', $shop->id);
        $this->patchJson('/api/shop/me', ['address' => 'Mandalay'])->assertOk();

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);
        $this->postJson('/api/shop', ['name' => 'User Shop', 'phone' => '+9591', 'address' => 'Yangon'])->assertCreated();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/shop', ['name' => 'Admin Shop', 'phone' => '+9591', 'address' => 'Yangon'])->assertCreated();
        // An admin who already has a shop gets the duplicate-shop conflict.
        $this->postJson('/api/shop', ['name' => 'Admin Shop 2', 'phone' => '+9591', 'address' => 'Yangon'])->assertConflict();
    }

    public function test_api_business_inventory_never_500s_for_admin(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $this->productFor($seller, $shop);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/business/inventory')->assertOk();
        $this->getJson("/api/business/inventory?shop_id={$shop->id}")->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($seller);
        $this->getJson('/api/business/inventory')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_admin_can_access_web_seller_pages(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $this->productFor($seller, $shop);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/seller/products')->assertOk();
        $this->actingAs($admin)->get('/seller/inventory')->assertOk();
        $this->actingAs($admin)->get('/seller/orders')->assertOk();
    }

    public function test_web_register_is_throttled(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/register', [
                'name' => 'Throttle User '.$i, 'email' => "throttle-web-{$i}@example.com",
                'password' => 'password123', 'password_confirmation' => 'password123',
                'phone_number' => '+959123456789', 'account_type' => 'buyer',
            ])->assertRedirect('/dashboard');
            $this->post('/logout')->assertRedirect('/');
        }

        $this->post('/register', [
            'name' => 'Throttle User 6', 'email' => 'throttle-web-6@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'phone_number' => '+959123456789', 'account_type' => 'buyer',
        ])->assertTooManyRequests();
    }

    public function test_api_register_is_throttled(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/register', [
                'name' => 'Throttle Api '.$i, 'email' => "throttle-api-{$i}@example.com",
                'password' => 'password123', 'password_confirmation' => 'password123',
                'phone_number' => '+959123456789', 'account_type' => 'buyer',
            ])->assertCreated();
        }

        $this->postJson('/api/auth/register', [
            'name' => 'Throttle Api 6', 'email' => 'throttle-api-6@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'phone_number' => '+959123456789', 'account_type' => 'buyer',
        ])->assertTooManyRequests();
    }

    public function test_web_verification_submission_is_throttled(): void
    {
        [$seller] = $this->unverifiedSeller();
        $payload = ['evidence' => ['https://example.com/evidence.jpg'], 'note' => 'Please verify.'];

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($seller)->post('/seller/verification', $payload);
        }
        $this->actingAs($seller)->post('/seller/verification', $payload)->assertTooManyRequests();
    }

    public function test_web_offer_review_and_report_stores_are_throttled(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);
        $product = $this->productFor($seller, $shop);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($buyer)->post('/offers', ['product_id' => $product->id, 'amount' => 500 + $i]);
        }
        $this->actingAs($buyer)->post('/offers', ['product_id' => $product->id, 'amount' => 999])->assertTooManyRequests();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($buyer)->post("/products/{$product->id}/reviews", ['rating' => 5, 'body' => 'Great']);
        }
        $this->actingAs($buyer)->post("/products/{$product->id}/reviews", ['rating' => 5, 'body' => 'Great'])->assertTooManyRequests();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($buyer)->post('/reports', ['reportable_type' => 'product', 'reportable_id' => $product->id, 'reason' => 'spam']);
        }
        $this->actingAs($buyer)->post('/reports', ['reportable_type' => 'product', 'reportable_id' => $product->id, 'reason' => 'spam'])->assertTooManyRequests();
    }

    public function test_public_api_catalog_endpoints(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $product = $this->productFor($seller, $shop);
        Category::create(['name' => 'Public Cat', 'slug' => 'public-cat', 'sort_order' => 1, 'is_active' => true]);
        [, $pendingShop] = $this->unverifiedSeller();

        $this->getJson('/api/shops')->assertOk()->assertJsonPath('data.0.id', $shop->id);
        $this->getJson("/api/shops/{$shop->id}")->assertOk()->assertJsonPath('shop.id', $shop->id);
        $this->getJson("/api/shops/{$pendingShop->id}")->assertNotFound();
        $this->getJson('/api/categories')->assertOk()->assertJsonPath('data.0.slug', 'public-cat');
        $this->getJson('/api/search?search=Audit')->assertOk()->assertJsonPath('data.0.id', $product->id);
        $this->getJson('/api/search')->assertOk();
    }

    public function test_api_seller_product_index_is_scoped_to_the_seller(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $mine = $this->productFor($seller, $shop);
        [$otherSeller] = $this->verifiedSeller();
        $other = $this->productFor($otherSeller);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->getJson('/api/seller/products')->assertUnauthorized();

        Sanctum::actingAs($seller);
        $this->getJson('/api/seller/products')->assertOk()
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonMissing(['id' => $other->id]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/seller/products')->assertOk()
            ->assertJsonFragment(['id' => $mine->id])
            ->assertJsonFragment(['id' => $other->id]);
    }

    public function test_api_admin_verification_show_is_admin_only(): void
    {
        [$seller, $shop] = $this->unverifiedSeller();
        $verification = VerificationRequest::create(['shop_id' => $shop->id, 'submitted_by' => $seller->id, 'status' => 'pending']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Sanctum::actingAs($seller);
        $this->getJson("/api/admin/verifications/{$verification->id}")->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/verifications/{$verification->id}")->assertOk()->assertJsonPath('verification.id', $verification->id);
    }

    public function test_api_seller_product_store_requires_verified_phone(): void
    {
        [$seller] = $this->verifiedSeller(false);
        Sanctum::actingAs($seller);
        $this->postJson('/api/seller/products', ['name' => 'Phone Gate', 'price' => 100, 'stock' => 1, 'condition' => 'new'])->assertForbidden();

        $seller->update(['phone_verified' => true]);
        $this->postJson('/api/seller/products', ['name' => 'Phone Gate', 'price' => 100, 'stock' => 1, 'condition' => 'new'])->assertCreated();
    }

    public function test_web_seller_product_store_requires_verified_phone(): void
    {
        [$seller] = $this->verifiedSeller(false);
        $payload = ['title' => 'Phone Gate Web', 'price' => 100, 'stock' => 1, 'condition' => 'new'];

        $this->actingAs($seller)->post('/seller/products', $payload)->assertRedirect('/verify-phone');
        $this->assertDatabaseMissing('products', ['title' => 'Phone Gate Web']);

        $seller->update(['phone_verified' => true]);
        $this->actingAs($seller)->post('/seller/products', $payload)->assertRedirect('/seller/products');
        $this->assertDatabaseHas('products', ['title' => 'Phone Gate Web']);
    }

    public function test_api_chat_participant_check(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $mallory = User::factory()->create();
        $conversation = Conversation::create(['participant_one_id' => $alice->id, 'participant_two_id' => $bob->id]);

        Sanctum::actingAs($mallory);
        $this->getJson("/api/conversations/{$conversation->id}/messages")->assertForbidden();
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Snooping'])->assertForbidden();

        Sanctum::actingAs($alice);
        $this->getJson("/api/conversations/{$conversation->id}/messages")->assertOk();
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Hello Bob'])->assertCreated();
    }

    public function test_web_checkout_replays_with_the_same_idempotency_key(): void
    {
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $product = $this->productFor($seller);
        $product->update(['stock' => 4]);
        DeliveryFee::create(['name' => 'Standard', 'amount' => 1500, 'free_shipping_threshold' => 5000, 'is_active' => true]);
        $payload = ['name' => 'Buyer', 'phone' => '09123456789', 'address' => 'Yangon', 'payment_method' => 'cod', 'idempotency_key' => 'web-checkout-1'];

        $first = $this->actingAs($buyer)->withSession(['cart' => [$product->id => 2]])->post('/checkout', $payload);
        $order = Order::query()->latest('id')->firstOrFail();
        $first->assertRedirect('/orders/'.$order->id);
        $this->assertSame(2, $product->fresh()->stock);

        $second = $this->actingAs($buyer)->withSession(['cart' => [$product->id => 2]])->post('/checkout', $payload);
        $second->assertRedirect('/orders/'.$order->id);
        $this->assertSame(1, Order::count());
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_web_offer_and_report_replay_with_the_same_idempotency_key(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);
        $product = $this->productFor($seller, $shop);

        $offerPayload = ['product_id' => $product->id, 'amount' => 500, 'idempotency_key' => 'web-offer-1'];
        $this->actingAs($buyer)->post('/offers', $offerPayload)->assertRedirect();
        $this->actingAs($buyer)->post('/offers', $offerPayload)->assertRedirect();
        $this->assertDatabaseCount('offers', 1);

        $reportPayload = ['reportable_type' => 'product', 'reportable_id' => $product->id, 'reason' => 'spam', 'idempotency_key' => 'web-report-1'];
        $this->actingAs($buyer)->post('/reports', $reportPayload)->assertRedirect();
        $this->actingAs($buyer)->post('/reports', $reportPayload)->assertRedirect();
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_web_expense_and_inventory_adjust_replay_with_the_same_idempotency_key(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $product = $this->productFor($seller, $shop);

        $expensePayload = ['amount' => 1000, 'category' => 'transport', 'expense_date' => '2026-09-24', 'idempotency_key' => 'web-expense-1'];
        $this->actingAs($seller)->post('/seller/expenses', $expensePayload)->assertRedirect();
        $this->actingAs($seller)->post('/seller/expenses', $expensePayload)->assertRedirect();
        $this->assertDatabaseCount('expenses', 1);

        $adjustPayload = ['quantity_delta' => 5, 'reason' => 'restock', 'idempotency_key' => 'web-stock-1'];
        $this->actingAs($seller)->post("/seller/inventory/{$product->id}/adjust", $adjustPayload)->assertRedirect();
        $this->actingAs($seller)->post("/seller/inventory/{$product->id}/adjust", $adjustPayload)->assertRedirect();
        $this->assertSame(15, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 1);
    }
}
