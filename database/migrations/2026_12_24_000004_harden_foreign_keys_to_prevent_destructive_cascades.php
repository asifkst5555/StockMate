<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Harden dangerous legacy ON DELETE CASCADE foreign keys on historical,
 * customer, user, warehouse, product, and financial tables to ON DELETE RESTRICT.
 *
 * Valid pure-ephemeral / UI-preference cascades (e.g., hold_items, model_has_roles,
 * user_stores, store_pos_*_orders, import_job_errors) are intentionally preserved.
 *
 * MySQL-only; SQLite test schemas remain unaffected and use application-level
 * guards enforced identically across both drivers.
 */
return new class extends Migration
{
    private const HARDENED_FOREIGN_KEYS = [
        // Customer -> Historical Sales / Returns / Quotations / Holds
        ['sales', 'customer_id', 'customers', 'id'],
        ['sales_return', 'customer_id', 'customers', 'id'],
        ['quotations', 'customer_id', 'customers', 'id'],
        ['holds', 'customer_id', 'customers', 'id'],

        // User -> Historical Sales / POS Registers / Stores / Subscriptions / Transactions
        ['sales', 'user_id', 'users', 'id'],
        ['pos_register', 'user_id', 'users', 'id'],
        ['stores', 'user_id', 'users', 'id'],
        ['subscriptions', 'user_id', 'users', 'id'],
        ['subscriptions', 'plan_id', 'plans', 'id'],
        ['subscriptions', 'transaction_id', 'transactions', 'id'],
        ['transactions', 'user_id', 'users', 'id'],

        // Supplier -> Historical Purchases & Returns
        ['purchases', 'supplier_id', 'suppliers', 'id'],
        ['purchases_return', 'supplier_id', 'suppliers', 'id'],

        // Warehouse -> Historical Transactions & Stock Ledger
        ['sales', 'warehouse_id', 'warehouses', 'id'],
        ['purchases', 'warehouse_id', 'warehouses', 'id'],
        ['sales_return', 'warehouse_id', 'warehouses', 'id'],
        ['purchases_return', 'warehouse_id', 'warehouses', 'id'],
        ['adjustments', 'warehouse_id', 'warehouses', 'id'],
        ['transfers', 'from_warehouse_id', 'warehouses', 'id'],
        ['transfers', 'to_warehouse_id', 'warehouses', 'id'],
        ['expenses', 'warehouse_id', 'warehouses', 'id'],
        ['quotations', 'warehouse_id', 'warehouses', 'id'],
        ['stock_movements', 'warehouse_id', 'warehouses', 'id'],

        // Product -> Historical Transaction Items & Stock Ledger
        ['sale_items', 'product_id', 'products', 'id'],
        ['purchase_items', 'product_id', 'products', 'id'],
        ['sale_return_items', 'product_id', 'products', 'id'],
        ['purchases_return_items', 'product_id', 'products', 'id'],
        ['adjustment_items', 'product_id', 'products', 'id'],
        ['transfer_items', 'product_id', 'products', 'id'],
        ['quotation_items', 'product_id', 'products', 'id'],
        ['stock_movements', 'product_id', 'products', 'id'],

        // Category / Brand / ExpenseCategory -> Products / Expenses
        ['products', 'product_category_id', 'product_categories', 'id'],
        ['products', 'brand_id', 'brands', 'id'],
        ['expenses', 'expense_category_id', 'expense_categories', 'id'],

        // Parent Transaction -> Child Items / Payments / Returns
        ['sale_items', 'sale_id', 'sales', 'id'],
        ['sales_payments', 'sale_id', 'sales', 'id'],
        ['sales_return', 'sale_id', 'sales', 'id'],
        ['sale_return_items', 'sale_return_id', 'sales_return', 'id'],
        ['purchase_items', 'purchase_id', 'purchases', 'id'],
        ['purchases_return', 'purchase_id', 'purchases', 'id'],
        ['purchases_return_items', 'purchase_return_id', 'purchases_return', 'id'],
        ['adjustment_items', 'adjustment_id', 'adjustments', 'id'],
        ['transfer_items', 'transfer_id', 'transfers', 'id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $database = DB::getDatabaseName();

        foreach (self::HARDENED_FOREIGN_KEYS as [$table, $column, $refTable, $refColumn]) {
            if (! Schema::hasTable($table) || ! Schema::hasTable($refTable) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $orphans = DB::selectOne(
                "SELECT COUNT(*) AS cnt FROM `{$table}` t LEFT JOIN `{$refTable}` r ON t.`{$column}` = r.`{$refColumn}` WHERE t.`{$column}` IS NOT NULL AND r.`{$refColumn}` IS NULL"
            );

            if ($orphans && (int) $orphans->cnt > 0) {
                throw new RuntimeException(
                    "Aborting FK hardening on {$table}.{$column} -> {$refTable}.{$refColumn}: found {$orphans->cnt} orphaned record(s). Resolve orphans before applying RESTRICT constraint."
                );
            }

            $fk = $this->findForeignKey($database, $table, $column, $refTable, $refColumn);
            if (! $fk || strtoupper((string) $fk->DELETE_RULE) !== 'CASCADE') {
                continue;
            }

            $constraintName = $fk->CONSTRAINT_NAME;
            $updateRule = in_array(strtoupper((string) $fk->UPDATE_RULE), ['CASCADE', 'RESTRICT', 'NO ACTION', 'SET NULL'], true)
                ? strtoupper((string) $fk->UPDATE_RULE)
                : 'CASCADE';

            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraintName}`");
            DB::statement(
                "ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraintName}` FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}` (`{$refColumn}`) ON DELETE RESTRICT ON UPDATE {$updateRule}"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $database = DB::getDatabaseName();

        foreach (array_reverse(self::HARDENED_FOREIGN_KEYS) as [$table, $column, $refTable, $refColumn]) {
            if (! Schema::hasTable($table) || ! Schema::hasTable($refTable) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $fk = $this->findForeignKey($database, $table, $column, $refTable, $refColumn);
            if (! $fk || strtoupper((string) $fk->DELETE_RULE) !== 'RESTRICT') {
                continue;
            }

            $constraintName = $fk->CONSTRAINT_NAME;
            $updateRule = in_array(strtoupper((string) $fk->UPDATE_RULE), ['CASCADE', 'RESTRICT', 'NO ACTION', 'SET NULL'], true)
                ? strtoupper((string) $fk->UPDATE_RULE)
                : 'CASCADE';

            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraintName}`");
            DB::statement(
                "ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraintName}` FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}` (`{$refColumn}`) ON DELETE CASCADE ON UPDATE {$updateRule}"
            );
        }
    }

    private function findForeignKey(string $database, string $table, string $column, string $refTable, string $refColumn): ?object
    {
        return DB::selectOne(
            'SELECT kcu.CONSTRAINT_NAME, rc.DELETE_RULE, rc.UPDATE_RULE
             FROM information_schema.KEY_COLUMN_USAGE kcu
             INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
               ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
              AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
              AND rc.TABLE_NAME = kcu.TABLE_NAME
             WHERE kcu.TABLE_SCHEMA = ?
               AND kcu.TABLE_NAME = ?
               AND kcu.COLUMN_NAME = ?
               AND kcu.REFERENCED_TABLE_NAME = ?
               AND kcu.REFERENCED_COLUMN_NAME = ?
             LIMIT 1',
            [$database, $table, $column, $refTable, $refColumn]
        );
    }
};
