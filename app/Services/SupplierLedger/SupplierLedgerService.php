<?php

namespace App\Services\SupplierLedger;

use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Authoritative Option B+ read model, locking hierarchy, header sync,
 * historical exclusion awareness, and SQL invariant verifier for Suppliers.
 */
class SupplierLedgerService
{
    public const EPSILON = 0.01;

    /**
     * Deterministic lock hierarchy per Phase 3.2.2/3.2.3:
     * Supplier -> Purchases (ASC) -> PurchaseReturns (ASC) -> purchase_payments (ASC) -> purchase_payment_allocations (ASC).
     *
     * @return array{
     *     supplier: Supplier,
     *     purchases: Collection<int, Purchase>,
     *     returns: Collection<int, PurchaseReturn>,
     *     payments: Collection<int, PurchasePayment>,
     *     allocations: Collection<int, PurchasePaymentAllocation>
     * }
     */
    public function lockSupplierGraph(int $supplierId, ?string $tenantId = null): array
    {
        $supplierQuery = Supplier::withoutGlobalScopes()->whereKey($supplierId);
        if ($tenantId !== null) {
            $supplierQuery->where('tenant_id', $tenantId);
        }
        /** @var Supplier $supplier */
        $supplier = $supplierQuery->lockForUpdate()->firstOrFail();
        $activeTenant = (string) $supplier->tenant_id;

        $excludedPurchaseIds = $this->excludedIds('purchases');
        $excludedReturnIds = $this->excludedIds('purchases_return');

        $purchasesQuery = Purchase::withoutGlobalScopes()
            ->where('tenant_id', $activeTenant)
            ->whereNotNull('tenant_id')
            ->where('supplier_id', $supplier->id)
            ->orderBy('id');
        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $purchasesQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if (! empty($excludedPurchaseIds)) {
            $purchasesQuery->whereNotIn('id', $excludedPurchaseIds);
        }
        $purchases = $purchasesQuery->lockForUpdate()->get();

        $returnsQuery = PurchaseReturn::withoutGlobalScopes()
            ->where('tenant_id', $activeTenant)
            ->whereNotNull('tenant_id')
            ->where('supplier_id', $supplier->id)
            ->orderBy('id');
        if (Schema::hasColumn('purchases_return', 'lifecycle_state')) {
            $returnsQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if (! empty($excludedReturnIds)) {
            $returnsQuery->whereNotIn('id', $excludedReturnIds);
        }
        $returns = $returnsQuery->lockForUpdate()->get();

        $payments = PurchasePayment::withoutGlobalScopes()
            ->where('tenant_id', $activeTenant)
            ->where('supplier_id', $supplier->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $allocations = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('tenant_id', $activeTenant)
            ->where('supplier_id', $supplier->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return [
            'supplier' => $supplier,
            'purchases' => $purchases,
            'returns' => $returns,
            'payments' => $payments,
            'allocations' => $allocations,
        ];
    }

    /**
     * Record IDs registered in supplier_ledger_exclusions for a given table.
     *
     * @return int[]
     */
    public function excludedIds(string $recordTable): array
    {
        if (! Schema::hasTable('supplier_ledger_exclusions')) {
            return [];
        }

        return DB::table('supplier_ledger_exclusions')
            ->where('record_table', $recordTable)
            ->pluck('record_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function isExcludedRecord(string $recordTable, int $recordId): bool
    {
        if (! Schema::hasTable('supplier_ledger_exclusions')) {
            return false;
        }

        return DB::table('supplier_ledger_exclusions')
            ->where('record_table', $recordTable)
            ->where('record_id', $recordId)
            ->exists();
    }

    /**
     * Compute complete Option B+ statement & credit pool summary for one supplier.
     */
    public function computeSummary(Supplier $supplier): array
    {
        $tenantId = (string) $supplier->tenant_id;
        $excludedPurchaseIds = $this->excludedIds('purchases');
        $excludedReturnIds = $this->excludedIds('purchases_return');

        $purchasesQuery = Purchase::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('tenant_id')
            ->where('supplier_id', $supplier->id)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc');
        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $purchasesQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if (! empty($excludedPurchaseIds)) {
            $purchasesQuery->whereNotIn('id', $excludedPurchaseIds);
        }
        $purchases = $purchasesQuery->get();

        $returnsQuery = PurchaseReturn::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('tenant_id')
            ->where('supplier_id', $supplier->id)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc');
        if (Schema::hasColumn('purchases_return', 'lifecycle_state')) {
            $returnsQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if (! empty($excludedReturnIds)) {
            $returnsQuery->whereNotIn('id', $excludedReturnIds);
        }
        $returns = $returnsQuery->get();

        $payments = PurchasePayment::withoutGlobalScopes()
            ->with(['paymentMethod', 'purchaseReturn'])
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', $supplier->id)
            ->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $allocations = PurchasePaymentAllocation::withoutGlobalScopes()
            ->with(['purchase', 'payment', 'purchaseReturn'])
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', $supplier->id)
            ->orderBy('id', 'desc')
            ->get();

        return $this->assembleSummaryFromCollections($supplier, $purchases, $returns, $payments, $allocations);
    }

    /**
     * Pure deterministic calculation over already-fetched/locked tenant-scoped collections.
     */
    public function assembleSummaryFromCollections(
        Supplier $supplier,
        Collection $purchases,
        Collection $returns,
        Collection $payments,
        Collection $allocations
    ): array {
        $tenantId = (string) ($supplier->tenant_id ?? '');

        $obAmount = round(max(0.0, (float) ($supplier->opening_balance ?? 0)), 2);
        $obType = ($supplier->opening_balance_type ?? Supplier::OPENING_PAYABLE) === Supplier::OPENING_ADVANCE
            ? Supplier::OPENING_ADVANCE
            : Supplier::OPENING_PAYABLE;

        $obPayable = $obType === Supplier::OPENING_PAYABLE ? $obAmount : 0.0;
        $obAdvance = $obType === Supplier::OPENING_ADVANCE ? $obAmount : 0.0;
        $obNet = round($obPayable - $obAdvance, 2);

        $receivedPurchases = $purchases->filter(static fn (Purchase $p): bool => (int) $p->status === Purchase::RECEIVED);
        $openOrderPurchases = $purchases->filter(static fn (Purchase $p): bool => in_array((int) $p->status, [Purchase::PENDING, Purchase::ORDERED], true));

        $pAccrued = round((float) $receivedPurchases->sum('grand_total'), 2);
        $completedReturns = $returns->filter(static fn (PurchaseReturn $r): bool => (int) $r->status === PurchaseReturn::COMPLETED);
        $rCompleted = round((float) $completedReturns->sum('grand_total'), 2);

        $postedPayments = $payments->filter(static fn (PurchasePayment $pp): bool => $pp->status === PurchasePayment::STATUS_POSTED);
        $cashOutNet = round((float) $postedPayments->where('entry_type', PurchasePayment::ENTRY_PAYMENT)->sum('amount'), 2);
        $cashInNet = round((float) $postedPayments->where('entry_type', PurchasePayment::ENTRY_REFUND)->sum('amount'), 2);

        $activeAllocs = $allocations->filter(static function (PurchasePaymentAllocation $a): bool {
            return $a->status === PurchasePaymentAllocation::STATUS_POSTED
                && $a->allocation_type !== PurchasePaymentAllocation::TYPE_REVERSAL;
        });

        $allocByPurchase = [];
        foreach ($activeAllocs->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE) as $alloc) {
            $pid = (int) $alloc->purchase_id;
            if (! isset($allocByPurchase[$pid])) {
                $allocByPurchase[$pid] = ['cash' => 0.0, 'return_credit' => 0.0, 'total' => 0.0];
            }
            $amt = (float) $alloc->amount;
            if (in_array($alloc->allocation_type, [PurchasePaymentAllocation::TYPE_PAYMENT, PurchasePaymentAllocation::TYPE_OPENING_ADVANCE], true)) {
                $allocByPurchase[$pid]['cash'] += $amt;
            } elseif ($alloc->allocation_type === PurchasePaymentAllocation::TYPE_RETURN_CREDIT) {
                $allocByPurchase[$pid]['return_credit'] += $amt;
            }
            $allocByPurchase[$pid]['total'] += $amt;
        }

        $allocObPayable = round((float) $activeAllocs->where('target_type', PurchasePaymentAllocation::TARGET_OPENING_PAYABLE)->sum('amount'), 2);
        $allocOpeningAdvance = round((float) $activeAllocs->where('allocation_type', PurchasePaymentAllocation::TYPE_OPENING_ADVANCE)->sum('amount'), 2);
        $allocPoPosted = round((float) $activeAllocs->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)->sum('amount'), 2);
        $allocTotal = round($allocPoPosted + $allocObPayable, 2);

        $receivedIds = $receivedPurchases->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $openOrderIds = $openOrderPurchases->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $depositHeldOnOpenOrders = 0.0;
        $purchaseBreakdown = [];
        $sumReceivedPoDue = 0.0;

        foreach ($purchases as $po) {
            $pid = (int) $po->id;
            $grandTotal = round((float) ($po->grand_total ?? 0), 2);
            $cashSettled = round($allocByPurchase[$pid]['cash'] ?? 0.0, 2);
            $returnCreditSettled = round($allocByPurchase[$pid]['return_credit'] ?? 0.0, 2);
            $totalSettled = round($allocByPurchase[$pid]['total'] ?? 0.0, 2);
            $due = round(max(0.0, $grandTotal - $totalSettled), 2);

            if (in_array($pid, $receivedIds, true)) {
                $sumReceivedPoDue += $due;
            } elseif (in_array($pid, $openOrderIds, true)) {
                $depositHeldOnOpenOrders += $totalSettled;
            }

            $purchaseBreakdown[$pid] = [
                'purchase_id' => $pid,
                'reference_code' => $po->reference_code,
                'date' => $po->date?->format('Y-m-d') ?? (string) $po->date,
                'status' => (int) $po->status,
                'payment_status' => (int) ($po->payment_status ?? Purchase::UNPAID),
                'grand_total' => $grandTotal,
                'paid_cash_amount' => $cashSettled,
                'return_credit_amount' => $returnCreditSettled,
                'total_allocated_amount' => $totalSettled,
                'due_amount' => $due,
            ];
        }

        $sumReceivedPoDue = round($sumReceivedPoDue, 2);
        $depositHeldOnOpenOrders = round($depositHeldOnOpenOrders, 2);

        $obPayableDue = round(max(0.0, $obPayable - $allocObPayable), 2);
        $obAdvanceRemaining = round(max(0.0, $obAdvance - $allocOpeningAdvance), 2);

        $creditPoolTotal = round($obAdvance + $cashOutNet + $rCompleted - $cashInNet, 2);
        $creditAvail = round($creditPoolTotal - $allocTotal, 2);
        $statementBalance = round($obNet + $pAccrued - $rCompleted - $cashOutNet + $cashInNet, 2);
        $rhsBalance = round($obPayableDue + $sumReceivedPoDue - $creditAvail - $depositHeldOnOpenOrders, 2);

        // Per-source available unallocated balances for UI/allocation selectors
        $allocByPaymentId = [];
        foreach ($activeAllocs->where('allocation_type', PurchasePaymentAllocation::TYPE_PAYMENT) as $alloc) {
            $payId = (int) $alloc->payment_id;
            $allocByPaymentId[$payId] = ($allocByPaymentId[$payId] ?? 0.0) + (float) $alloc->amount;
        }

        $allocByReturnId = [];
        foreach ($activeAllocs->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT) as $alloc) {
            $retId = (int) $alloc->purchase_return_id;
            $allocByReturnId[$retId] = ($allocByReturnId[$retId] ?? 0.0) + (float) $alloc->amount;
        }

        $refundByReturnId = [];
        foreach ($postedPayments->where('entry_type', PurchasePayment::ENTRY_REFUND) as $ref) {
            if ($ref->purchase_return_id) {
                $retId = (int) $ref->purchase_return_id;
                $refundByReturnId[$retId] = ($refundByReturnId[$retId] ?? 0.0) + (float) $ref->amount;
            }
        }

        $availablePaymentSources = [];
        foreach ($postedPayments->where('entry_type', PurchasePayment::ENTRY_PAYMENT) as $pay) {
            $used = round($allocByPaymentId[(int) $pay->id] ?? 0.0, 2);
            $rem = round(max(0.0, (float) $pay->amount - $used), 2);
            if ($rem > self::EPSILON) {
                $availablePaymentSources[] = [
                    'source_type' => PurchasePaymentAllocation::TYPE_PAYMENT,
                    'payment_id' => (int) $pay->id,
                    'reference' => $pay->reference,
                    'payment_date' => $pay->payment_date?->format('Y-m-d') ?? (string) $pay->payment_date,
                    'amount' => round((float) $pay->amount, 2),
                    'allocated_amount' => $used,
                    'available_amount' => $rem,
                ];
            }
        }

        $availableReturnSources = [];
        foreach ($completedReturns as $ret) {
            $usedCredit = round($allocByReturnId[(int) $ret->id] ?? 0.0, 2);
            $cashRefunded = round($refundByReturnId[(int) $ret->id] ?? 0.0, 2);
            $rem = round(max(0.0, (float) $ret->grand_total - $usedCredit - $cashRefunded), 2);
            if ($rem > self::EPSILON) {
                $availableReturnSources[] = [
                    'source_type' => PurchasePaymentAllocation::TYPE_RETURN_CREDIT,
                    'purchase_return_id' => (int) $ret->id,
                    'purchase_id' => $ret->purchase_id ? (int) $ret->purchase_id : null,
                    'reference' => $ret->reference_code,
                    'date' => $ret->date?->format('Y-m-d') ?? (string) $ret->date,
                    'grand_total' => round((float) $ret->grand_total, 2),
                    'cash_refunded_amount' => $cashRefunded,
                    'allocated_amount' => $usedCredit,
                    'available_amount' => $rem,
                ];
            }
        }

        return [
            'supplier_id' => (int) $supplier->id,
            'tenant_id' => $tenantId,
            'opening_balance' => $obAmount,
            'opening_balance_type' => $obType,
            'opening_balance_date' => $supplier->opening_balance_date?->format('Y-m-d'),
            'opening_balance_notes' => $supplier->opening_balance_notes,
            'opening_payable' => $obPayable,
            'opening_payable_allocated' => $allocObPayable,
            'opening_payable_due' => $obPayableDue,
            'opening_advance' => $obAdvance,
            'opening_advance_allocated' => $allocOpeningAdvance,
            'opening_advance_available' => $obAdvanceRemaining,
            'purchases_accrued_total' => $pAccrued,
            'returns_completed_total' => $rCompleted,
            'cash_paid_total' => $cashOutNet,
            'cash_refunded_total' => $cashInNet,
            'total_allocated_amount' => $allocTotal,
            'total_po_due' => $sumReceivedPoDue,
            'deposit_held_on_open_orders' => $depositHeldOnOpenOrders,
            'credit_pool_total' => $creditPoolTotal,
            'credit_available' => $creditAvail,
            'statement_balance' => $statementBalance,
            'reconciliation_rhs' => $rhsBalance,
            'reconciliation_delta' => round(abs($statementBalance - $rhsBalance), 2),
            'purchase_breakdown' => $purchaseBreakdown,
            'available_credit_sources' => [
                'opening_advance' => $obAdvanceRemaining,
                'payments' => $availablePaymentSources,
                'returns' => $availableReturnSources,
            ],
        ];
    }

    /**
     * Keep legacy purchases.paid_amount / partial_amount / received_amount / payment_status
     * synchronized strictly with Option B+ allocations:
     * - paid_amount tracks ONLY posted 'payment' + 'opening_advance' allocations (Invariant 2)
     * - payment_status considers both cash paid AND 'return_credit' allocations
     */
    public function syncPurchasePaymentSummary(Purchase $purchase): Purchase
    {
        $cashPaid = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
            ->whereIn('allocation_type', [
                PurchasePaymentAllocation::TYPE_PAYMENT,
                PurchasePaymentAllocation::TYPE_OPENING_ADVANCE,
            ])
            ->sum('amount'), 2);

        $returnCredit = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
            ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
            ->sum('amount'), 2);

        $grandTotal = round((float) ($purchase->grand_total ?? 0), 2);
        $totalSettled = round($cashPaid + $returnCredit, 2);

        if ($grandTotal > 0 && $totalSettled >= ($grandTotal - self::EPSILON)) {
            $paymentStatus = Purchase::PAID;
            $partialAmount = null;
        } elseif ($totalSettled > self::EPSILON) {
            $paymentStatus = Purchase::PARTIAL;
            $partialAmount = $cashPaid > self::EPSILON ? $cashPaid : null;
        } else {
            $paymentStatus = Purchase::UNPAID;
            $partialAmount = null;
        }

        $purchase->forceFill([
            'paid_amount' => $cashPaid,
            'received_amount' => $cashPaid,
            'partial_amount' => $partialAmount,
            'payment_status' => $paymentStatus,
        ])->save();

        return $purchase->fresh();
    }

    /**
     * Synchronize PurchaseReturn cash refund summary columns from posted refund entries.
     */
    public function syncPurchaseReturnRefundSummary(PurchaseReturn $purchaseReturn): PurchaseReturn
    {
        $refundedTotal = round((float) PurchasePayment::withoutGlobalScopes()
            ->where('purchase_return_id', $purchaseReturn->id)
            ->where('entry_type', PurchasePayment::ENTRY_REFUND)
            ->where('status', PurchasePayment::STATUS_POSTED)
            ->sum('amount'), 2);

        $grandTotal = round((float) ($purchaseReturn->grand_total ?? 0), 2);

        if ($grandTotal > 0 && $refundedTotal >= ($grandTotal - self::EPSILON)) {
            $purchaseReturn->forceFill([
                'received_amount' => $refundedTotal,
                'paid_amount' => $refundedTotal,
                'payment_status' => PurchaseReturn::PAID,
            ])->save();
        } else {
            $purchaseReturn->forceFill([
                'received_amount' => $refundedTotal,
                'paid_amount' => $refundedTotal > 0 ? $refundedTotal : 0.0,
                'payment_status' => PurchaseReturn::UNPAID,
            ])->save();
        }

        return $purchaseReturn->fresh();
    }

    /**
     * Run Option B+ Invariants 1-5 across in-scope records (excluding supplier_ledger_exclusions
     * and legacy NULL-tenant quarantined rows) and return any violations found.
     *
     * @return array<string, array<int, mixed>>
     */
    public function verifyInvariants(?string $tenantId = null): array
    {
        $excludedPurchaseIds = $this->excludedIds('purchases');
        $excludedReturnIds = $this->excludedIds('purchases_return');

        // Invariant 1: No purchase settled above grand_total
        $inv1Query = Purchase::withoutGlobalScopes()->whereNotNull('tenant_id');
        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $inv1Query->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if ($tenantId !== null) {
            $inv1Query->where('tenant_id', $tenantId);
        }
        if (! empty($excludedPurchaseIds)) {
            $inv1Query->whereNotIn('id', $excludedPurchaseIds);
        }
        $purchases = $inv1Query->get();

        $inv1 = [];
        $inv2 = [];
        foreach ($purchases as $po) {
            $cash = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_id', $po->id)
                ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                ->whereIn('allocation_type', [PurchasePaymentAllocation::TYPE_PAYMENT, PurchasePaymentAllocation::TYPE_OPENING_ADVANCE])
                ->sum('amount'), 2);
            $retCred = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_id', $po->id)
                ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
                ->sum('amount'), 2);
            $tot = round($cash + $retCred, 2);
            if ($tot > ((float) $po->grand_total + self::EPSILON)) {
                $inv1[] = ['purchase_id' => $po->id, 'grand_total' => $po->grand_total, 'total_settled' => $tot];
            }
            if (abs(((float) ($po->paid_amount ?? 0)) - $cash) > self::EPSILON) {
                $inv2[] = ['purchase_id' => $po->id, 'paid_amount' => $po->paid_amount, 'expected_cash' => $cash];
            }
        }

