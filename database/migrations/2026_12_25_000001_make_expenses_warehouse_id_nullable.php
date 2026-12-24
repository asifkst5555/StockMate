<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow store-level expenses without a warehouse association.
     * Existing historical expense records and warehouse relationships remain untouched.
     */
    public function up(): void
    {
        if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'warehouse_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('warehouse_id')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations only when no store-level (NULL warehouse_id) records exist.
     */
    public function down(): void
    {
        if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'warehouse_id')) {
            $nullCount = DB::table('expenses')->whereNull('warehouse_id')->count();
            if ($nullCount > 0) {
                throw new RuntimeException(
                    "Cannot revert expenses.warehouse_id to NOT NULL while {$nullCount} store-level expense record(s) have NULL warehouse_id."
                );
            }

            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('warehouse_id')->nullable(false)->change();
            });
        }
    }
};
