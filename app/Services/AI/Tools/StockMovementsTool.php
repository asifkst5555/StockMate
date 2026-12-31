<?php

namespace App\Services\AI\Tools;

use App\Models\StockMovement;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Illuminate\Support\Facades\Schema;

class StockMovementsTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_stock_movements';
    }

    public function description(): string
    {
        return 'Retrieve recent stock movement ledger entries (sales, purchases, transfers, adjustments) scoped to the authenticated store.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
                'product_id' => ['type' => 'integer'],
                'limit' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_products', 'view_products', 'view_operational_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        if (! Schema::hasTable('stock_movements')) {
            return new ToolResultDTO(true, $this->name(), ['movements' => []], 'Stock movements table not initialized.');
        }

        $range = $this->validator->resolveDateRange($arguments, 'week');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 15, 15, 30);

        $query = StockMovement::withoutGlobalScopes()
            ->where('tenant_id', $context->tenantId)
            ->with(['product:id,name,code', 'warehouse:id,name'])
            ->whereDate('created_at', '>=', $range['start'])
            ->whereDate('created_at', '<=', $range['end'])
            ->orderByDesc('id');

        if ($scope['warehouse_id'] !== null) {
            $query->where('warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null) {
            if ($scope['warehouse_ids'] === []) {
                return new ToolResultDTO(true, $this->name(), ['movements' => []], 'No accessible warehouses.');
            }
            $query->whereIn('warehouse_id', $scope['warehouse_ids']);
        }

        if (! empty($arguments['product_id']) && is_numeric($arguments['product_id'])) {
            $query->where('product_id', (int) $arguments['product_id']);
        }

        $rows = $query->limit($limit)->get()->map(fn (StockMovement $m) => [
            'id' => $m->id,
            'date' => $m->created_at?->toDateTimeString(),
            'product' => $m->product?->name ?? ("Product #{$m->product_id}"),
            'code' => $m->product?->code ?? '',
            'warehouse' => $m->warehouse?->name ?? ("Warehouse #{$m->warehouse_id}"),
            'type' => $m->type,
            'quantity_before' => $m->quantity_before,
            'quantity_change' => $m->quantity_change,
            'quantity_after' => $m->quantity_after,
            'reference_type' => $m->reference_type,
        ])->all();

        return new ToolResultDTO(
            true,
            $this->name(),
            ['period' => $range, 'movements' => $rows],
            sprintf('Retrieved %d stock movement records (%s to %s).', count($rows), $range['start'], $range['end'])
        );
    }
}
