<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\ProfitCalculationService;

class ProfitLossTool implements AIToolInterface
{
    public function __construct(
        private readonly ProfitCalculationService $profitService,
        private readonly ToolArgumentValidator $validator,
    ) {
    }

    public function name(): string
    {
        return 'get_profit_and_loss';
    }

    public function description(): string
    {
        return 'Calculate deterministic Profit & Loss (revenue, COGS, gross profit, operating expenses, net profit) using StockMate ProfitCalculationService.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'yesterday', 'week', 'month', 'last_month', 'last_30_days', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_reports', 'view_profit_loss_reports', 'view_cost_margin_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'month');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);

        $pnl = $this->profitService->getProfitLossSummary(
            $range['start'],
            $range['end'],
            $scope['warehouse_id'],
            $scope['warehouse_ids']
        );

        $netSales = (float) ($pnl['Revenue'] ?? $pnl['net_sales'] ?? $pnl['total_sales'] ?? $pnl['sales'] ?? 0);

        $summary = sprintf(
            'P&L %s to %s: Net Sales %s%s, Gross Profit %s%s, Expenses %s%s, Net Profit %s%s.',
            $range['start'],
            $range['end'],
            $context->currencySymbol,
            number_format($netSales, 2),
            $context->currencySymbol,
            number_format((float) ($pnl['gross_profit'] ?? 0), 2),
            $context->currencySymbol,
            number_format((float) ($pnl['total_expenses'] ?? $pnl['expenses'] ?? 0), 2),
            $context->currencySymbol,
            number_format((float) ($pnl['net_profit'] ?? 0), 2),
        );

        return new ToolResultDTO(true, $this->name(), [
            'currency' => $context->currencySymbol,
            'period' => $range,
            'warehouse_id' => $scope['warehouse_id'],
            'pnl' => $pnl,
        ], $summary);
    }
}
