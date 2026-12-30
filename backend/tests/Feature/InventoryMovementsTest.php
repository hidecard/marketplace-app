<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryMovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /** @return array{0: User, 1: Shop, 2: Product, 3: Product} */
    private function sellerShopProducts(string $name = 'Verified Shop', string $slug = 'verified-shop'): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => $name, 'slug' => $slug.'-'.$seller->id, 'phone' => '+9591', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved']);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'POS Product', 'slug' => 'pos-product-'.$seller->id, 'title' => 'POS Product', 'price' => 1000, 'cost_price' => 600, 'stock' => 10, 'condition' => 'new', 'status' => 'active']);
        $second = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Second POS Product', 'slug' => 'second-pos-product-'.$seller->id, 'title' => 'Second POS Product', 'price' => 500, 'cost_price' => 200, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);

        return [$seller, $shop, $product, $second];
    }

    public function test_inventory_adjustment_creates_visible_movement_record(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProducts();

        $this->actingAs($seller)->post("/seller/inventory/{$product->id}/adjust", [
            'quantity_delta' => 5,
            'reason' => 'restock',
        ])->assertRedirect();

        $this->assertDatabaseHas('inventory_movements', [
            'shop_id' => $shop->id,
            'product_id' => $product->id,
            'actor_id' => $seller->id,
            'quantity_delta' => 5,
            'reason' => 'restock',
            'type' => 'purchase',
        ]);

        $this->actingAs($seller)->get('/seller/inventory/movements')
            ->assertOk()
            ->assertSee('POS Product')
            ->assertSee('restock')
            ->assertSee($seller->name, false)
            ->assertSee('5');

        Sanctum::actingAs($seller);
        $this->getJson('/api/business/inventory/movements')
            ->assertOk()
            ->assertJsonPath('data.0.quantity_delta', 5)
            ->assertJsonPath('data.0.reason', 'restock')
            ->assertJsonPath('data.0.type', 'purchase')
            ->assertJsonPath('data.0.product.title', 'POS Product')
            ->assertJsonPath('data.0.actor.name', $seller->name);
    }

    public function test_pos_sale_and_manual_adjustment_record_distinct_server_side_types(): void
    {
        [$seller, $shop, $product, $second] = $this->sellerShopProducts();

        // A client-supplied type is ignored: the server derives it.
        $this->actingAs($seller)->post("/seller/inventory/{$product->id}/adjust", [
            'quantity_delta' => 2,
            'reason' => 'manual adjustment',
            'type' => 'sale',
        ])->assertRedirect();
        $this->assertDatabaseHas('inventory_movements', [
            'shop_id' => $shop->id,
            'product_id' => $product->id,
            'quantity_delta' => 2,
            'reason' => 'manual adjustment',
            'type' => 'adjustment',
        ]);

        $this->actingAs($seller)->post('/seller/pos', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'idempotency_key' => 'web-pos-type-1',
        ])->assertRedirect();

        $this->assertDatabaseHas('inventory_movements', [
            'shop_id' => $shop->id,
            'product_id' => $product->id,
            'quantity_delta' => -2,
            'reason' => 'POS sale',
            'type' => 'sale',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'shop_id' => $shop->id,
            'product_id' => $second->id,
            'quantity_delta' => -1,
            'type' => 'sale',
        ]);
        // Replaying the sale must not record the movements twice.
        $this->actingAs($seller)->post('/seller/pos', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'idempotency_key' => 'web-pos-type-1',
        ])->assertRedirect();
        $this->assertDatabaseCount('inventory_movements', 3);

        Sanctum::actingAs($seller);
        $this->getJson('/api/business/inventory/movements?type=sale')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type', 'sale');
        $this->getJson('/api/business/inventory/movements?type=adjustment')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'adjustment');

        $manifest = public_path('build/manifest.json');
        $headers = ['X-Inertia' => 'true'];
        if (file_exists($manifest)) {
            $headers['X-Inertia-Version'] = hash_file('xxh128', $manifest);
        }
        $this->actingAs($seller)->get('/seller/inventory/movements?type=sale', $headers)
            ->assertOk()
            ->assertJsonPath('component', 'Seller/InventoryMovements')
            ->assertJsonPath('props.typeFilter', 'sale')
            ->assertJsonCount(2, 'props.movements.data')
            ->assertJsonPath('props.movements.data.0.type', 'sale')
            ->assertJsonPath('props.movements.data.1.type', 'sale');
    }

    public function test_inventory_movements_are_seller_scoped(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProducts();
        [$otherSeller, $otherShop, $otherProduct] = $this->sellerShopProducts('Other Shop', 'other-shop');

        $this->actingAs($otherSeller)->post("/seller/inventory/{$otherProduct->id}/adjust", [
            'quantity_delta' => -2,
            'reason' => 'other-shop-damage',
        ])->assertRedirect();

        $this->actingAs($seller)->get('/seller/inventory/movements')
            ->assertOk()
            ->assertDontSee('other-shop-damage')
            ->assertDontSee('Second POS Product');

        Sanctum::actingAs($seller);
        $this->getJson('/api/business/inventory/movements')
            ->assertOk()
            ->assertJsonMissing(['reason' => 'other-shop-damage']);
    }

    public function test_web_pos_multi_item_sale_redirects_to_receipt_and_replays_once(): void
    {
        [$seller, $shop, $product, $second] = $this->sellerShopProducts();
        $payload = [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 3],
            ],
            'discount' => 200,
            'tax' => 100,
            'payment_method' => 'kbzpay',
            'idempotency_key' => 'web-pos-multi-1',
        ];

        $response = $this->actingAs($seller)->post('/seller/pos', $payload);
        $response->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $saleId = (int) ($query['sale_id'] ?? 0);
        $this->assertGreaterThan(0, $saleId);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(2, $second->fresh()->stock);
        $this->assertDatabaseHas('pos_sales', ['id' => $saleId, 'total' => 3400, 'payment_method' => 'kbzpay']);

        // Same idempotency key: replay, no second stock decrement, same receipt.
        $replay = $this->actingAs($seller)->post('/seller/pos', $payload);
        $replay->assertRedirect("/seller/pos?sale_id={$saleId}");
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(2, $second->fresh()->stock);
        $this->assertDatabaseCount('pos_sales', 1);

        $this->actingAs($seller)->get("/seller/pos?sale_id={$saleId}")
            ->assertOk()
            ->assertSee('3400.00')
            ->assertSee('kbzpay')
            ->assertSee('POS Product')
            ->assertSee('Second POS Product');
    }

    public function test_web_pos_legacy_single_product_payload_still_works(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProducts();

        $this->actingAs($seller)->post('/seller/pos', [
            'product_id' => $product->id,
            'quantity' => 2,
            'payment_method' => 'cash',
        ])->assertRedirect();

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseCount('pos_sales', 1);
    }
}
