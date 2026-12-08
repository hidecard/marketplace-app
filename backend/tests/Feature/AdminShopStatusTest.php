<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminShopStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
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
            'title' => 'Shop Product',
            'name' => 'Shop Product',
            'slug' => 'shop-product-'.$seller->id,
            'price' => 1000,
            'cost_price' => 600,
            'stock' => 10,
            'condition' => 'new',
            'status' => 'active',
        ]);

        return [$seller, $shop, $product];
    }

    public function test_admin_can_suspend_shop_and_it_disappears_from_public_pages(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect();
        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'suspended',
            'verified' => 0,
            // Suspension preserves the verification decision.
            'verification_status' => 'approved',
        ]);

        // Public shop page and product listing hide the suspended shop.
        $this->get("/shops/{$shop->id}")->assertNotFound();
        $this->get('/shops')->assertOk()->assertDontSee('Verified Shop');
        $this->get('/products')->assertOk()->assertDontSee('Shop Product');
        $this->get("/products/{$product->id}")->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Verified Shop');

        // Seller operations are blocked while suspended (verified-seller gate).
        $this->actingAs($seller)->get('/seller/inventory')->assertRedirect();
        $this->actingAs($seller)->post("/seller/inventory/{$product->id}/adjust", [
            'quantity_delta' => 1,
            'reason' => 'suspended-adjust',
        ])->assertRedirect();
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_admin_can_unsuspend_shop_and_it_returns_to_public_pages(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect();
        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/active")->assertRedirect();

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'active',
            'verified' => 1,
            'verification_status' => 'approved',
        ]);

        $this->get("/shops/{$shop->id}")->assertOk();
        $this->get("/products/{$product->id}")->assertOk();
        $this->actingAs($seller)->get('/seller/inventory')->assertOk();
    }

    public function test_regular_user_cannot_suspend_or_unsuspend_shops(): void
    {
        [$seller, $shop] = $this->sellerShopProduct();
        $regular = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($regular)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect('/dashboard');
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'status' => 'active', 'verified' => 1]);

        $this->actingAs($seller)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect('/dashboard');
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'status' => 'active', 'verified' => 1]);
    }

    public function test_suspended_shop_blocks_checkout(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect();

        $this->actingAs($buyer)
            ->withSession(['cart' => [$product->id => 1]])
            ->post('/checkout', [
                'name' => 'Buyer',
                'phone' => '09999999999',
                'address' => 'Yangon',
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_admin_shops_page_offers_suspend_and_unsuspend_actions(): void
    {
        [$seller, $shop] = $this->sellerShopProduct();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->inertiaGet($admin, '/admin/shops')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Shops')
            ->assertJsonPath('props.rows.0.status', 'verified')
            ->assertJsonPath('props.rows.0.actions.0.label', 'Suspend')
            ->assertJsonPath('props.rows.0.actions.0.href', "/admin/shops/{$shop->id}/status/suspended");

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/suspended")->assertRedirect();
        $this->inertiaGet($admin, '/admin/shops')
            ->assertOk()
            ->assertJsonPath('props.rows.0.status', 'suspended')
            ->assertJsonPath('props.rows.0.actions.0.label', 'Unsuspend')
            ->assertJsonPath('props.rows.0.actions.0.href', "/admin/shops/{$shop->id}/status/active");
    }

    public function test_shop_approve_and_reject_delegate_to_the_verification_review(): void
    {
        [$seller, $shop] = $this->sellerShopProduct();
        $shop->update(['verified' => false, 'verification_status' => 'pending']);
        VerificationRequest::create(['shop_id' => $shop->id, 'submitted_by' => $seller->id, 'status' => 'pending', 'evidence' => ['https://example.com/license.jpg']]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/rejected", ['note' => 'Blurry document.'])->assertRedirect();
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'verification_status' => 'rejected', 'verified' => 0, 'rejection_note' => 'Blurry document.']);
        $this->assertDatabaseHas('verification_requests', ['shop_id' => $shop->id, 'status' => 'rejected']);
    }

    public function test_shop_approve_without_a_pending_request_is_rejected(): void
    {
        [$seller, $shop] = $this->sellerShopProduct();
        $shop->update(['verified' => false, 'verification_status' => 'pending']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/shops/{$shop->id}/status/approved")->assertStatus(422);
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'verification_status' => 'pending']);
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
}
