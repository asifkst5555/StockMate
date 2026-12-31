<?php

namespace App\Services\AI\Security;

use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\PlanFeatureService;
use App\Services\Rbac\RoleTemplateRegistry;

/**
 * Authoritative StockMate AI Permission, Capability, and Action Risk Matrix.
 *
 * Bridges AI capabilities and registered AI tools strictly onto existing StockMate
 * Spatie permissions, RoleResolutionService, and PlanFeatureService entitlements
 * without creating any parallel or competing permission system.
 */
class AiPermissionRegistry
{
    public const RISK_READ_ONLY = 'READ_ONLY';
    public const RISK_DRAFT = 'DRAFT';
    public const RISK_CONFIRMATION_REQUIRED = 'CONFIRMATION_REQUIRED';
    public const RISK_HIGH_RISK = 'HIGH_RISK';

    /** @var array<int, string> */
    public const REPORT_KEYS = [
        'sales',
        'profit_loss',
        'expenses',
        'inventory',
        'customers_suppliers',
        'shifts',
    ];

    /**
     * Canonical capability groups aligned with Sections 3A–3H.
     *
     * @var array<string, array<string, mixed>>
     */
    public const CAPABILITIES = [
        'ai_chat' => [
            'section' => 'A. AI Chat & Guided Help',
            'label' => 'AI Copilot Chat & Store Help',
            'description' => 'Access the AI Copilot drawer, ask software workflow questions, and hold store conversations.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'required_permissions' => [],
            'tools' => [],
        ],
        'ai_voice' => [
            'section' => 'A. AI Chat & Guided Help',
            'label' => 'Voice & Live Voice AI',
            'description' => 'Use Bangla/English Speech-to-Text, Text-to-Speech, and bidirectional Live Voice sessions.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_voice',
            'required_permissions' => [],
            'tools' => [],
        ],
        'reports_sales' => [
            'section' => 'B. Reports & Analytics',
            'label' => 'Sales Reports & Trends',
            'description' => 'View sales totals, revenue comparisons, payment collections, and top-selling product reports.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'sales',
            'required_permissions' => ['manage_reports', 'view_sales_reports', 'view_sale', 'manage_sale'],
            'tools' => ['get_sales_summary', 'get_top_selling_products'],
        ],
        'reports_profit' => [
            'section' => 'B. Reports & Analytics',
            'label' => 'Profit & Margin Reports',
            'description' => 'View Profit & Loss (P&L), COGS, unit margins, and cost breakdowns.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'profit_loss',
            'required_permissions' => ['manage_reports', 'view_profit_loss_reports', 'view_cost_margin_reports'],
            'tools' => ['get_profit_and_loss'],
        ],
        'reports_expenses' => [
            'section' => 'E. Accounting & Expenses',
            'label' => 'Expense & Recurring Cost Reports',
            'description' => 'View expense totals, expense categories, and active recurring expense schedules.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'expenses',
            'required_permissions' => ['manage_expenses', 'view_expenses', 'view_profit_loss_reports', 'manage_reports'],
            'tools' => ['get_expense_summary'],
        ],
        'reports_inventory' => [
            'section' => 'C. Product & Inventory',
            'label' => 'Inventory Alerts, Stock & Valuation',
            'description' => 'Search stock, inspect low/out-of-stock alerts, stock movements, and warehouse cost valuation.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'inventory',
            'required_permissions' => [
                'manage_products',
                'view_products',
                'view_pos_screen',
                'manage_pos_screen',
                'view_adjustments',
                'manage_adjustments',
                'view_transfers',
                'manage_transfers',
                'view_operational_reports',
                'view_stock_valuation_reports',
                'view_warehouse_valuation_reports',
                'view_cost_margin_reports',
                'manage_reports',
            ],
            'tools' => ['search_products_info', 'get_inventory_alerts', 'get_stock_movements', 'get_warehouse_valuation'],
        ],
        'reports_customers_suppliers' => [
            'section' => 'D. Sales, Customers & Suppliers',
            'label' => 'Customer Insights & Supplier Ledgers',
            'description' => 'Inspect repeat buyers, customer spend/dues, pending POs, and supplier payable balances.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'customers_suppliers',
            'required_permissions' => [
                'manage_customers',
                'view_customers',
                'view_customer_supplier_reports',
                'manage_suppliers',
                'view_suppliers',
                'manage_purchase',
                'view_purchase',
                'view_cost_margin_reports',
                'manage_reports',
            ],
            'tools' => ['get_customer_insights', 'get_purchase_and_supplier_summary'],
        ],
        'staff_operations' => [
            'section' => 'F. Staff & Operations',
            'label' => 'POS Shifts & Operational Overview',
            'description' => 'View POS cash register shifts, blind closing reconciliation summaries, and executive store overviews.',
            'risk_level' => self::RISK_READ_ONLY,
            'plan_feature' => 'ai_copilot',
            'report_key' => 'shifts',
            'required_permissions' => [
                'view_all_pos_shifts',
                'view_pos_screen',
                'manage_pos_screen',
                'view_sales_reports',
                'manage_dashboard',
                'view_operational_reports',
                'manage_reports',
            ],
            'tools' => ['get_cash_drawer_shifts', 'get_business_overview'],
        ],
        'product_drafts' => [
            'section' => 'C. Product & Inventory',
            'label' => 'Create & Confirm Product Drafts',
            'description' => 'Prepare product draft proposals and confirm safe draft catalog creation.',
            'risk_level' => self::RISK_CONFIRMATION_REQUIRED,
            'plan_feature' => 'ai_actions',
            'required_permissions' => ['manage_products', 'create_products'],
            'tools' => ['propose_product_draft'],
        ],
        'purchase_drafts' => [
            'section' => 'D. Sales, Customers & Suppliers',
            'label' => 'Create & Confirm Purchase Order Drafts',
            'description' => 'Prepare supplier purchase order drafts and confirm safe draft PO creation.',
            'risk_level' => self::RISK_CONFIRMATION_REQUIRED,
            'plan_feature' => 'ai_actions',
            'required_permissions' => ['manage_purchase', 'create_purchase'],
            'tools' => ['propose_purchase_draft'],
        ],
        'store_ai_settings' => [
            'section' => 'G. Store AI Preferences',
            'label' => 'Manage Store AI Preferences',
            'description' => 'Modify active store default AI language, tone, voice auto-play, and permitted custom instructions.',
            'risk_level' => self::RISK_CONFIRMATION_REQUIRED,
            'plan_feature' => 'ai_copilot',
            'required_permissions' => ['manage_setting', 'edit_setting'],
            'tools' => [],
        ],
        'user_ai_access' => [
            'section' => 'G. Store AI Preferences',
            'label' => 'Manage Team User AI Access',
            'description' => 'Configure per-user AI availability, voice access, and tool scopes for store staff.',
            'risk_level' => self::RISK_HIGH_RISK,
            'plan_feature' => 'ai_copilot',
            'required_permissions' => ['manage_users', 'edit_users', 'manage_roles', 'edit_roles', 'manage_setting'],
            'tools' => [],
        ],
        'sadmin_ai_management' => [
            'section' => 'H. Super Admin AI Management',
            'label' => 'Platform AI Control Center',
            'description' => 'Manage global AI providers, model routing, system agents, prompt templates, global budgets, and platform RBAC.',
            'risk_level' => self::RISK_HIGH_RISK,
            'plan_feature' => null,
            'superadmin_only' => true,
            'required_permissions' => [],
            'tools' => [],
        ],
    ];

