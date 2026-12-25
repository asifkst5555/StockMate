<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CASH_METHOD_NAMES = [
        'cash',
        'efectivo',
        'contant',
        'bargeld',
        'gotówka',
        'gotowka',
        'наличные',
    ];

    /**
     * Phase A: Additive columns on payment_methods, sales_payments, sales_return, and pos_register.
     */
    public function up(): void
    {
        if (Schema::hasTable('payment_methods')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                if (! Schema::hasColumn('payment_methods', 'drawer_impact_type')) {
                    $table->string('drawer_impact_type', 16)->default('non_cash')->after('status');
                }
                if (! Schema::hasColumn('payment_methods', 'is_system_default')) {
                    $table->boolean('is_system_default')->default(false)->after('drawer_impact_type');
                }
            });

            DB::table('payment_methods')->select(['id', 'name'])->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $normalized = mb_strtolower(trim((string) $row->name));
                    $impact = in_array($normalized, self::CASH_METHOD_NAMES, true) ? 'cash' : 'non_cash';
                    $isDefault = in_array($normalized, ['cash', 'cheque', 'bank transfer', 'other'], true);

                    DB::table('payment_methods')
                        ->where('id', $row->id)
                        ->update([
                            'drawer_impact_type' => $impact,
                            'is_system_default' => $isDefault,
                        ]);
                }
            });
        }

        if (Schema::hasTable('sales_payments')) {
            Schema::table('sales_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('sales_payments', 'tendered_amount')) {
                    $table->decimal('tendered_amount', 15, 2)->nullable()->after('received_amount');
                }
                if (! Schema::hasColumn('sales_payments', 'change_amount')) {
                    $table->decimal('change_amount', 15, 2)->default(0)->after('tendered_amount');
                }
                if (! Schema::hasColumn('sales_payments', 'shift_id')) {
                    $table->unsignedBigInteger('shift_id')->nullable()->after('change_amount');
                    $table->index(['shift_id', 'payment_type'], 'sp_shift_type_idx');
                    if (Schema::hasTable('pos_register_shifts')) {
                        $table->foreign('shift_id')
                            ->references('id')->on('pos_register_shifts')
                            ->onUpdate('cascade')
                            ->onDelete('set null');
                    }
                }
            });
        }

        if (Schema::hasTable('sales_return')) {
            Schema::table('sales_return', function (Blueprint $table) {
                if (! Schema::hasColumn('sales_return', 'shift_id')) {
                    $table->unsignedBigInteger('shift_id')->nullable()->after('sale_id');
                    $table->index(['shift_id'], 'sr_shift_idx');
                    if (Schema::hasTable('pos_register_shifts')) {
                        $table->foreign('shift_id')
                            ->references('id')->on('pos_register_shifts')
                            ->onUpdate('cascade')
                            ->onDelete('set null');
                    }
                }
                if (! Schema::hasColumn('sales_return', 'refund_payment_method_id')) {
                    $table->unsignedBigInteger('refund_payment_method_id')->nullable()->after('payment_type');
                    if (Schema::hasTable('payment_methods')) {
                        $table->foreign('refund_payment_method_id')
                            ->references('id')->on('payment_methods')
                            ->onUpdate('cascade')
                            ->onDelete('set null');
                    }
                }
            });

            DB::table('sales_return')
                ->whereNull('refund_payment_method_id')
                ->whereNotNull('payment_type')
                ->update(['refund_payment_method_id' => DB::raw('payment_type')]);
        }

        if (Schema::hasTable('pos_register')) {
            Schema::table('pos_register', function (Blueprint $table) {
                if (! Schema::hasColumn('pos_register', 'shift_id')) {
                    $table->unsignedBigInteger('shift_id')->nullable()->after('user_id');
                }
                if (! Schema::hasColumn('pos_register', 'terminal_id')) {
                    $table->unsignedBigInteger('terminal_id')->nullable()->after('shift_id');
                }
                if (! Schema::hasColumn('pos_register', 'cash_sales')) {
                    $table->decimal('cash_sales', 15, 2)->nullable()->after('cash_in_hand_while_closing');
                }
                if (! Schema::hasColumn('pos_register', 'refunded_cash')) {
                    $table->decimal('refunded_cash', 15, 2)->nullable()->after('cash_sales');
                }
                if (! Schema::hasColumn('pos_register', 'cash_in')) {
                    $table->decimal('cash_in', 15, 2)->nullable()->after('refunded_cash');
                }
                if (! Schema::hasColumn('pos_register', 'cash_out')) {
                    $table->decimal('cash_out', 15, 2)->nullable()->after('cash_in');
                }
                if (! Schema::hasColumn('pos_register', 'expected_closing_cash')) {
                    $table->decimal('expected_closing_cash', 15, 2)->nullable()->after('cash_out');
                }
                if (! Schema::hasColumn('pos_register', 'cash_variance')) {
                    $table->decimal('cash_variance', 15, 2)->nullable()->after('expected_closing_cash');
                }
                if (! Schema::hasColumn('pos_register', 'active_user_lock')) {
                    $table->string('active_user_lock', 128)->nullable()->unique('pr_active_user_lock_unique')->after('tenant_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pos_register')) {
            Schema::table('pos_register', function (Blueprint $table) {
                foreach ([
                    'active_user_lock',
                    'cash_variance',
                    'expected_closing_cash',
                    'cash_out',
                    'cash_in',
                    'refunded_cash',
                    'cash_sales',
                    'terminal_id',
                    'shift_id',
                ] as $col) {
                    if (Schema::hasColumn('pos_register', $col)) {
                        if ($col === 'active_user_lock') {
                            $table->dropUnique('pr_active_user_lock_unique');
                        }
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('sales_return')) {
            Schema::table('sales_return', function (Blueprint $table) {
                if (Schema::hasColumn('sales_return', 'refund_payment_method_id')) {
                    $table->dropForeign(['refund_payment_method_id']);
                    $table->dropColumn('refund_payment_method_id');
                }
                if (Schema::hasColumn('sales_return', 'shift_id')) {
                    $table->dropForeign(['shift_id']);
                    $table->dropIndex('sr_shift_idx');
                    $table->dropColumn('shift_id');
                }
            });
        }

        if (Schema::hasTable('sales_payments')) {
            Schema::table('sales_payments', function (Blueprint $table) {
                if (Schema::hasColumn('sales_payments', 'shift_id')) {
                    $table->dropForeign(['shift_id']);
                    $table->dropIndex('sp_shift_type_idx');
                    $table->dropColumn('shift_id');
                }
                if (Schema::hasColumn('sales_payments', 'change_amount')) {
                    $table->dropColumn('change_amount');
                }
                if (Schema::hasColumn('sales_payments', 'tendered_amount')) {
                    $table->dropColumn('tendered_amount');
                }
            });
        }

        if (Schema::hasTable('payment_methods')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                foreach (['is_system_default', 'drawer_impact_type'] as $col) {
                    if (Schema::hasColumn('payment_methods', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