        // Invariant 3A: Payment over-allocation
        $inv3a = [];
        $paymentsQuery = PurchasePayment::withoutGlobalScopes()
            ->where('entry_type', PurchasePayment::ENTRY_PAYMENT)
            ->where('status', PurchasePayment::STATUS_POSTED);
        if ($tenantId !== null) {
            $paymentsQuery->where('tenant_id', $tenantId);
        }
        foreach ($paymentsQuery->get() as $pp) {
            $alloc = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('payment_id', $pp->id)
                ->where('allocation_type', PurchasePaymentAllocation::TYPE_PAYMENT)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                ->sum('amount'), 2);
            if ($alloc > ((float) $pp->amount + self::EPSILON)) {
                $inv3a[] = ['payment_id' => $pp->id, 'amount' => $pp->amount, 'allocated' => $alloc];
            }
        }

        // Invariant 3B & 3C & 5B: Supplier opening bounds + universal statement identity
        $inv3b = [];
        $inv3c = [];
        $inv5b = [];
        $suppliersQuery = Supplier::withoutGlobalScopes()->whereNotNull('tenant_id');
        if ($tenantId !== null) {
            $suppliersQuery->where('tenant_id', $tenantId);
        }
        foreach ($suppliersQuery->get() as $supplier) {
            $summary = $this->computeSummary($supplier);
            if (($summary['opening_advance_allocated'] - $summary['opening_advance']) > self::EPSILON) {
                $inv3b[] = ['supplier_id' => $supplier->id, 'opening_advance' => $summary['opening_advance'], 'allocated' => $summary['opening_advance_allocated']];
            }
            if (($summary['opening_payable_allocated'] - $summary['opening_payable']) > self::EPSILON) {
                $inv3c[] = ['supplier_id' => $supplier->id, 'opening_payable' => $summary['opening_payable'], 'allocated' => $summary['opening_payable_allocated']];
            }
            if ($summary['reconciliation_delta'] > 0.02) {
                $inv5b[] = [
                    'supplier_id' => $supplier->id,
                    'statement_balance' => $summary['statement_balance'],
                    'reconciliation_rhs' => $summary['reconciliation_rhs'],
                    'delta' => $summary['reconciliation_delta'],
                ];
            }
        }

        // Invariant 3D: Return over-allocation/refund
        $inv3d = [];
        $retQuery = PurchaseReturn::withoutGlobalScopes()->whereNotNull('tenant_id');
        if (Schema::hasColumn('purchases_return', 'lifecycle_state')) {
            $retQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if ($tenantId !== null) {
            $retQuery->where('tenant_id', $tenantId);
        }
        if (! empty($excludedReturnIds)) {
            $retQuery->whereNotIn('id', $excludedReturnIds);
        }
        foreach ($retQuery->get() as $pr) {
            $cashRef = round((float) PurchasePayment::withoutGlobalScopes()
                ->where('purchase_return_id', $pr->id)
                ->where('entry_type', PurchasePayment::ENTRY_REFUND)
                ->where('status', PurchasePayment::STATUS_POSTED)
                ->sum('amount'), 2);
            $retCred = round((float) PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_return_id', $pr->id)
                ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                ->sum('amount'), 2);
            if (((int) $pr->status !== PurchaseReturn::COMPLETED && ($cashRef > self::EPSILON || $retCred > self::EPSILON))
                || (($cashRef + $retCred) > ((float) $pr->grand_total + self::EPSILON))) {
                $inv3d[] = ['purchase_return_id' => $pr->id, 'grand_total' => $pr->grand_total, 'cash_refunded' => $cashRef, 'credit_allocated' => $retCred];
            }
        }

        // Invariant 4 & 5A: Reversal consistency and discriminant integrity
        $inv4 = [];
        $inv5a = [];
        $allocQuery = PurchasePaymentAllocation::withoutGlobalScopes();
        if ($tenantId !== null) {
            $allocQuery->where('tenant_id', $tenantId);
        }
        foreach ($allocQuery->get() as $a) {
            $notesStr = (string) ($a->notes ?? '');
            $detachedPurchase = str_contains($notesStr, '[Deleted Purchase ');
            $detachedReturn = str_contains($notesStr, '[Deleted Return ');
            $isActiveSettlement = $a->status === PurchasePaymentAllocation::STATUS_POSTED
                && $a->allocation_type !== PurchasePaymentAllocation::TYPE_REVERSAL;

            if (($a->allocation_type === PurchasePaymentAllocation::TYPE_PAYMENT && ! $a->payment_id)
                || ($a->allocation_type === PurchasePaymentAllocation::TYPE_RETURN_CREDIT && ! $a->purchase_return_id && ($isActiveSettlement || ! $detachedReturn))
                || ($a->target_type === PurchasePaymentAllocation::TARGET_PURCHASE && ! $a->purchase_id && ($isActiveSettlement || ! $detachedPurchase))
                || ($a->target_type === PurchasePaymentAllocation::TARGET_OPENING_PAYABLE && $a->purchase_id !== null)
                || (float) $a->amount <= 0) {
                $inv5a[] = ['allocation_id' => $a->id];
            }
            if ($a->status === PurchasePaymentAllocation::STATUS_POSTED
                && PurchasePaymentAllocation::withoutGlobalScopes()->where('reverses_allocation_id', $a->id)->exists()) {
                $inv4[] = ['allocation_id' => $a->id, 'issue' => 'posted_with_reversal_row'];
            }
        }

        return [
            'invariant_1_po_over_settlement' => $inv1,
            'invariant_2_header_paid_mismatch' => $inv2,
            'invariant_3a_payment_over_allocation' => $inv3a,
            'invariant_3b_opening_advance_over_allocation' => $inv3b,
            'invariant_3c_opening_payable_over_allocation' => $inv3c,
            'invariant_3d_return_over_settlement' => $inv3d,
            'invariant_4_reversal_pair_violations' => $inv4,
            'invariant_5a_discriminant_violations' => $inv5a,
            'invariant_5b_statement_identity_violations' => $inv5b,
        ];
    }
}
