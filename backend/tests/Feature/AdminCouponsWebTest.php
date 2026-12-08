<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\DeliveryFee;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminCouponsWebTest extends TestCase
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

    public function test_admin_can_create_update_and_deactivate_coupons_from_web(): void
    {
        $admin = $this->admin();

        $this->inertiaGet($admin, '/admin/coupons')
            ->assertOk()
            ->assertJsonPath('component', 'Admin/Coupons');

        $this->actingAs($admin)->post('/admin/coupons', [
            'code' => 'WELCOME10',
            'name' => 'Welcome discount',
            'type' => 'percentage',
            'value' => 10,
            'min_order_amount' => 5000,
            'max_discount_amount' => 2000,
            'usage_limit' => 100,
            'per_user_limit' => 1,
            'is_active' => true,
        ])->assertRedirect();
        $coupon = Coupon::where('code', 'WELCOME10')->firstOrFail();
        $this->assertTrue($coupon->is_active);
        $this->assertSame('10.00', (string) $coupon->value);

        $this->actingAs($admin)->put("/admin/coupons/{$coupon->id}", [
            'name' => 'Welcome discount v2',
            'value' => 15,
        ])->assertRedirect();
        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'name' => 'Welcome discount v2', 'value' => 15]);

        $this->actingAs($admin)->put("/admin/coupons/{$coupon->id}", ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'is_active' => 0]);

        $this->actingAs($admin)->delete("/admin/coupons/{$coupon->id}")->assertRedirect();
        $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
    }

    public function test_admin_coupon_create_rejects_invalid_payload(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/coupons', [
            'code' => 'BAD',
            'name' => 'Bad coupon',
            'type' => 'percentage',
            'value' => -5,
        ])->assertSessionHasErrors('value');
        $this->assertDatabaseCount('coupons', 0);
    }

    public function test_regular_user_cannot_reach_admin_coupon_pages(): void
    {
        $regular = User::factory()->create(['role' => User::ROLE_USER]);
        $coupon = Coupon::create(['code' => 'KEEP10', 'name' => 'Keep', 'type' => 'fixed', 'value' => 1000, 'is_active' => true]);

        $this->actingAs($regular)->get('/admin/coupons')->assertRedirect('/dashboard');
        $this->actingAs($regular)->post('/admin/coupons', [
            'code' => 'NOPE', 'name' => 'Nope', 'type' => 'fixed', 'value' => 100,
        ])->assertRedirect('/dashboard');
        $this->actingAs($regular)->put("/admin/coupons/{$coupon->id}", ['is_active' => false])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'is_active' => 1]);
    }
}
