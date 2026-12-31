<?php

namespace App\Services\AI\Tools;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class SalesSummaryTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_sales_summary';
    }

    public function description(): string
    {
        return 'Get deterministic sales totals, order count, average order value, paid vs due amounts, sales returns, and comparison vs previous period for the active store.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => [
                    'type' => 'string',
                    'enum' => ['today', 'yesterday', 'week', 'month', 'last_month', 'last_30_days', 'custom'],
                    'description' => 'Preset date range.',
                ],
                'start_date' => ['type' => 'string', 'description' => 'Optional YYYY-MM-DD start date'],
                'end_date' => ['type' => 'string', 'description' => 'Optional YYYY-MM-DD end date'],
                'warehouse_id' => ['type' => 'integer', 'description' => 'Optional authorized warehouse ID'],
                'compare_previous' => ['type' => 'boolean', 'description' => 'Compare against equal previous period'],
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
        $range = $this->validator->resolveDateRange($arguments, 'today');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $current = $this->aggregatePeriod($context, $range['start'], $range['end'], $scope['warehouse_id'], $scope['warehouse_ids']);

        $comparison = null;
        if (! array_key_exists('compare_previous', $arguments) || (bool) $arguments['compare_previous']) {
            $prevEnd = Carbon::parse($range['start'])->subDay();
            $prevStart = $prevEnd->copy()->subDays($range['days'] - 1);
            $prev = $this->aggregatePeriod(
                $context,
                $prevStart->toDateString(),
                $prevEnd->toDateString(),
                $scope['warehouse_id'],
                $scope['warehouse_ids']
            );
            $delta = round($current['net_sales'] - $prev['net_sales'], 2);
            $pct = $prev['net_sales'] > 0
                ? round(($delta / $prev['net_sales']) * 100, 2)
                : ($current['net_sales'] > 0 ? 100.0 : 0.0);

            $comparison = [
                'previous_start' => $prevStart->toDateString(),
                'previous_end' => $prevEnd->toDateString(),
                'previous_net_sales' => $prev['net_sales'],
                'previous_orders_count' => $prev['orders_count'],
                'net_sales_delta' => $delta,
                'net_sales_change_pct' => $pct,
            ];
        }

        $data = [
            'currency' => $context->currencySymbol,
            'period' => $range,
            'warehouse_id' => $scope['warehouse_id'],
            'metrics' => $current,
            'comparison' => $comparison,
        ];

        $summary = sprintf(
            'Sales %s to %s: %d orders, gross %s%s, returns %s%s, net %s%s.',
            $range['start'],
            $range['end'],
            $current['orders_count'],
            $context->currencySymbol,
            number_format($current['gross_sales'], 2),
            $context->currencySymbol,
            number_format($current['returns_total'], 2),
            $context->currencySymbol,
            number_format($current['net_sales'], 2),
        );

        return new ToolResultDTO(true, $this->name(), $data, $summary);
    }

    /**
     * @param  array<int, int>|null  $warehouseIds
     * @return array<string, int|float>
     */
    private function aggregatePeriod(
        AICopilotContext $context,
        string $start,
        string $end,
        ?int $warehouseId,
        ?array $warehouseIds
    ): array {
        $saleQuery = Sale::withoutGlobalScopes()
            ->where('tenant_id', $context->tenantId)
            ->whereDate('date', '>=', $start)
            ->whereDate('date', '<=', $end);

        if (Schema::hasColumn('sales', 'lifecycle_state')) {
            $saleQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }

        if ($warehouseId !== null) {
            $saleQuery->where('warehouse_id', $warehouseId);
        } elseif ($warehouseIds !== null) {
            if ($warehouseIds === []) {
                return ['orders_count' => 0, 'gross_sales' => 0.0, 'paid_total' => 0.0, 'due_total' => 0.0, 'returns_total' => 0.0, 'net_sales' => 0.0, 'average_order_value' => 0.0];
            }
            $saleQuery->whereIn('warehouse_id', $warehouseIds);
        }

        $ordersCount = (int) (clone $saleQuery)->count();
        $grossSales = round((float) (clone $saleQuery)->sum('grand_total'), 2);
        $paidTotal = round((float) (clone $saleQuery)->sum('paid_amount'), 2);
        $dueTotal = round(max(0.0, $grossSales - $paidTotal), 2);

        $returnsTotal = 0.0;
        if (Schema::hasTable('sales_return')) {
            $retQuery = SaleReturn::withoutGlobalScopes()
                ->where('tenant_id', $context->tenantId)
                ->whereDate('date', '>=', $start)
                ->whereDate('date', '<=', $end);

            if (Schema::hasColumn('sales_return', 'lifecycle_state')) {
                $retQuery->where(function ($q) {
                    $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('lifecycle_state');
                });
            }
            if ($warehouseId !== null) {
                $retQuery->where('warehouse_id', $warehouseId);
            } elseif ($warehouseIds !== null) {
                $retQuery->whereIn('warehouse_id', $warehouseIds);
            }
            $returnsTotal = round((float) $retQuery->sum('grand_total'), 2);
        }

        $netSales = round($grossSales - $returnsTotal, 2);

        return [
            'orders_count' => $ordersCount,
            'gross_sales' => $grossSales,
            'paid_total' => $paidTotal,
            'due_total' => $dueTotal,
            'returns_total' => $returnsTotal,
            'net_sales' => $netSales,
            'average_order_value' => $ordersCount > 0 ? round($grossSales / $ordersCount, 2) : 0.0,
        ];
    }
}
