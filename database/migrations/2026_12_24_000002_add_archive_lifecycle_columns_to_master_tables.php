<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES_WITH_FULL_ARCHIVE = [
        'main_products',
        'product_categories',
        'brands',
        'units',
        'base_units',
        'variations',
        'customers',
        'suppliers',
        'expense_categories',
        'coupon_codes',
    ];

    private const TABLES_WITH_METADATA_ONLY = [
        'products',
        'warehouses',
        'payment_methods',
        'taxes',
        'users',
        'stores',
    ];

    public function up(): void
    {
        foreach (self::TABLES_WITH_FULL_ARCHIVE as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'is_active')) {
                    $table->boolean('is_active')->default(true)->index($tableName . '_is_active_idx');
                }
                if (! Schema::hasColumn($tableName, 'archived_at')) {
                    $table->timestamp('archived_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'archived_by')) {
                    $table->unsignedBigInteger('archived_by')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'archive_reason')) {
                    $table->string('archive_reason', 500)->nullable();
                }
            });
        }

        foreach (self::TABLES_WITH_METADATA_ONLY as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'archived_at')) {
                    $table->timestamp('archived_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'archived_by')) {
                    $table->unsignedBigInteger('archived_by')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'archive_reason')) {
                    $table->string('archive_reason', 500)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES_WITH_FULL_ARCHIVE as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $cols = array_values(array_filter([
                    'archive_reason',
                    'archived_by',
                    'archived_at',
                    'is_active',
                ], static fn (string $c): bool => Schema::hasColumn($tableName, $c)));

                if (Schema::hasColumn($tableName, 'is_active')) {
                    try {
                        $table->dropIndex($tableName . '_is_active_idx');
                    } catch (\Throwable) {
                    }
                }
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        foreach (self::TABLES_WITH_METADATA_ONLY as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $cols = array_values(array_filter([
                    'archive_reason',
                    'archived_by',
                    'archived_at',
                ], static fn (string $c): bool => Schema::hasColumn($tableName, $c)));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
