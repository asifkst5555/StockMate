<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_counts')) {
            Schema::table('cash_counts', function (Blueprint $table) {
                if (! Schema::hasColumn('cash_counts', 'currency_code')) {
                    $table->string('currency_code', 16)->nullable()->after('currency_id');
                }
                if (! Schema::hasColumn('cash_counts', 'currency_symbol')) {
                    $table->string('currency_symbol', 16)->nullable()->after('currency_code');
                }
            });
        }

        if (Schema::hasTable('cash_count_items')) {
            Schema::table('cash_count_items', function (Blueprint $table) {
                if (! Schema::hasColumn('cash_count_items', 'label')) {
                    $table->string('label', 64)->nullable()->after('denomination_type');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_count_items') && Schema::hasColumn('cash_count_items', 'label')) {
            Schema::table('cash_count_items', function (Blueprint $table) {
                $table->dropColumn('label');
            });
        }

        if (Schema::hasTable('cash_counts')) {
            Schema::table('cash_counts', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('cash_counts', 'currency_code')) {
                    $cols[] = 'currency_code';
                }
                if (Schema::hasColumn('cash_counts', 'currency_symbol')) {
                    $cols[] = 'currency_symbol';
                }
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