    /**
     * Explicit tool metadata: risk classification, capability bucket, report scope, and SaaS feature dependency.
     *
     * @var array<string, array<string, mixed>>
     */
    public const TOOL_METADATA = [
        'get_sales_summary' => [
            'capability' => 'reports_sales',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'sales',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_top_selling_products' => [
            'capability' => 'reports_sales',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'sales',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_profit_and_loss' => [
            'capability' => 'reports_profit',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'profit_loss',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_expense_summary' => [
            'capability' => 'reports_expenses',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'expenses',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_inventory_alerts' => [
            'capability' => 'reports_inventory',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'inventory',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_stock_movements' => [
            'capability' => 'reports_inventory',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'inventory',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_warehouse_valuation' => [
            'capability' => 'reports_inventory',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'inventory',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'search_products_info' => [
            'capability' => 'reports_inventory',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => null,
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_customer_insights' => [
            'capability' => 'reports_customers_suppliers',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'customers_suppliers',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_purchase_and_supplier_summary' => [
            'capability' => 'reports_customers_suppliers',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'customers_suppliers',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_cash_drawer_shifts' => [
            'capability' => 'staff_operations',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => 'shifts',
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'get_business_overview' => [
            'capability' => 'staff_operations',
            'risk_level' => self::RISK_READ_ONLY,
            'report_key' => null,
            'plan_feature' => 'ai_copilot',
            'requires_confirmation' => false,
        ],
        'propose_product_draft' => [
            'capability' => 'product_drafts',
            'risk_level' => self::RISK_DRAFT,
            'report_key' => null,
            'plan_feature' => 'ai_actions',
            'requires_confirmation' => true,
        ],
        'propose_purchase_draft' => [
            'capability' => 'purchase_drafts',
            'risk_level' => self::RISK_DRAFT,
            'report_key' => null,
            'plan_feature' => 'ai_actions',
            'requires_confirmation' => true,
        ],
    ];

    /**
     * Human-readable descriptions for canonical StockMate permissions surfaced in AI RBAC UI.
     *
     * @var array<string, string>
     */
    public const PERMISSION_DESCRIPTIONS = [
        'view_dashboard' => 'View main store KPI dashboard summary cards.',
        'manage_dashboard' => 'Full dashboard visibility including executive AI overview summaries.',
        'view_pos_screen' => 'Open POS billing screen, check item selling prices, and view own register shifts.',
        'manage_pos_screen' => 'Operate POS registers, discounts, and shift management actions.',
        'view_all_pos_shifts' => 'Inspect all cashiers’ POS register shifts and shift variances.',
        'open_cash_drawer_manual' => 'Open cash drawer manually during POS operations.',
        'record_cash_drawer_in_out' => 'Record cash-in and cash-out drawer movements.',
        'approve_shift_reconciliation' => 'Approve POS shift closing reconciliation.',
        'view_products' => 'Search products, inspect selling prices, low-stock thresholds, and stock movements.',
        'create_products' => 'Propose and create new products (including AI Product Drafts).',
        'edit_products' => 'Modify existing catalog products.',
        'delete_products' => 'Permanently remove products (Account Owner / Admin only).',
        'manage_products' => 'Full product catalog permission including unit cost, margin visibility, and product drafts.',
        'view_adjustments' => 'Inspect stock adjustment history.',
        'create_adjustments' => 'Create inventory stock quantity adjustments.',
        'edit_adjustments' => 'Modify existing stock adjustments.',
        'manage_adjustments' => 'Full stock adjustment management.',
        'manage_stock_adjustments' => 'Execute lifecycle stock adjustment approvals.',
        'view_transfers' => 'Inspect inter-warehouse stock transfers.',
        'create_transfers' => 'Create warehouse stock transfers.',
        'edit_transfers' => 'Edit warehouse stock transfers.',
        'manage_transfers' => 'Full warehouse stock transfer management.',
        'view_sale' => 'View store sales invoices, order counts, and payment collections.',
        'create_sale' => 'Create new POS or back-office sales.',
        'edit_sale' => 'Edit existing sales.',
        'manage_sale' => 'Full sales management and AI sales analytics access.',
        'view_sale_return' => 'View customer sales return records.',
        'create_sale_return' => 'Process sales returns and refunds.',
        'view_purchase' => 'View purchase orders and pending supplier invoices.',
        'create_purchase' => 'Create purchase orders and AI Purchase Order Drafts.',
        'edit_purchase' => 'Edit existing purchase orders.',
        'manage_purchase' => 'Full purchase management including purchase cost fields and supplier PO drafts.',
        'view_purchase_return' => 'View supplier purchase returns.',
        'create_purchase_return' => 'Create supplier purchase returns.',
        'view_suppliers' => 'View suppliers and payable due balances.',
        'manage_suppliers' => 'Full supplier directory and payable management.',
        'view_customers' => 'View customers, purchase history, and receivable due balances.',
        'manage_customers' => 'Full customer management and AI retention insights.',
        'view_expenses' => 'View store expense entries and category spending breakdowns.',
        'create_expenses' => 'Create new expense entries.',
        'edit_expenses' => 'Modify existing expense records (requires Account Owner approval).',
        'manage_expenses' => 'Full expense management and expense report analytics.',
        'view_operational_reports' => 'View stock alerts, stock movement logs, and operational KPIs (does not grant P&L or expenses).',
        'view_sales_reports' => 'View AI and portal sales revenue, order trends, and register sales reports.',
        'view_profit_loss_reports' => 'View sensitive Profit & Loss (P&L), COGS, and net profit figures.',
        'view_cost_margin_reports' => 'View unit purchase costs, product profit margins, and cost valuations.',
        'view_stock_valuation_reports' => 'View stock valuation at purchase cost.',
        'view_warehouse_valuation_reports' => 'View branch/warehouse inventory valuation totals at cost.',
        'view_customer_supplier_reports' => 'View customer spend/receivables and supplier due/aging reports.',
        'export_custom_reports' => 'Export custom analytical reports.',
        'manage_reports' => 'Full report access across sales, expenses, inventory valuation, cost, and P&L.',
        'view_users' => 'View store staff accounts.',
        'create_users' => 'Create store staff accounts.',
        'edit_users' => 'Update store staff accounts and per-user settings.',
        'manage_users' => 'Full store user administration including user-wise AI access controls.',
        'view_roles' => 'View roles and permission assignments.',
        'create_roles' => 'Create custom store roles.',
        'edit_roles' => 'Modify custom role permission matrices.',
        'manage_roles' => 'Full role and permission governance.',
        'edit_setting' => 'Modify store preferences including Store AI Preferences.',
        'manage_setting' => 'Full store settings control including Store AI Preferences and custom instructions.',
    ];

    /**
     * @return array<int, string>
     */
    public static function capabilityKeys(): array
    {
        return array_keys(self::CAPABILITIES);
    }

    /**
     * @return array<string, mixed>
     */
    public static function capabilities(): array
    {
        return self::CAPABILITIES;
    }

    /**
     * @return array<string, mixed>
     */
    public static function toolMeta(AIToolInterface|string $tool): array
    {
        $name = $tool instanceof AIToolInterface ? $tool->name() : $tool;
        $meta = self::TOOL_METADATA[$name] ?? null;

        if ($meta !== null) {
            return $meta;
        }

        $isMutating = $tool instanceof AIToolInterface ? $tool->isMutating() : false;

        return [
            'capability' => $isMutating ? 'product_drafts' : 'staff_operations',
            'risk_level' => $isMutating ? self::RISK_DRAFT : self::RISK_READ_ONLY,
            'report_key' => null,
            'plan_feature' => $isMutating ? 'ai_actions' : 'ai_copilot',
            'requires_confirmation' => $isMutating,
        ];
    }

    public static function describePermission(string $permissionName): string
    {
        if (isset(self::PERMISSION_DESCRIPTIONS[$permissionName])) {
            return self::PERMISSION_DESCRIPTIONS[$permissionName];
        }

        return 'Standard StockMate permission: ' . str_replace('_', ' ', $permissionName) . '.';
    }

    /**
     * Determine which AI capabilities a given permission list unlocks (strictly without role-name shortcuts
     * unless $isSuperAdmin or $isRootAccountOwner is true).
     *
     * @param  array<int, string>  $effectivePermissions
     * @return array<string, array{granted: bool, missing_permissions: array<int, string>}>
     */
    public static function evaluateCapabilitiesFromPermissions(
        array $effectivePermissions,
        bool $isSuperAdmin = false,
        bool $isRootAccountOwner = false,
        array $entitlements = []
    ): array {
        $results = [];

        foreach (self::CAPABILITIES as $capKey => $meta) {
            if (! empty($meta['superadmin_only'])) {
                $results[$capKey] = [
                    'granted' => $isSuperAdmin,
                    'missing_permissions' => [],
                    'blocked_by_plan' => false,
                ];
                continue;
            }

            $planFeature = $meta['plan_feature'] ?? null;
            $planAllowed = $isSuperAdmin || $planFeature === null || (($entitlements[$planFeature] ?? false) === true);

            $required = $meta['required_permissions'] ?? [];
            $hasPerm = $isSuperAdmin
                || $isRootAccountOwner
                || empty($required)
                || ! empty(array_intersect($required, $effectivePermissions));

            $results[$capKey] = [
                'granted' => $planAllowed && $hasPerm,
                'has_permission' => $hasPerm,
                'blocked_by_plan' => ! $planAllowed,
                'missing_permissions' => $hasPerm ? [] : $required,
            ];
        }

        return $results;
    }

    /**
     * Produce canonical list of AI-relevant StockMate permissions with categories and descriptions.
     *
     * @return array<int, array{name: string, category: string, description: string, capability_keys: array<int, string>}>
     */
    public static function describeAllAiRelevantPermissions(): array
    {
        $permToCaps = [];
        foreach (self::CAPABILITIES as $capKey => $meta) {
            foreach ($meta['required_permissions'] ?? [] as $permName) {
                $permToCaps[$permName][] = $capKey;
            }
        }

        foreach (array_keys(self::PERMISSION_DESCRIPTIONS) as $permName) {
            if (! isset($permToCaps[$permName])) {
                $permToCaps[$permName] = [];
            }
        }

        $items = [];
        foreach ($permToCaps as $permName => $capKeys) {
            $items[] = [
                'name' => $permName,
                'category' => RoleTemplateRegistry::categorizePermission($permName),
                'description' => self::describePermission($permName),
                'capability_keys' => array_values(array_unique($capKeys)),
            ];
        }

        return $items;
    }

    /** @var array<string, array<string, mixed>> */
    private static array $requestSecCache = [];

    public static function flushSecurityContextCache(): void
    {
        self::$requestSecCache = [];
    }

    /**
     * Check effective permissions (role resolution minus subscription-restricted permissions).
     *
     * @return array{
     *   has_role: bool,
     *   role_name: ?string,
     *   is_super_admin: bool,
     *   is_root_owner: bool,
     *   effective_permissions: array<int, string>,
     *   restricted_permissions: array<int, string>,
     *   entitlements: array<string, bool>
     * }
     */
    public static function resolveSecurityContext(User $user): array
    {
        $requestId = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
        $cacheKey = $requestId . ':' . ($user->tenant_id ?? '') . ':' . $user->id;
        if (! app()->environment('testing') && isset(self::$requestSecCache[$cacheKey])) {
            return self::$requestSecCache[$cacheKey];
        }

        $resolved = $user->resolveEffectiveRoleCached();
        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $isRootOwner = ! $isSuperAdmin
            && ($resolved['has_role'] ?? false)
            && in_array(Role::ADMIN, $resolved['role_names'] ?? [], true);

        /** @var PlanFeatureService $planService */
        $planService = app(PlanFeatureService::class);
        $restricted = $planService->getRestrictedPermissions($user);
        $entitlements = $planService->getEffectiveEntitlements($user);

        $rolePerms = $resolved['permission_names'] ?? [];
        $effectivePerms = array_values(array_diff($rolePerms, $restricted));

        $result = [
            'has_role' => $isSuperAdmin || (bool) ($resolved['has_role'] ?? false),
            'role_name' => $resolved['role_names'][0] ?? null,
            'is_super_admin' => $isSuperAdmin,
            'is_root_owner' => $isRootOwner,
            'effective_permissions' => $effectivePerms,
            'restricted_permissions' => $restricted,
            'entitlements' => $entitlements,
            'can_view_cost' => ($isSuperAdmin || $isRootOwner)
                ? true
                : (! empty(array_intersect(['manage_products', 'manage_purchase', 'manage_reports', 'view_cost_margin_reports'], $effectivePerms))),
        ];

        if (! app()->environment('testing')) {
            if (count(self::$requestSecCache) > 64) {
                self::$requestSecCache = [];
            }
            self::$requestSecCache[$cacheKey] = $result;
        }

        return $result;
    }
}
