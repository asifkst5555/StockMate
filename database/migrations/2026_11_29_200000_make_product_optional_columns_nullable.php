<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE products MODIFY brand_id BIGINT UNSIGNED NULL');
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('products')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                // Assign first available brand to any NULL brand_id before reverting to NOT NULL
                $firstBrandId = DB::table('brands')->value('id');
                if ($firstBrandId) {
                    DB::statement("UPDATE products SET brand_id = {$firstBrandId} WHERE brand_id IS NULL");
                }
                DB::statement('ALTER TABLE products MODIFY brand_id BIGINT UNSIGNED NOT NULL');
            }
        }
    }
};
