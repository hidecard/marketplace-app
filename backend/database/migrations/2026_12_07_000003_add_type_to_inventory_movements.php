<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->enum('type', ['sale', 'purchase', 'adjustment', 'correction', 'return'])->default('adjustment')->after('quantity_delta')->index();
        });

        // Backfill existing rows from reason heuristics, falling back to the
        // sign of quantity_delta: stock-in reads as a purchase, anything else
        // as a plain adjustment.
        $this->backfill("lower(reason) like '%return%'", 'return');
        $this->backfill("lower(reason) like '%sale%' or lower(reason) like '%pos%'", 'sale');
        $this->backfill("lower(reason) like '%purchase%' or lower(reason) like '%restock%' or lower(reason) like '%supplier%'", 'purchase');
        $this->backfill("lower(reason) like '%correct%' or lower(reason) like '%damage%' or lower(reason) like '%audit%' or lower(reason) like '%write-off%' or lower(reason) like '%shrinkage%'", 'correction');
        DB::table('inventory_movements')->where('type', 'adjustment')->where('quantity_delta', '>', 0)->update(['type' => 'purchase']);
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }

    private function backfill(string $condition, string $type): void
    {
        DB::table('inventory_movements')->where('type', 'adjustment')->whereRaw($condition)->update(['type' => $type]);
    }
};
