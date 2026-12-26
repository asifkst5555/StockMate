<?php

namespace App\Repositories;

use App\Models\CashCount;
use App\Models\CashDrawerMovement;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\Sale;
use App\Models\SalesPayment;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\CashDrawer\DenominationService;
use App\Services\Lifecycle\ApprovalWorkflowService;
use Exception;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SalesPaymentRepository
 */
class SalesPaymentRepository extends BaseRepository
{
    /**
     * @var string[]
     */
    protected $fieldSearchable = [
        'payment_date',
        'payment_type',
        'amount',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'sale_id',
        'payment_date',
        'payment_type',
        'amount',
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model(): string
    {
        return SalesPayment::class;
    }

    private function resolveValidatedPaymentMethod(mixed $rawPaymentType, string $tenantId): PaymentMethod
    {
        $raw = is_array($rawPaymentType) ? ($rawPaymentType['value'] ?? null) : $rawPaymentType;
        if (is_bool($raw)) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }
        $methodId = null;
        if (is_int($raw) && $raw > 0) {
            $methodId = $raw;
        } elseif (is_string($raw) && preg_match('/^\d+$/', $raw) === 1 && (int) $raw > 0) {
            $methodId = (int) $raw;
        }
        if ($methodId === null) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        $query = PaymentMethod::query()->whereKey($methodId);
        if ($tenantId !== '' && Schema::hasColumn('payment_methods', 'tenant_id')) {
            $query->withoutGlobalScope('tenant')->where('tenant_id', $tenantId);
        }
        $method = $query->first();
        if (! $method) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        return $method;
    }

