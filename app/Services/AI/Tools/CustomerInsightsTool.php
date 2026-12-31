<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerInsightsTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_customer_insights';
    }

    public function description(): string
    {
        return 'Retrieve repeat-customer statistics, top buyers by spend or order count, and customer purchase history.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'description' => 'Optional customer name or phone'],
                'period' => ['type' => 'string', 'enum' => ['week', 'month', 'last_30_days', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer', 'description' => 'Optional authorized warehouse ID'],
                'limit' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_customers', 'view_customers', 'view_customer_supplier_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'last_30_days');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 10, 10, 20);
        $search = $this->validator->sanitizeSearch($arguments['search'] ?? '');

        $totalCustomers = (int) DB::table('customers')->where('tenant_id', $context->tenantId)->count();

        if ($scope['warehouse_ids'] === []) {
            return new ToolResultDTO(
                true,
                $this->name(),
                [
                    'currency' => $context->currencySymbol,
                    'period' => $range,
                    'warehouse_id' => $scope['warehouse_id'],
                    'total_customers' => $totalCustomers,
                    'repeat_buyers_in_top_list' => 0,
                    'top_customers' => [],
                ],
                'No accessible warehouses for customer sales lookup.'
            );
        }

        $topQuery = DB::table('customers')
            ->join('sales', 'sales.customer_id', '=', 'customers.id')
            ->where('customers.tenant_id', $context->tenantId)
            ->where('sales.tenant_id', $context->tenantId)
            ->whereDate('sales.date', '>=', $range['start'])
            ->whereDate('sales.date', '<=', $range['end']);

        if ($scope['warehouse_id'] !== null) {
            $topQuery->where('sales.warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
            $topQuery->whereIn('sales.warehouse_id', $scope['warehouse_ids']);
        }

        if (Schema::hasColumn('sales', 'lifecycle_state')) {
            $topQuery->where(function ($q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }

        if ($search !== '') {
            $topQuery->where(function ($q) use ($search) {
                $q->where('customers.name', 'like', "%{$search}%")
                    ->orWhere('customers.phone', 'like', "%{$search}%");
            });
        }

        $topBuyers = $topQuery
            ->selectRaw('customers.id, customers.name, customers.phone, COUNT(sales.id) as orders_count, SUM(COALESCE(sales.grand_total, 0)) as total_spent, SUM(COALESCE(sales.paid_amount, 0)) as total_paid')
            ->groupBy('customers.id', 'customers.name', 'customers.phone')
            ->orderByDesc('total_spent')
            ->limit($limit)
            ->get()
            ->map(fn ($c) => [
                'customer_id' => (int) $c->id,
                'name' => (string) $c->name,
                'phone' => (string) ($c->phone ?? ''),
                'orders_count' => (int) $c->orders_count,
                'is_repeat' => (int) $c->orders_count > 1,
                'total_spent' => round((float) $c->total_spent, 2),
                'due_amount' => round(max(0.0, (float) $c->total_spent - (float) $c->total_paid), 2),
            ])->all();

        $repeatCount = collect($topBuyers)->where('is_repeat', true)->count();

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'currency' => $context->currencySymbol,
                'period' => $range,
                'total_customers' => $totalCustomers,
                'repeat_buyers_in_top_list' => $repeatCount,
                'top_customers' => $topBuyers,
            ],
            sprintf('Customer insights (%s to %s): %d total customers, %d active buyers returned.', $range['start'], $range['end'], $totalCustomers, count($topBuyers))
        );
    }
}
