<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('warehouses', 'pos_enabled')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->boolean('pos_enabled')->default(true)->after('is_default');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('warehouses', 'pos_enabled')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropColumn('pos_enabled');
            });
        }
    }
};
