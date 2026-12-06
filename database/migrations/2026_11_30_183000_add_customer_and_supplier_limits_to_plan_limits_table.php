<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plan_limits', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_limits', 'max_customers')) {
                $table->integer('max_customers')->default(-1)->after('max_products');
            }
            if (!Schema::hasColumn('plan_limits', 'max_suppliers')) {
                $table->integer('max_suppliers')->default(-1)->after('max_customers');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plan_limits', function (Blueprint $table) {
            if (Schema::hasColumn('plan_limits', 'max_suppliers')) {
                $table->dropColumn('max_suppliers');
            }
            if (Schema::hasColumn('plan_limits', 'max_customers')) {
                $table->dropColumn('max_customers');
            }
        });
    }
};
