<?php

namespace App\Services\AI\Tools;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurchaseAndSupplierTool implements AIToolInterface
{
    public function __construct(private readonly ToolArgumentValidator $validator)
    {
    }

    public function name(): string
    {
        return 'get_purchase_and_supplier_summary';
    }

    public function description(): string
    {
        return 'Summarize purchases, pending/unpaid purchase orders, and supplier volume/dues for the store.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'last_month', 'last_30_days', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
                'limit' => ['type' => 'integer'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_purchase', 'view_purchase', 'manage_suppliers', 'view_suppliers', 'view_cost_margin_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'month');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $limit = $this->validator->clampLimit($arguments['limit'] ?? 10, 10, 20);

        $excludedPurchaseIds = Schema::hasTable('supplier_ledger_exclusions')
            ? DB::table('supplier_ledger_exclusions')
                ->where('record_table', 'purchases')
                ->pluck('record_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $purchaseQuery = Purchase::withoutGlobalScopes()
            ->where('tenant_id', $context->tenantId)
            ->whereDate('date', '>=', $range['start'])
            ->whereDate('date', '<=', $range['end']);

        if (! empty($excludedPurchaseIds)) {
            $purchaseQuery->whereNotIn('id', $excludedPurchaseIds);
        }

        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $purchaseQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }

        if ($scope['warehouse_id'] !== null) {
            $purchaseQuery->where('warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null) {
            if ($scope['warehouse_ids'] === []) {
                return new ToolResultDTO(
                    true,
                    $this->name(),
                    [
                        'currency' => $context->currencySymbol,
                        'period' => $range,
                        'purchases_count' => 0,
                        'total_amount' => 0.0,
                        'paid_amount' => 0.0,
                        'due_amount' => 0.0,
                        'pending_purchases' => [],
                        'suppliers' => [],
                    ],
                    'No accessible warehouses for purchase lookup.'
                );
            }
            $purchaseQuery->whereIn('warehouse_id', $scope['warehouse_ids']);
        }

        $totalAmount = round((float) (clone $purchaseQuery)->sum('grand_total'), 2);
        $paidAmount = round((float) (clone $purchaseQuery)->sum('paid_amount'), 2);
        $dueAmount = round(max(0.0, $totalAmount - $paidAmount), 2);
        $count = (int) (clone $purchaseQuery)->count();

        $pendingQuery = Purchase::withoutGlobalScopes()
            ->where('tenant_id', $context->tenantId)
            ->whereColumn('paid_amount', '<', 'grand_total')
            ->with('supplier:id,name')
            ->orderByDesc('id');

        if (! empty($excludedPurchaseIds)) {
            $pendingQuery->whereNotIn('id', $excludedPurchaseIds);
        }
        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $pendingQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if ($scope['warehouse_id'] !== null) {
            $pendingQuery->where('warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
            $pendingQuery->whereIn('warehouse_id', $scope['warehouse_ids']);
        }

        $pendingPurchases = $pendingQuery
            ->limit($limit)
            ->get()
            ->map(fn (Purchase $p) => [
                'id' => $p->id,
                'reference_code' => $p->reference_code,
                'date' => (string) $p->date,
                'supplier' => $p->supplier?->name ?? 'Unknown',
                'grand_total' => round((float) $p->grand_total, 2),
                'paid_amount' => round((float) ($p->paid_amount ?? 0), 2),
                'due_amount' => round(max(0.0, (float) $p->grand_total - (float) ($p->paid_amount ?? 0)), 2),
            ])->all();

        $returnsBySupplier = [];
        if (
            Schema::hasTable('purchases_return')
            && Schema::hasColumn('purchases_return', 'supplier_id')
            && Schema::hasColumn('purchases_return', 'grand_total')
        ) {
            $retQuery = DB::table('purchases_return')
                ->where('tenant_id', $context->tenantId)
                ->whereNotNull('supplier_id');
            if (Schema::hasColumn('purchases_return', 'lifecycle_state')) {
                $retQuery->where(function ($q) {
                    $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('lifecycle_state');
                });
            }
            if ($scope['warehouse_id'] !== null && Schema::hasColumn('purchases_return', 'warehouse_id')) {
                $retQuery->where('warehouse_id', $scope['warehouse_id']);
            } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== [] && Schema::hasColumn('purchases_return', 'warehouse_id')) {
                $retQuery->whereIn('warehouse_id', $scope['warehouse_ids']);
            }
            $paidExpr = Schema::hasColumn('purchases_return', 'paid_amount') ? 'COALESCE(paid_amount, 0)' : '0';
            $returnsBySupplier = $retQuery
                ->selectRaw("supplier_id, SUM(COALESCE(grand_total, 0) - {$paidExpr}) as net_return_credit")
                ->groupBy('supplier_id')
                ->pluck('net_return_credit', 'supplier_id')
                ->all();
        }

        $topSuppliers = DB::table('suppliers')
            ->leftJoin('purchases', function ($join) use ($context, $scope, $excludedPurchaseIds) {
                $join->on('purchases.supplier_id', '=', 'suppliers.id')
                    ->where('purchases.tenant_id', '=', $context->tenantId);
                if (! empty($excludedPurchaseIds)) {
                    $join->whereNotIn('purchases.id', $excludedPurchaseIds);
                }
                if ($scope['warehouse_id'] !== null) {
                    $join->where('purchases.warehouse_id', '=', $scope['warehouse_id']);
                } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
                    $join->whereIn('purchases.warehouse_id', $scope['warehouse_ids']);
                }
                if (Schema::hasColumn('purchases', 'lifecycle_state')) {
                    $join->where(function ($q) {
                        $q->whereNotIn('purchases.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                            ->orWhereNull('purchases.lifecycle_state');
                    });
                }
            })
            ->where('suppliers.tenant_id', $context->tenantId)
            ->selectRaw(
                'suppliers.id, suppliers.name, COUNT(purchases.id) as purchase_count, ' .
                'COALESCE(SUM(purchases.grand_total), 0) as total_purchased, ' .
                'COALESCE(SUM(purchases.paid_amount), 0) as total_paid'
            )
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderByDesc('total_purchased')
            ->limit($limit)
            ->get()
            ->map(function ($s) use ($returnsBySupplier) {
                $returnCredit = (float) ($returnsBySupplier[$s->id] ?? 0.0);
                $rawDue = (float) $s->total_purchased - (float) $s->total_paid - $returnCredit;

                return [
                    'supplier_id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'purchase_count' => (int) $s->purchase_count,
                    'total_purchased' => round((float) $s->total_purchased, 2),
                    'outstanding_due' => round(max(0.0, $rawDue), 2),
                ];
            })->all();

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'currency' => $context->currencySymbol,
                'period' => $range,
                'purchases_count' => $count,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'due_amount' => $dueAmount,
                'pending_purchases' => $pendingPurchases,
                'suppliers' => $topSuppliers,
            ],
            sprintf(
                'Purchases %s to %s: %d POs totaling %s%s (%s%s due).',
                $range['start'],
                $range['end'],
                $count,
                $context->currencySymbol,
                number_format($totalAmount, 2),
                $context->currencySymbol,
                number_format($dueAmount, 2)
            )
        );
    }
}
