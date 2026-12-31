<?php

namespace App\Services\SupplierLedger;

use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Atomic, tenant-scoped Option B+ Supplier Ledger mutation service.
 * Enforces fixed lock hierarchy, negative-credit guards, source caps,
 * non-destructive reversal records, and purchase header sync.
 */
class PurchasePaymentService
{
    public function __construct(private readonly SupplierLedgerService $ledgerService)
    {
    }

    public function updateOpeningBalance(int $supplierId, array $data, ?User $actor = null): Supplier
    {
        $actor = $actor ?? Auth::user();
        $tenantId = $this->resolveTenantId($actor);

        return DB::transaction(function () use ($supplierId, $data, $actor, $tenantId): Supplier {
            $graph = $this->ledgerService->lockSupplierGraph($supplierId, $tenantId);
            /** @var Supplier $supplier */
            $supplier = $graph['supplier'];
            $allocations = $graph['allocations'];

            $newAmount = round((float) ($data['opening_balance'] ?? 0), 2);
            if ($newAmount < 0) {
                throw new UnprocessableEntityHttpException('Opening balance cannot be negative.');
            }

            $newType = (string) ($data['opening_balance_type'] ?? $supplier->opening_balance_type ?? Supplier::OPENING_PAYABLE);
            if (! in_array($newType, [Supplier::OPENING_PAYABLE, Supplier::OPENING_ADVANCE], true)) {
                throw new UnprocessableEntityHttpException('Invalid opening_balance_type. Must be payable or advance.');
            }

            $activeAllocs = $allocations->filter(static fn (PurchasePaymentAllocation $a): bool =>
                $a->status === PurchasePaymentAllocation::STATUS_POSTED
                && $a->allocation_type !== PurchasePaymentAllocation::TYPE_REVERSAL
            );

            $usedOpeningAdvance = round((float) $activeAllocs
                ->where('allocation_type', PurchasePaymentAllocation::TYPE_OPENING_ADVANCE)
                ->sum('amount'), 2);
            $usedOpeningPayable = round((float) $activeAllocs
                ->where('target_type', PurchasePaymentAllocation::TARGET_OPENING_PAYABLE)
                ->sum('amount'), 2);

            $currentType = $supplier->opening_balance_type ?? Supplier::OPENING_PAYABLE;
            if ($newType !== $currentType && ($usedOpeningAdvance > SupplierLedgerService::EPSILON || $usedOpeningPayable > SupplierLedgerService::EPSILON)) {
                throw new UnprocessableEntityHttpException(
                    'Cannot change opening balance type while active opening balance allocations exist. Reverse dependent allocations first.'
                );
            }

            if ($newType === Supplier::OPENING_ADVANCE && ($newAmount + SupplierLedgerService::EPSILON) < $usedOpeningAdvance) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Opening advance (%.2f) cannot be reduced below already allocated opening advance amount (%.2f).',
                    $newAmount,
                    $usedOpeningAdvance
                ));
            }

