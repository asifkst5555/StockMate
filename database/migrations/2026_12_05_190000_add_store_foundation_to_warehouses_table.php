<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (! Schema::hasColumn('warehouses', 'store_id')) {
                $table->unsignedBigInteger('store_id')->nullable()->after('tenant_id');
            }
            if (! Schema::hasColumn('warehouses', 'code')) {
                $table->string('code', 50)->nullable()->after('name');
            }
            if (! Schema::hasColumn('warehouses', 'address')) {
                $table->string('address', 500)->nullable()->after('city');
            }
            if (! Schema::hasColumn('warehouses', 'warehouse_type')) {
                $table->string('warehouse_type', 30)->default('branch')->after('address');
            }
            if (! Schema::hasColumn('warehouses', 'status')) {
                $table->boolean('status')->default(true)->after('warehouse_type');
            }
        });

        // Deterministic pre-backfill verification (only when stores table exists)
        if (Schema::hasTable('stores')) {
            $nullTenantCount = DB::table('warehouses')->whereNull('tenant_id')->count();
            if ($nullTenantCount > 0) {
                throw new RuntimeException("Aborting warehouse backfill: {$nullTenantCount} warehouse(s) have NULL tenant_id.");
            }

            $orphanCount = DB::table('warehouses as w')
                ->leftJoin('stores as s', 's.tenant_id', '=', 'w.tenant_id')
                ->whereNull('s.id')
                ->count();
            if ($orphanCount > 0) {
                throw new RuntimeException("Aborting warehouse backfill: {$orphanCount} warehouse(s) have no matching store for tenant_id.");
            }

            $ambiguousTenants = DB::table('stores')
                ->select('tenant_id')
                ->whereNotNull('tenant_id')
                ->groupBy('tenant_id')
                ->havingRaw('COUNT(*) > 1')
                ->count();
            if ($ambiguousTenants > 0) {
                throw new RuntimeException("Aborting warehouse backfill: {$ambiguousTenants} tenant_id(s) map to multiple stores.");
            }

            // Deterministic 1:1 tenant_id -> store_id backfill (works across MySQL and SQLite)
            $warehouses = DB::table('warehouses')->whereNull('store_id')->get(['id', 'tenant_id']);
            if ($warehouses->isNotEmpty()) {
                $storeMap = DB::table('stores')
                    ->whereNotNull('tenant_id')
                    ->pluck('id', 'tenant_id');

                foreach ($warehouses as $warehouse) {
                    $resolvedStoreId = $storeMap[$warehouse->tenant_id] ?? null;
                    if (! $resolvedStoreId) {
                        throw new RuntimeException("Aborting warehouse backfill: warehouse {$warehouse->id} has unmapped tenant_id {$warehouse->tenant_id}.");
                    }
                    DB::table('warehouses')
                        ->where('id', $warehouse->id)
                        ->update(['store_id' => $resolvedStoreId]);
                }
            }
        }

        Schema::table('warehouses', function (Blueprint $table) {
            if (Schema::hasTable('stores')) {
                $table->foreign('store_id', 'warehouses_store_id_foreign')
                    ->references('id')->on('stores')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');
            }
            $table->index(['tenant_id', 'store_id'], 'idx_warehouses_tenant_store');
            $table->index(['store_id', 'status'], 'idx_warehouses_store_status');
            $table->unique(['tenant_id', 'code'], 'uniq_warehouses_tenant_code');
        });
    }

    /**
     * Reverse the migrations.
     * Drops only the additive Phase 1 columns/constraints; preserves all warehouse records and stock.
     */
    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                try {
                    $table->dropForeign('warehouses_store_id_foreign');
                } catch (Throwable $e) {
                }
            }
            try {
                $table->dropIndex('idx_warehouses_tenant_store');
            } catch (Throwable $e) {
            }
            try {
                $table->dropIndex('idx_warehouses_store_status');
            } catch (Throwable $e) {
            }
            try {
                $table->dropUnique('uniq_warehouses_tenant_code');
            } catch (Throwable $e) {
            }

            $cols = array_values(array_filter([
                Schema::hasColumn('warehouses', 'store_id') ? 'store_id' : null,
                Schema::hasColumn('warehouses', 'code') ? 'code' : null,
                Schema::hasColumn('warehouses', 'address') ? 'address' : null,
                Schema::hasColumn('warehouses', 'warehouse_type') ? 'warehouse_type' : null,
                Schema::hasColumn('warehouses', 'status') ? 'status' : null,
            ]));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
