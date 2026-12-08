<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ThrottleIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Home', 'recipient_name' => 'Test Buyer', 'phone' => '09123456789',
            'address' => '123 Main St', 'city' => 'Yangon', 'region' => 'Yangon',
        ], $overrides);
    }

    public function test_every_web_and_api_mutation_route_is_throttled(): void
    {
        $unthrottled = [];
        foreach (Route::getRoutes() as $route) {
            if (! array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }
            // PUT storage/{path} is Laravel's framework media-upload route
            // (vendor), not an app mutation.
            if ($route->uri() === 'storage/{path}') {
                continue;
            }
            $middleware = collect($route->gatherMiddleware())->map(fn ($item) => (string) $item);
            if (! $middleware->contains(fn (string $item): bool => str_starts_with($item, 'throttle:'))) {
                $unthrottled[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }
        $this->assertSame([], $unthrottled, 'Unthrottled mutation routes: '.implode(', ', $unthrottled));
    }

    public function test_web_address_store_replays_with_the_same_idempotency_key(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $payload = [...$this->addressPayload(), 'idempotency_key' => 'addr-web-1'];
        $this->actingAs($user)->post('/addresses', $payload)->assertRedirect();
        $this->actingAs($user)->post('/addresses', $payload)->assertRedirect();
        $this->assertSame(1, Address::where('user_id', $user->id)->count());
    }

    public function test_api_address_store_replays_with_the_same_idempotency_key(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        $payload = [...$this->addressPayload(), 'idempotency_key' => 'addr-api-1'];
        $first = $this->postJson('/api/addresses', $payload)->assertCreated();
        $this->postJson('/api/addresses', $payload)->assertCreated()
            ->assertJsonPath('address.id', $first->json('address.id'));
        $this->assertSame(1, Address::where('user_id', $user->id)->count());
    }

    public function test_web_product_store_replays_with_the_same_idempotency_key(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER, 'phone_verified' => true]);
        Shop::create([
            'owner_id' => $seller->id, 'name' => 'Verified Shop', 'slug' => 'verified-shop-'.$seller->id,
            'phone' => '+9591', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved',
        ]);
        $payload = [
            'title' => 'Replay Product', 'price' => 5000, 'stock' => 3, 'condition' => 'new',
            'idempotency_key' => 'product-web-1',
        ];

        $this->actingAs($seller)->post('/seller/products', $payload)->assertRedirect('/seller/products');
        $this->actingAs($seller)->post('/seller/products', $payload)->assertRedirect('/seller/products');
        $this->assertSame(1, Product::where('seller_id', $seller->id)->count());
    }

    public function test_api_coupon_validation_is_throttled(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/coupons/validate', ['code' => 'NOPE'])->assertStatus(422);
        }
        $this->postJson('/api/coupons/validate', ['code' => 'NOPE'])->assertTooManyRequests();
    }
}