            if ($newType === Supplier::OPENING_PAYABLE && ($newAmount + SupplierLedgerService::EPSILON) < $usedOpeningPayable) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Opening payable (%.2f) cannot be reduced below already settled opening payable amount (%.2f).',
                    $newAmount,
                    $usedOpeningPayable
                ));
            }

            $supplier->forceFill([
                'opening_balance' => $newAmount,
                'opening_balance_type' => $newType,
                'opening_balance_date' => $data['opening_balance_date'] ?? $supplier->opening_balance_date,
                'opening_balance_notes' => array_key_exists('opening_balance_notes', $data)
                    ? $data['opening_balance_notes']
                    : $supplier->opening_balance_notes,
                'opening_balance_updated_by' => $actor?->id,
            ])->save();

            return $supplier->fresh();
        });
    }

    /**
     * Record a supplier cash payment (with optional single/multi-PO or opening_payable allocations).
     * Unallocated excess stays cleanly in CreditAvail as supplier advance credit.
     */
    public function recordPayment(int $supplierId, array $data, ?User $actor = null): PurchasePayment
    {
        $actor = $actor ?? Auth::user();
        $tenantId = $this->resolveTenantId($actor);

        return DB::transaction(function () use ($supplierId, $data, $actor, $tenantId): PurchasePayment {
            $graph = $this->ledgerService->lockSupplierGraph($supplierId, $tenantId);
            /** @var Supplier $supplier */
            $supplier = $graph['supplier'];
            $activeTenant = (string) $supplier->tenant_id;

            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new UnprocessableEntityHttpException('Payment amount must be greater than zero.');
            }

            $hasPaymentType = array_key_exists('payment_type', $data) && $data['payment_type'] !== null && $data['payment_type'] !== '';
            $paymentMethodId = $hasPaymentType
                ? $this->parsePositivePaymentMethodId($data['payment_type'])
                : null;
            if ($paymentMethodId !== null) {
                $this->assertValidPaymentMethod($paymentMethodId, $activeTenant);
            }

            $paymentDate = $this->normalizeDate($data['payment_date'] ?? null);
            $reference = $this->resolveOrGenerateReference($activeTenant, $data['reference'] ?? null, 'SPAY');

            $allocInputs = is_array($data['allocations'] ?? null) ? $data['allocations'] : [];
            $sumAlloc = round(array_reduce($allocInputs, static fn (float $c, array $row): float => $c + (float) ($row['amount'] ?? 0), 0.0), 2);
            if ($sumAlloc > ($amount + SupplierLedgerService::EPSILON)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Total allocations (%.2f) cannot exceed payment amount (%.2f).',
                    $sumAlloc,
                    $amount
                ));
            }

            $summary = $this->ledgerService->assembleSummaryFromCollections(
                $supplier,
                $graph['purchases'],
                $graph['returns'],
                $graph['payments'],
                $graph['allocations']
            );
            $this->validateAllocationsAgainstSummary($allocInputs, $supplier, $summary, PurchasePaymentAllocation::TYPE_PAYMENT);

            $payment = PurchasePayment::withoutGlobalScopes()->create([
                'tenant_id' => $activeTenant,
                'supplier_id' => $supplier->id,
                'purchase_return_id' => null,
                'entry_type' => PurchasePayment::ENTRY_PAYMENT,
                'reverses_payment_id' => null,
                'status' => PurchasePayment::STATUS_POSTED,
                'payment_date' => $paymentDate,
                'payment_type' => $paymentMethodId,
                'amount' => $amount,
                'reference' => $reference,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor?->id,
            ]);

            $affectedPurchaseIds = [];
            foreach ($allocInputs as $row) {
                $targetType = (string) ($row['target_type'] ?? PurchasePaymentAllocation::TARGET_PURCHASE);
                $purchaseId = $targetType === PurchasePaymentAllocation::TARGET_PURCHASE ? (int) $row['purchase_id'] : null;
                $allocAmount = round((float) $row['amount'], 2);

                PurchasePaymentAllocation::withoutGlobalScopes()->create([
                    'tenant_id' => $activeTenant,
                    'supplier_id' => $supplier->id,
                    'allocation_type' => PurchasePaymentAllocation::TYPE_PAYMENT,
                    'target_type' => $targetType,
                    'purchase_id' => $purchaseId,
                    'payment_id' => $payment->id,
                    'purchase_return_id' => null,
                    'reverses_allocation_id' => null,
                    'status' => PurchasePaymentAllocation::STATUS_POSTED,
                    'amount' => $allocAmount,
                    'notes' => $row['notes'] ?? ($data['notes'] ?? null),
                    'created_by' => $actor?->id,
                ]);

                if ($purchaseId !== null) {
                    $affectedPurchaseIds[$purchaseId] = true;
                }
            }

            foreach (array_keys($affectedPurchaseIds) as $pid) {
                $po = $graph['purchases']->firstWhere('id', $pid);
                if ($po) {
                    $this->ledgerService->syncPurchasePaymentSummary($po);
                }
            }

            return $payment->fresh(['paymentMethod', 'allocations.purchase']);
        });
    }

    /**
     * Apply existing unallocated supplier credit (opening_advance, unallocated payment, or return_credit)
     * onto open purchase(s) or opening_payable without creating a duplicate cash event.
     *
     * @return PurchasePaymentAllocation[]
     */
    public function applyCredit(int $supplierId, array $data, ?User $actor = null): array
    {
        $actor = $actor ?? Auth::user();
        $tenantId = $this->resolveTenantId($actor);

        return DB::transaction(function () use ($supplierId, $data, $actor, $tenantId): array {
            $graph = $this->ledgerService->lockSupplierGraph($supplierId, $tenantId);
            /** @var Supplier $supplier */
            $supplier = $graph['supplier'];
            $activeTenant = (string) $supplier->tenant_id;

            $sourceType = (string) ($data['source_type'] ?? '');
            if (! in_array($sourceType, [
                PurchasePaymentAllocation::TYPE_PAYMENT,
                PurchasePaymentAllocation::TYPE_OPENING_ADVANCE,
                PurchasePaymentAllocation::TYPE_RETURN_CREDIT,
            ], true)) {
                throw new UnprocessableEntityHttpException('Invalid credit source_type.');
            }

            $allocInputs = is_array($data['allocations'] ?? null) ? $data['allocations'] : [];
            if (empty($allocInputs)) {
                throw new UnprocessableEntityHttpException('At least one allocation target is required.');
            }

            $totalRequested = round(array_reduce($allocInputs, static fn (float $c, array $r): float => $c + (float) ($r['amount'] ?? 0), 0.0), 2);
            if ($totalRequested <= 0) {
                throw new UnprocessableEntityHttpException('Allocation total must be greater than zero.');
            }

            $summary = $this->ledgerService->assembleSummaryFromCollections(
                $supplier,
                $graph['purchases'],
                $graph['returns'],
                $graph['payments'],
                $graph['allocations']
            );

            $creditAvail = round((float) $summary['credit_available'], 2);
            if ($totalRequested > ($creditAvail + SupplierLedgerService::EPSILON)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Requested allocation total (%.2f) exceeds available supplier credit pool (%.2f).',
                    $totalRequested,
                    max(0.0, $creditAvail)
                ));
            }

            $paymentId = null;
            $returnId = null;

            if ($sourceType === PurchasePaymentAllocation::TYPE_OPENING_ADVANCE) {
                $availAdv = (float) ($summary['available_credit_sources']['opening_advance'] ?? 0);
                if ($totalRequested > ($availAdv + SupplierLedgerService::EPSILON)) {
                    throw new UnprocessableEntityHttpException(sprintf(
                        'Requested amount (%.2f) exceeds remaining opening advance balance (%.2f).',
                        $totalRequested,
                        $availAdv
                    ));
                }
            } elseif ($sourceType === PurchasePaymentAllocation::TYPE_PAYMENT) {
                $paymentId = (int) ($data['payment_id'] ?? 0);
                $src = collect($summary['available_credit_sources']['payments'])->firstWhere('payment_id', $paymentId);
                if (! $src) {
                    throw new UnprocessableEntityHttpException('Selected source payment has no remaining unallocated credit.');
                }
                if ($totalRequested > ((float) $src['available_amount'] + SupplierLedgerService::EPSILON)) {
                    throw new UnprocessableEntityHttpException(sprintf(
                        'Requested amount (%.2f) exceeds payment remaining unallocated credit (%.2f).',
                        $totalRequested,
                        (float) $src['available_amount']
                    ));
                }
            } else {
                $returnId = (int) ($data['purchase_return_id'] ?? 0);
                $src = collect($summary['available_credit_sources']['returns'])->firstWhere('purchase_return_id', $returnId);
                if (! $src) {
                    throw new UnprocessableEntityHttpException('Selected purchase return has no remaining unallocated credit.');
                }
                if ($totalRequested > ((float) $src['available_amount'] + SupplierLedgerService::EPSILON)) {
                    throw new UnprocessableEntityHttpException(sprintf(
                        'Requested amount (%.2f) exceeds return remaining available credit (%.2f).',
                        $totalRequested,
                        (float) $src['available_amount']
                    ));
                }
            }

            $this->validateAllocationsAgainstSummary($allocInputs, $supplier, $summary, $sourceType);

            $created = [];
            $affectedPurchaseIds = [];
            foreach ($allocInputs as $row) {
                $targetType = (string) ($row['target_type'] ?? PurchasePaymentAllocation::TARGET_PURCHASE);
                $purchaseId = $targetType === PurchasePaymentAllocation::TARGET_PURCHASE ? (int) $row['purchase_id'] : null;
                $allocAmount = round((float) $row['amount'], 2);

                $alloc = PurchasePaymentAllocation::withoutGlobalScopes()->create([
                    'tenant_id' => $activeTenant,
                    'supplier_id' => $supplier->id,
                    'allocation_type' => $sourceType,
                    'target_type' => $targetType,
                    'purchase_id' => $purchaseId,
                    'payment_id' => $paymentId,
                    'purchase_return_id' => $returnId,
                    'reverses_allocation_id' => null,
                    'status' => PurchasePaymentAllocation::STATUS_POSTED,
                    'amount' => $allocAmount,
                    'notes' => $row['notes'] ?? ($data['notes'] ?? null),
                    'created_by' => $actor?->id,
                ]);
                $created[] = $alloc;

                if ($purchaseId !== null) {
                    $affectedPurchaseIds[$purchaseId] = true;
                }
            }

            foreach (array_keys($affectedPurchaseIds) as $pid) {
                $po = $graph['purchases']->firstWhere('id', $pid);
                if ($po) {
                    $this->ledgerService->syncPurchasePaymentSummary($po);
                }
            }

            return $created;
        });
    }

    /**
     * Record initial cash payment + PO allocation atomically when a Purchase is created with paid_amount > 0.
     * Caller MUST already be inside a DB transaction.
     */
    public function recordPurchasePaymentAtCreation(Purchase $purchase, array $data, ?User $actor = null): ?PurchasePayment
    {
        $tenantId = (string) ($purchase->tenant_id ?? '');
        if ($tenantId === '' || $this->ledgerService->isExcludedRecord('purchases', (int) $purchase->id)) {
            return null;
        }

        $paidAmount = round((float) ($data['paid_amount'] ?? $purchase->paid_amount ?? 0), 2);
        if ($paidAmount <= SupplierLedgerService::EPSILON) {
            return null;
        }

        $hasInputMethod = array_key_exists('payment_type', $data)
            && $data['payment_type'] !== null
            && $data['payment_type'] !== '';
        $rawMethod = $hasInputMethod
            ? $data['payment_type']
            : (($purchase->payment_type !== null && $purchase->payment_type !== '') ? $purchase->payment_type : null);
        $paymentMethodId = null;
        if ($rawMethod !== null && $rawMethod !== '') {
            $paymentMethodId = $this->parsePositivePaymentMethodId($rawMethod);
            $this->assertValidPaymentMethod($paymentMethodId, $tenantId);
        }

        $paymentDate = $this->normalizeDate($data['payment_date'] ?? ($purchase->date?->format('Y-m-d') ?? null));
        $reference = $this->resolveOrGenerateReference($tenantId, $data['payment_reference'] ?? null, 'SPAY_PO_' . $purchase->id);

        $payment = PurchasePayment::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'supplier_id' => (int) $purchase->supplier_id,
            'purchase_return_id' => null,
            'entry_type' => PurchasePayment::ENTRY_PAYMENT,
            'reverses_payment_id' => null,
            'status' => PurchasePayment::STATUS_POSTED,
            'payment_date' => $paymentDate,
            'payment_type' => $paymentMethodId,
            'amount' => $paidAmount,
            'reference' => $reference,
            'notes' => 'Initial purchase payment (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ')',
            'created_by' => $actor?->id ?? Auth::id(),
        ]);

        PurchasePaymentAllocation::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'supplier_id' => (int) $purchase->supplier_id,
            'allocation_type' => PurchasePaymentAllocation::TYPE_PAYMENT,
            'target_type' => PurchasePaymentAllocation::TARGET_PURCHASE,
            'purchase_id' => (int) $purchase->id,
            'payment_id' => $payment->id,
            'purchase_return_id' => null,
            'reverses_allocation_id' => null,
            'status' => PurchasePaymentAllocation::STATUS_POSTED,
            'amount' => $paidAmount,
            'notes' => 'Allocated on purchase creation (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ')',
            'created_by' => $actor?->id ?? Auth::id(),
        ]);

        $this->ledgerService->syncPurchasePaymentSummary($purchase);

        return $payment;
    }

    /**
     * Synchronize Option B+ return settlement whenever a PurchaseReturn is COMPLETED.
     * Caller MUST already be inside a DB transaction.
     */
    public function applyPurchaseReturnSettlement(PurchaseReturn $purchaseReturn, ?User $actor = null): void
    {
        $tenantId = (string) ($purchaseReturn->tenant_id ?? '');
        if ($tenantId === '' || $this->ledgerService->isExcludedRecord('purchases_return', (int) $purchaseReturn->id)) {
            return;
        }

        if ((int) $purchaseReturn->status !== PurchaseReturn::COMPLETED) {
            return;
        }

        $actor = $actor ?? Auth::user();
        $graph = $this->ledgerService->lockSupplierGraph((int) $purchaseReturn->supplier_id, $tenantId);
        $grandTotal = round((float) ($purchaseReturn->grand_total ?? 0), 2);
        if ($grandTotal <= SupplierLedgerService::EPSILON) {
            return;
        }

        // First reverse any prior same-PO auto-applied return_credit for idempotent updates on this return
        $this->reverseSamePurchaseReturnCredit($purchaseReturn, $graph['purchases'], $actor);

        if ((int) $purchaseReturn->payment_status === PurchaseReturn::PAID) {
            $existingActiveRefund = PurchasePayment::withoutGlobalScopes()
                ->where('purchase_return_id', $purchaseReturn->id)
                ->where('entry_type', PurchasePayment::ENTRY_REFUND)
                ->where('status', PurchasePayment::STATUS_POSTED)
                ->sum('amount');

            if (round((float) $existingActiveRefund, 2) <= SupplierLedgerService::EPSILON) {
                $ref = $this->resolveOrGenerateReference($tenantId, null, 'SREF_PR_' . $purchaseReturn->id);
                $refundMethodId = null;
                if ($purchaseReturn->payment_type !== null && $purchaseReturn->payment_type !== '') {
                    $refundMethodId = $this->parsePositivePaymentMethodId($purchaseReturn->payment_type);
                    $this->assertValidPaymentMethod($refundMethodId, $tenantId);
                }
                PurchasePayment::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'supplier_id' => (int) $purchaseReturn->supplier_id,
                    'purchase_return_id' => (int) $purchaseReturn->id,
                    'entry_type' => PurchasePayment::ENTRY_REFUND,
                    'reverses_payment_id' => null,
                    'status' => PurchasePayment::STATUS_POSTED,
                    'payment_date' => $this->normalizeDate($purchaseReturn->date?->format('Y-m-d') ?? null),
                    'payment_type' => $refundMethodId,
                    'amount' => $grandTotal,
                    'reference' => $ref,
                    'notes' => 'Cash refund for return ' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)),
                    'created_by' => $actor?->id,
                ]);
            }

            $this->ledgerService->syncPurchaseReturnRefundSummary($purchaseReturn);
            return;
        }

        // UNPAID return credit: auto-apply against remaining due of linked parent Purchase (excess stays in CreditAvail)
        if ($purchaseReturn->purchase_id && ! $this->ledgerService->isExcludedRecord('purchases', (int) $purchaseReturn->purchase_id)) {
            /** @var Purchase|null $linkedPo */
            $linkedPo = $graph['purchases']->firstWhere('id', (int) $purchaseReturn->purchase_id);
            if ($linkedPo) {
                $summary = $this->ledgerService->assembleSummaryFromCollections(
                    $graph['supplier'],
                    $graph['purchases'],
                    $graph['returns'],
                    $graph['payments'],
                    PurchasePaymentAllocation::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('supplier_id', $purchaseReturn->supplier_id)
                        ->orderBy('id')
                        ->get()
                );

                $poBreakdown = $summary['purchase_breakdown'][(int) $linkedPo->id] ?? null;
                $remainingDue = $poBreakdown ? (float) $poBreakdown['due_amount'] : max(0.0, (float) $linkedPo->grand_total - (float) ($linkedPo->paid_amount ?? 0));
                $applyToPo = round(min($grandTotal, max(0.0, $remainingDue)), 2);

                if ($applyToPo > SupplierLedgerService::EPSILON) {
                    PurchasePaymentAllocation::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'supplier_id' => (int) $purchaseReturn->supplier_id,
                        'allocation_type' => PurchasePaymentAllocation::TYPE_RETURN_CREDIT,
                        'target_type' => PurchasePaymentAllocation::TARGET_PURCHASE,
                        'purchase_id' => (int) $linkedPo->id,
                        'payment_id' => null,
                        'purchase_return_id' => (int) $purchaseReturn->id,
                        'reverses_allocation_id' => null,
                        'status' => PurchasePaymentAllocation::STATUS_POSTED,
                        'amount' => $applyToPo,
                        'notes' => 'Auto return credit from ' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)),
                        'created_by' => $actor?->id,
                    ]);

                    $this->ledgerService->syncPurchasePaymentSummary($linkedPo);
                }
            }
        }
    }

    /**
     * Phase 3.2.3 Q2 guard before editing COMPLETED return -> PENDING/items or deleting a PurchaseReturn.
     */
    public function guardAndReverseReturnSettlementForMutation(
        PurchaseReturn $purchaseReturn,
        bool $detachingForDelete = false,
        ?User $actor = null
    ): void {
        $tenantId = (string) ($purchaseReturn->tenant_id ?? '');
        if ($tenantId === '') {
            return;
        }

        $actor = $actor ?? Auth::user();
        $graph = $this->ledgerService->lockSupplierGraph((int) $purchaseReturn->supplier_id, $tenantId);

        $activeRefundExists = $graph['payments']
            ->where('purchase_return_id', (int) $purchaseReturn->id)
            ->where('entry_type', PurchasePayment::ENTRY_REFUND)
            ->where('status', PurchasePayment::STATUS_POSTED)
            ->isNotEmpty();

        if ($activeRefundExists) {
            throw new UnprocessableEntityHttpException(
                'Cannot modify or delete purchase return while a posted cash refund exists. Reverse the cash refund first.'
            );
        }

        $activeAllocs = $graph['allocations']
            ->where('purchase_return_id', (int) $purchaseReturn->id)
            ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED);

        $crossPoAllocExists = $activeAllocs->contains(static function (PurchasePaymentAllocation $a) use ($purchaseReturn): bool {
            if ($a->target_type !== PurchasePaymentAllocation::TARGET_PURCHASE) {
                return true;
            }

            return (int) $a->purchase_id !== (int) $purchaseReturn->purchase_id;
        });

        if ($crossPoAllocExists) {
            throw new UnprocessableEntityHttpException(
                'Cannot modify or delete purchase return while its credit is allocated to another purchase or opening payable. Reverse dependent allocations first.'
            );
        }

        // Check CreditAvail guard for any unallocated credit portion when COMPLETED return is removed/reverted
        if ((int) $purchaseReturn->status === PurchaseReturn::COMPLETED) {
            $summary = $this->ledgerService->assembleSummaryFromCollections(
                $graph['supplier'],
                $graph['purchases'],
                $graph['returns'],
                $graph['payments'],
                $graph['allocations']
            );
            $samePoAllocSum = round((float) $activeAllocs->sum('amount'), 2);
            $unallocatedReturnCredit = round(max(0.0, (float) $purchaseReturn->grand_total - $samePoAllocSum), 2);
            $creditAvailAfter = round((float) $summary['credit_available'] - $unallocatedReturnCredit, 2);

            if ($creditAvailAfter < -SupplierLedgerService::EPSILON) {
                throw new UnprocessableEntityHttpException(
                    'Cannot modify or delete purchase return: its unallocated supplier credit has already been consumed downstream.'
                );
            }
        }

        $this->reverseSamePurchaseReturnCredit($purchaseReturn, $graph['purchases'], $actor);

        if ($detachingForDelete) {
            $refTag = '[Deleted Return ' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . ']';
            PurchasePayment::withoutGlobalScopes()
                ->where('purchase_return_id', $purchaseReturn->id)
                ->get()
                ->each(static function (PurchasePayment $pp) use ($refTag): void {
                    $pp->forceFill([
                        'purchase_return_id' => null,
                        'notes' => trim(($pp->notes ?? '') . ' ' . $refTag),
                    ])->save();
                });

            PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_return_id', $purchaseReturn->id)
                ->get()
                ->each(static function (PurchasePaymentAllocation $a) use ($refTag): void {
                    $a->forceFill([
                        'purchase_return_id' => null,
                        'notes' => trim(($a->notes ?? '') . ' ' . $refTag),
                    ])->save();
                });
        }
    }

    /**
     * Phase 3.2.3 Q4 PO status transition & deletion guards.
     */
    public function guardPurchaseStatusTransitionToOpen(Purchase $purchase, float $newGrandTotal): void
    {
        $tenantId = (string) ($purchase->tenant_id ?? '');
        if ($tenantId === '') {
            return;
        }

        $activeLinkedReturnExists = PurchaseReturn::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->when(Schema::hasColumn('purchases_return', 'lifecycle_state'), static function ($q): void {
                $q->where(static function ($inner): void {
                    $inner->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state');
                });
            })
            ->exists();

        if ($activeLinkedReturnExists) {
            throw new UnprocessableEntityHttpException(
                'Cannot revert purchase from RECEIVED while a purchase return is linked to it.'
            );
        }

        $activeAllocs = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
            ->where('allocation_type', '!=', PurchasePaymentAllocation::TYPE_REVERSAL)
            ->get();

        if ($activeAllocs->contains(static fn (PurchasePaymentAllocation $a): bool =>
            $a->allocation_type === PurchasePaymentAllocation::TYPE_RETURN_CREDIT
        )) {
            throw new UnprocessableEntityHttpException(
                'Cannot revert purchase from RECEIVED while return credit allocations are posted against it.'
            );
        }

        $totalActiveAlloc = round((float) $activeAllocs->sum('amount'), 2);
        if ($totalActiveAlloc > ($newGrandTotal + SupplierLedgerService::EPSILON)) {
            throw new UnprocessableEntityHttpException(sprintf(
                'Cannot update purchase grand total (%.2f) below existing posted allocations (%.2f). Reverse excess allocations first.',
                $newGrandTotal,
                $totalActiveAlloc
            ));
        }
    }

    public function guardAndDetachPurchaseOnDelete(Purchase $purchase): void
    {
        $hasPostedAllocs = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
            ->where('allocation_type', '!=', PurchasePaymentAllocation::TYPE_REVERSAL)
            ->exists();

        if ($hasPostedAllocs) {
            throw new UnprocessableEntityHttpException(
                'Cannot delete purchase while active payment or credit allocations exist. Reverse the allocations first.'
            );
        }

        $refTag = '[Deleted Purchase ' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ']';
        PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->get()
            ->each(static function (PurchasePaymentAllocation $a) use ($refTag): void {
                $a->forceFill([
                    'purchase_id' => null,
                    'notes' => trim(($a->notes ?? '') . ' ' . $refTag),
                ])->save();
            });
    }

    public function reverseAllocation(int $allocationId, ?string $notes = null, ?User $actor = null): PurchasePaymentAllocation
    {
        $actor = $actor ?? Auth::user();
        $tenantId = $this->resolveTenantId($actor);

        return DB::transaction(function () use ($allocationId, $notes, $actor, $tenantId): PurchasePaymentAllocation {
            $lookup = PurchasePaymentAllocation::withoutGlobalScopes()->whereKey($allocationId);
            if ($tenantId !== null) {
                $lookup->where('tenant_id', $tenantId);
            }
            $target = $lookup->firstOrFail();

            $graph = $this->ledgerService->lockSupplierGraph((int) $target->supplier_id, (string) $target->tenant_id);
            /** @var PurchasePaymentAllocation $alloc */
            $alloc = $graph['allocations']->firstWhere('id', (int) $target->id) ?? $target;

            if ($alloc->status !== PurchasePaymentAllocation::STATUS_POSTED
                || $alloc->allocation_type === PurchasePaymentAllocation::TYPE_REVERSAL) {
                throw new UnprocessableEntityHttpException('Only active posted allocations can be reversed.');
            }

            if ($alloc->allocation_type === PurchasePaymentAllocation::TYPE_RETURN_CREDIT && $alloc->purchase_return_id && $alloc->purchase_id) {
                $linkedReturn = $graph['returns']->firstWhere('id', (int) $alloc->purchase_return_id);
                if ($linkedReturn
                    && (int) $linkedReturn->status === PurchaseReturn::COMPLETED
                    && (int) $linkedReturn->purchase_id === (int) $alloc->purchase_id) {
                    throw new UnprocessableEntityHttpException(
                        'Cannot directly reverse an active same-purchase return credit allocation. Edit or delete the purchase return instead.'
                    );
                }
            }

            $reversal = $this->createAllocationReversalRow($alloc, $notes ?? 'Manual allocation reversal', $actor);

            if ($alloc->target_type === PurchasePaymentAllocation::TARGET_PURCHASE && $alloc->purchase_id) {
                $po = $graph['purchases']->firstWhere('id', (int) $alloc->purchase_id);
                if ($po) {
                    $this->ledgerService->syncPurchasePaymentSummary($po);
                }
            }

            return $reversal;
        });
    }

    public function reversePayment(int $paymentId, ?string $notes = null, ?User $actor = null): PurchasePayment
    {
        $actor = $actor ?? Auth::user();
        $tenantId = $this->resolveTenantId($actor);

        return DB::transaction(function () use ($paymentId, $notes, $actor, $tenantId): PurchasePayment {
            $lookup = PurchasePayment::withoutGlobalScopes()->whereKey($paymentId);
            if ($tenantId !== null) {
                $lookup->where('tenant_id', $tenantId);
            }
            $target = $lookup->firstOrFail();

            $graph = $this->ledgerService->lockSupplierGraph((int) $target->supplier_id, (string) $target->tenant_id);
            /** @var PurchasePayment $payment */
            $payment = $graph['payments']->firstWhere('id', (int) $target->id) ?? $target;

            if ($payment->status !== PurchasePayment::STATUS_POSTED
                || ! in_array($payment->entry_type, [PurchasePayment::ENTRY_PAYMENT, PurchasePayment::ENTRY_REFUND], true)) {
                throw new UnprocessableEntityHttpException('Only active posted payments or refunds can be reversed.');
            }

            $activePaymentAllocs = $graph['allocations']
                ->where('payment_id', (int) $payment->id)
                ->where('allocation_type', PurchasePaymentAllocation::TYPE_PAYMENT)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED);

            if ($payment->entry_type === PurchasePayment::ENTRY_PAYMENT) {
                $summary = $this->ledgerService->assembleSummaryFromCollections(
                    $graph['supplier'],
                    $graph['purchases'],
                    $graph['returns'],
                    $graph['payments'],
                    $graph['allocations']
                );
                $linkedAllocSum = round((float) $activePaymentAllocs->sum('amount'), 2);
                $unallocatedFreed = round((float) $payment->amount - $linkedAllocSum, 2);
                $creditAvailAfter = round((float) $summary['credit_available'] - $unallocatedFreed, 2);

                if ($creditAvailAfter < -SupplierLedgerService::EPSILON) {
                    throw new UnprocessableEntityHttpException(
                        'Cannot reverse payment: supplier credit from this payment has already been refunded or consumed downstream. Reverse dependent entries first.'
                    );
                }

                $affectedPurchaseIds = [];
                foreach ($activePaymentAllocs as $alloc) {
                    $this->createAllocationReversalRow($alloc, $notes ?? 'Cascade reversal from payment ' . $payment->reference, $actor);
                    if ($alloc->target_type === PurchasePaymentAllocation::TARGET_PURCHASE && $alloc->purchase_id) {
                        $affectedPurchaseIds[(int) $alloc->purchase_id] = true;
                    }
                }

                foreach (array_keys($affectedPurchaseIds) as $pid) {
                    $po = $graph['purchases']->firstWhere('id', $pid);
                    if ($po) {
                        $this->ledgerService->syncPurchasePaymentSummary($po);
                    }
                }
            }

            $payment->forceFill(['status' => PurchasePayment::STATUS_REVERSED])->save();

            $revReference = $this->resolveOrGenerateReference(
                (string) $payment->tenant_id,
                null,
                'REV_' . ($payment->reference ?: $payment->id)
            );

            $reversal = PurchasePayment::withoutGlobalScopes()->create([
                'tenant_id' => (string) $payment->tenant_id,
                'supplier_id' => (int) $payment->supplier_id,
                'purchase_return_id' => $payment->purchase_return_id,
                'entry_type' => PurchasePayment::ENTRY_REVERSAL,
                'reverses_payment_id' => (int) $payment->id,
                'status' => PurchasePayment::STATUS_POSTED,
                'payment_date' => Carbon::now()->toDateString(),
                'payment_type' => $payment->payment_type,
                'amount' => round((float) $payment->amount, 2),
                'reference' => $revReference,
                'notes' => $notes ?? ('Reversal of ' . ($payment->reference ?? ('#' . $payment->id))),
                'created_by' => $actor?->id,
            ]);

            if ($payment->entry_type === PurchasePayment::ENTRY_REFUND && $payment->purchase_return_id) {
                $pr = $graph['returns']->firstWhere('id', (int) $payment->purchase_return_id);
                if ($pr) {
                    // PR.status stays COMPLETED (1); payment_status becomes UNPAID (2) returning credit to CreditAvail
                    $this->ledgerService->syncPurchaseReturnRefundSummary($pr);
                }
            }

            return $reversal;
        });
    }

    private function reverseSamePurchaseReturnCredit(PurchaseReturn $purchaseReturn, $lockedPurchases, ?User $actor): void
    {
        if (! $purchaseReturn->purchase_id) {
            return;
        }

        $samePoAllocs = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_return_id', $purchaseReturn->id)
            ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
            ->where('target_type', PurchasePaymentAllocation::TARGET_PURCHASE)
            ->where('purchase_id', $purchaseReturn->purchase_id)
            ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
            ->get();

        foreach ($samePoAllocs as $alloc) {
            $this->createAllocationReversalRow($alloc, 'Return mutation reversal (' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . ')', $actor);
        }

        if ($samePoAllocs->isNotEmpty()) {
            $po = $lockedPurchases->firstWhere('id', (int) $purchaseReturn->purchase_id)
                ?? Purchase::withoutGlobalScopes()->whereKey($purchaseReturn->purchase_id)->first();
            if ($po) {
                $this->ledgerService->syncPurchasePaymentSummary($po);
            }
        }
    }

    private function createAllocationReversalRow(
        PurchasePaymentAllocation $original,
        string $notes,
        ?User $actor
    ): PurchasePaymentAllocation {
        $original->forceFill(['status' => PurchasePaymentAllocation::STATUS_REVERSED])->save();

        return PurchasePaymentAllocation::withoutGlobalScopes()->create([
            'tenant_id' => (string) $original->tenant_id,
            'supplier_id' => (int) $original->supplier_id,
            'allocation_type' => PurchasePaymentAllocation::TYPE_REVERSAL,
            'target_type' => (string) $original->target_type,
            'purchase_id' => $original->purchase_id,
            'payment_id' => $original->payment_id,
            'purchase_return_id' => $original->purchase_return_id,
            'reverses_allocation_id' => (int) $original->id,
            'status' => PurchasePaymentAllocation::STATUS_POSTED,
            'amount' => round((float) $original->amount, 2),
            'notes' => $notes,
            'created_by' => $actor?->id,
        ]);
    }

    private function validateAllocationsAgainstSummary(
        array $allocInputs,
        Supplier $supplier,
        array $summary,
        string $sourceType
    ): void {
        $poTotalsRequested = [];
        $obPayableRequested = 0.0;

        foreach ($allocInputs as $row) {
            $targetType = (string) ($row['target_type'] ?? PurchasePaymentAllocation::TARGET_PURCHASE);
            $amount = round((float) ($row['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new UnprocessableEntityHttpException('Allocation amount must be greater than zero.');
            }

            if ($targetType === PurchasePaymentAllocation::TARGET_OPENING_PAYABLE) {
                $obPayableRequested = round($obPayableRequested + $amount, 2);
                continue;
            }

            if ($targetType !== PurchasePaymentAllocation::TARGET_PURCHASE) {
                throw new UnprocessableEntityHttpException('Invalid allocation target_type.');
            }

            $purchaseId = (int) ($row['purchase_id'] ?? 0);
            if ($purchaseId <= 0) {
                throw new UnprocessableEntityHttpException('purchase_id is required when target_type is purchase.');
            }

            if ($this->ledgerService->isExcludedRecord('purchases', $purchaseId)) {
                throw new UnprocessableEntityHttpException('Quarantined or excluded historical purchases cannot receive supplier ledger allocations.');
            }

            $po = Purchase::withoutGlobalScopes()->whereKey($purchaseId)->first();
            if (! $po || empty($po->tenant_id) || (string) $po->tenant_id !== (string) $supplier->tenant_id) {
                throw new UnprocessableEntityHttpException('Target purchase does not belong to this tenant.');
            }
            if ((int) $po->supplier_id !== (int) $supplier->id) {
                throw new UnprocessableEntityHttpException('Target purchase does not belong to the selected supplier.');
            }

            $poTotalsRequested[$purchaseId] = round(($poTotalsRequested[$purchaseId] ?? 0.0) + $amount, 2);
        }

        $obPayableDue = (float) ($summary['opening_payable_due'] ?? 0);
        if ($obPayableRequested > ($obPayableDue + SupplierLedgerService::EPSILON)) {
            throw new UnprocessableEntityHttpException(sprintf(
                'Allocation to opening payable (%.2f) exceeds remaining opening payable due (%.2f).',
                $obPayableRequested,
                $obPayableDue
            ));
        }

        foreach ($poTotalsRequested as $purchaseId => $reqAmt) {
            $breakdown = $summary['purchase_breakdown'][$purchaseId] ?? null;
            if (! $breakdown) {
                throw new UnprocessableEntityHttpException("Purchase #{$purchaseId} is not eligible for supplier ledger allocation.");
            }
            $due = (float) $breakdown['due_amount'];
            if ($reqAmt > ($due + SupplierLedgerService::EPSILON)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Allocation (%.2f) for purchase %s exceeds remaining due (%.2f).',
                    $reqAmt,
                    $breakdown['reference_code'] ?? ('#' . $purchaseId),
                    $due
                ));
            }
            if ($sourceType === PurchasePaymentAllocation::TYPE_RETURN_CREDIT
                && ! in_array((int) $breakdown['status'], [Purchase::RECEIVED], true)) {
                // Return credit can still settle received/due payables cleanly without restriction unless policy forbids
            }
        }
    }

    private function parsePositivePaymentMethodId(mixed $rawPaymentType): int
    {
        if (is_int($rawPaymentType)) {
            if ($rawPaymentType > 0) {
                return $rawPaymentType;
            }
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this tenant.');
        }

        if (is_string($rawPaymentType) && preg_match('/^\d+$/', $rawPaymentType) === 1) {
            $parsed = (int) $rawPaymentType;
            if ($parsed > 0) {
                return $parsed;
            }
        }

        throw new UnprocessableEntityHttpException('Selected payment method is invalid for this tenant.');
    }

    private function assertValidPaymentMethod(int $paymentMethodId, string $tenantId): void
    {
        $exists = PaymentMethod::withoutGlobalScopes()
            ->where('id', $paymentMethodId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (! $exists) {
            throw new UnprocessableEntityHttpException('Selected payment method does not exist for this tenant.');
        }
    }

    private function resolveOrGenerateReference(string $tenantId, ?string $rawRef, string $prefix): string
    {
        $trimmed = $rawRef !== null ? trim($rawRef) : '';
        if ($trimmed !== '') {
            $exists = PurchasePayment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('reference', $trimmed)
                ->exists();
            if ($exists) {
                throw new UnprocessableEntityHttpException("Payment reference '{$trimmed}' already exists for this tenant.");
            }

            return $trimmed;
        }

        do {
            $candidate = $prefix . '_' . Str::upper(Str::random(6));
            $exists = PurchasePayment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('reference', $candidate)
                ->exists();
        } while ($exists);

        return $candidate;
    }

    private function normalizeDate(?string $date): string
    {
        if (! $date) {
            return Carbon::now()->toDateString();
        }

        return Carbon::parse($date)->toDateString();
    }

    private function resolveTenantId(?User $actor): ?string
    {
        if ($actor && ! empty($actor->tenant_id)) {
            return (string) $actor->tenant_id;
        }

        return null;
    }
}
