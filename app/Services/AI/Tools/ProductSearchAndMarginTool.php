<?php

namespace App\Services\AI\Tools;

use App\Models\Product;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Illuminate\Support\Facades\DB;

class ProductSearchAndMarginTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'search_products_info';
    }

    public function description(): string
    {
        return 'Search products by name or code, showing selling price, stock quantity, and (only when permitted) unit cost and profit margin.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'description' => 'Product name or SKU/code fragment'],
                'warehouse_id' => ['type' => 'integer'],
                'limit' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_products', 'view_products', 'view_pos_screen', 'manage_pos_screen'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $search = $this->validator->sanitizeSearch($arguments['search'] ?? '');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 10, 10, 25);
        $canViewCost = \App\Services\AI\Security\AiPermissionRegistry::resolveSecurityContext($context->user)['can_view_cost']
            && Product::canViewProductCost($context->user);

        $query = Product::withoutGlobalScopes()
            ->where('products.tenant_id', $context->tenantId)
            ->leftJoin('manage_stocks', function ($join) use ($scope, $context) {
                $join->on('manage_stocks.product_id', '=', 'products.id')
                    ->where('manage_stocks.tenant_id', '=', $context->tenantId);
                if ($scope['warehouse_id'] !== null) {
                    $join->where('manage_stocks.warehouse_id', '=', $scope['warehouse_id']);
                } elseif (is_array($scope['warehouse_ids']) && $scope['warehouse_ids'] !== []) {
                    $join->whereIn('manage_stocks.warehouse_id', $scope['warehouse_ids']);
                }
            })
            ->selectRaw(
                'products.id, products.name, products.code, products.product_price, ' .
                'products.product_cost, products.stock_alert, COALESCE(SUM(manage_stocks.quantity), 0) as total_stock'
            )
            ->groupBy(
                'products.id',
                'products.name',
                'products.code',
                'products.product_price',
                'products.product_cost',
                'products.stock_alert'
            );

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.code', 'like', "%{$search}%");
            });
        }

        $items = $query->orderBy('products.name')->limit($limit)->get()->map(function ($p) use ($canViewCost) {
            $price = round((float) ($p->product_price ?? 0), 2);
            $row = [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'code' => (string) $p->code,
                'selling_price' => $price,
                'stock_quantity' => round((float) $p->total_stock, 2),
                'stock_alert' => (float) ($p->stock_alert ?? 0),
            ];

            if ($canViewCost) {
                $cost = round((float) ($p->product_cost ?? 0), 2);
                $row['unit_cost'] = $cost;
                $row['unit_profit'] = round($price - $cost, 2);
                $row['margin_pct'] = $price > 0 ? round((($price - $cost) / $price) * 100, 2) : 0.0;
            }

            return $row;
        })->all();

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'currency' => $context->currencySymbol,
                'cost_included' => $canViewCost,
                'products' => $items,
            ],
            sprintf('Found %d matching products.', count($items))
        );
    }
}
