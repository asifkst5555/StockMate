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
        if (Schema::hasTable('customers')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE customers MODIFY email VARCHAR(255) NULL');
                DB::statement('ALTER TABLE customers MODIFY phone VARCHAR(255) NULL');
                DB::statement('ALTER TABLE customers MODIFY country VARCHAR(255) NULL');
                DB::statement('ALTER TABLE customers MODIFY city VARCHAR(255) NULL');
                DB::statement('ALTER TABLE customers MODIFY address TEXT NULL');
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('customers')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                // Update any nulls to empty string before reverting to NOT NULL
                DB::statement("UPDATE customers SET email = '' WHERE email IS NULL");
                DB::statement("UPDATE customers SET phone = '' WHERE phone IS NULL");
                DB::statement("UPDATE customers SET country = '' WHERE country IS NULL");
                DB::statement("UPDATE customers SET city = '' WHERE city IS NULL");
                DB::statement("UPDATE customers SET address = '' WHERE address IS NULL");

                DB::statement('ALTER TABLE customers MODIFY email VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE customers MODIFY phone VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE customers MODIFY country VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE customers MODIFY city VARCHAR(255) NOT NULL');
                DB::statement('ALTER TABLE customers MODIFY address TEXT NOT NULL');
            }
        }
    }
};
