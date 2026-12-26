<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiOrderDisputeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: Order} */
    private function setupDeliveredOrder(): array
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create([
            'owner_id' => $seller->id, 'name' => 'Dispute Shop',
            'slug' => 'dispute-shop-'.$seller->id, 'verified' => true,
            'verification_status' => 'approved',
        ]);
        Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop->id,
            'name' => 'Phone Case', 'slug' => 'phone-case-'.$seller->id,
            'price' => 5000, 'stock' => 10, 'condition' => 'new',
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_number' => 'ORD-DSP-'.uniqid(), 'buyer_id' => $buyer->id,
            'seller_id' => $seller->id, 'shop_id' => $shop->id,
            'subtotal' => 5000, 'delivery_fee' => 0, 'discount' => 0,
            'total' => 5000, 'payment_method' => 'cod',
            'status' => 'delivered', 'delivered_at' => now(),
            'delivery_address' => [
                'name' => 'Buyer', 'phone' => '09123456789',
                'address' => 'Yangon',
            ],
            'idempotency_key' => 'dispute-order-'.uniqid(),
        ]);

        return [$buyer, $seller, $order];
    }

    public function test_buyer_opens_dispute_seller_responds_admin_resolves(): void
    {
        [$buyer, $seller, $order] = $this->setupDeliveredOrder();

        Sanctum::actingAs($buyer);
        $response = $this->postJson("/api/orders/{$order->id}/disputes", [
            'reason' => 'damaged',
            'description' => 'Case arrived cracked on one corner.',
        ])->assertCreated()
            ->assertJsonPath('dispute.status', OrderDispute::STATUS_OPEN);
        $disputeId = $response->json('dispute.id');

        // A second open dispute on the same order is rejected.
        $this->postJson("/api/orders/{$order->id}/disputes", [
            'reason' => 'other',
            'description' => 'Second case for the same order.',
        ])->assertUnprocessable();

        Sanctum::actingAs($seller);
        $this->postJson("/api/disputes/{$disputeId}/respond", [
            'seller_response' => 'Sorry, we will exchange it.',
        ])->assertOk()
            ->assertJsonPath(
                'dispute.status',
                OrderDispute::STATUS_SELLER_RESPONDED
            );

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/disputes/{$disputeId}/resolve", [
            'outcome' => OrderDispute::STATUS_RESOLVED_EXCHANGE,
            'resolution_note' => 'Seller exchanges the damaged case.',
        ])->assertOk()
            ->assertJsonPath(
                'dispute.status',
                OrderDispute::STATUS_RESOLVED_EXCHANGE
            );
        $this->assertNotNull(OrderDispute::find($disputeId)->resolved_at);
    }

    public function test_dispute_rejected_before_delivery_and_for_strangers(): void
    {
        [$buyer, $seller, $order] = $this->setupDeliveredOrder();
        $order->update(['status' => 'shipped', 'delivered_at' => null]);

        Sanctum::actingAs($buyer);
        $this->postJson("/api/orders/{$order->id}/disputes", [
            'reason' => 'damaged',
            'description' => 'Not delivered yet but opening a case.',
        ])->assertUnprocessable();

        $order->update(['status' => 'delivered', 'delivered_at' => now()]);
        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->postJson("/api/orders/{$order->id}/disputes", [
            'reason' => 'damaged',
            'description' => 'I did not buy this order at all.',
        ])->assertForbidden();
    }

    public function test_dispute_window_closes_after_seven_days(): void
    {
        [$buyer, $seller, $order] = $this->setupDeliveredOrder();
        $order->update(['delivered_at' => now()->subDays(8)]);

        Sanctum::actingAs($buyer);
        $this->postJson("/api/orders/{$order->id}/disputes", [
            'reason' => 'wrong_item',
            'description' => 'Wrong colour arrived last week.',
        ])->assertUnprocessable();
    }
}
