<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('pos_sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $table->string('type', 40)->default('pos_receipt');
            // One server-side record per sale: a failed print re-queues the
            // same row instead of creating duplicates.
            $table->unique(['pos_sale_id', 'type']);
            $table->string('status', 20)->default('pending')->index();
            $table->json('payload');
            $table->string('reason', 500)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
