<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Report;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbuseReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_user_can_report_a_product(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();

        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'spam',
            'details' => 'This listing looks fake.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $buyer->id,
            'product_id' => $product->id,
            'reported_user_id' => $seller->id,
            'reason' => 'spam',
            'description' => 'This listing looks fake.',
            'status' => 'pending',
        ]);
    }

    public function test_user_can_report_a_shop_and_an_order_they_are_part_of(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();
        $order = $this->makeOrder($buyer, $seller, $product);

        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'shop',
            'reportable_id' => $product->shop_id,
            'reason' => 'fraud',
        ])->assertRedirect();
        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'order',
            'reportable_id' => $order->id,
            'reason' => 'fraud',
            'details' => 'Seller never shipped.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reports', ['reporter_id' => $buyer->id, 'shop_id' => $product->shop_id, 'reason' => 'fraud', 'status' => 'pending']);
        $this->assertDatabaseHas('reports', ['reporter_id' => $buyer->id, 'order_id' => $order->id, 'reported_user_id' => $seller->id, 'status' => 'pending']);
    }

    public function test_user_can_open_the_report_page_for_a_product(): void
    {
        [$buyer, , $product] = $this->makeProduct();

        $this->actingAs($buyer)->get('/report/product/'.$product->id)
            ->assertOk()
            ->assertSee($product->title);
    }

    public function test_seller_cannot_report_their_own_product_or_shop(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();

        $this->actingAs($seller)->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'spam',
        ])->assertStatus(422);
        $this->actingAs($seller)->post('/reports', [
            'reportable_type' => 'shop',
            'reportable_id' => $product->shop_id,
            'reason' => 'spam',
        ])->assertStatus(422);
        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'user',
            'reportable_id' => $buyer->id,
            'reason' => 'spam',
        ])->assertStatus(422);

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_stranger_cannot_report_an_order_they_are_not_part_of(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();
        $order = $this->makeOrder($buyer, $seller, $product);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post('/reports', [
            'reportable_type' => 'order',
            'reportable_id' => $order->id,
            'reason' => 'fraud',
        ])->assertForbidden();

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_report_with_unknown_target_or_bad_reason_is_rejected(): void
    {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => 999999,
            'reason' => 'spam',
        ])->assertNotFound();

        [$buyer, , $product] = $this->makeProduct();
        $this->actingAs($buyer)->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'not-a-real-reason',
        ])->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_guest_cannot_submit_a_report(): void
    {
        [, , $product] = $this->makeProduct();

        $this->post('/reports', [
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'spam',
        ])->assertRedirect('/login');
    }

    public function test_non_admin_cannot_see_the_admin_reports_queue(): void
    {
        [$buyer] = $this->makeProduct();

        $this->actingAs($buyer)->get('/admin/reports')->assertRedirect('/dashboard');
    }

    public function test_admin_can_view_the_queue_and_filter_by_status(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();
        Report::create(['reporter_id' => $buyer->id, 'product_id' => $product->id, 'reported_user_id' => $seller->id, 'reason' => 'spam', 'status' => 'pending']);
        Report::create(['reporter_id' => $buyer->id, 'product_id' => $product->id, 'reported_user_id' => $seller->id, 'reason' => 'fraud', 'status' => 'resolved', 'reviewed_by' => $seller->id]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('spam')->assertSee('fraud');
        $this->actingAs($admin)->get('/admin/reports?status=resolved')->assertOk()->assertSee('fraud')->assertDontSee('spam');
    }

    public function test_admin_can_resolve_and_dismiss_reports_with_a_note(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();
        $report = Report::create(['reporter_id' => $buyer->id, 'product_id' => $product->id, 'reported_user_id' => $seller->id, 'reason' => 'counterfeit', 'status' => 'pending']);
        $other = Report::create(['reporter_id' => $buyer->id, 'product_id' => $product->id, 'reported_user_id' => $seller->id, 'reason' => 'spam', 'status' => 'pending']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post("/admin/reports/{$report->id}/review", ['decision' => 'resolved', 'note' => 'Listing removed.'])
            ->assertRedirect();
        $this->actingAs($admin)->post("/admin/reports/{$other->id}/review", ['decision' => 'dismissed'])
            ->assertRedirect();

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'resolved', 'resolution_note' => 'Listing removed.', 'reviewed_by' => $admin->id]);
        $this->assertDatabaseHas('reports', ['id' => $other->id, 'status' => 'dismissed', 'reviewed_by' => $admin->id]);
    }

    public function test_non_admin_cannot_review_a_report_and_reviewed_reports_cannot_be_reviewed_again(): void
    {
        [$buyer, $seller, $product] = $this->makeProduct();
        $report = Report::create(['reporter_id' => $buyer->id, 'product_id' => $product->id, 'reported_user_id' => $seller->id, 'reason' => 'spam', 'status' => 'pending']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($seller)->post("/admin/reports/{$report->id}/review", ['decision' => 'resolved'])
            ->assertRedirect('/dashboard');

        $this->actingAs($admin)->post("/admin/reports/{$report->id}/review", ['decision' => 'resolved'])
            ->assertRedirect();
        $this->actingAs($admin)->post("/admin/reports/{$report->id}/review", ['decision' => 'dismissed'])
            ->assertStatus(422);

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'resolved']);
    }

    /** @return array{User, User, Product} */
    private function makeProduct(): array
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Abuse Report Shop', 'slug' => 'abuse-report-shop-'.$seller->id, 'verification_status' => 'approved', 'verified' => true]);
        $product = Product::create(['seller_id' => $seller->id, 'shop_id' => $shop->id, 'name' => 'Abuse Test Product', 'title' => 'Abuse Test Product', 'slug' => 'abuse-test-product-'.$seller->id.'-'.uniqid(), 'description' => 'Test', 'price' => 100, 'cost_price' => 50, 'stock' => 5, 'condition' => 'new', 'status' => 'active']);

        return [$buyer, $seller, $product];
    }

    private function makeOrder(User $buyer, User $seller, Product $product): Order
    {
        $order = Order::create(['order_number' => 'ORD-ABUSE-'.strtoupper(uniqid()), 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'shop_id' => $product->shop_id, 'subtotal' => 100, 'delivery_fee' => 0, 'discount' => 0, 'total' => 100, 'payment_method' => 'cod', 'status' => 'pending', 'delivery_address' => ['name' => 'Test Buyer', 'phone' => '09999999999', 'address' => 'Test address'], 'idempotency_key' => 'abuse-test-'.uniqid()]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);

        return $order;
    }
}
