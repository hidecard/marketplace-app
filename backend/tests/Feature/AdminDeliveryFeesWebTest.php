<?php

namespace Tests\Feature;

use App\Models\DeliveryFee;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminDeliveryFeesWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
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

    public function test_admin_can_create_update_and_deactivate_delivery_fees_from_web(): void
    {
        $admin = $this->admin();

        $this->inertiaGet($admin, '/admin/delivery-fees')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/DeliveryFees');

        $this->actingAs($admin)->post('/admin/delivery-fees', [
            'name' => 'Standard delivery',
            'amount' => 3000,
            'free_shipping_threshold' => 50000,
            'regions' => 'Yangon, Mandalay',
            'is_active' => true,
        ])->assertRedirect();
        $fee = DeliveryFee::where('name', 'Standard delivery')->firstOrFail();
        $this->assertTrue($fee->is_active);
        $this->assertSame(['Yangon', 'Mandalay'], $fee->regions);

        // A second active fee deactivates the first, matching the API rule.
        $this->actingAs($admin)->post('/admin/delivery-fees', [
            'name' => 'Express delivery',
            'amount' => 6000,
            'is_active' => true,
        ])->assertRedirect();
        $express = DeliveryFee::where('name', 'Express delivery')->firstOrFail();
        $this->assertTrue($express->is_active);
        $this->assertFalse($fee->fresh()->is_active);

        $this->actingAs($admin)->put("/admin/delivery-fees/{$express->id}", [
            'amount' => 6500,
        ])->assertRedirect();
        $this->assertDatabaseHas('delivery_fees', ['id' => $express->id, 'amount' => 6500]);

        $this->actingAs($admin)->put("/admin/delivery-fees/{$express->id}", ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('delivery_fees', ['id' => $express->id, 'is_active' => 0]);

        $this->actingAs($admin)->delete("/admin/delivery-fees/{$express->id}")->assertRedirect();
        $this->assertDatabaseMissing('delivery_fees', ['id' => $express->id]);
    }

    public function test_regular_user_cannot_reach_admin_delivery_fee_pages(): void
    {
        $regular = User::factory()->create(['role' => User::ROLE_USER]);
        $fee = DeliveryFee::create(['name' => 'Keep fee', 'amount' => 1000, 'is_active' => true]);

        $this->actingAs($regular)->get('/admin/delivery-fees')->assertRedirect('/dashboard');
        $this->actingAs($regular)->post('/admin/delivery-fees', [
            'name' => 'Nope', 'amount' => 100,
        ])->assertRedirect('/dashboard');
        $this->actingAs($regular)->put("/admin/delivery-fees/{$fee->id}", ['is_active' => false])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('delivery_fees', ['id' => $fee->id, 'is_active' => 1]);
    }
}
