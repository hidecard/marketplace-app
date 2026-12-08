<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The 2026-09-26 compatibility migration created shop_followers as a
        // stub table with only an id column, so the public shop page
        // (ShopController::show followers count) and follow/unfollow 500 on a
        // fresh database. Add the columns the ShopFollower model expects.
        Schema::table('shop_followers', function (Blueprint $table) {
            if (! Schema::hasColumn('shop_followers', 'user_id')) {
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('shop_followers', 'shop_id')) {
                $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('shop_followers', 'created_at')) {
                $table->timestamps();
            }
        });
        if (! Schema::hasIndex('shop_followers', 'shop_followers_user_shop_unique')) {
            Schema::table('shop_followers', function (Blueprint $table) {
                $table->unique(['user_id', 'shop_id'], 'shop_followers_user_shop_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('shop_followers', function (Blueprint $table) {
            $table->dropUnique('shop_followers_user_shop_unique');
            $table->dropColumn(['user_id', 'shop_id', 'created_at', 'updated_at']);
        });
    }
};
