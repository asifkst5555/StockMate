<?php

namespace App\Services\AI\Tools;

use App\Models\Product;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\ProfitCalculationService;

class BusinessOverviewTool implements AIToolInterface
{
    public function __construct(
        private readonly SalesSummaryTool $salesTool,
        private readonly InventoryHealthTool $inventoryTool,
        private readonly ExpenseSummaryTool $expenseTool,
        private readonly ProfitCalculationService $profitService,
        private readonly ToolArgumentValidator $validator,
    ) {
    }

    public function name(): string
    {
        return 'get_business_overview';
    }

    public function description(): string
    {
        return 'Produce a comprehensive executive store performance overview combining sales, inventory alerts, expenses, and (when authorized) Profit & Loss.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'yesterday', 'week', 'month', 'last_30_days']],
                'warehouse_id' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_dashboard', 'manage_reports', 'view_sales_reports', 'view_operational_reports', 'manage_sale'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'today');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $registry = app(ToolRegistry::class);

        $canSales = $registry->userCanExecute($this->salesTool, $context);
        $canInventory = $registry->userCanExecute($this->inventoryTool, $context);
        $canExpenses = $registry->userCanExecute($this->expenseTool, $context);

        $sales = $canSales ? $this->salesTool->execute($arguments, $context)->data : null;
        $inventory = $canInventory ? $this->inventoryTool->execute(['limit' => 5] + $arguments, $context)->data : null;
        $expenses = $canExpenses ? $this->expenseTool->execute($arguments, $context)->data : null;

        $sec = AiPermissionRegistry::resolveSecurityContext($context->user);
        $pnlTool = $registry->get('get_profit_and_loss');
        $canViewPnl = $pnlTool
            ? $registry->userCanExecute($pnlTool, $context)
            : ($sec['is_super_admin']
                || $sec['is_root_owner']
                || ! empty(array_intersect(['manage_reports', 'view_profit_loss_reports', 'view_cost_margin_reports'], $sec['effective_permissions']))
                || $sec['can_view_cost']);

        $pnl = null;
        if ($canViewPnl) {
            $pnl = $this->profitService->getProfitLossSummary(
                $range['start'],
                $range['end'],
                $scope['warehouse_id'],
                $scope['warehouse_ids']
            );
        }

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'store' => $context->storeName,
                'currency' => $context->currencySymbol,
                'period' => $range,
                'sales' => $canSales ? ($sales['metrics'] ?? []) : null,
                'sales_comparison' => $canSales ? ($sales['comparison'] ?? null) : null,
                'sales_redacted_by_rbac' => ! $canSales,
                'expenses_total' => $canExpenses ? ($expenses['total_expenses'] ?? 0) : null,
                'expenses_redacted_by_rbac' => ! $canExpenses,
                'low_stock_count' => $canInventory ? ($inventory['low_stock_count'] ?? 0) : null,
                'out_of_stock_count' => $canInventory ? ($inventory['out_of_stock_count'] ?? 0) : null,
                'inventory_redacted_by_rbac' => ! $canInventory,
                'pnl' => $pnl,
                'pnl_redacted_by_rbac' => ! $canViewPnl,
            ],
            sprintf('Executive overview prepared for %s (%s to %s).', $context->storeName, $range['start'], $range['end'])
        );
    }
}
