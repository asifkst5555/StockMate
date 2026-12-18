<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['hold_items', 'sale_items', 'quotation_items'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'tax_type')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->integer('tax_type')->nullable()->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'tax_type')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->integer('tax_type')->nullable(false)->change();
                });
            }
        }
    }
};
