<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiBannersAndProductFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_banners_endpoint_returns_only_active_in_date_banners(): void
    {
        Banner::create([
            'title' => 'Active Banner',
            'image_url' => 'https://example.com/active.jpg',
            'target_url' => '/products',
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'sort_order' => 1,
        ]);
        Banner::create([
            'title' => 'Inactive Banner',
            'image_url' => 'https://example.com/inactive.jpg',
            'is_active' => false,
            'sort_order' => 2,
        ]);
        Banner::create([
            'title' => 'Expired Banner',
            'image_url' => 'https://example.com/expired.jpg',
            'is_active' => true,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
            'sort_order' => 3,
        ]);

        $this->getJson('/api/banners')->assertOk()->assertJsonCount(1, 'banners')
            ->assertJsonPath('banners.0.title', 'Active Banner');
    }

    public function test_product_index_filters_by_shop_and_featured(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $otherSeller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Shop A', 'slug' => 'shop-a', 'verified' => true, 'verification_status' => 'approved']);
        $otherShop = Shop::create(['owner_id' => $otherSeller->id, 'name' => 'Shop B', 'slug' => 'shop-b', 'verified' => true, 'verification_status' => 'approved']);

        Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Featured In Shop A', 'slug' => 'featured-a', 'price' => 100, 'stock' => 5, 'condition' => 'new', 'status' => 'active', 'is_featured' => true]);
        Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Plain In Shop A', 'slug' => 'plain-a', 'price' => 100, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);
        Product::create(['seller_id' => $seller->id, 'shop_id' => $otherShop->id, 'name' => 'Featured In Shop B', 'slug' => 'featured-b', 'price' => 100, 'stock' => 5, 'condition' => 'new', 'status' => 'active', 'is_featured' => true]);

        $this->getJson("/api/products?shop_id={$shop->id}")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/products?featured=1')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/products?shop_id={$shop->id}&featured=1")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'featured-a');
    }

    public function test_product_index_and_show_shop_payload_has_only_real_shop_columns(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Shop A', 'slug' => 'shop-a', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved']);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Widget', 'slug' => 'widget', 'price' => 100, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);

        // Regression: the product endpoints used to select shops.city/region,
        // columns that do not exist. SQLite silently returns junk
        // ('"city": "city"') for them while MySQL 500s, so assert the exact keys.
        $this->getJson('/api/products')->assertOk()
            ->assertJsonPath('data.0.shop', ['id' => $shop->id, 'name' => 'Shop A', 'slug' => 'shop-a', 'verified' => true, 'address' => 'Yangon']);
        $this->getJson("/api/products/{$product->id}")->assertOk()
            ->assertJsonPath('product.shop.name', 'Shop A')
            ->assertJsonMissingPath('product.shop.city')
            ->assertJsonMissingPath('product.shop.region');
    }

    public function test_product_search_by_shop_name_and_shop_search_by_name(): void
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Shop A', 'slug' => 'shop-a', 'address' => 'Yangon', 'verified' => true, 'verification_status' => 'approved']);
        Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Widget', 'slug' => 'widget', 'price' => 100, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);

        // Exercises the orWhereHas('shop') branch (was orWhere city/region).
        $this->getJson('/api/products?search=Shop%20A')->assertOk()->assertJsonCount(1, 'data');
        // Exercises the Api ShopController q= search (was orWhere city).
        $this->getJson('/api/shops?q=Shop%20A')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/shops?q=Yangon')->assertOk()->assertJsonCount(1, 'data');
    }
}
