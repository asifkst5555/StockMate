<?php

namespace App\Services\Importing;

use App\Models\Role;
use App\Models\User;

class ImportModuleRegistry
{
    public const MODE_OPERATIONAL = 'operational';
    public const MODE_OPENING_BALANCE = 'opening_balance';
    public const MODE_HISTORICAL_MIGRATION = 'historical_migration';

    public const VALID_MODES = [
        self::MODE_OPERATIONAL,
        self::MODE_OPENING_BALANCE,
        self::MODE_HISTORICAL_MIGRATION,
    ];

    public const DUPLICATE_SKIP = 'skip';
    public const DUPLICATE_UPDATE = 'update_existing';
    public const DUPLICATE_UPSERT = 'upsert';
    public const DUPLICATE_REJECT = 'reject';

    public const VALID_DUPLICATE_STRATEGIES = [
        self::DUPLICATE_SKIP,
        self::DUPLICATE_UPDATE,
        self::DUPLICATE_UPSERT,
        self::DUPLICATE_REJECT,
    ];

    public static function getAllModules(): array
    {
        return [
            'products' => [
                'label' => 'Products & Four Prices',
                'required_permissions' => ['manage_products', 'create_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => self::VALID_DUPLICATE_STRATEGIES,
                'is_financial_or_stock' => false,
                'aliases' => [
                    'item name' => 'name',
                    'costing' => 'product_cost',
                    'mrp' => 'product_price',
                    'showroom price' => 'showroom_price',
                    'wholesale' => 'wholesale_price',
                ],
            ],
            'variations' => [
                'label' => 'Product Variations & SKUs',
                'required_permissions' => ['manage_products', 'create_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => self::VALID_DUPLICATE_STRATEGIES,
                'is_financial_or_stock' => false,
            ],
            'categories' => [
                'label' => 'Product Categories',
                'required_permissions' => ['manage_product_categories', 'manage_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_UPDATE, self::DUPLICATE_UPSERT],
                'is_financial_or_stock' => false,
            ],
            'brands' => [
                'label' => 'Brands',
                'required_permissions' => ['manage_brands', 'manage_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_UPDATE, self::DUPLICATE_UPSERT],
                'is_financial_or_stock' => false,
            ],
            'units' => [
                'label' => 'Units',
                'required_permissions' => ['manage_units', 'manage_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_UPDATE, self::DUPLICATE_UPSERT],
                'is_financial_or_stock' => false,
            ],
            'images' => [
                'label' => 'Product Images',
                'required_permissions' => ['manage_products'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_UPSERT],
                'is_financial_or_stock' => false,
            ],
            'customers' => [
                'label' => 'Customers & Opening Dues',
                'required_permissions' => ['manage_customers', 'create_customers'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_OPENING_BALANCE],
                'duplicate_strategies' => self::VALID_DUPLICATE_STRATEGIES,
                'is_financial_or_stock' => false,
            ],
            'suppliers' => [
                'label' => 'Suppliers & Opening Payables',
                'required_permissions' => ['manage_suppliers', 'create_suppliers'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_OPENING_BALANCE],
                'duplicate_strategies' => self::VALID_DUPLICATE_STRATEGIES,
                'is_financial_or_stock' => false,
            ],
            'warehouses' => [
                'label' => 'Warehouses',
                'required_permissions' => ['manage_warehouses', 'create_warehouses'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_UPDATE, self::DUPLICATE_UPSERT],
                'is_financial_or_stock' => false,
            ],
            'opening_stock' => [
                'label' => 'Opening Stock',
                'required_permissions' => ['manage_products', 'manage_warehouses'],
                'supported_modes' => [self::MODE_OPENING_BALANCE],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'stock_adjustments' => [
                'label' => 'Stock Adjustments',
                'required_permissions' => ['manage_adjustments'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'transfers' => [
                'label' => 'Stock Transfers',
                'required_permissions' => ['manage_transfers'],
                'supported_modes' => [self::MODE_OPERATIONAL],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'purchases' => [
                'label' => 'Purchases',
                'required_permissions' => ['manage_purchase', 'create_purchase'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'purchase_returns' => [
                'label' => 'Purchase Returns',
                'required_permissions' => ['manage_purchase_return'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'sales' => [
                'label' => 'Historical Sales & Sale Items',
                'required_permissions' => ['manage_sale'],
                'supported_modes' => [self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'sales_returns' => [
                'label' => 'Sales Returns',
                'required_permissions' => ['manage_sale_return'],
                'supported_modes' => [self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'payments' => [
                'label' => 'Customer & Supplier Payments',
                'required_permissions' => ['manage_sale', 'manage_purchase'],
                'supported_modes' => [self::MODE_OPENING_BALANCE, self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'expenses' => [
                'label' => 'Expenses',
                'required_permissions' => ['manage_expenses'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'income' => [
                'label' => 'Income & Financial Transactions',
                'required_permissions' => ['manage_reports'],
                'supported_modes' => [self::MODE_OPERATIONAL, self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
            ],
            'cash_registers' => [
                'label' => 'Cash Registers',
                'required_permissions' => ['manage_pos_screen', 'manage_reports'],
                'supported_modes' => [self::MODE_HISTORICAL_MIGRATION],
                'duplicate_strategies' => [self::DUPLICATE_SKIP, self::DUPLICATE_REJECT],
                'is_financial_or_stock' => true,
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

    public static function supportsMode(string $module, string $mode): bool
    {
        $def = self::getModuleDefinition($module);

        return $def ? in_array($mode, $def['supported_modes'], true) : false;
    }

    public static function supportsDuplicateStrategy(string $module, string $strategy): bool
    {
        $def = self::getModuleDefinition($module);

        return $def ? in_array($strategy, $def['duplicate_strategies'], true) : false;
    }

    public static function isFinancialOrStockModule(string $module): bool
    {
        $def = self::getModuleDefinition($module);

        return (bool) ($def['is_financial_or_stock'] ?? false);
    }

    public static function getModulesForUser(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $visible = [];
        foreach (self::getAllModules() as $key => $def) {
            if (self::userHasAnyPermission($user, $def['required_permissions'])) {
                $visible[$key] = $def;
            }
        }

        return $visible;
    }

    private static function userHasAnyPermission(User $user, array $permissions): bool
    {
        if ($user->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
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
