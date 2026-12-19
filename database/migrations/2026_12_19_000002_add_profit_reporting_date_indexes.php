<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add composite date indexes for dashboard & profitability queries.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('sales_return', 'sales_return_tenant_date_idx', ['tenant_id', 'date']);
        $this->addIndexIfMissing('purchases_return', 'purchases_return_tenant_date_idx', ['tenant_id', 'date']);
        $this->addIndexIfMissing('expenses', 'expenses_tenant_date_idx', ['tenant_id', 'date']);
        $this->addIndexIfMissing('sales_payments', 'sales_payments_sale_date_idx', ['sale_id', 'payment_date']);
    }

    public function down(): void
    {
        $this->dropIndexIfExists('sales_return', 'sales_return_tenant_date_idx');
        $this->dropIndexIfExists('purchases_return', 'purchases_return_tenant_date_idx');
        $this->dropIndexIfExists('expenses', 'expenses_tenant_date_idx');
        $this->dropIndexIfExists('sales_payments', 'sales_payments_sale_date_idx');
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (! Schema::hasTable($table)) {
            return true;
        }

        if (DB::getDriverName() === 'sqlite') {
            $rows = DB::select("PRAGMA index_list(\"{$table}\")");
            foreach ($rows as $row) {
                if (($row->name ?? '') === $indexName) {
                    return true;
                }
            }

            return false;
        }

        $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

        return ! empty($rows);
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($table) || $this->hasIndex($table, $indexName)) {
            return;
        }

        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return;
            }
        }

        Schema::table($table, function (Blueprint $tableBlueprint) use ($columns, $indexName) {
            $tableBlueprint->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! $this->hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $tableBlueprint) use ($indexName) {
            $tableBlueprint->dropIndex($indexName);
        });
    }
};
