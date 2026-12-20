<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const GRANULAR_REPORT_PERMISSIONS = [
        'view_operational_reports' => 'View Operational Reports',
        'view_sales_reports' => 'View Sales Reports',
        'view_profit_loss_reports' => 'View Profit Loss Reports',
        'view_cost_margin_reports' => 'View Cost Margin Reports',
        'view_stock_valuation_reports' => 'View Stock Valuation Reports',
        'view_warehouse_valuation_reports' => 'View Warehouse Valuation Reports',
        'view_customer_supplier_reports' => 'View Customer Supplier Reports',
        'export_custom_reports' => 'Export Custom Reports',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $guard = config('auth.defaults.guard', 'web');

        foreach (self::GRANULAR_REPORT_PERMISSIONS as $name => $displayName) {
            $exists = DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', $guard)
                ->exists();

            if (! $exists) {
                DB::table('permissions')->insert([
                    'name' => $name,
                    'display_name' => $displayName,
                    'guard_name' => $guard,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Ensure Account Owner (Role::ADMIN) holds all 8 new granular report permissions
        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $adminRoleId = DB::table('roles')
                ->where('name', 'admin')
                ->where('guard_name', $guard)
                ->value('id');

            if ($adminRoleId) {
                $permIds = DB::table('permissions')
                    ->where('guard_name', $guard)
                    ->whereIn('name', array_keys(self::GRANULAR_REPORT_PERMISSIONS))
                    ->pluck('id');

                foreach ($permIds as $permId) {
                    $attached = DB::table('role_has_permissions')
                        ->where('permission_id', $permId)
                        ->where('role_id', $adminRoleId)
                        ->exists();

                    if (! $attached) {
                        DB::table('role_has_permissions')->insert([
                            'permission_id' => $permId,
                            'role_id' => $adminRoleId,
                        ]);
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

        $names = array_keys(self::GRANULAR_REPORT_PERMISSIONS);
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
