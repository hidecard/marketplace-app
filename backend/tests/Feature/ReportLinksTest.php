<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReportLinksTest extends TestCase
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
            'name' => 'Reportable Shop',
            'slug' => 'reportable-shop-'.$seller->id,
            'phone' => '+9591',
            'address' => 'Yangon',
            'verified' => true,
            'verification_status' => 'approved',
        ]);
        $product = Product::create([
            'seller_id' => $seller->id,
            'shop_id' => $shop->id,
            'title' => 'Reportable Product',
            'name' => 'Reportable Product',
            'slug' => 'reportable-product-'.$seller->id,
            'price' => 1000,
            'cost_price' => 600,
            'stock' => 10,
            'condition' => 'new',
            'status' => 'active',
        ]);

        return [$seller, $shop, $product];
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

    public function test_report_links_on_product_and_shop_pages_open_the_report_form_for_authed_users(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();
        $buyer = User::factory()->create(['role' => User::ROLE_USER]);

        $this->inertiaGet($buyer, "/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('component', 'Products/Show');
        $this->inertiaGet($buyer, "/shops/{$shop->id}")
            ->assertOk()
            ->assertJsonPath('component', 'Shops/Show');

        $this->inertiaGet($buyer, "/report/product/{$product->id}")
            ->assertOk()
            ->assertJsonPath('component', 'Reports/Create')
            ->assertJsonPath('props.target.type', 'product')
            ->assertJsonPath('props.target.id', $product->id);

        $this->inertiaGet($buyer, "/report/shop/{$shop->id}")
            ->assertOk()
            ->assertJsonPath('component', 'Reports/Create')
            ->assertJsonPath('props.target.type', 'shop')
            ->assertJsonPath('props.target.id', $shop->id);
    }

    public function test_guests_are_sent_to_login_from_report_links(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();

        $this->get("/report/product/{$product->id}")->assertRedirect('/login');
        $this->get("/report/shop/{$shop->id}")->assertRedirect('/login');
    }

    public function test_users_cannot_report_their_own_product_or_shop(): void
    {
        [$seller, $shop, $product] = $this->sellerShopProduct();

        $this->actingAs($seller)->get("/report/product/{$product->id}")->assertStatus(422);
        $this->actingAs($seller)->get("/report/shop/{$shop->id}")->assertStatus(422);
    }
}
