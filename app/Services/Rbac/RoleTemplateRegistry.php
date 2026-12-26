<?php

namespace App\Services\Rbac;

use Illuminate\Support\Collection;

/**
 * Canonical registry of Store-level Predefined Role Templates and Permission Categories.
 *
 * All permission names strictly reference live web-guard permissions seeded by
 * DefaultPermissionsSeeder, GenerateCrudPermissionsSeeder, and
 * 2026_12_20_000003_seed_granular_report_permissions.
 */
class RoleTemplateRegistry
{
    public const PRESET_ADMIN = 'system_preset_admin';
    public const PRESET_MANAGER = 'system_preset_manager';
    public const PRESET_POS_OPERATOR = 'system_preset_pos_operator';
    public const PRESET_INVENTORY_STAFF = 'system_preset_inventory_staff';
    public const PRESET_ACCOUNTANT = 'system_preset_accountant';

    /**
     * All reserved predefined template role names + root system role names.
     *
     * @return array<int, string>
     */
    public static function reservedRoleNames(): array
    {
        return [
            'superadmin',
            'admin',
            self::PRESET_ADMIN,
            self::PRESET_MANAGER,
            self::PRESET_POS_OPERATOR,
            self::PRESET_INVENTORY_STAFF,
            self::PRESET_ACCOUNTANT,
        ];
    }

