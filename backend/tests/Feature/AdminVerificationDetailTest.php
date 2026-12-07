<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVerificationDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_admin_can_view_verification_detail_with_evidence_gallery(): void
    {
        [$seller, $shop, $verification] = $this->pendingVerification();
        $admin = User::factory()->create(['name' => 'Detail Admin', 'role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get("/admin/verifications/{$verification->id}")
            ->assertOk()
            ->assertSee($shop->name)
            ->assertSee($seller->email)
            ->assertSee('license.jpg')
            ->assertSee('nrc_front.jpg')
            ->assertSee('Submitted by');
    }

    public function test_non_admin_is_redirected_from_verification_detail(): void
    {
        [$seller, , $verification] = $this->pendingVerification();

        // Web role middleware redirects unauthorized users to the dashboard
        // (API requests get a JSON 403 instead).
        $this->actingAs($seller)->get("/admin/verifications/{$verification->id}")
            ->assertRedirect('/dashboard');
    }

    public function test_guest_is_redirected_to_login_from_verification_detail(): void
    {
        [, , $verification] = $this->pendingVerification();

        $this->get("/admin/verifications/{$verification->id}")->assertRedirect('/login');
    }

    public function test_detail_shows_review_history_after_approval(): void
    {
        [, $shop, $verification] = $this->pendingVerification();
        $admin = User::factory()->create(['name' => 'Detail Admin', 'role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/verifications/{$verification->id}/review", ['decision' => 'approved', 'note' => 'Documents look good.'])
            ->assertRedirect();

        $this->actingAs($admin)->get("/admin/verifications/{$verification->id}")
            ->assertOk()
            ->assertSee($shop->name)
            ->assertSee('Approved by Detail Admin')
            ->assertSee('Documents look good.');
    }

    /** @return array{User, Shop, VerificationRequest} */
    private function pendingVerification(): array
    {
        $seller = User::factory()->create(['name' => 'Detail Seller', 'role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Detail Verification Shop', 'slug' => 'detail-verification-shop-'.$seller->id, 'phone' => '+9591', 'address' => 'Yangon', 'verified' => false, 'verification_status' => 'pending']);
        $verification = VerificationRequest::create(['shop_id' => $shop->id, 'submitted_by' => $seller->id, 'status' => 'pending', 'evidence' => ['https://example.com/license.jpg', 'https://example.com/nrc_front.jpg'], 'note' => 'Please review.']);

        return [$seller, $shop, $verification];
    }
}
