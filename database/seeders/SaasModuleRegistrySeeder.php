<?php

namespace Database\Seeders;

use App\Models\PlanFeature;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Services\PlanFeatureService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SaasModuleRegistrySeeder extends Seeder
{
    public function run(): void
    {
        $modules = [
            [
                'key' => 'core',
                'category' => 'core',
                'name' => 'Core Dashboard & Operations',
                'description' => 'Essential store dashboard, notifications, and settings.',
                'icon' => 'gauge',
                'is_core' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'key' => 'pos',
                'category' => 'sales_pos',
                'name' => 'POS & Checkout',
                'description' => 'Point of sale terminal, register management, holds, and dual display.',
                'icon' => 'cash-register',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'key' => 'inventory',
                'category' => 'inventory',
                'name' => 'Inventory & Warehousing',
                'description' => 'Products, categories, brands, units, warehouses, transfers, and stock adjustments.',
                'icon' => 'boxes-stacked',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'key' => 'reports',
                'category' => 'analytics',
                'name' => 'Reports & Analytics',
                'description' => 'Sales, purchase, stock, profit/loss, and custom report exports.',
                'icon' => 'chart-line',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'key' => 'communications',
                'category' => 'communications',
                'name' => 'Email & SMS Messaging',
                'description' => 'Automated email templates, SMS templates, and gateway API settings.',
                'icon' => 'envelope',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'key' => 'security_rbac',
                'category' => 'admin_security',
                'name' => 'Roles & Access Control',
                'description' => 'Custom tenant roles and granular permission assignment.',
                'icon' => 'shield-halved',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 6,
            ],
        ];

        $moduleIds = [];
        foreach ($modules as $mod) {
            $record = SaasModule::updateOrCreate(['key' => $mod['key']], $mod);
            $moduleIds[$mod['key']] = $record->id;
        }

        $permMap = PlanFeatureService::FEATURE_PERMISSION_MAP;
        $features = [
            [
                'module_id' => $moduleIds['pos'],
                'key' => 'pos_management',
                'name' => 'POS Terminal & Register',
                'description' => 'Enables POS checkout screen, cash register, holds, and dual-screen settings.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'pos_management',
                'permission_keys' => $permMap['pos_management'] ?? [],
                'default_enabled' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'module_id' => $moduleIds['inventory'],
                'key' => 'inventory_management',
                'name' => 'Catalog, Warehouses & Transfers',
                'description' => 'Enables products, categories, brands, units, variations, warehouses, and transfers.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'inventory_management',
                'permission_keys' => $permMap['inventory_management'] ?? [],
                'default_enabled' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'module_id' => $moduleIds['inventory'],
                'key' => 'adjustments',
                'name' => 'Stock Adjustments',
                'description' => 'Enables manual stock adjustments and warehouse stock import application.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'adjustments',
                'permission_keys' => $permMap['adjustments'] ?? [],
                'default_enabled' => false,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'module_id' => $moduleIds['reports'],
                'key' => 'reports',
                'name' => 'Business & Custom Reports',
                'description' => 'Enables analytics, warehouse/stock/profit-loss reports, and custom report builder.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'reports',
                'permission_keys' => $permMap['reports'] ?? [],
                'default_enabled' => true,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'module_id' => $moduleIds['communications'],
                'key' => 'emails_support',
                'name' => 'Email Templates & Notifications',
                'description' => 'Enables customizable tenant email templates.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'emails_support',
                'permission_keys' => $permMap['emails_support'] ?? [],
                'default_enabled' => false,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'module_id' => $moduleIds['communications'],
                'key' => 'sms_support',
                'name' => 'SMS Templates & Gateway API',
                'description' => 'Enables SMS templates and SMS gateway configuration.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'sms_support',
                'permission_keys' => $permMap['sms_support'] ?? [],
                'default_enabled' => false,
                'is_active' => true,
                'sort_order' => 6,
            ],
            [
                'module_id' => $moduleIds['security_rbac'],
                'key' => 'roles_permission',
                'name' => 'Custom Roles & Permissions',
                'description' => 'Enables creating and managing tenant-specific custom roles.',
                'feature_type' => 'boolean',
                'legacy_plan_feature_column' => 'roles_permission',
                'permission_keys' => $permMap['roles_permission'] ?? [],
                'default_enabled' => false,
                'is_active' => true,
                'sort_order' => 7,
            ],
        ];

        $featureIds = [];
        foreach ($features as $feat) {
            $record = SaasFeature::updateOrCreate(['key' => $feat['key']], $feat);
            $featureIds[$feat['key']] = $record;
        }

        // Default dependency: Stock Adjustments depends on Inventory Management
        if (isset($featureIds['adjustments'], $featureIds['inventory_management'])) {
            DB::table('saas_feature_dependencies')->updateOrInsert(
                [
                    'feature_id' => $featureIds['adjustments']->id,
                    'depends_on_feature_id' => $featureIds['inventory_management']->id,
                ],
                [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // Idempotent backfill from legacy plan_features -> plan_entitlements
        if (Schema::hasTable('plan_features') && Schema::hasTable('plan_entitlements')) {
            $planFeatures = PlanFeature::all();
            foreach ($planFeatures as $pf) {
                foreach ($featureIds as $key => $feat) {
                    $col = $feat->legacy_plan_feature_column;
                    if (! $col || ! Schema::hasColumn('plan_features', $col)) {
                        continue;
                    }
                    $enabled = (bool) $pf->{$col};
                    DB::table('plan_entitlements')->updateOrInsert(
                        [
                            'plan_id' => $pf->plan_id,
                            'entitlement_key' => 'feature:' . $key,
                        ],
                        [
                            'module_id' => $feat->module_id,
                            'feature_id' => $feat->id,
                            'is_enabled' => $enabled,
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                }
            }
        }
    }
}