    /**
     * Ordered Store-level predefined role template definitions.
     *
     * Note:
     * - Super Admin (`superadmin`) is platform-only and NEVER included here.
     * - Root Account Owner (`admin`) retains account/subscription ownership semantics;
     *   delegated Store Admin assignments use `system_preset_admin` (`template_key = 'admin'`).
     * - ONLY `admin` receives `delete_products`.
     *
     * @return array<string, array{
     *   name: string,
     *   template_key: string,
     *   display_name: string,
     *   description: string,
     *   is_admin_template: bool,
     *   permissions: array<int, string>
     * }>
     */
    public static function templates(): array
    {
        return [
            self::PRESET_ADMIN => [
                'name' => self::PRESET_ADMIN,
                'template_key' => 'admin',
                'display_name' => 'Admin',
                'description' => 'Full store administration including user/role management, store settings, reports, and product deletion.',
                'is_admin_template' => true,
                'permissions' => [
                    'view_dashboard',
                    'view_pos_screen',
                    'create_products', 'edit_products', 'view_products', 'delete_products', 'manage_products',
                    'create_product_categories', 'edit_product_categories', 'view_product_categories', 'delete_product_categories', 'manage_product_categories',
                    'create_brands', 'edit_brands', 'view_brands', 'delete_brands', 'manage_brands',
                    'create_units', 'edit_units', 'view_units', 'delete_units', 'manage_units',
                    'create_variations', 'edit_variations', 'view_variations', 'delete_variations', 'manage_variations',
                    'create_warehouses', 'edit_warehouses', 'view_warehouses', 'delete_warehouses', 'manage_warehouses',
                    'create_adjustments', 'edit_adjustments', 'view_adjustments', 'delete_adjustments', 'manage_adjustments',
                    'create_transfers', 'edit_transfers', 'view_transfers', 'delete_transfers', 'manage_transfers',
                    'create_suppliers', 'edit_suppliers', 'view_suppliers', 'delete_suppliers', 'manage_suppliers',
                    'create_purchase', 'edit_purchase', 'view_purchase', 'delete_purchase', 'manage_purchase',
                    'create_purchase_return', 'edit_purchase_return', 'view_purchase_return', 'delete_purchase_return', 'manage_purchase_return',
                    'create_customers', 'edit_customers', 'view_customers', 'delete_customers', 'manage_customers',
                    'create_sale', 'edit_sale', 'view_sale', 'delete_sale', 'manage_sale',
                    'create_sale_return', 'edit_sale_return', 'view_sale_return', 'delete_sale_return', 'manage_sale_return',
                    'create_quotations', 'edit_quotations', 'view_quotations', 'delete_quotations', 'manage_quotations',
                    'create_expense_categories', 'edit_expense_categories', 'view_expense_categories', 'delete_expense_categories', 'manage_expense_categories',
                    'create_expenses', 'edit_expenses', 'view_expenses', 'delete_expenses', 'manage_expenses',
                    'create_users', 'edit_users', 'view_users', 'delete_users', 'manage_users',
                    'create_roles', 'edit_roles', 'view_roles', 'delete_roles', 'manage_roles',
                    'edit_setting', 'manage_setting',
                    'edit_email_templates', 'manage_email_templates',
                    'edit_sms_templates', 'manage_sms_templates',
                    'edit_sms_apis', 'manage_sms_apis',
                    'edit_reports', 'manage_reports', 'manage_dashboard', 'manage_pos_screen',
                    'view_operational_reports',
                    'view_sales_reports',
                    'view_profit_loss_reports',
                    'view_cost_margin_reports',
                    'view_stock_valuation_reports',
                    'view_warehouse_valuation_reports',
                    'view_customer_supplier_reports',
                    'export_custom_reports',
                    'archive_products', 'restore_products',
                    'archive_customers', 'restore_customers',
                    'archive_suppliers', 'restore_suppliers',
                    'archive_master_data', 'restore_master_data',
                    'void_sales', 'reverse_sales',
                    'void_purchases', 'reverse_purchases',
                    'reverse_inventory_transactions', 'manage_stock_adjustments',
                    'reverse_expenses', 'approve_sensitive_operations', 'view_lifecycle_audit',
                    'open_cash_drawer_manual', 'record_cash_drawer_in_out',
                    'view_all_pos_shifts', 'approve_shift_reconciliation',
                ],
            ],
            self::PRESET_MANAGER => [
                'name' => self::PRESET_MANAGER,
                'template_key' => 'manager',
                'display_name' => 'Manager',
                'description' => 'Operational management across products, inventory, purchases, sales, and operational reports without deleting products or admin settings.',
                'is_admin_template' => false,
                'permissions' => [
                    'view_dashboard',
                    'view_pos_screen',
                    'create_products', 'edit_products', 'view_products',
                    'create_product_categories', 'edit_product_categories', 'view_product_categories',
                    'create_brands', 'edit_brands', 'view_brands',
                    'create_units', 'edit_units', 'view_units',
                    'create_variations', 'edit_variations', 'view_variations',
                    'view_warehouses',
                    'create_adjustments', 'edit_adjustments', 'view_adjustments',
                    'create_transfers', 'edit_transfers', 'view_transfers',
                    'create_suppliers', 'edit_suppliers', 'view_suppliers',
                    'create_purchase', 'edit_purchase', 'view_purchase',
                    'create_purchase_return', 'edit_purchase_return', 'view_purchase_return',
                    'create_customers', 'edit_customers', 'view_customers',
                    'create_sale', 'edit_sale', 'view_sale',
                    'create_sale_return', 'edit_sale_return', 'view_sale_return',
                    'create_quotations', 'edit_quotations', 'view_quotations',
                    'view_expense_categories',
                    'create_expenses', 'view_expenses',
                    'view_operational_reports',
                    'view_sales_reports',
                    'archive_products', 'restore_products',
                    'archive_customers', 'restore_customers',
                    'archive_suppliers', 'restore_suppliers',
                    'archive_master_data', 'restore_master_data',
                    'void_sales', 'reverse_sales',
                    'void_purchases', 'reverse_purchases',
                    'reverse_inventory_transactions', 'manage_stock_adjustments',
                    'reverse_expenses', 'view_lifecycle_audit',
                    'open_cash_drawer_manual', 'record_cash_drawer_in_out',
                    'view_all_pos_shifts', 'approve_shift_reconciliation',
                ],
            ],
            self::PRESET_POS_OPERATOR => [
                'name' => self::PRESET_POS_OPERATOR,
                'template_key' => 'pos_operator',
                'display_name' => 'POS Operator / Cashier',
                'description' => 'POS checkout, customer lookup/creation, sales, and sale returns without product deletion or administrative access.',
                'is_admin_template' => false,
                'permissions' => [
                    'view_dashboard',
                    'view_pos_screen',
                    'view_products',
                    'view_product_categories',
                    'view_brands',
                    'view_warehouses',
                    'view_units',
                    'view_variations',
                    'create_customers', 'edit_customers', 'view_customers',
                    'create_sale', 'view_sale',
                    'create_sale_return', 'view_sale_return',
                    'open_cash_drawer_manual',
                ],
            ],
            self::PRESET_INVENTORY_STAFF => [
                'name' => self::PRESET_INVENTORY_STAFF,
                'template_key' => 'inventory_staff',
                'display_name' => 'Inventory Staff',
                'description' => 'Catalog management, stock adjustments, warehouse transfers, and purchase receiving without product deletion or financial admin.',
                'is_admin_template' => false,
                'permissions' => [
                    'view_dashboard',
                    'create_products', 'edit_products', 'view_products',
                    'create_product_categories', 'edit_product_categories', 'view_product_categories',
                    'create_brands', 'edit_brands', 'view_brands',
                    'create_units', 'edit_units', 'view_units',
                    'create_variations', 'edit_variations', 'view_variations',
                    'view_warehouses',
                    'create_adjustments', 'edit_adjustments', 'view_adjustments',
                    'create_transfers', 'edit_transfers', 'view_transfers',
                    'view_suppliers',
                    'create_purchase', 'view_purchase',
                    'create_purchase_return', 'view_purchase_return',
                    'view_operational_reports',
                    'archive_products',
                    'manage_stock_adjustments',
                ],
            ],
            self::PRESET_ACCOUNTANT => [
                'name' => self::PRESET_ACCOUNTANT,
                'template_key' => 'accountant',
                'display_name' => 'Accountant',
                'description' => 'Financial reports, sales/purchase/expense records, and valuation exports without product deletion or user/role management.',
                'is_admin_template' => false,
                'permissions' => [
                    'view_dashboard',
                    'view_products',
                    'view_warehouses',
                    'view_units',
                    'view_customers',
                    'view_suppliers',
                    'view_sale',
                    'view_sale_return',
                    'view_purchase',
                    'view_purchase_return',
                    'view_quotations',
                    'create_expense_categories', 'edit_expense_categories', 'view_expense_categories',
                    'create_expenses', 'view_expenses',
                    'edit_reports',
                    'view_operational_reports',
                    'view_sales_reports',
                    'view_profit_loss_reports',
                    'view_cost_margin_reports',
                    'view_stock_valuation_reports',
                    'view_warehouse_valuation_reports',
                    'view_customer_supplier_reports',
                    'export_custom_reports',
                    'reverse_expenses',
                    'view_lifecycle_audit',
                    'view_all_pos_shifts',
                ],
            ],
        ];
    }