    /**
     * @return mixed
     */
    public function storeSalePayment($input, $sale)
    {
        try {
            DB::beginTransaction();

            /** @var Sale $lockedSale */
            $lockedSale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if (in_array((string) ($lockedSale->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot record a payment on a voided or reversed sale.');
            }

            $actor = Auth::user();
            $tenantId = (string) ($lockedSale->tenant_id ?? $actor?->tenant_id ?? '');
            $paymentMethod = $this->resolveValidatedPaymentMethod($input['payment_type'] ?? null, $tenantId);

            $payAmount = isset($input['amount']) ? (float) $input['amount'] : 0.0;
            $tenderedRaw = $input['tendered_amount'] ?? $input['received_amount'] ?? $payAmount;
            $tenderedAmount = (float) $tenderedRaw;

            if (! is_finite($payAmount) || ! is_finite($tenderedAmount) || $payAmount <= 0 || $tenderedAmount <= 0) {
                throw new UnprocessableEntityHttpException('Payment amount must be greater than zero.');
            }

            $existAmount = (float) SalesPayment::whereSaleId($lockedSale->id)->sum('amount');
            $remainingDue = max(0.0, round((float) $lockedSale->grand_total - $existAmount, 2));

            $appliedMinor = DenominationService::toMinor($payAmount);
            $tenderedMinor = DenominationService::toMinor($tenderedAmount);
            $remainingMinor = DenominationService::toMinor($remainingDue);

            if ($remainingMinor <= 0) {
                throw new UnprocessableEntityHttpException('Invoice is already fully paid.');
            }

            $drawerSettings = app(CashDrawerSettingsService::class)->getResolvedConfig($tenantId);
            $activeShift = ($tenantId !== '' && $actor && Schema::hasTable('pos_register_shifts'))
                ? app(CashDrawerShiftService::class)->getCurrentOpenShift($tenantId, (int) $actor->id)
                : null;

            if ($paymentMethod->isCashMethod()) {
                $appliedMinor = min($appliedMinor, $remainingMinor);
                $tenderedMinor = max($tenderedMinor, $appliedMinor);
                $changeMinor = max(0, $tenderedMinor - $appliedMinor);

                if ($changeMinor > 0 && $appliedMinor < $remainingMinor) {
                    throw new UnprocessableEntityHttpException('Partial cash payment cannot return change while leaving an unpaid balance.');
                }
                if ($drawerSettings['enabled'] && ! $drawerSettings['allow_over_tender_change'] && $changeMinor > 0) {
                    throw new UnprocessableEntityHttpException('Cash over-tendering is disabled by store Cash Drawer settings.');
                }
            } else {
                if ($appliedMinor > $remainingMinor || $tenderedMinor > $remainingMinor) {
                    throw new UnprocessableEntityHttpException('Non-cash payment amount cannot exceed the remaining due balance.');
                }
                if ($tenderedMinor > $appliedMinor) {
                    throw new UnprocessableEntityHttpException('Only cash payment rows may exceed their applied amount for change.');
                }
                $changeMinor = 0;
            }

            $appliedAmount = DenominationService::fromMinor($appliedMinor);
            $tenderedFinal = DenominationService::fromMinor($tenderedMinor);
            $changeAmount = DenominationService::fromMinor($changeMinor);

            $tenderedDenoms = is_array($input['tendered_denominations'] ?? ($input['denomination_breakdown'] ?? null))
                ? ($input['tendered_denominations'] ?? $input['denomination_breakdown'])
                : [];
            $changeDenoms = is_array($input['change_denominations'] ?? null) ? $input['change_denominations'] : [];

            $tenderedCashCountId = null;
            $tenderedCountModel = null;
            $changeCountModel = null;
            if ($paymentMethod->isCashMethod() && $drawerSettings['enabled']) {
                if ($drawerSettings['require_checkout_denominations'] && empty($tenderedDenoms)) {
                    throw new UnprocessableEntityHttpException('Denomination breakdown is required for cash payments under store Cash Drawer settings.');
                }
                if ($drawerSettings['denomination_tracking'] && ! empty($tenderedDenoms) && $tenantId !== '' && $actor) {
                    $denomService = app(DenominationService::class);
                    $count = $denomService->recordCashCount(
                        $tenantId,
                        $activeShift?->id,
                        (int) $actor->id,
                        CashCount::CONTEXT_CHECKOUT_TENDERED,
                        $tenderedDenoms,
                        $activeShift?->currency_id,
                        'sale',
                        $lockedSale->id
                    );
                    if ($count->total_minor !== $tenderedMinor) {
                        throw new UnprocessableEntityHttpException('Payment denomination total does not match cash tendered amount.');
                    }
                    $tenderedCashCountId = $count->id;
                    $tenderedCountModel = $count;
                }
                if ($drawerSettings['denomination_tracking'] && ! empty($changeDenoms) && $tenantId !== '' && $actor) {
                    $changeCount = app(DenominationService::class)->recordCashCount(
                        $tenantId,
                        $activeShift?->id,
                        (int) $actor->id,
                        CashCount::CONTEXT_CHECKOUT_CHANGE,
                        $changeDenoms,
                        $activeShift?->currency_id,
                        'sale',
                        $lockedSale->id
                    );
                    if ($changeCount->total_minor !== $changeMinor) {
                        throw new UnprocessableEntityHttpException('Change denomination total does not match change returned amount.');
                    }
                    $changeCountModel = $changeCount;
                }
            }

            $paidAmount = DenominationService::fromMinor(DenominationService::toMinor($existAmount) + $appliedMinor);
            $paymentStatus = $paidAmount >= round((float) $lockedSale->grand_total, 2)
                ? Sale::PAID
                : Sale::PARTIAL_PAID;

            $paymentPayload = Arr::only($input, ['reference', 'payment_date']);
            $paymentPayload['sale_id'] = $lockedSale->id;
            $paymentPayload['payment_type'] = $paymentMethod->id;
            $paymentPayload['amount'] = $appliedAmount;
            $paymentPayload['received_amount'] = $tenderedFinal;
            if (Schema::hasColumn('sales_payments', 'tendered_amount')) {
                $paymentPayload['tendered_amount'] = $tenderedFinal;
            }
            if (Schema::hasColumn('sales_payments', 'change_amount')) {
                $paymentPayload['change_amount'] = $changeAmount;
            }
            if ($activeShift && Schema::hasColumn('sales_payments', 'shift_id')) {
                $paymentPayload['shift_id'] = $activeShift->id;
            }

            $salePayment = SalesPayment::create($paymentPayload);

            if ($tenderedCountModel) {
                $tenderedCountModel->update([
                    'reference_type' => 'sales_payment',
                    'reference_id' => $salePayment->id,
                ]);
            }
            if ($changeCountModel) {
                $changeCountModel->update([
                    'reference_type' => 'sales_payment',
                    'reference_id' => $salePayment->id,
                ]);
            }

            $lockedSale->update([
                'payment_type' => $paymentMethod->id,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'received_amount' => DenominationService::fromMinor(
                    DenominationService::toMinor($lockedSale->received_amount ?? $existAmount) + $tenderedMinor
                ),
            ]);

            if (
                $activeShift
                && $actor
                && $paymentMethod->isCashMethod()
                && $drawerSettings['enabled']
            ) {
                app(CashDrawerShiftService::class)->recordMovement(
                    $activeShift,
                    $actor,
                    CashDrawerMovement::TYPE_SALE_CASH,
                    CashDrawerMovement::DIRECTION_IN,
                    $appliedAmount,
                    [
                        'tendered_amount' => $tenderedFinal,
                        'change_amount' => $changeAmount,
                        'cash_count_id' => $tenderedCashCountId,
                        'reference_type' => 'sales_payment',
                        'reference_id' => $salePayment->id,
                        'reason' => 'Sale payment captured #' . ($lockedSale->reference_code ?: $lockedSale->id),
                    ]
                );
            }

            DB::commit();

            return $salePayment;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function updateSalePayment($input, $salesPayment)
    {
        $rawKey = $input['idempotency_key'] ?? null;
        $idempotencyKey = null;
        if ($rawKey !== null) {
            $trimmedKey = trim((string) $rawKey);
            if ($trimmedKey !== '') {
                if (strlen($trimmedKey) > 128 || ! preg_match('/^[A-Za-z0-9_\-\.:]+$/', $trimmedKey)) {
                    throw new UnprocessableEntityHttpException('Invalid Idempotency-Key header format.');
                }
                $idempotencyKey = $trimmedKey;
            }
        }

        $actor = Auth::user();
        $cacheLock = null;
        $recordKey = null;
        $payloadHash = null;
        $ownerToken = null;
        $committed = false;

        if ($idempotencyKey !== null && Cache::getStore() instanceof LockProvider) {
            $tenantScope = (string) ($actor?->tenant_id ?? 'global');
            $actorScope = (int) ($actor?->id ?? 0);
            $keyHash = hash('sha256', $idempotencyKey);
            $recordKey = "sales_payment_update:{$tenantScope}:{$actorScope}:{$salesPayment->id}:{$keyHash}";
            $lockKey = "sales_payment_update_lock:{$tenantScope}:{$actorScope}:{$salesPayment->id}:{$keyHash}";
            $payloadHash = $this->computeUpdatePaymentPayloadHash((int) $salesPayment->id, is_array($input) ? $input : []);

            $cacheLock = Cache::lock($lockKey, 60);
            if (! $cacheLock->get()) {
                throw new ConflictHttpException('Payment update request is already being processed. Please wait.');
            }

            $existingRecord = Cache::get($recordKey);
            if (is_array($existingRecord)) {
                if (($existingRecord['status'] ?? null) === 'processing') {
                    $cacheLock->release();
                    throw new ConflictHttpException('Payment update request is already being processed. Please wait.');
                }
                if (($existingRecord['status'] ?? null) === 'completed') {
                    $cacheLock->release();
                    if (($existingRecord['payload_hash'] ?? '') !== $payloadHash) {
                        throw new ConflictHttpException('Idempotency-Key has already been used with a different payment update payload.');
                    }

                    return SalesPayment::whereKey($salesPayment->id)->firstOrFail();
                }
            }

            $ownerToken = Str::random(32);
            Cache::put($recordKey, [
                'status' => 'processing',
                'owner_token' => $ownerToken,
                'payload_hash' => $payloadHash,
                'started_at' => now()->timestamp,
            ], 120);
        }

        try {
            DB::beginTransaction();

            /** @var SalesPayment $lockedPayment */
            $lockedPayment = SalesPayment::whereKey($salesPayment->id)->lockForUpdate()->firstOrFail();

            if (
                ($lockedPayment->entry_type ?? 'payment') === 'reversal'
                || in_array((string) ($lockedPayment->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)
            ) {
                throw new UnprocessableEntityHttpException('Reversed or reversal payment entries cannot be edited.');
            }

            /** @var Sale $sale */
            $sale = Sale::whereKey($lockedPayment->sale_id)->lockForUpdate()->firstOrFail();
            if (in_array((string) ($sale->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot modify payments on a voided or reversed sale.');
            }

            $tenantId = (string) ($sale->tenant_id ?? $actor?->tenant_id ?? '');

            // Closed-shift and closed-register protection
            $paymentShift = null;
            if (Schema::hasTable('pos_register_shifts')) {
                if (Schema::hasColumn('sales_payments', 'shift_id') && ! empty($lockedPayment->shift_id)) {
                    $paymentShift = PosRegisterShift::withoutGlobalScope('tenant')
                        ->whereKey((int) $lockedPayment->shift_id)
                        ->lockForUpdate()
                        ->first();
                    if ($paymentShift && ! $paymentShift->isOpen()) {
                        throw new UnprocessableEntityHttpException('Payments belonging to a closed or reconciled POS register shift cannot be edited.');
                    }
                } elseif (Schema::hasTable('cash_drawer_movements')) {
                    $movementShiftIds = CashDrawerMovement::withoutGlobalScope('tenant')
                        ->where('reference_type', 'sales_payment')
                        ->where('reference_id', $lockedPayment->id)
                        ->pluck('shift_id')
                        ->unique()
                        ->all();
                    foreach ($movementShiftIds as $mShiftId) {
                        $mShift = PosRegisterShift::withoutGlobalScope('tenant')
                            ->whereKey((int) $mShiftId)
                            ->lockForUpdate()
                            ->first();
                        if ($mShift && ! $mShift->isOpen()) {
                            throw new UnprocessableEntityHttpException('Payments belonging to a closed or reconciled POS register shift cannot be edited.');
                        }
                        if (! $paymentShift && $mShift) {
                            $paymentShift = $mShift;
                        }
                    }
                }

                if (! $paymentShift && $sale->user_id) {
                    $paymentTimestamp = $lockedPayment->created_at ?? $sale->created_at;
                    if ($paymentTimestamp) {
                        $coveringClosedShift = PosRegisterShift::withoutGlobalScope('tenant')
                            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
                            ->where('assigned_cashier_id', (int) $sale->user_id)
                            ->whereNotNull('closed_at')
                            ->where('opened_at', '<=', $paymentTimestamp)
                            ->where('closed_at', '>=', $paymentTimestamp)
                            ->exists();
                        if ($coveringClosedShift) {
                            throw new UnprocessableEntityHttpException('Payments belonging to a closed or reconciled POS register shift cannot be edited.');
                        }
                    }
                }
            }

            if (app(ApprovalWorkflowService::class)->isSaleInClosedRegister($sale)) {
                throw new UnprocessableEntityHttpException('Payments belonging to a closed POS register cannot be edited.');
            }

            $rawPaymentType = $input['payment_type'] ?? $lockedPayment->payment_type;
            $paymentMethod = $this->resolveValidatedPaymentMethod($rawPaymentType, $tenantId);

            $oldMethod = $lockedPayment->payment_type
                ? PaymentMethod::withoutGlobalScope('tenant')->whereKey((int) $lockedPayment->payment_type)->first()
                : null;
            $oldIsCash = $oldMethod ? $oldMethod->isCashMethod() : ((int) $lockedPayment->payment_type === Sale::CASH);
            $oldAppliedMinor = DenominationService::toMinor($lockedPayment->amount ?? 0);

            $payAmount = isset($input['amount']) ? (float) $input['amount'] : (float) $lockedPayment->amount;
            $hasExplicitTendered = array_key_exists('tendered_amount', $input) || array_key_exists('received_amount', $input);
            $tenderedRaw = $input['tendered_amount']
                ?? $input['received_amount']
                ?? (isset($input['amount'])
                    ? $payAmount
                    : ($lockedPayment->tendered_amount ?? $lockedPayment->received_amount ?? $payAmount));
            $tenderedAmount = (float) $tenderedRaw;

            if (! is_finite($payAmount) || ! is_finite($tenderedAmount) || $payAmount <= 0 || $tenderedAmount <= 0) {
                throw new UnprocessableEntityHttpException('Payment amount must be greater than zero.');
            }

            $otherPaidQuery = SalesPayment::where('sale_id', $sale->id)->where('id', '!=', $lockedPayment->id);
            if (Schema::hasColumn('sales_payments', 'entry_type')) {
                $otherPaidQuery->where(fn ($q) => $q->where('entry_type', 'payment')->orWhereNull('entry_type'));
            }
            if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
                $otherPaidQuery->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'));
            }
            $otherPaidMinor = DenominationService::toMinor((float) $otherPaidQuery->sum('amount'));
            $grandTotalMinor = DenominationService::toMinor($sale->grand_total ?? 0);
            $remainingMinor = max(0, $grandTotalMinor - $otherPaidMinor);

            if ($remainingMinor <= 0) {
                throw new UnprocessableEntityHttpException('Invoice is already fully covered by other payments.');
            }

            $requestedAppliedMinor = DenominationService::toMinor($payAmount);
            $requestedTenderedMinor = DenominationService::toMinor($tenderedAmount);

            $drawerSettings = app(CashDrawerSettingsService::class)->getResolvedConfig($tenantId);
            $activeShift = null;
            if (! $paymentShift && $tenantId !== '' && $actor && Schema::hasTable('pos_register_shifts')) {
                $candidateShift = app(CashDrawerShiftService::class)->getCurrentOpenShift($tenantId, (int) $actor->id);
                if ($candidateShift) {
                    $activeShift = PosRegisterShift::withoutGlobalScope('tenant')
                        ->whereKey($candidateShift->id)
                        ->lockForUpdate()
                        ->first();
                }
            }

            if ($paymentMethod->isCashMethod()) {
                $tenderedMinor = max($requestedTenderedMinor, $requestedAppliedMinor);
                $desiredApplied = $hasExplicitTendered ? $requestedAppliedMinor : $tenderedMinor;
                $appliedMinor = min($desiredApplied, $remainingMinor);
                $changeMinor = max(0, $tenderedMinor - $appliedMinor);

                if ($changeMinor > 0 && $appliedMinor < $remainingMinor) {
                    throw new UnprocessableEntityHttpException('Partial cash payment cannot return change while leaving an unpaid balance.');
                }
                if ($drawerSettings['enabled'] && ! $drawerSettings['allow_over_tender_change'] && $changeMinor > 0) {
                    throw new UnprocessableEntityHttpException('Cash over-tendering is disabled by store Cash Drawer settings.');
                }
            } else {
                if ($requestedAppliedMinor > $remainingMinor || $requestedTenderedMinor > $remainingMinor) {
                    throw new UnprocessableEntityHttpException('Non-cash payment amount cannot exceed the remaining due balance.');
                }
                if ($requestedTenderedMinor > $requestedAppliedMinor) {
                    throw new UnprocessableEntityHttpException('Only cash payment rows may exceed their applied amount for change.');
                }
                $appliedMinor = $requestedAppliedMinor;
                $tenderedMinor = $requestedAppliedMinor;
                $changeMinor = 0;
            }

            $appliedAmount = DenominationService::fromMinor($appliedMinor);
            $tenderedFinal = DenominationService::fromMinor($tenderedMinor);
            $changeAmount = DenominationService::fromMinor($changeMinor);

            $targetShift = $paymentShift ?: $activeShift;

            $tenderedDenoms = is_array($input['tendered_denominations'] ?? ($input['denomination_breakdown'] ?? null))
                ? ($input['tendered_denominations'] ?? $input['denomination_breakdown'])
                : [];
            $changeDenoms = is_array($input['change_denominations'] ?? null) ? $input['change_denominations'] : [];

            $tenderedCashCountId = null;
            if ($paymentMethod->isCashMethod() && $drawerSettings['enabled']) {
                if ($drawerSettings['denomination_tracking'] && ! empty($tenderedDenoms) && $tenantId !== '' && $actor) {
                    $denomService = app(DenominationService::class);
                    $count = $denomService->recordCashCount(
                        $tenantId,
                        $targetShift?->id,
                        (int) $actor->id,
                        CashCount::CONTEXT_CHECKOUT_TENDERED,
                        $tenderedDenoms,
                        $targetShift?->currency_id,
                        'sales_payment',
                        $lockedPayment->id
                    );
                    if ($count->total_minor !== $tenderedMinor) {
                        throw new UnprocessableEntityHttpException('Payment denomination total does not match cash tendered amount.');
                    }
                    $tenderedCashCountId = $count->id;
                }
                if ($drawerSettings['denomination_tracking'] && ! empty($changeDenoms) && $tenantId !== '' && $actor) {
                    $changeCount = app(DenominationService::class)->recordCashCount(
                        $tenantId,
                        $targetShift?->id,
                        (int) $actor->id,
                        CashCount::CONTEXT_CHECKOUT_CHANGE,
                        $changeDenoms,
                        $targetShift?->currency_id,
                        'sales_payment',
                        $lockedPayment->id
                    );
                    if ($changeCount->total_minor !== $changeMinor) {
                        throw new UnprocessableEntityHttpException('Change denomination total does not match change returned amount.');
                    }
                }
            }

            $safeUpdate = Arr::only($input, ['reference', 'payment_date']);
            $safeUpdate['payment_type'] = $paymentMethod->id;
            $safeUpdate['amount'] = $appliedAmount;
            $safeUpdate['received_amount'] = $tenderedFinal;
            if (Schema::hasColumn('sales_payments', 'tendered_amount')) {
                $safeUpdate['tendered_amount'] = $tenderedFinal;
            }
            if (Schema::hasColumn('sales_payments', 'change_amount')) {
                $safeUpdate['change_amount'] = $changeAmount;
            }

            $belongsToTargetShift = false;
            if ($targetShift && Schema::hasTable('cash_drawer_movements')) {
                $existingMovements = CashDrawerMovement::withoutGlobalScope('tenant')
                    ->where('shift_id', $targetShift->id)
                    ->where('reference_type', 'sales_payment')
                    ->where('reference_id', $lockedPayment->id)
                    ->whereIn('movement_type', [
                        CashDrawerMovement::TYPE_SALE_CASH,
                        CashDrawerMovement::TYPE_PAYMENT_REVERSAL,
                        CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT,
                    ])
                    ->get();

                $loggedCashMinor = 0;
                foreach ($existingMovements as $m) {
                    $loggedCashMinor += $m->direction === CashDrawerMovement::DIRECTION_IN
                        ? (int) $m->amount_minor
                        : -(int) $m->amount_minor;
                }

                $paymentTs = $lockedPayment->created_at ?? $sale->created_at;
                $belongsToTargetShift = ($lockedPayment->shift_id !== null && (int) $lockedPayment->shift_id === (int) $targetShift->id)
                    || ($lockedPayment->shift_id === null
                        && (int) $sale->user_id === (int) $targetShift->assigned_cashier_id
                        && $paymentTs !== null
                        && $targetShift->opened_at !== null
                        && $paymentTs >= $targetShift->opened_at);

                if (
                    $belongsToTargetShift
                    && $lockedPayment->shift_id === null
                    && $paymentMethod->isCashMethod()
                    && Schema::hasColumn('sales_payments', 'shift_id')
                ) {
                    $safeUpdate['shift_id'] = $targetShift->id;
                }
            }

            $lockedPayment->update($safeUpdate);

            if (
                $targetShift
                && $actor
                && $drawerSettings['enabled']
                && Schema::hasTable('cash_drawer_movements')
            ) {
                $baselineMinor = $belongsToTargetShift
                    ? ($loggedCashMinor ?? 0)
                    : ($oldIsCash ? $oldAppliedMinor : 0);
                $targetCashMinor = $paymentMethod->isCashMethod() ? $appliedMinor : 0;
                $deltaMinor = $targetCashMinor - $baselineMinor;

                if ($deltaMinor > 0) {
                    app(CashDrawerShiftService::class)->recordMovement(
                        $targetShift,
                        $actor,
                        CashDrawerMovement::TYPE_SALE_CASH,
                        CashDrawerMovement::DIRECTION_IN,
                        DenominationService::fromMinor($deltaMinor),
                        [
                            'tendered_amount' => $tenderedFinal,
                            'change_amount' => $changeAmount,
                            'cash_count_id' => $tenderedCashCountId,
                            'reference_type' => 'sales_payment',
                            'reference_id' => $lockedPayment->id,
                            'reason' => 'Payment #' . $lockedPayment->id . ' updated (cash increase) for Sale #' . ($sale->reference_code ?: $sale->id),
                        ]
                    );
                } elseif ($deltaMinor < 0) {
                    app(CashDrawerShiftService::class)->recordMovement(
                        $targetShift,
                        $actor,
                        CashDrawerMovement::TYPE_PAYMENT_REVERSAL,
                        CashDrawerMovement::DIRECTION_OUT,
                        DenominationService::fromMinor(abs($deltaMinor)),
                        [
                            'reference_type' => 'sales_payment',
                            'reference_id' => $lockedPayment->id,
                            'reason' => 'Payment #' . $lockedPayment->id . ' updated (cash reversal/reduction) for Sale #' . ($sale->reference_code ?: $sale->id),
                        ]
                    );
                }
            }

            $activeQuery = SalesPayment::where('sale_id', $sale->id);
            if (Schema::hasColumn('sales_payments', 'entry_type')) {
                $activeQuery->where(fn ($q) => $q->where('entry_type', 'payment')->orWhereNull('entry_type'));
            }
            if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
                $activeQuery->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'));
            }
            $activePayments = $activeQuery->orderBy('id')->get();

            $totalPaidMinor = 0;
            $totalReceivedMinor = 0;
            foreach ($activePayments as $ap) {
                $totalPaidMinor += DenominationService::toMinor($ap->amount ?? 0);
                $totalReceivedMinor += DenominationService::toMinor($ap->tendered_amount ?? $ap->received_amount ?? $ap->amount ?? 0);
            }

            $paymentStatus = $totalPaidMinor >= $grandTotalMinor
                ? Sale::PAID
                : Sale::PARTIAL_PAID;

            $sale->update([
                'payment_type' => $activePayments->last()?->payment_type ?? null,
                'payment_status' => $paymentStatus,
                'paid_amount' => DenominationService::fromMinor($totalPaidMinor),
                'received_amount' => DenominationService::fromMinor($totalReceivedMinor),
            ]);

            DB::commit();
            $committed = true;

            if ($recordKey !== null) {
                Cache::put($recordKey, [
                    'status' => 'completed',
                    'payment_id' => (int) $lockedPayment->id,
                    'payload_hash' => $payloadHash,
                    'completed_at' => now()->timestamp,
                ], 86400);
            }

            return $lockedPayment->fresh();
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        } finally {
            if (! $committed && $recordKey !== null && $ownerToken !== null) {
                $current = Cache::get($recordKey);
                if (is_array($current) && ($current['owner_token'] ?? null) === $ownerToken) {
                    Cache::forget($recordKey);
                }
            }
            if ($cacheLock !== null) {
                $cacheLock->release();
            }
        }
    }

    private function computeUpdatePaymentPayloadHash(int $paymentId, array $input): string
    {
        return hash('sha256', json_encode([
            'payment_id' => $paymentId,
            'payment_type' => is_array($input['payment_type'] ?? null) ? ($input['payment_type']['value'] ?? null) : ($input['payment_type'] ?? null),
            'amount' => isset($input['amount']) ? (float) $input['amount'] : null,
            'tendered_amount' => isset($input['tendered_amount']) ? (float) $input['tendered_amount'] : null,
            'received_amount' => isset($input['received_amount']) ? (float) $input['received_amount'] : null,
            'reference' => $input['reference'] ?? null,
            'payment_date' => $input['payment_date'] ?? null,
            'tendered_denominations' => is_array($input['tendered_denominations'] ?? null) ? $input['tendered_denominations'] : null,
            'denomination_breakdown' => is_array($input['denomination_breakdown'] ?? null) ? $input['denomination_breakdown'] : null,
            'change_denominations' => is_array($input['change_denominations'] ?? null) ? $input['change_denominations'] : null,
        ]));
    }
}
