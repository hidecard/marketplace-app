<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiOrderCancelCompleteTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: Shop, 3: Product, 4: Order} */
    private function setupOrder(string $status = 'pending', int $stock = 10, int $quantity = 2): array
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Order Shop', 'slug' => 'order-shop-'.$seller->id, 'verified' => true, 'verification_status' => 'approved']);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Order Product', 'slug' => 'order-product-'.$seller->id, 'price' => 1000, 'stock' => $stock, 'condition' => 'new', 'status' => 'active']);
        $order = Order::create(['order_number' => 'ORD-API-'.uniqid(), 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $shop->id, 'subtotal' => 2000, 'delivery_fee' => 0, 'discount' => 0, 'total' => 2000, 'payment_method' => 'cod', 'status' => $status, 'delivery_address' => ['name' => 'Buyer', 'phone' => '09123456789', 'address' => 'Yangon'], 'idempotency_key' => 'api-order-'.uniqid()]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 1000, 'line_total' => 2000]);

        return [$buyer, $seller, $shop, $product, $order];
    }

    public function test_buyer_can_cancel_pending_order_via_api_and_stock_is_restored_once(): void
    {
        [$buyer, $seller, $shop, $product, $order] = $this->setupOrder('pending', 8, 2);
        Sanctum::actingAs($buyer);

        $this->postJson("/api/orders/{$order->id}/cancel", ['idempotency_key' => 'cancel-1'])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled')
            ->assertJsonPath('replayed', false);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(1, (int) $order->fresh()->cancel_count);
        $this->assertNotNull($order->fresh()->cancelled_at);

        // A repeat cancel is an idempotent replay: no second stock restore.
        $this->postJson("/api/orders/{$order->id}/cancel", ['idempotency_key' => 'cancel-1'])
            ->assertOk()
            ->assertJsonPath('replayed', true);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(1, (int) $order->fresh()->cancel_count);
    }

    public function test_api_cancel_rejects_non_pending_orders_and_non_buyers(): void
    {
        [$buyer, $seller, $shop, $product, $order] = $this->setupOrder('confirmed', 10, 2);
        Sanctum::actingAs($buyer);
        $this->postJson("/api/orders/{$order->id}/cancel")->assertStatus(422);
        $this->assertSame(10, $product->fresh()->stock);

        Sanctum::actingAs($seller);
        $this->postJson("/api/orders/{$order->id}/cancel")->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson("/api/orders/{$order->id}/cancel")->assertForbidden();
    }

    public function test_buyer_can_complete_delivered_order_via_api(): void
    {
        [$buyer, $seller, $shop, $product, $order] = $this->setupOrder('delivered', 10, 2);
        Sanctum::actingAs($buyer);

        $this->postJson("/api/orders/{$order->id}/complete")
            ->assertOk()
            ->assertJsonPath('order.status', 'completed')
            ->assertJsonPath('replayed', false);
        $this->assertNotNull($order->fresh()->completed_at);

        $this->postJson("/api/orders/{$order->id}/complete")
            ->assertOk()
            ->assertJsonPath('replayed', true);
    }

    public function test_api_complete_rejects_non_delivered_orders_and_non_buyers(): void
    {
        [$buyer, $seller, $shop, $product, $order] = $this->setupOrder('pending', 10, 2);
        Sanctum::actingAs($buyer);
        $this->postJson("/api/orders/{$order->id}/complete")->assertStatus(422);

        Sanctum::actingAs($seller);
        $this->postJson("/api/orders/{$order->id}/complete")->assertForbidden();
    }

    public function test_api_cancel_and_complete_require_authentication(): void
    {
        [$buyer, $seller, $shop, $product, $order] = $this->setupOrder();
        $this->postJson("/api/orders/{$order->id}/cancel")->assertUnauthorized();
        $this->postJson("/api/orders/{$order->id}/complete")->assertUnauthorized();
    }
}
