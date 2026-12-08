<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Favorite;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopFollower;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FavoritesAddressesFollowTest extends TestCase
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
    private function sellerShopProduct(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create([
            'owner_id' => $seller->id, 'name' => 'Verified Shop', 'slug' => 'verified-shop-'.$seller->id,
            'phone' => '+9591', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved',
        ]);
        $product = Product::create([
            'seller_id' => $seller->id, 'shop_id' => $shop->id, 'title' => 'Web Product', 'name' => 'Web Product',
            'slug' => 'web-product-'.$seller->id, 'price' => 1000, 'cost_price' => 600,
            'stock' => 10, 'condition' => 'new', 'status' => 'active',
        ]);

        return [$seller, $shop, $product];
    }

    private function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Home', 'recipient_name' => 'Test Buyer', 'phone' => '09123456789',
            'address' => '123 Main St', 'city' => 'Yangon', 'region' => 'Yangon',
        ], $overrides);
    }

    public function test_web_favorites_page_renders_and_toggle_adds_then_removes(): void
    {
        [, , $product] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $this->inertiaGet($user, '/favorites')->assertOk()->assertJsonPath('component', 'User/Favorites');

        $this->actingAs($user)->post("/favorites/{$product->id}/toggle")->assertRedirect();
        $this->assertDatabaseCount('favorites', 1);

        $this->actingAs($user)->post("/favorites/{$product->id}/toggle")->assertRedirect();
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_web_favorite_toggle_replays_with_the_same_idempotency_key(): void
    {
        [, , $product] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($user)->post("/favorites/{$product->id}/toggle", ['idempotency_key' => 'fav-replay-1'])->assertRedirect();
        $this->actingAs($user)->post("/favorites/{$product->id}/toggle", ['idempotency_key' => 'fav-replay-1'])->assertRedirect();
        $this->assertDatabaseCount('favorites', 1);
        $this->assertSame(1, Favorite::count());
    }

    public function test_api_favorite_store_is_idempotent_for_the_same_product(): void
    {
        [, , $product] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/favorites', ['product_id' => $product->id])->assertCreated();
        $this->postJson('/api/favorites', ['product_id' => $product->id])->assertCreated()
            ->assertJsonPath('favorite.id', $first->json('favorite.id'));
        $this->assertDatabaseCount('favorites', 1);
    }

    public function test_api_addresses_crud_default_and_ownership(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $other = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/addresses', $this->addressPayload())->assertCreated();
        $firstId = $first->json('address.id');
        $second = $this->postJson('/api/addresses', $this->addressPayload(['label' => 'Office', 'is_default' => true]))->assertCreated();
        $secondId = $second->json('address.id');

        // The second default wins; the first is no longer default.
        $this->assertFalse(Address::find($firstId)->is_default);
        $this->assertTrue(Address::find($secondId)->is_default);

        $this->putJson("/api/addresses/{$firstId}", ['label' => 'Renamed'])->assertOk()
            ->assertJsonPath('address.label', 'Renamed');
        $this->postJson("/api/addresses/{$firstId}/default")->assertOk();
        $this->assertTrue(Address::find($firstId)->is_default);

        Sanctum::actingAs($other);
        $this->putJson("/api/addresses/{$firstId}", ['label' => 'Nope'])->assertForbidden();
        $this->deleteJson("/api/addresses/{$firstId}")->assertForbidden();
        $this->assertDatabaseHas('addresses', ['id' => $firstId]);
    }

    public function test_api_shop_follow_is_idempotent_and_unfollow_works(): void
    {
        [, $shop] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/shops/follow', ['shop_id' => $shop->id])->assertCreated();
        $this->postJson('/api/shops/follow', ['shop_id' => $shop->id])->assertCreated()
            ->assertJsonPath('follower.id', $first->json('follower.id'));
        $this->assertDatabaseCount('shop_followers', 1);

        $this->getJson('/api/shops/followed')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/shops/follow/'.$first->json('follower.id'))->assertOk();
        $this->assertDatabaseCount('shop_followers', 0);
    }

    public function test_web_shop_follow_toggle_replays_with_the_same_idempotency_key(): void
    {
        [, $shop] = $this->sellerShopProduct();
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($user)->post("/shops/{$shop->id}/follow", ['idempotency_key' => 'follow-replay-1'])->assertRedirect();
        $this->actingAs($user)->post("/shops/{$shop->id}/follow", ['idempotency_key' => 'follow-replay-1'])->assertRedirect();
        $this->assertSame(1, ShopFollower::count());
    }

    public function test_web_addresses_page_renders(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Address::create([...$this->addressPayload(), 'user_id' => $user->id]);

        $this->inertiaGet($user, '/addresses')->assertOk()->assertJsonPath('component', 'User/Addresses')
            ->assertJsonCount(1, 'props.addresses');
    }
}
