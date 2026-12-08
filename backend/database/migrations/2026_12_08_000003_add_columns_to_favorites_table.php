<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The 2026-09-26 compatibility migration created favorites as a
        // stub table with only an id column, so favoriting a product 500s
        // on a fresh database (the Favorite model expects user_id and
        // product_id). Add the columns, mirroring the shop_followers
        // completion migration from 2026-12-07.
        Schema::table('favorites', function (Blueprint $table) {
            if (! Schema::hasColumn('favorites', 'user_id')) {
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('favorites', 'product_id')) {
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('favorites', 'created_at')) {
                $table->timestamps();
            }
        });
        if (! Schema::hasIndex('favorites', 'favorites_user_product_unique')) {
            Schema::table('favorites', function (Blueprint $table) {
                $table->unique(['user_id', 'product_id'], 'favorites_user_product_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->dropUnique('favorites_user_product_unique');
            $table->dropColumn(['user_id', 'product_id', 'created_at', 'updated_at']);
        });
    }
};
