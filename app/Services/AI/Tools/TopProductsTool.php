<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TopProductsTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_top_selling_products';
    }

    public function description(): string
    {
        return 'List top-selling products ranked by units sold or revenue for the selected date range and warehouse.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'last_30_days', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
                'sort_by' => ['type' => 'string', 'enum' => ['quantity', 'revenue']],
                'limit' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_reports', 'view_sales_reports', 'view_sale', 'manage_sale'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'month');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 10, 10, 25);
        $sortBy = ($arguments['sort_by'] ?? 'quantity') === 'revenue' ? 'revenue' : 'quantity';

        $query = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.tenant_id', $context->tenantId)
            ->where('products.tenant_id', $context->tenantId)
            ->whereDate('sales.date', '>=', $range['start'])
            ->whereDate('sales.date', '<=', $range['end']);

        if (Schema::hasColumn('sales', 'lifecycle_state')) {
            $query->where(function ($q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }

        if ($scope['warehouse_id'] !== null) {
            $query->where('sales.warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null) {
            if ($scope['warehouse_ids'] === []) {
                return new ToolResultDTO(true, $this->name(), ['items' => [], 'period' => $range], 'No accessible warehouses.');
            }
            $query->whereIn('sales.warehouse_id', $scope['warehouse_ids']);
        }

        $rows = $query->selectRaw(
            'products.id as product_id, products.name as product_name, products.code as code, ' .
            'SUM(COALESCE(sale_items.quantity, 0)) as units_sold, ' .
            'SUM(COALESCE(sale_items.sub_total, 0)) as revenue'
        )
            ->groupBy('products.id', 'products.name', 'products.code')
            ->orderByDesc($sortBy === 'revenue' ? 'revenue' : 'units_sold')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'name' => (string) $r->product_name,
                'code' => (string) $r->code,
                'units_sold' => round((float) $r->units_sold, 2),
                'revenue' => round((float) $r->revenue, 2),
            ])
            ->all();

        return new ToolResultDTO(
            true,
            $this->name(),
            ['currency' => $context->currencySymbol, 'period' => $range, 'items' => $rows],
            sprintf('Retrieved top %d selling products (%s to %s).', count($rows), $range['start'], $range['end'])
        );
    }
}
