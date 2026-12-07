<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            if (! Schema::hasColumn('reports', 'reporter_id')) {
                $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('reports', 'review_id')) {
                $table->foreignId('review_id')->nullable()->constrained('reviews')->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'product_id')) {
                $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('reports', 'shop_id')) {
                $table->foreignId('shop_id')->nullable()->constrained('shops')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('reports', 'reported_user_id')) {
                $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'order_id')) {
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'reason')) {
                $table->string('reason', 120);
            }
            if (! Schema::hasColumn('reports', 'description')) {
                $table->text('description')->nullable();
            }
            if (! Schema::hasColumn('reports', 'status')) {
                $table->enum('status', ['pending', 'resolved', 'dismissed'])->default('pending')->index();
            }
            if (! Schema::hasColumn('reports', 'reviewed_by')) {
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'resolution_note')) {
                $table->text('resolution_note')->nullable();
            }
            if (! Schema::hasColumn('reports', 'created_at')) {
                $table->timestamps();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropForeign(['reporter_id']);
            $table->dropForeign(['review_id']);
            $table->dropForeign(['product_id']);
            $table->dropForeign(['shop_id']);
            $table->dropForeign(['reported_user_id']);
            $table->dropForeign(['order_id']);
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn(['reporter_id', 'review_id', 'product_id', 'shop_id', 'reported_user_id', 'order_id', 'reason', 'description', 'status', 'reviewed_by', 'resolution_note', 'created_at', 'updated_at']);
        });
    }
};
