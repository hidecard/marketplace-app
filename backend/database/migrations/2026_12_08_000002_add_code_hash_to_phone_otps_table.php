<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_otps', function (Blueprint $table) {
            if (! Schema::hasColumn('phone_otps', 'code_hash')) {
                $table->string('code_hash')->nullable()->after('code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('phone_otps', function (Blueprint $table) {
            if (Schema::hasColumn('phone_otps', 'code_hash')) {
                $table->dropColumn('code_hash');
            }
        });
    }
};
