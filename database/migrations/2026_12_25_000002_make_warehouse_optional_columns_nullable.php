<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow warehouse contact/location fields (phone, country, city) to be optional/hidden
     * per store Dynamic Form Settings without affecting existing warehouse records.
     */
    public function up(): void
    {
        if (Schema::hasTable('warehouses')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE warehouses MODIFY phone VARCHAR(255) NULL');
                DB::statement('ALTER TABLE warehouses MODIFY country VARCHAR(255) NULL');
                DB::statement('ALTER TABLE warehouses MODIFY city VARCHAR(255) NULL');
            }
        }
    }

    /**
     * Reverse the migrations safely without failing on null values.
     */
    public function down(): void
    {
        if (Schema::hasTable('warehouses')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("UPDATE warehouses SET phone = '' WHERE phone IS NULL");
                DB::statement("UPDATE warehouses SET country = '' WHERE country IS NULL");
                DB::statement("UPDATE warehouses SET city = '' WHERE city IS NULL");

                DB::statement('ALTER TABLE warehouses MODIFY phone VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE warehouses MODIFY country VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE warehouses MODIFY city VARCHAR(255) NOT NULL');
            }
        }
    }
};
