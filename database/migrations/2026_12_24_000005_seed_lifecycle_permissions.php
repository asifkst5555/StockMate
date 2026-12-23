<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const LIFECYCLE_PERMISSIONS = [
        'archive_products' => 'Archive Products',
        'restore_products' => 'Restore Products',
        'archive_customers' => 'Archive Customers',
        'restore_customers' => 'Restore Customers',
        'archive_suppliers' => 'Archive Suppliers',
        'restore_suppliers' => 'Restore Suppliers',
        'archive_master_data' => 'Archive Master Data',
        'restore_master_data' => 'Restore Master Data',
        'void_sales' => 'Void Sales',
        'reverse_sales' => 'Reverse Sales',
        'void_purchases' => 'Void Purchases',
        'reverse_purchases' => 'Reverse Purchases',
        'reverse_inventory_transactions' => 'Reverse Inventory Transactions',
        'manage_stock_adjustments' => 'Manage Stock Adjustments',
        'reverse_expenses' => 'Reverse Expenses',
        'approve_sensitive_operations' => 'Approve Sensitive Operations',
        'view_lifecycle_audit' => 'View Lifecycle Audit',
    ];

    private const ROLE_PERMISSION_MAP = [
        'admin' => [
            'archive_products', 'restore_products',
            'archive_customers', 'restore_customers',
            'archive_suppliers', 'restore_suppliers',
            'archive_master_data', 'restore_master_data',
            'void_sales', 'reverse_sales',
            'void_purchases', 'reverse_purchases',
            'reverse_inventory_transactions', 'manage_stock_adjustments',
            'reverse_expenses', 'approve_sensitive_operations', 'view_lifecycle_audit',
        ],
        'system_preset_admin' => [
            'archive_products', 'restore_products',
            'archive_customers', 'restore_customers',
            'archive_suppliers', 'restore_suppliers',
            'archive_master_data', 'restore_master_data',
            'void_sales', 'reverse_sales',
            'void_purchases', 'reverse_purchases',
            'reverse_inventory_transactions', 'manage_stock_adjustments',
            'reverse_expenses', 'approve_sensitive_operations', 'view_lifecycle_audit',
        ],
        'system_preset_manager' => [
            'archive_products', 'restore_products',
            'archive_customers', 'restore_customers',
            'archive_suppliers', 'restore_suppliers',
            'archive_master_data', 'restore_master_data',
            'void_sales', 'reverse_sales',
            'void_purchases', 'reverse_purchases',
            'reverse_inventory_transactions', 'manage_stock_adjustments',
            'reverse_expenses', 'view_lifecycle_audit',
        ],
        'system_preset_inventory_staff' => [
            'archive_products',
            'manage_stock_adjustments',
        ],
        'system_preset_accountant' => [
            'reverse_expenses',
            'view_lifecycle_audit',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $guard = config('auth.defaults.guard', 'web');

        foreach (self::LIFECYCLE_PERMISSIONS as $name => $displayName) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', $guard)->exists()) {
                DB::table('permissions')->insert([
                    'name' => $name,
                    'display_name' => $displayName,
                    'guard_name' => $guard,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $permIdsByName = DB::table('permissions')
                ->where('guard_name', $guard)
                ->whereIn('name', array_keys(self::LIFECYCLE_PERMISSIONS))
                ->pluck('id', 'name');

            foreach (self::ROLE_PERMISSION_MAP as $roleName => $permNames) {
                $roleIds = DB::table('roles')
                    ->where('name', $roleName)
                    ->where('guard_name', $guard)
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    foreach ($permNames as $permName) {
                        $permId = $permIdsByName[$permName] ?? null;
                        if (! $permId) {
                            continue;
                        }
                        $exists = DB::table('role_has_permissions')
                            ->where('permission_id', $permId)
                            ->where('role_id', $roleId)
                            ->exists();
                        if (! $exists) {
                            DB::table('role_has_permissions')->insert([
                                'permission_id' => $permId,
                                'role_id' => $roleId,
                            ]);
                        }
                    }
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $names = array_keys(self::LIFECYCLE_PERMISSIONS);
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id')->all();

        if (! empty($ids) && Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (! empty($ids) && Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (! empty($ids)) {
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
