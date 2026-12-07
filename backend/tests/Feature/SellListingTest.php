<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function verifiedUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['phone_verified' => true, 'phone_number' => '+959123456789'], $attributes));
    }

    private function verifiedSeller(): array
    {
        $seller = $this->verifiedUser(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Sell Test Shop', 'slug' => 'sell-test-shop-'.$seller->id, 'phone' => '+959123456789', 'verification_status' => 'approved', 'verified' => true]);

        return [$seller, $shop];
    }

    private function listingPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Individual Test Listing',
            'description' => 'A used item sold by an individual.',
            'price' => 25000,
            'stock' => 2,
            'condition' => 'used',
            'image_urls' => 'https://example.com/item.jpg',
        ], $overrides);
    }

    public function test_unverified_phone_user_is_redirected_from_sell_form_and_create(): void
    {
        $user = User::factory()->create(['phone_verified' => false]);

        $this->actingAs($user)->get('/sell')->assertRedirect('/verify-phone');
        $this->actingAs($user)->post('/sell', $this->listingPayload())->assertRedirect('/verify-phone');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_verified_individual_user_can_create_a_listing_visible_in_browsing(): void
    {
        $user = $this->verifiedUser();

        $response = $this->actingAs($user)->post('/sell', $this->listingPayload());
        $response->assertRedirect();
        $product = Product::where('seller_id', $user->id)->firstOrFail();
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'seller_id' => $user->id,
            'shop_id' => null,
            'title' => 'Individual Test Listing',
            'name' => 'Individual Test Listing',
            'status' => 'active',
            'is_individual_listing' => true,
        ]);
        $this->assertSame(['https://example.com/item.jpg'], $product->images);

        $this->get('/products')->assertOk()->assertSee('Individual Test Listing');
        $this->get('/products/'.$product->id)->assertOk()->assertSee('Individual Test Listing');
        $this->actingAs($user)->get('/sell')->assertOk()->assertSee('Individual Test Listing');
        $this->get('/search?q=Individual')->assertOk()->assertSee('Individual Test Listing');
    }

    public function test_sell_create_is_idempotent_for_the_same_idempotency_key(): void
    {
        $user = $this->verifiedUser();
        $payload = $this->listingPayload(['idempotency_key' => 'sell-test-key-1']);

        $this->actingAs($user)->post('/sell', $payload)->assertRedirect();
        $this->actingAs($user)->post('/sell', $payload)->assertRedirect();
        $this->assertDatabaseCount('products', 1);
    }

    public function test_sell_create_validates_price_stock_and_condition(): void
    {
        $user = $this->verifiedUser();

        $this->actingAs($user)->post('/sell', $this->listingPayload(['price' => -5]))->assertSessionHasErrors('price');
        $this->actingAs($user)->post('/sell', $this->listingPayload(['condition' => 'broken']))->assertSessionHasErrors('condition');
        $this->actingAs($user)->post('/sell', $this->listingPayload(['title' => '']))->assertSessionHasErrors('title');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_sell_create_ignores_client_supplied_owner_and_shop(): void
    {
        $user = $this->verifiedUser();
        $other = User::factory()->create();

        $this->actingAs($user)->post('/sell', $this->listingPayload(['seller_id' => $other->id, 'shop_id' => 999]))->assertRedirect();
        $product = Product::where('seller_id', $user->id)->firstOrFail();
        $this->assertNull($product->shop_id);
        $this->assertDatabaseMissing('products', ['seller_id' => $other->id]);
    }

    public function test_verified_shop_user_can_still_list_through_sell_and_seller_products(): void
    {
        [$seller, $shop] = $this->verifiedSeller();

        $this->actingAs($seller)->post('/sell', $this->listingPayload(['title' => 'Shop Listing Via Sell']))->assertRedirect();
        $this->assertDatabaseHas('products', [
            'seller_id' => $seller->id,
            'shop_id' => $shop->id,
            'title' => 'Shop Listing Via Sell',
            'is_individual_listing' => false,
        ]);

        $this->actingAs($seller)->post('/seller/products', $this->listingPayload(['title' => 'Shop Listing Via Seller']))->assertRedirect('/seller/products');
        $this->assertDatabaseHas('products', ['seller_id' => $seller->id, 'title' => 'Shop Listing Via Seller']);
    }

    public function test_owner_can_edit_own_listing_but_non_owner_cannot(): void
    {
        $owner = $this->verifiedUser();
        $other = $this->verifiedUser(['email' => 'other-sell@example.com']);
        $product = Product::create([
            'seller_id' => $owner->id, 'name' => 'Editable Listing', 'title' => 'Editable Listing',
            'slug' => 'editable-listing', 'price' => 1000, 'stock' => 1, 'condition' => 'new',
            'status' => 'active', 'is_individual_listing' => true,
        ]);

        $this->actingAs($other)->get("/sell/{$product->id}/edit")->assertForbidden();
        $this->actingAs($other)->put("/sell/{$product->id}", ['title' => 'Hijacked', 'price' => 1, 'stock' => 1, 'condition' => 'new'])->assertForbidden();
        $this->assertSame('Editable Listing', $product->fresh()->title);

        $this->actingAs($owner)->get("/sell/{$product->id}/edit")->assertOk();
        $this->actingAs($owner)->put("/sell/{$product->id}", ['title' => 'Edited Listing', 'price' => 1500, 'stock' => 1, 'condition' => 'used'])->assertRedirect('/products/'.$product->id);
        $this->assertSame('Edited Listing', $product->fresh()->title);
        $this->assertSame('edited-listing', $product->fresh()->slug);
    }

    public function test_search_route_renders_products_index_with_the_query(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Searchable Bicycle', 'title' => 'Searchable Bicycle',
            'slug' => 'searchable-bicycle', 'price' => 50000, 'stock' => 1, 'condition' => 'used', 'status' => 'active',
        ]);

        $this->get('/search?q=Bicycle')->assertOk()->assertSee('Searchable Bicycle');
        $this->get('/search?search=Bicycle')->assertOk()->assertSee('Searchable Bicycle');
        $this->get('/search?q=NoSuchProduct')->assertOk()->assertDontSee('Searchable Bicycle');
    }

    public function test_verify_phone_page_loads_and_reuses_the_otp_flow(): void
    {
        $user = User::factory()->create(['phone_verified' => false]);

        $this->actingAs($user)->get('/verify-phone')->assertOk()->assertSee('VerifyPhone');
        $this->actingAs($user)->get('/sell')->assertRedirect('/verify-phone');
    }

    public function test_inertia_404_page_is_returned_for_missing_web_routes_and_products(): void
    {
        $this->get('/no-such-page-here')->assertNotFound();
        $this->get('/products/999999')->assertNotFound();
    }

    public function test_per_order_review_route_accepts_a_review_for_a_delivered_order_item(): void
    {
        [$seller, $shop] = $this->verifiedSeller();
        $buyer = $this->verifiedUser(['email' => 'review-buyer@example.com']);
        $product = Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Reviewable Product', 'title' => 'Reviewable Product',
            'slug' => 'reviewable-product', 'price' => 1000, 'stock' => 1, 'condition' => 'new', 'status' => 'active',
        ]);
        $order = Order::create([
            'order_number' => 'ORD-SELL-REVIEW-1', 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $shop->id,
            'subtotal' => 1000, 'delivery_fee' => 0, 'discount' => 0, 'total' => 1000, 'payment_method' => 'cod',
            'status' => 'completed', 'delivery_address' => ['name' => 'Buyer', 'phone' => '09123456789', 'address' => 'Yangon'],
            'idempotency_key' => 'sell-review-'.uniqid(),
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000]);

        $this->actingAs($buyer)->post("/orders/{$order->id}/reviews", ['product_id' => $product->id, 'rating' => 5, 'body' => 'Great item'])->assertRedirect();
        $this->assertDatabaseHas('reviews', ['order_id' => $order->id, 'user_id' => $buyer->id, 'product_id' => $product->id, 'rating' => 5]);

        $this->actingAs($buyer)->post("/orders/{$order->id}/reviews", ['product_id' => $product->id, 'rating' => 4])->assertStatus(422);
        $stranger = $this->verifiedUser(['email' => 'stranger-sell@example.com']);
        $this->actingAs($stranger)->post("/orders/{$order->id}/reviews", ['product_id' => $product->id, 'rating' => 5])->assertForbidden();
    }
}
