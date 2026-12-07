<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedSeller(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Verified Shop', 'slug' => 'verified-shop', 'phone' => '+9591', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved']);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'POS Product', 'slug' => 'pos-product', 'price' => 1000, 'cost_price' => 600, 'stock' => 10, 'condition' => 'new', 'status' => 'active']);

        return [$seller, $shop, $product];
    }

    public function test_unverified_seller_cannot_use_business_operations(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        Shop::create(['owner_id' => $seller->id, 'name' => 'Pending Shop', 'slug' => 'pending-business-shop', 'phone' => '+9591', 'address' => 'Yangon']);
        Sanctum::actingAs($seller);
        $this->getJson('/api/business/inventory')->assertForbidden();
    }

    public function test_inventory_adjustment_is_transactional_and_idempotent(): void
    {
        [$seller, $shop, $product] = $this->verifiedSeller();
        Sanctum::actingAs($seller);
        $payload = ['product_id' => $product->id, 'quantity_delta' => 5, 'reason' => 'restock', 'idempotency_key' => 'restock-1'];
        $this->postJson('/api/business/inventory/adjust', $payload)->assertCreated();
        $this->postJson('/api/business/inventory/adjust', $payload)->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(15, $product->fresh()->stock);
    }

    public function test_pos_sale_uses_server_prices_and_calculates_profit(): void
    {
        [$seller, $shop, $product] = $this->verifiedSeller();
        Sanctum::actingAs($seller);
        $this->postJson('/api/business/pos/sales', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'discount' => 100,
            'tax' => 50,
            'payment_method' => 'cash',
            'idempotency_key' => 'pos-1',
        ])->assertCreated()->assertJsonPath('sale.total', '1950.00')->assertJsonPath('sale.gross_profit', '750.00');
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_duplicate_pos_submission_replays_without_double_stock_decrement(): void
    {
        [$seller, $shop, $product] = $this->verifiedSeller();
        Sanctum::actingAs($seller);
        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'discount' => 0,
            'tax' => 0,
            'payment_method' => 'cash',
            'idempotency_key' => 'duplicate-pos-submit',
        ];

        $first = $this->postJson('/api/business/pos/sales', $payload)
            ->assertCreated()
            ->assertJsonPath('sale.total', '3000.00');
        $saleId = $first->json('sale.id');

        $this->postJson('/api/business/pos/sales', $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('sale.id', $saleId);

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseCount('pos_sales', 1);
    }

    public function test_pos_sale_with_multiple_items_applies_discount_and_tax(): void
    {
        [$seller, $shop, $product] = $this->verifiedSeller();
        $second = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Second POS Product', 'slug' => 'second-pos-product', 'title' => 'Second POS Product', 'price' => 500, 'cost_price' => 200, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);
        Sanctum::actingAs($seller);
        $this->postJson('/api/business/pos/sales', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 3],
            ],
            'discount' => 200,
            'tax' => 100,
            'payment_method' => 'kbzpay',
            'idempotency_key' => 'pos-multi-1',
        ])->assertCreated()
            ->assertJsonPath('sale.subtotal', '3500.00')
            ->assertJsonPath('sale.total', '3400.00')
            ->assertJsonPath('sale.gross_profit', '1600.00')
            ->assertJsonPath('sale.items.0.quantity', 2)
            ->assertJsonPath('sale.items.1.quantity', 3);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(2, $second->fresh()->stock);
    }

    public function test_multi_item_pos_sale_replays_without_double_stock_decrement(): void
    {
        [$seller, $shop, $product] = $this->verifiedSeller();
        $second = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Second POS Product', 'slug' => 'second-pos-product', 'title' => 'Second POS Product', 'price' => 500, 'cost_price' => 200, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);
        Sanctum::actingAs($seller);
        $payload = [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 1],
            ],
            'discount' => 100,
            'tax' => 0,
            'payment_method' => 'cash',
            'idempotency_key' => 'pos-multi-replay-1',
        ];

        $first = $this->postJson('/api/business/pos/sales', $payload)
            ->assertCreated()
            ->assertJsonPath('sale.total', '2400.00');
        $saleId = $first->json('sale.id');

        $this->postJson('/api/business/pos/sales', $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('sale.id', $saleId);

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(4, $second->fresh()->stock);
        $this->assertDatabaseCount('pos_sales', 1);
    }

    public function test_expense_creation_is_idempotent(): void
    {
        [$seller] = $this->verifiedSeller();
        Sanctum::actingAs($seller);
        $payload = ['amount' => 5000, 'category' => 'transport', 'description' => 'Delivery', 'expense_date' => '2026-09-24', 'idempotency_key' => 'expense-1'];
        $this->postJson('/api/business/expenses', $payload)->assertCreated();
        $this->postJson('/api/business/expenses', $payload)->assertOk()->assertJsonPath('replayed', true);
        $this->assertDatabaseCount('expenses', 1);
    }
}
