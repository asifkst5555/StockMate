<?php

namespace App\Services\AI\Tools;

use App\Models\Product;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryHealthTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_inventory_alerts';
    }

    public function description(): string
    {
        return 'Get current stock overview, low-stock items, out-of-stock products, slow-moving SKUs, and restock quantity recommendations based on recent sales velocity.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'focus' => [
                    'type' => 'string',
                    'enum' => ['all', 'low_stock', 'out_of_stock', 'slow_moving', 'restock'],
                ],
                'warehouse_id' => ['type' => 'integer'],
                'slow_days' => ['type' => 'integer', 'description' => 'Lookback days for slow-moving check (default 30)'],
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
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 15, 15, 30);
        $slowDays = max(7, min(180, (int) ($arguments['slow_days'] ?? 30)));
        $focus = (string) ($arguments['focus'] ?? 'all');

        $stockBase = DB::table('manage_stocks')
            ->join('products', 'products.id', '=', 'manage_stocks.product_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'manage_stocks.warehouse_id')
            ->where('manage_stocks.tenant_id', $context->tenantId)
            ->where('products.tenant_id', $context->tenantId);

        if ($scope['warehouse_id'] !== null) {
            $stockBase->where('manage_stocks.warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null) {
            if ($scope['warehouse_ids'] === []) {
                return new ToolResultDTO(true, $this->name(), ['low_stock' => [], 'out_of_stock' => []], 'No accessible warehouses.');
            }
            $stockBase->whereIn('manage_stocks.warehouse_id', $scope['warehouse_ids']);
        }

        $allRows = $stockBase->selectRaw(
            'products.id as product_id, products.name as product_name, products.code, ' .
            'products.stock_alert as stock_alert, ' .
            'products.product_price, warehouses.id as warehouse_id, warehouses.name as warehouse_name, ' .
            'manage_stocks.quantity'
        )->get();

        $outOfStock = $allRows->filter(fn ($r) => (float) $r->quantity <= 0)->take($limit)->values()
            ->map(fn ($r) => $this->formatRow($r))->all();

        $lowStock = $allRows->filter(fn ($r) => (float) $r->quantity > 0 && (float) $r->stock_alert > 0 && (float) $r->quantity <= (float) $r->stock_alert)
            ->take($limit)->values()->map(fn ($r) => $this->formatRow($r))->all();

        $slowMoving = [];
        $restock = [];

        if (in_array($focus, ['all', 'slow_moving', 'restock'], true) && Schema::hasTable('sale_items') && Schema::hasTable('sales')) {
            $since = Carbon::now()->subDays($slowDays)->toDateString();
            $soldQuery = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.tenant_id', $context->tenantId)
                ->whereDate('sales.date', '>=', $since);
            if (Schema::hasColumn('sales', 'lifecycle_state')) {
                $soldQuery->where(function ($q) {
                    $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            }
            if ($scope['warehouse_id'] !== null) {
                $soldQuery->where('sales.warehouse_id', $scope['warehouse_id']);
            } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
                $soldQuery->whereIn('sales.warehouse_id', $scope['warehouse_ids']);
            }
            $soldMap = $soldQuery
                ->selectRaw('sale_items.product_id, SUM(COALESCE(sale_items.quantity, 0)) as sold_qty')
                ->groupBy('sale_items.product_id')
                ->pluck('sold_qty', 'product_id')
                ->all();

            if (in_array($focus, ['all', 'slow_moving'], true)) {
                $slowMoving = $allRows->filter(fn ($r) => (float) $r->quantity > 0 && (float) ($soldMap[$r->product_id] ?? 0) <= 0)
                    ->take($limit)->values()->map(fn ($r) => $this->formatRow($r))->all();
            }

            if (in_array($focus, ['all', 'restock'], true)) {
                $targetCoverDays = 14;
                $restock = $allRows->filter(function ($r) use ($soldMap, $slowDays, $targetCoverDays) {
                    $avgDaily = ((float) ($soldMap[$r->product_id] ?? 0)) / $slowDays;
                    $needed = max((float) $r->stock_alert, $avgDaily * $targetCoverDays);

                    return $needed > (float) $r->quantity;
                })->take($limit)->values()->map(function ($r) use ($soldMap, $slowDays) {
                    $avgDaily = round(((float) ($soldMap[$r->product_id] ?? 0)) / $slowDays, 2);
                    $recommendedOrder = (int) ceil(max((float) $r->stock_alert * 2, $avgDaily * 14) - (float) $r->quantity);

                    return array_merge($this->formatRow($r), [
                        'avg_daily_sales' => $avgDaily,
                        'recommended_restock_qty' => max(1, $recommendedOrder),
                    ]);
                })->all();
            }
        }

        $canViewCost = \App\Services\AI\Security\AiPermissionRegistry::resolveSecurityContext($context->user)['can_view_cost']
            && Product::canViewProductCost($context->user);
        $summary = sprintf(
            'Stock check: %d SKUs tracked, %d out of stock, %d low stock, %d slow-moving (%d days).',
            $allRows->count(),
            count($outOfStock),
            count($lowStock),
            count($slowMoving),
            $slowDays
        );

        return new ToolResultDTO(true, $this->name(), [
            'total_stock_rows' => $allRows->count(),
            'out_of_stock_count' => $allRows->filter(fn ($r) => (float) $r->quantity <= 0)->count(),
            'low_stock_count' => $allRows->filter(fn ($r) => (float) $r->quantity > 0 && (float) $r->stock_alert > 0 && (float) $r->quantity <= (float) $r->stock_alert)->count(),
            'out_of_stock' => $outOfStock,
            'low_stock' => $lowStock,
            'slow_moving' => $slowMoving,
            'restock_recommendations' => $restock,
            'cost_hidden_by_rbac' => ! $canViewCost,
        ], $summary);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRow(object $row): array
    {
        return [
            'product_id' => (int) $row->product_id,
            'name' => (string) $row->product_name,
            'code' => (string) $row->code,
            'warehouse_id' => (int) ($row->warehouse_id ?? 0),
            'warehouse' => (string) ($row->warehouse_name ?? ''),
            'quantity' => round((float) $row->quantity, 2),
            'stock_alert' => round((float) $row->stock_alert, 2),
            'price' => round((float) ($row->product_price ?? 0), 2),
        ];
    }
}
