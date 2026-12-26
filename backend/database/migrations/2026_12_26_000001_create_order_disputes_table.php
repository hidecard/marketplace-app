<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app dispute / return cases (trust package, 2026-12-26 decision:
 * niche A + dispute in-app, COD-only, commission 0% at launch).
 * COD means no escrow and no platform-held funds: a resolved_refund
 * outcome records the agreed refund the seller pays the buyer back
 * directly; it never claims the platform holds money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            // damaged | wrong_item | not_as_described | missing_items | other
            $table->string('reason', 40);
            $table->text('description');
            // open | seller_responded | resolved_refund |
            // resolved_exchange | resolved_reject
            $table->string('status', 30)->default('open')->index();
            $table->text('seller_response')->nullable();
            $table->timestamp('seller_responded_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['buyer_id', 'status']);
            $table->index(['seller_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_disputes');
    }
};
