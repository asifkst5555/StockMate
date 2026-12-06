<?php

namespace App\Services\Reporting;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\User;

class ReportModuleRegistry
{
    public const ALLOWED_OPERATORS = [
        '=',
        '!=',
        '>',
        '>=',
        '<',
        '<=',
        'between',
        'in',
        'contains',
        'is_null',
    ];

    public const ALLOWED_AGGREGATIONS = [
        'sum',
        'count',
        'avg',
        'min',
        'max',
    ];

    public static function getAllModules(): array
    {
        return [
            'sales' => [
                'label' => 'Sales & POS',
                'model' => Sale::class,
                'table' => 'sales',
                'required_permissions' => ['manage_reports', 'manage_sale'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'reference_code' => ['label' => 'Reference Code', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'date' => ['label' => 'Sale Date', 'type' => 'date', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'warehouse_id' => ['label' => 'Warehouse', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'customer_id' => ['label' => 'Customer', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'user_id' => ['label' => 'Cashier / Staff', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'status' => ['label' => 'Sale Status', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'payment_status' => ['label' => 'Payment Status', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'payment_type' => ['label' => 'Payment Method', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'price_type' => ['label' => 'Price Tier', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'product_id' => ['label' => 'Product / SKU', 'type' => 'integer', 'filterable' => true, 'sortable' => false, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'product_category_id' => ['label' => 'Category', 'type' => 'integer', 'filterable' => true, 'sortable' => false, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'brand_id' => ['label' => 'Brand', 'type' => 'integer', 'filterable' => true, 'sortable' => false, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'quantity' => ['label' => 'Quantity', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'grand_total' => ['label' => 'Grand Total', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'paid_amount' => ['label' => 'Paid Amount', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'discount' => ['label' => 'Discount', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'tax_amount' => ['label' => 'Tax Amount', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'product_cost' => ['label' => 'Sale-Time Product Cost', 'type' => 'number', 'filterable' => false, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => true],
                ],
                'calculated_metrics' => [
                    'revenue' => ['label' => 'Revenue', 'sensitive_cost' => false],
                    'actual_cost' => ['label' => 'Actual Sale-Time Cost', 'sensitive_cost' => true],
                    'estimated_cost' => ['label' => 'Estimated Legacy Cost', 'sensitive_cost' => true],
                    'gross_profit' => ['label' => 'Gross Profit', 'sensitive_cost' => true],
                    'profit_margin' => ['label' => 'Profit Margin (%)', 'sensitive_cost' => true],
                ],
            ],
            'products' => [
                'label' => 'Products & Variations',
                'model' => Product::class,
                'table' => 'products',
                'required_permissions' => ['manage_reports', 'manage_products', 'view_products'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'name' => ['label' => 'Product Name', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'code' => ['label' => 'SKU / Barcode', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'product_category_id' => ['label' => 'Category', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'brand_id' => ['label' => 'Brand', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'product_cost' => ['label' => 'Product Cost', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => true],
                    'product_price' => ['label' => 'MRP', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'showroom_price' => ['label' => 'Showroom Price', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'wholesale_price' => ['label' => 'Wholesale Price', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [
                    'retail_valuation' => ['label' => 'Retail Valuation', 'sensitive_cost' => false],
                    'cost_valuation' => ['label' => 'Cost Valuation', 'sensitive_cost' => true],
                ],
            ],
            'inventory_stock' => [
                'label' => 'Inventory & Stock Movements',
                'model' => ManageStock::class,
                'table' => 'manage_stocks',
                'required_permissions' => ['manage_reports', 'manage_products'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'warehouse_id' => ['label' => 'Warehouse', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'product_id' => ['label' => 'Product / SKU', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'quantity' => ['label' => 'Stock Quantity', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'unit_cost' => ['label' => 'Unit Cost', 'type' => 'number', 'filterable' => false, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => true],
                ],
                'calculated_metrics' => [
                    'cost_valuation' => ['label' => 'Stock Cost Valuation', 'sensitive_cost' => true],
                    'retail_valuation' => ['label' => 'Stock Retail Valuation', 'sensitive_cost' => false],
                ],
            ],
            'purchases' => [
                'label' => 'Purchases',
                'model' => Purchase::class,
                'table' => 'purchases',
                'required_permissions' => ['manage_reports', 'manage_purchase'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'reference_code' => ['label' => 'Reference Code', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'date' => ['label' => 'Purchase Date', 'type' => 'date', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'supplier_id' => ['label' => 'Supplier', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'warehouse_id' => ['label' => 'Warehouse', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'status' => ['label' => 'Status', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'grand_total' => ['label' => 'Grand Total', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [],
            ],
            'returns' => [
                'label' => 'Sales & Purchase Returns',
                'model' => SaleReturn::class,
                'table' => 'sales_return',
                'required_permissions' => ['manage_reports', 'manage_sale_return', 'manage_purchase_return'],
                'formats' => ['xlsx', 'csv'],
                'fields' => [
                    'reference_code' => ['label' => 'Reference Code', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'date' => ['label' => 'Return Date', 'type' => 'date', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'warehouse_id' => ['label' => 'Warehouse', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'grand_total' => ['label' => 'Grand Total', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [],
            ],
            'customers' => [
                'label' => 'Customers & Dues',
                'model' => Customer::class,
                'table' => 'customers',
                'required_permissions' => ['manage_reports', 'manage_customers'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'name' => ['label' => 'Customer Name', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'city' => ['label' => 'City', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'country' => ['label' => 'Country', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [
                    'outstanding_due' => ['label' => 'Outstanding Due', 'sensitive_cost' => false],
                ],
            ],
            'suppliers' => [
                'label' => 'Suppliers & Payables',
                'model' => Supplier::class,
                'table' => 'suppliers',
                'required_permissions' => ['manage_reports', 'manage_suppliers'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'name' => ['label' => 'Supplier Name', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'city' => ['label' => 'City', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'country' => ['label' => 'Country', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [
                    'supplier_payable' => ['label' => 'Supplier Payable', 'sensitive_cost' => false],
                ],
            ],
            'expenses' => [
                'label' => 'Expenses & Income',
                'model' => Expense::class,
                'table' => 'expenses',
                'required_permissions' => ['manage_reports', 'manage_expenses'],
                'formats' => ['xlsx', 'csv', 'pdf'],
                'fields' => [
                    'title' => ['label' => 'Title', 'type' => 'string', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => false, 'sensitive_cost' => false],
                    'date' => ['label' => 'Date', 'type' => 'date', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'warehouse_id' => ['label' => 'Warehouse', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'expense_category_id' => ['label' => 'Expense Category', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'amount' => ['label' => 'Amount', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [],
            ],
            'pos_registers' => [
                'label' => 'Cash Registers',
                'model' => POSRegister::class,
                'table' => 'pos_register',
                'required_permissions' => ['manage_reports', 'manage_pos_screen'],
                'formats' => ['xlsx', 'csv'],
                'fields' => [
                    'user_id' => ['label' => 'Cashier', 'type' => 'integer', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                    'cash_in_hand' => ['label' => 'Cash In Hand', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'total_sale' => ['label' => 'Total Sale', 'type' => 'number', 'filterable' => true, 'sortable' => true, 'groupable' => false, 'aggregatable' => true, 'sensitive_cost' => false],
                    'closed_at' => ['label' => 'Closed At', 'type' => 'date', 'filterable' => true, 'sortable' => true, 'groupable' => true, 'aggregatable' => false, 'sensitive_cost' => false],
                ],
                'calculated_metrics' => [],
            ],
        ];
    }

    public static function getModuleDefinition(string $module): ?array
    {
        return self::getAllModules()[$module] ?? null;
    }

    public static function isValidModule(string $module): bool
    {
        return array_key_exists($module, self::getAllModules());
    }

    public static function getModulesForUser(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $canViewCost = Product::canViewProductCost($user);
        $modules = self::getAllModules();
        $visible = [];

        foreach ($modules as $key => $def) {
            if (! self::userHasAnyPermission($user, $def['required_permissions'])) {
                continue;
            }

            if (! $canViewCost) {
                $def['fields'] = array_filter($def['fields'], fn (array $f) => empty($f['sensitive_cost']));
                $def['calculated_metrics'] = array_filter($def['calculated_metrics'], fn (array $m) => empty($m['sensitive_cost']));
            }

            $visible[$key] = $def;
        }

        return $visible;
    }

    public static function isFieldAllowedForUser(string $module, string $fieldKey, ?User $user): bool
    {
        $def = self::getModuleDefinition($module);
        if (! $def || ! isset($def['fields'][$fieldKey])) {
            return false;
        }
        if (! $user || ! self::userHasAnyPermission($user, $def['required_permissions'])) {
            return false;
        }
        if (! empty($def['fields'][$fieldKey]['sensitive_cost']) && ! Product::canViewProductCost($user)) {
            return false;
        }

        return true;
    }

    public static function isMetricAllowedForUser(string $module, string $metricKey, ?User $user): bool
    {
        $def = self::getModuleDefinition($module);
        if (! $def || ! isset($def['calculated_metrics'][$metricKey])) {
            return false;
        }
        if (! $user || ! self::userHasAnyPermission($user, $def['required_permissions'])) {
            return false;
        }
        if (! empty($def['calculated_metrics'][$metricKey]['sensitive_cost']) && ! Product::canViewProductCost($user)) {
            return false;
        }

        return true;
    }

    public static function isValidOperator(string $operator): bool
    {
        return in_array($operator, self::ALLOWED_OPERATORS, true);
    }

    public static function isValidAggregation(string $aggregation): bool
    {
        return in_array(strtolower($aggregation), self::ALLOWED_AGGREGATIONS, true);
    }

    private static function userHasAnyPermission(User $user, array $permissions): bool
    {
        if ($user->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN])) {
            return true;
        }

        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return true;
            }
        }

        return false;
    }
}
