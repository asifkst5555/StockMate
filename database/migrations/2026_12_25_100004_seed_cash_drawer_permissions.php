<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const CASH_DRAWER_PERMISSIONS = [
        'open_cash_drawer_manual' => 'Open Cash Drawer Manually',
        'record_cash_drawer_in_out' => 'Record Cash Drawer In / Out',
        'view_all_pos_shifts' => 'View All POS Register Shifts',
        'approve_shift_reconciliation' => 'Approve POS Shift Reconciliation',
    ];

    private const ROLE_PERMISSION_MAP = [
        'admin' => [
            'open_cash_drawer_manual',
            'record_cash_drawer_in_out',
            'view_all_pos_shifts',
            'approve_shift_reconciliation',
        ],
        'system_preset_admin' => [
            'open_cash_drawer_manual',
            'record_cash_drawer_in_out',
            'view_all_pos_shifts',
            'approve_shift_reconciliation',
        ],
        'system_preset_manager' => [
            'open_cash_drawer_manual',
            'record_cash_drawer_in_out',
            'view_all_pos_shifts',
            'approve_shift_reconciliation',
        ],
        'system_preset_pos_operator' => [
            'open_cash_drawer_manual',
        ],
        'system_preset_accountant' => [
            'view_all_pos_shifts',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $guard = config('auth.defaults.guard', 'web');

        foreach (self::CASH_DRAWER_PERMISSIONS as $name => $displayName) {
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
            $permIds = DB::table('permissions')
                ->where('guard_name', $guard)
                ->whereIn('name', array_keys(self::CASH_DRAWER_PERMISSIONS))
                ->pluck('id', 'name');

            foreach (self::ROLE_PERMISSION_MAP as $roleName => $permNames) {
                $roleIds = DB::table('roles')
                    ->where('name', $roleName)
                    ->where('guard_name', $guard)
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    foreach ($permNames as $permName) {
                        $permId = $permIds[$permName] ?? null;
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

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $guard = config('auth.defaults.guard', 'web');
        $permIds = DB::table('permissions')
            ->where('guard_name', $guard)
            ->whereIn('name', array_keys(self::CASH_DRAWER_PERMISSIONS))
            ->pluck('id');

        if ($permIds->isNotEmpty() && Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permIds)->delete();
        }

        DB::table('permissions')->whereIn('id', $permIds)->delete();

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
