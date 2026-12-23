<?php

namespace App\Services\Importing;

use App\Models\Expense;
use App\Models\ImportJob;
use App\Models\ImportJobRecord;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Reporting\ReportAuthorizationService;
use App\Services\StockMovementService;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ImportReconciliationService
{
    public function __construct(
        private ReportAuthorizationService $authService,
        private StockMovementService $stockMovementService
    ) {
    }

    /**
     * Generate a tenant/store-scoped reconciliation summary for a completed or partial ImportJob.
     */
    public function reconcileImportJob(ImportJob $job, User $actor): array
    {
        $this->authService->assertUserBelongsToStore($actor, (int) $job->store_id);
        $tenantId = (string) $job->tenant_id;

        $records = ImportJobRecord::withoutGlobalScope('tenant')
            ->where('import_job_id', $job->id)
            ->where('tenant_id', $tenantId)
            ->where('is_rolled_back', false)
            ->get();

        $summary = [
            'import_job_id' => $job->id,
            'module' => $job->module,
            'mode' => $job->mode,
            'total_rows' => $job->total_rows,
            'successful_rows' => $job->successful_rows,
            'failed_rows' => $job->failed_rows,
            'lineage_records_active' => $records->count(),
            'metrics' => [],
        ];

        if ($job->module === 'opening_stock') {
            $movements = StockMovement::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('reference_type', ImportJob::class)
                ->where('reference_id', $job->id)
                ->where('type', 'opening_stock')
                ->get();

            $summary['metrics'] = [
                'movement_count' => $movements->count(),
                'total_opening_qty' => (float) $movements->sum('quantity_delta'),
            ];
        } elseif ($job->module === 'sales') {
            $saleIds = $records->where('entity_type', Sale::class)->pluck('entity_id')->all();
            $sales = Sale::withoutGlobalScope('tenant')->whereIn('id', $saleIds)->get();
            $items = SaleItem::whereIn('sale_id', $saleIds)->get();

            $summary['metrics'] = [
                'sales_count' => $sales->count(),
                'sale_items_count' => $items->count(),
                'grand_total_sum' => round((float) $sales->sum('grand_total'), 2),
                'paid_amount_sum' => round((float) $sales->sum('paid_amount'), 2),
                'opening_balance_excluded' => $sales->filter(fn ($s) => str_starts_with((string) $s->reference_code, 'OB_CUST_'))->count(),
            ];
        } elseif ($job->module === 'purchases') {
            $purchaseIds = $records->where('entity_type', Purchase::class)->pluck('entity_id')->all();
            $purchases = Purchase::withoutGlobalScope('tenant')->whereIn('id', $purchaseIds)->get();

            $summary['metrics'] = [
                'purchases_count' => $purchases->count(),
                'grand_total_sum' => round((float) $purchases->sum('grand_total'), 2),
                'paid_amount_sum' => round((float) $purchases->sum('paid_amount'), 2),
            ];
        } elseif ($job->module === 'customers' && $job->mode === ImportModuleRegistry::MODE_OPENING_BALANCE) {
            $saleIds = $records->where('entity_type', Sale::class)->pluck('entity_id')->all();
            $sales = Sale::withoutGlobalScope('tenant')->whereIn('id', $saleIds)->get();
            $summary['metrics'] = [
                'opening_due_records' => $sales->count(),
                'opening_due_total' => round((float) $sales->sum('grand_total'), 2),
            ];
        } elseif ($job->module === 'suppliers' && $job->mode === ImportModuleRegistry::MODE_OPENING_BALANCE) {
            $purchaseIds = $records->where('entity_type', Purchase::class)->pluck('entity_id')->all();
            $purchases = Purchase::withoutGlobalScope('tenant')->whereIn('id', $purchaseIds)->get();
            $summary['metrics'] = [
                'opening_payable_records' => $purchases->count(),
                'opening_payable_total' => round((float) $purchases->sum('grand_total'), 2),
            ];
        }

        return $summary;
    }

    /**
     * Build a controlled compensating reversal callback for ImportLineageService::rollbackImportJob().
     */
    public function createCompensatingReversalHandler(): callable
    {
        return function (ImportJobRecord $record, ImportJob $job, User $actor): string {
            $tenantId = (string) $job->tenant_id;

            if ($record->entity_type === ManageStock::class) {
                $movement = StockMovement::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->where('reference_type', ImportJob::class)
                    ->where('reference_id', $job->id)
                    ->where('type', 'opening_stock')
                    ->first();

                if ($movement) {
                    $this->stockMovementService->decrease(
                        (int) $movement->warehouse_id,
                        (int) $movement->product_id,
                        (float) $movement->quantity_delta,
                        'opening_stock_reversal',
                        ImportJob::class,
                        (int) $job->id,
                        (float) $movement->unit_cost,
                        'Compensating reversal of Opening Stock Import #' . $job->id
                    );
                }

                return "STOCK_REV_{$job->id}_{$record->id}";
            }

            if ($record->entity_type === Sale::class) {
                $sale = Sale::withoutGlobalScope('tenant')->whereKey($record->entity_id)->lockForUpdate()->first();
                if ($sale) {
                    $hasLiveReturns = SaleReturn::withoutGlobalScope('tenant')->where('sale_id', $sale->id)->exists();
                    if ($hasLiveReturns) {
                        throw new UnprocessableEntityHttpException("Cannot reverse Sale #{$sale->id}: dependent returns exist.");
                    }
                    $saleUpdates = [
                        'grand_total' => 0,
                        'paid_amount' => 0,
                        'payment_status' => Sale::UNPAID,
                        'note' => trim(($sale->note ?? '') . " [REVERSED BY IMPORT ROLLBACK #{$job->id}]"),
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state')) {
                        $saleUpdates['lifecycle_state'] = 'reversed';
                        $saleUpdates['reversed_at'] = now();
                        $saleUpdates['lifecycle_reason'] = "Reversed by Import Rollback #{$job->id}";
                    }
                    $sale->update($saleUpdates);
                }

                return "SALE_VOID_{$job->id}_{$record->id}";
            }

            if ($record->entity_type === SalesPayment::class) {
                $payment = SalesPayment::whereKey($record->entity_id)->lockForUpdate()->first();
                if ($payment) {
                    $sale = Sale::withoutGlobalScope('tenant')->whereKey($payment->sale_id)->lockForUpdate()->first();
                    $amount = (float) $payment->amount;
                    $payment->update(['amount' => 0, 'received_amount' => 0]);
                    if ($sale) {
                        $newPaid = max(0, round((float) $sale->paid_amount - $amount, 2));
                        $sale->update([
                            'paid_amount' => $newPaid,
                            'payment_status' => $newPaid >= (float) $sale->grand_total ? Sale::PAID : ($newPaid > 0 ? Sale::PARTIAL_PAID : Sale::UNPAID),
                        ]);
                    }
                }

                return "PAY_REV_{$job->id}_{$record->id}";
            }

            if ($record->entity_type === Purchase::class) {
                $purchase = Purchase::withoutGlobalScope('tenant')->whereKey($record->entity_id)->lockForUpdate()->first();
                if ($purchase) {
                    $paymentService = app(\App\Services\SupplierLedger\PurchasePaymentService::class);
                    if ($record->action === ImportJobRecord::ACTION_UPDATED && ! empty($record->before_snapshot_json)) {
                        $afterSnapshot = is_array($record->after_snapshot_json) ? $record->after_snapshot_json : [];
                        if (! empty($afterSnapshot['ledger_payment_id'])) {
                            $payment = \App\Models\PurchasePayment::withoutGlobalScope('tenant')
                                ->whereKey((int) $afterSnapshot['ledger_payment_id'])
                                ->first();
                            if ($payment && ! $payment->is_reversed) {
                                $paymentService->reversePayment((int) $payment->id, "Reversed by Import Rollback #{$job->id}");
                            }
                        } else {
                            $purchase->update($record->before_snapshot_json);
                        }
                        return "PURCH_RESTORE_{$job->id}_{$record->id}";
                    }
                    $hasReturns = PurchaseReturn::withoutGlobalScope('tenant')->where('purchase_id', $purchase->id)->exists();
                    if ($hasReturns) {
                        throw new UnprocessableEntityHttpException("Cannot reverse Purchase #{$purchase->id}: dependent returns exist.");
                    }
                    $activeAllocations = \App\Models\PurchasePaymentAllocation::withoutGlobalScope('tenant')
                        ->where('purchase_id', $purchase->id)
                        ->where('is_reversed', false)
                        ->whereNull('reverses_allocation_id')
                        ->get();
                    foreach ($activeAllocations as $allocation) {
                        $payment = \App\Models\PurchasePayment::withoutGlobalScope('tenant')
                            ->whereKey($allocation->purchase_payment_id)
                            ->first();
                        if ($payment && ! $payment->is_reversed) {
                            $otherActiveCount = \App\Models\PurchasePaymentAllocation::withoutGlobalScope('tenant')
                                ->where('purchase_payment_id', $payment->id)
                                ->where('id', '!=', $allocation->id)
                                ->where('is_reversed', false)
                                ->count();
                            if ($otherActiveCount === 0) {
                                $paymentService->reversePayment((int) $payment->id, "Reversed by Import Rollback #{$job->id}");
                            } else {
                                $paymentService->reverseAllocation((int) $allocation->id, "Reversed by Import Rollback #{$job->id}");
                            }
                        } elseif (! $allocation->is_reversed) {
                            $paymentService->reverseAllocation((int) $allocation->id, "Reversed by Import Rollback #{$job->id}");
                        }
                    }
                    $purchaseUpdates = [
                        'grand_total' => 0,
                        'paid_amount' => 0,
                        'payment_status' => Purchase::UNPAID,
                        'notes' => trim(($purchase->notes ?? '') . " [REVERSED BY IMPORT ROLLBACK #{$job->id}]"),
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('purchases', 'lifecycle_state')) {
                        $purchaseUpdates['lifecycle_state'] = 'reversed';
                        $purchaseUpdates['reversed_at'] = now();
                        $purchaseUpdates['lifecycle_reason'] = "Reversed by Import Rollback #{$job->id}";
                    }
                    $purchase->update($purchaseUpdates);
                }

                return "PURCH_VOID_{$job->id}_{$record->id}";
            }

            if ($record->entity_type === Expense::class) {
                $expense = Expense::withoutGlobalScope('tenant')->whereKey($record->entity_id)->lockForUpdate()->first();
                if ($expense) {
                    $expUpdates = [
                        'amount' => 0,
                        'details' => trim(($expense->details ?? '') . " [REVERSED BY IMPORT ROLLBACK #{$job->id}]"),
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('expenses', 'lifecycle_state')) {
                        $expUpdates['lifecycle_state'] = 'reversed';
                        $expUpdates['reversed_at'] = now();
                        $expUpdates['lifecycle_reason'] = "Reversed by Import Rollback #{$job->id}";
                    }
                    $expense->update($expUpdates);
                }

                return "EXP_VOID_{$job->id}_{$record->id}";
            }

            if ($record->entity_type === POSRegister::class) {
                $reg = POSRegister::withoutGlobalScope('tenant')->whereKey($record->entity_id)->lockForUpdate()->first();
                if ($reg) {
                    $reg->update([
                        'total_sale' => 0,
                        'total_return' => 0,
                        'total_amount' => 0,
                        'notes' => trim(($reg->notes ?? '') . " [REVERSED BY IMPORT ROLLBACK #{$job->id}]"),
                    ]);
                }

                return "REG_VOID_{$job->id}_{$record->id}";
            }

            return "LINEAGE_REV_{$job->id}_{$record->id}";
        };
    }
}
