<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TRANSACTION_TABLES = [
        'sales',
        'sales_return',
        'purchases',
        'purchases_return',
        'adjustments',
        'transfers',
        'expenses',
        'quotations',
        'sales_payments',
    ];

    public function up(): void
    {
        foreach (self::TRANSACTION_TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'lifecycle_state')) {
                    $table->string('lifecycle_state', 32)->default('posted')->index($tableName . '_lifecycle_state_idx');
                }
                if (! Schema::hasColumn($tableName, 'voided_at')) {
                    $table->timestamp('voided_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'reversed_at')) {
                    $table->timestamp('reversed_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'voided_by')) {
                    $table->unsignedBigInteger('voided_by')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'reversed_by')) {
                    $table->unsignedBigInteger('reversed_by')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'lifecycle_reason')) {
                    $table->string('lifecycle_reason', 500)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'reverses_id')) {
                    $table->unsignedBigInteger('reverses_id')->nullable();
                }
            });

            DB::table($tableName)
                ->whereNull('lifecycle_state')
                ->update(['lifecycle_state' => 'posted']);
        }

        if (Schema::hasTable('sales_payments')) {
            Schema::table('sales_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('sales_payments', 'entry_type')) {
                    $table->string('entry_type', 32)->default('payment')->index('sales_payments_entry_type_idx');
                }
                if (! Schema::hasColumn('sales_payments', 'reverses_payment_id')) {
                    $table->unsignedBigInteger('reverses_payment_id')->nullable()->index('sales_payments_reverses_id_idx');
                }
            });

            DB::table('sales_payments')
                ->whereNull('entry_type')
                ->update(['entry_type' => 'payment']);
        }

        if (Schema::hasTable('inventory_cost_layers')) {
            Schema::table('inventory_cost_layers', function (Blueprint $table) {
                if (! Schema::hasColumn('inventory_cost_layers', 'status')) {
                    $table->string('status', 32)->default('active')->index('icl_status_idx');
                }
                if (! Schema::hasColumn('inventory_cost_layers', 'reversed_at')) {
                    $table->timestamp('reversed_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inventory_cost_layers')) {
            Schema::table('inventory_cost_layers', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_cost_layers', 'status')) {
                    try {
                        $table->dropIndex('icl_status_idx');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('status');
                }
                if (Schema::hasColumn('inventory_cost_layers', 'reversed_at')) {
                    $table->dropColumn('reversed_at');
                }
            });
        }

        if (Schema::hasTable('sales_payments')) {
            Schema::table('sales_payments', function (Blueprint $table) {
                if (Schema::hasColumn('sales_payments', 'entry_type')) {
                    try {
                        $table->dropIndex('sales_payments_entry_type_idx');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('entry_type');
                }
                if (Schema::hasColumn('sales_payments', 'reverses_payment_id')) {
                    try {
                        $table->dropIndex('sales_payments_reverses_id_idx');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('reverses_payment_id');
                }
            });
        }

        foreach (self::TRANSACTION_TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'lifecycle_state')) {
                    try {
                        $table->dropIndex($tableName . '_lifecycle_state_idx');
                    } catch (\Throwable) {
                    }
                }
                $cols = array_values(array_filter([
                    'reverses_id',
                    'lifecycle_reason',
                    'reversed_by',
                    'voided_by',
                    'reversed_at',
                    'voided_at',
                    'lifecycle_state',
                ], static fn (string $c): bool => Schema::hasColumn($tableName, $c)));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