    public static function getTemplateMeta(string $roleName): ?array
    {
        $templates = self::templates();

        return $templates[$roleName] ?? null;
    }

    public static function findByTemplateKey(?string $templateKey): ?array
    {
        if (! $templateKey) {
            return null;
        }
        foreach (self::templates() as $template) {
            if ($template['template_key'] === $templateKey) {
                return $template;
            }
        }

        return null;
    }

    /**
     * Map any canonical permission name into an intuitive UI category group.
     */
    public static function categorizePermission(string $permissionName): string
    {
        if (
            str_starts_with($permissionName, 'archive_')
            || str_starts_with($permissionName, 'restore_')
            || str_starts_with($permissionName, 'void_')
            || str_starts_with($permissionName, 'reverse_')
            || $permissionName === 'approve_sensitive_operations'
            || $permissionName === 'view_lifecycle_audit'
            || $permissionName === 'manage_stock_adjustments'
        ) {
            return 'Data Lifecycle & Approvals';
        }
        if (str_contains($permissionName, 'report') || str_starts_with($permissionName, 'export_custom_')) {
            return 'Reports & Analytics';
        }
        if (
            str_contains($permissionName, 'product')
            || str_contains($permissionName, 'brand')
            || str_contains($permissionName, 'unit')
            || str_contains($permissionName, 'variation')
        ) {
            return 'Catalog & Products';
        }
        if (
            str_contains($permissionName, 'warehouse')
            || str_contains($permissionName, 'adjustment')
            || str_contains($permissionName, 'transfer')
        ) {
            return 'Inventory & Warehouses';
        }
        if (str_contains($permissionName, 'purchase') || str_contains($permissionName, 'supplier')) {
            return 'Purchases & Suppliers';
        }
        if (
            str_contains($permissionName, 'sale')
            || str_contains($permissionName, 'pos_screen')
            || str_contains($permissionName, 'cash_drawer')
            || str_contains($permissionName, 'pos_shifts')
            || str_contains($permissionName, 'shift_reconciliation')
            || str_contains($permissionName, 'quotation')
            || str_contains($permissionName, 'customer')
        ) {
            return 'Sales, POS & Customers';
        }
        if (str_contains($permissionName, 'expense')) {
            return 'Expenses & Finance';
        }
        if (
            str_contains($permissionName, 'user')
            || str_contains($permissionName, 'role')
            || str_contains($permissionName, 'setting')
            || str_contains($permissionName, 'email_template')
            || str_contains($permissionName, 'sms_')
        ) {
            return 'Administration & Settings';
        }

        return 'Dashboard & General';
    }

    /**
     * Group a collection of Permission models by UI category preserving consistent order.
     *
     * @return array<int, array{category: string, permissions: array<int, array{id: int, name: string, display_name: string}>}>
     */
    public static function groupPermissions(Collection $permissions): array
    {
        $categoryOrder = [
            'Dashboard & General',
            'Catalog & Products',
            'Inventory & Warehouses',
            'Purchases & Suppliers',
            'Sales, POS & Customers',
            'Expenses & Finance',
            'Reports & Analytics',
            'Data Lifecycle & Approvals',
            'Administration & Settings',
        ];

        $grouped = [];
        foreach ($categoryOrder as $cat) {
            $grouped[$cat] = [];
        }

        foreach ($permissions as $perm) {
            $name = is_array($perm) ? ($perm['name'] ?? '') : ($perm->name ?? '');
            if ($name === '' || str_starts_with($name, 'manage_')) {
                continue;
            }
            $category = self::categorizePermission($name);
            $grouped[$category][] = [
                'id' => (int) (is_array($perm) ? $perm['id'] : $perm->id),
                'name' => $name,
                'display_name' => (string) (is_array($perm) ? ($perm['display_name'] ?? $name) : ($perm->display_name ?? $name)),
            ];
        }

        $result = [];
        foreach ($grouped as $category => $items) {
            if (! empty($items)) {
                $result[] = [
                    'category' => $category,
                    'permissions' => $items,
                ];
            }
        }

        return $result;
    }
}
