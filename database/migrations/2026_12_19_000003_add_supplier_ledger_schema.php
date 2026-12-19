<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                if (! Schema::hasColumn('suppliers', 'opening_balance')) {
                    $table->decimal('opening_balance', 15, 2)->default(0)->after('is_default');
                }
                if (! Schema::hasColumn('suppliers', 'opening_balance_type')) {
                    $table->string('opening_balance_type', 16)->default('payable')->after('opening_balance');
                }
                if (! Schema::hasColumn('suppliers', 'opening_balance_date')) {
                    $table->date('opening_balance_date')->nullable()->after('opening_balance_type');
                }
                if (! Schema::hasColumn('suppliers', 'opening_balance_notes')) {
                    $table->text('opening_balance_notes')->nullable()->after('opening_balance_date');
                }
                if (! Schema::hasColumn('suppliers', 'opening_balance_updated_by')) {
                    $table->unsignedBigInteger('opening_balance_updated_by')->nullable()->after('opening_balance_notes');
                }
            });

            if (! $this->indexExists('suppliers', 'suppliers_tenant_id_id_unique')) {
                Schema::table('suppliers', function (Blueprint $table) {
                    $table->unique(['tenant_id', 'id'], 'suppliers_tenant_id_id_unique');
                });
            }
        }

        if (Schema::hasTable('purchases') && ! $this->indexExists('purchases', 'purchases_tenant_id_id_unique')) {
            Schema::table('purchases', function (Blueprint $table) {
                $table->unique(['tenant_id', 'id'], 'purchases_tenant_id_id_unique');
            });
        }

        if (Schema::hasTable('purchases_return') && ! $this->indexExists('purchases_return', 'purchases_return_tenant_id_id_unique')) {
            Schema::table('purchases_return', function (Blueprint $table) {
                $table->unique(['tenant_id', 'id'], 'purchases_return_tenant_id_id_unique');
            });
        }

        if (! Schema::hasTable('purchase_payments')) {
            Schema::create('purchase_payments', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('supplier_id');
                $table->unsignedBigInteger('purchase_return_id')->nullable();
                $table->string('entry_type', 32); // payment | refund | reversal
                $table->unsignedBigInteger('reverses_payment_id')->nullable();
                $table->string('status', 32)->default('posted'); // posted | reversed
                $table->date('payment_date');
                $table->unsignedBigInteger('payment_type')->nullable();
                $table->decimal('amount', 15, 2);
                $table->string('reference')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'reference'], 'pp_tenant_ref_unique');
                $table->unique(['reverses_payment_id'], 'pp_reverses_payment_unique');
                $table->index(['tenant_id', 'supplier_id', 'payment_date'], 'pp_tenant_sup_date_idx');
                $table->index(['tenant_id', 'supplier_id', 'entry_type', 'status'], 'pp_tenant_sup_type_status_idx');
                $table->index(['purchase_return_id', 'status'], 'pp_return_status_idx');

                $table->foreign(['tenant_id', 'supplier_id'], 'pp_tenant_sup_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('suppliers')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign(['tenant_id', 'purchase_return_id'], 'pp_tenant_pr_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('purchases_return')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign('reverses_payment_id', 'pp_reverses_fk')
                    ->references('id')
                    ->on('purchase_payments')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign('payment_type', 'pp_payment_method_fk')
                    ->references('id')
                    ->on('payment_methods')
                    ->nullOnDelete()
                    ->cascadeOnUpdate();
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE purchase_payments ADD CONSTRAINT pp_amount_positive CHECK (amount > 0)');
                DB::statement("ALTER TABLE purchase_payments ADD CONSTRAINT pp_entry_type_valid CHECK (entry_type IN ('payment', 'refund', 'reversal'))");
                DB::statement("ALTER TABLE purchase_payments ADD CONSTRAINT pp_status_valid CHECK (status IN ('posted', 'reversed'))");
            }
        }

        if (! Schema::hasTable('purchase_payment_allocations')) {
            Schema::create('purchase_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('supplier_id');
                $table->string('allocation_type', 32); // payment | opening_advance | return_credit | reversal
                $table->string('target_type', 32); // purchase | opening_payable
                $table->unsignedBigInteger('purchase_id')->nullable();
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->unsignedBigInteger('purchase_return_id')->nullable();
                $table->unsignedBigInteger('reverses_allocation_id')->nullable();
                $table->string('status', 32)->default('posted'); // posted | reversed
                $table->decimal('amount', 15, 2);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['reverses_allocation_id'], 'ppa_reverses_alloc_unique');
                $table->index(['tenant_id', 'supplier_id', 'status'], 'ppa_tenant_sup_status_idx');
                $table->index(['tenant_id', 'purchase_id', 'target_type', 'status'], 'ppa_tenant_po_target_status_idx');
                $table->index(['payment_id', 'status'], 'ppa_payment_status_idx');
                $table->index(['purchase_return_id', 'status'], 'ppa_return_status_idx');

                $table->foreign(['tenant_id', 'supplier_id'], 'ppa_tenant_sup_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('suppliers')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign(['tenant_id', 'purchase_id'], 'ppa_tenant_po_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('purchases')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign('payment_id', 'ppa_payment_fk')
                    ->references('id')
                    ->on('purchase_payments')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign(['tenant_id', 'purchase_return_id'], 'ppa_tenant_pr_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('purchases_return')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign('reverses_allocation_id', 'ppa_reverses_fk')
                    ->references('id')
                    ->on('purchase_payment_allocations')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE purchase_payment_allocations ADD CONSTRAINT ppa_amount_positive CHECK (amount > 0)');
                DB::statement("ALTER TABLE purchase_payment_allocations ADD CONSTRAINT ppa_allocation_type_valid CHECK (allocation_type IN ('payment', 'opening_advance', 'return_credit', 'reversal'))");
                DB::statement("ALTER TABLE purchase_payment_allocations ADD CONSTRAINT ppa_target_type_valid CHECK (target_type IN ('purchase', 'opening_payable'))");
                DB::statement("ALTER TABLE purchase_payment_allocations ADD CONSTRAINT ppa_status_valid CHECK (status IN ('posted', 'reversed'))");
            }
        }

        if (! Schema::hasTable('supplier_ledger_exclusions')) {
            Schema::create('supplier_ledger_exclusions', function (Blueprint $table) {
                $table->id();
                $table->string('record_table', 64); // purchases | purchases_return
                $table->unsignedBigInteger('record_id');
                $table->string('exclusion_group', 48);
                $table->string('reference_code')->nullable();
                $table->string('reason');
                $table->timestamps();

                $table->unique(['record_table', 'record_id'], 'sle_table_record_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_ledger_exclusions');
        Schema::dropIfExists('purchase_payment_allocations');
        Schema::dropIfExists('purchase_payments');

        if (Schema::hasTable('purchases_return') && $this->indexExists('purchases_return', 'purchases_return_tenant_id_id_unique')) {
            Schema::table('purchases_return', function (Blueprint $table) {
                $table->dropUnique('purchases_return_tenant_id_id_unique');
            });
        }

        if (Schema::hasTable('purchases') && $this->indexExists('purchases', 'purchases_tenant_id_id_unique')) {
            Schema::table('purchases', function (Blueprint $table) {
                $table->dropUnique('purchases_tenant_id_id_unique');
            });
        }

        if (Schema::hasTable('suppliers')) {
            if ($this->indexExists('suppliers', 'suppliers_tenant_id_id_unique')) {
                Schema::table('suppliers', function (Blueprint $table) {
                    $table->dropUnique('suppliers_tenant_id_id_unique');
                });
            }

            Schema::table('suppliers', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'opening_balance',
                    'opening_balance_type',
                    'opening_balance_date',
                    'opening_balance_notes',
                    'opening_balance_updated_by',
                ], static fn (string $c): bool => Schema::hasColumn('suppliers', $c)));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list(\"{$table}\")");
            foreach ($indexes as $idx) {
                if (($idx->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        $database = DB::getDatabaseName();
        return DB::table('information_schema.statistics')
            ->where('table_schema', $database)
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }
};
