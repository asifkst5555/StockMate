<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\Reporting\WarehouseInventoryValuationService;

class WarehouseValuationTool implements AIToolInterface
{
    public function __construct(
        private readonly WarehouseInventoryValuationService $valuationService,
        private readonly ToolArgumentValidator $validator,
    ) {
    }

    public function name(): string
    {
        return 'get_warehouse_valuation';
    }

    public function description(): string
    {
        return 'Calculate deterministic warehouse inventory cost valuation across authorized warehouses (cost x quantity).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'warehouse_id' => ['type' => 'integer', 'description' => 'Optional authorized warehouse ID'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['view_cost_margin_reports', 'view_warehouse_valuation_reports', 'view_stock_valuation_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $valuation = $this->valuationService->getValuation($context->user, $scope['warehouse_id']);

        $totalValue = (float) ($valuation['all_warehouses_total_cost'] ?? 0);
        $totalQty = (float) ($valuation['all_warehouses_total_quantity'] ?? 0);

        return new ToolResultDTO(
            true,
            $this->name(),
            $valuation,
            sprintf(
                'Inventory cost valuation: %s%s across %.2f units.',
                $context->currencySymbol,
                number_format($totalValue, 2),
                $totalQty
            )
        );
    }
}
