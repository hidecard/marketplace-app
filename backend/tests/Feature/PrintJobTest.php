<?php

namespace Tests\Feature;

use App\Models\PosSale;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrintJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /** @return array{0: User, 1: Shop, 2: PosSale} */
    private function sellerSale(): array
    {
        $seller = User::factory()->create(['role' => User::ROLE_SELLER]);
        $shop = Shop::create(['owner_id' => $seller->id, 'name' => 'Print Shop', 'slug' => 'print-shop-'.$seller->id, 'verified' => true, 'verification_status' => 'approved']);
        $sale = PosSale::create([
            'shop_id' => $shop->id,
            'seller_id' => $seller->id,
            'subtotal' => 2000,
            'discount' => 0,
            'tax' => 0,
            'total' => 2000,
            'cost_of_goods_sold' => 1200,
            'gross_profit' => 800,
            'payment_method' => 'cash',
            'items' => [['product_id' => 1, 'name' => 'Item', 'quantity' => 2, 'unit_price' => 1000, 'line_total' => 2000]],
            'idempotency_key' => 'print-sale-'.uniqid(),
        ]);

        return [$seller, $shop, $sale];
    }

    public function test_api_print_job_is_created_once_per_sale_and_replays(): void
    {
        [$seller, $shop, $sale] = $this->sellerSale();
        Sanctum::actingAs($seller);

        $this->postJson('/api/business/print-jobs', ['pos_sale_id' => $sale->id, 'reason' => 'Printer offline'])
            ->assertCreated()
            ->assertJsonPath('print_job.status', 'pending')
            ->assertJsonPath('replayed', false);
        $this->assertDatabaseCount('print_jobs', 1);

        // A second queue for the same sale replays the same row.
        $this->postJson('/api/business/print-jobs', ['pos_sale_id' => $sale->id, 'reason' => 'Printer offline'])
            ->assertOk()
            ->assertJsonPath('replayed', true);
        $this->assertDatabaseCount('print_jobs', 1);
    }

    public function test_api_print_job_lifecycle_retry_printed_and_discarded(): void
    {
        [$seller, $shop, $sale] = $this->sellerSale();
        Sanctum::actingAs($seller);
        $job = PrintJob::create([
            'shop_id' => $shop->id, 'seller_id' => $seller->id, 'pos_sale_id' => $sale->id,
            'type' => 'pos_receipt', 'status' => 'pending',
            'payload' => ['id' => $sale->id, 'total' => 2000], 'reason' => 'Printer offline',
        ]);

        $this->postJson("/api/business/print-jobs/{$job->id}/retry")
            ->assertOk()
            ->assertJsonPath('print_job.status', 'pending')
            ->assertJsonPath('print_job.attempts', 1);

        $this->postJson("/api/business/print-jobs/{$job->id}/printed")
            ->assertOk()
            ->assertJsonPath('print_job.status', 'printed');
        $this->assertNotNull($job->fresh()->printed_at);

        // Discard is tested on the same row (one record per sale): a
        // re-queued job can be discarded instead of printed.
        $job->update(['status' => 'pending', 'printed_at' => null]);
        $this->postJson("/api/business/print-jobs/{$job->id}/discard")
            ->assertOk()
            ->assertJsonPath('print_job.status', 'discarded');
    }

    public function test_api_print_jobs_are_seller_scoped(): void
    {
        [$seller, $shop, $sale] = $this->sellerSale();

        // An unverified seller without a shop cannot reach the business
        // group at all (verified.seller.or.admin middleware).
        $other = User::factory()->create(['role' => User::ROLE_SELLER]);
        Sanctum::actingAs($other);
        $this->postJson('/api/business/print-jobs', ['pos_sale_id' => $sale->id])->assertForbidden();
        $this->getJson('/api/business/print-jobs')->assertForbidden();

        // A second verified seller sees only their own jobs and cannot
        // queue a print for another seller's sale.
        [$seller2, $shop2, $sale2] = $this->sellerSale();
        Sanctum::actingAs($seller2);
        $this->postJson('/api/business/print-jobs', ['pos_sale_id' => $sale->id])->assertForbidden();
        $this->getJson('/api/business/print-jobs')->assertOk()->assertJsonPath('data', []);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/business/print-jobs', ['pos_sale_id' => $sale->id])->assertCreated();
        $this->getJson('/api/business/print-jobs')->assertOk()->assertJsonPath('data.0.pos_sale_id', $sale->id);
    }

    public function test_web_pos_page_lists_pending_server_print_jobs_and_queues_via_web(): void
    {
        [$seller, $shop, $sale] = $this->sellerSale();
        PrintJob::create([
            'shop_id' => $shop->id, 'seller_id' => $seller->id, 'pos_sale_id' => $sale->id,
            'type' => 'pos_receipt', 'status' => 'pending',
            'payload' => ['id' => $sale->id, 'total' => 2000], 'reason' => 'Printer offline',
        ]);

        $this->actingAs($seller)->get('/seller/pos')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Seller/POS')->has('pendingPrintJobs', 1));

        // Queuing the same sale from the web form replays the server row.
        $this->actingAs($seller)->post('/seller/print-jobs', ['pos_sale_id' => $sale->id, 'reason' => 'Still offline'])
            ->assertRedirect();
        $this->assertDatabaseCount('print_jobs', 1);

        $job = PrintJob::firstOrFail();
        $this->actingAs($seller)->post("/seller/print-jobs/{$job->id}/printed")->assertRedirect();
        $this->assertSame('printed', $job->fresh()->status);
    }
}
