<?php

namespace Tests\Feature;

use App\Models\Banner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebHomeBannersTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_receives_active_admin_banners(): void
    {
        Banner::create([
            'title' => 'Big Sale This Week',
            'image_url' => 'https://example.com/sale.jpg',
            'target_url' => '/products',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Banner::create([
            'title' => 'Hidden Banner',
            'image_url' => 'https://example.com/hidden.jpg',
            'target_url' => null,
            'is_active' => false,
            'sort_order' => 2,
        ]);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('banners', 1)
            ->where('banners.0.title', 'Big Sale This Week')
            ->where('banners.0.target_url', '/products'));
    }

    public function test_home_has_no_banners_when_none_are_active(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('banners', 0));
    }
}
