<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add verified performance indexes for multi-tenant POS queries.
     * Uses idempotent index detection so existing schemas are never broken.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('sadmin_settings', 'sadmin_settings_key_idx', ['key']);
        $this->addIndexIfMissing('settings', 'settings_tenant_key_idx', ['tenant_id', 'key']);
        $this->addIndexIfMissing('sales', 'sales_tenant_created_idx', ['tenant_id', 'created_at']);
        $this->addIndexIfMissing('sales', 'sales_tenant_date_idx', ['tenant_id', 'date']);
        $this->addIndexIfMissing('purchases', 'purchases_tenant_created_idx', ['tenant_id', 'created_at']);
        $this->addIndexIfMissing('purchases', 'purchases_tenant_date_idx', ['tenant_id', 'date']);
        $this->addIndexIfMissing('manage_stocks', 'manage_stocks_tenant_alert_idx', ['tenant_id', 'alert']);
        $this->addIndexIfMissing('products', 'products_tenant_name_idx', ['tenant_id', 'name']);
        $this->addIndexIfMissing('main_products', 'main_products_tenant_created_idx', ['tenant_id', 'created_at']);
    }

    public function down(): void
    {
        $this->dropIndexIfExists('sadmin_settings', 'sadmin_settings_key_idx');
        $this->dropIndexIfExists('settings', 'settings_tenant_key_idx');
        $this->dropIndexIfExists('sales', 'sales_tenant_created_idx');
        $this->dropIndexIfExists('sales', 'sales_tenant_date_idx');
        $this->dropIndexIfExists('purchases', 'purchases_tenant_created_idx');
        $this->dropIndexIfExists('purchases', 'purchases_tenant_date_idx');
        $this->dropIndexIfExists('manage_stocks', 'manage_stocks_tenant_alert_idx');
        $this->dropIndexIfExists('products', 'products_tenant_name_idx');
        $this->dropIndexIfExists('main_products', 'main_products_tenant_created_idx');
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (! Schema::hasTable($table)) {
            return true;
        }

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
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
