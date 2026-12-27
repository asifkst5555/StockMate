<?php

namespace App\Services\CashDrawer;

use App\Models\CashCount;
use App\Models\CashDrawerDevice;
use App\Models\CashDrawerEvent;
use App\Models\CashDrawerMovement;
use App\Models\POSRegister;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\User;
use App\Services\Lifecycle\LifecycleAuditService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class CashDrawerShiftService
{
    public function __construct(
        private DenominationService $denominationService,
        private CashDrawerSettingsService $settingsService,
        private LifecycleAuditService $auditService
    ) {
    }

    public function resolveOrCreateDefaultTerminal(string $tenantId, ?int $warehouseId = null): PosRegisterTerminal
    {
        return DB::transaction(function () use ($tenantId, $warehouseId) {
            $terminal = $this->findCompatibleActiveTerminal($tenantId, $warehouseId);

            if ($terminal) {
                return $terminal;
            }

            // Do not create a duplicate REG-01 or reactivate an inactive/other-warehouse terminal if any terminal exists.
            $existingTerminal = PosRegisterTerminal::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($existingTerminal) {
                throw new UnprocessableEntityHttpException($this->unavailableTerminalMessage($warehouseId));
            }

            try {
                return DB::transaction(function () use ($tenantId, $warehouseId) {
                    return PosRegisterTerminal::create([
                        'tenant_id' => $tenantId,
                        'name' => 'Main Register',
                        'code' => 'REG-01',
                        'warehouse_id' => $warehouseId,
                        'is_active' => true,
                        'is_default' => true,
                    ]);
                });
            } catch (QueryException $e) {
                if (! $this->isTerminalCodeUniqueViolation($e)) {
                    throw $e;
                }

                $concurrent = $this->findCompatibleActiveTerminal($tenantId, $warehouseId);
                if ($concurrent) {
                    return $concurrent;
                }

                throw new UnprocessableEntityHttpException($this->unavailableTerminalMessage($warehouseId));
            }
        });
    }

    private function findCompatibleActiveTerminal(string $tenantId, ?int $warehouseId): ?PosRegisterTerminal
    {
        $baseQuery = fn () => PosRegisterTerminal::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->lockForUpdate();

        if ($warehouseId !== null) {
            return $baseQuery()->where('warehouse_id', $warehouseId)->first()
                ?? $baseQuery()->whereNull('warehouse_id')->first();
        }

        return $baseQuery()->first();
    }

    private function unavailableTerminalMessage(?int $warehouseId): string
    {
        return $warehouseId !== null
            ? 'No compatible active POS register terminal is available for the selected warehouse.'
            : 'No active POS register terminal is available for this store.';
    }

    private function isTerminalCodeUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = isset($e->errorInfo[1]) ? (string) $e->errorInfo[1] : '';

        if (! in_array($sqlState, ['23000', '23505', '19'], true) && $driverCode !== '19') {
            return false;
        }

        $message = $e->getMessage();

        return str_contains($message, 'prt_tenant_code_unique')
            || stripos($message, 'UNIQUE') !== false
            || str_contains($message, 'Duplicate entry');
    }

    public function getCurrentOpenShift(string $tenantId, int $cashierId): ?PosRegisterShift
    {
        if (! Schema::hasTable('pos_register_shifts')) {
            return null;
        }

        return PosRegisterShift::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('assigned_cashier_id', $cashierId)
            ->where('status', PosRegisterShift::STATUS_OPEN)
            ->whereNull('closed_at')
            ->first();
    }

    public function openShift(User $actor, string $tenantId, array $input): PosRegisterShift
    {
        if (! Schema::hasTable('pos_register_shifts')) {
            throw new UnprocessableEntityHttpException('POS register shift tables are not migrated yet.');
        }

        // Always bind opened shift to the authenticated actor rather than client-supplied cashier IDs.
        $cashierId = (int) $actor->id;
        $warehouseId = ! empty($input['warehouse_id']) ? (int) $input['warehouse_id'] : null;
        if ($warehouseId !== null) {
            $warehouse = \App\Models\Warehouse::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey($warehouseId)
                ->first();

            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }
            if (! (bool) ($warehouse->pos_enabled ?? true)) {
                throw new UnprocessableEntityHttpException('The selected warehouse is disabled for POS operations.');
            }
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouse->id);
        }

        $notes = isset($input['notes']) ? trim((string) $input['notes']) : (isset($input['opening_notes']) ? trim((string) $input['opening_notes']) : null);
        $denominations = is_array($input['denominations'] ?? null) ? $input['denominations'] : [];

        return DB::transaction(function () use ($actor, $tenantId, $cashierId, $warehouseId, $input, $notes, $denominations) {
            $terminal = ! empty($input['terminal_id'])
                ? PosRegisterTerminal::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) $input['terminal_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first()
                : $this->resolveOrCreateDefaultTerminal($tenantId, $warehouseId);

            if (! $terminal) {
                throw new UnprocessableEntityHttpException('Selected POS register terminal is invalid or inactive for this store.');
            }
            if ($warehouseId !== null && $terminal->warehouse_id !== null && (int) $terminal->warehouse_id !== $warehouseId) {
                throw new UnprocessableEntityHttpException('Selected POS register terminal does not belong to the specified warehouse.');
            }
            if (! empty($terminal->warehouse_id)) {
                \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $terminal->warehouse_id);
            }

            $currency = $this->denominationService->resolveStoreCurrency($tenantId, $input['currency_id'] ?? null);

            $openingFloatRaw = $input['opening_float'] ?? $input['cash_in_hand'] ?? null;
            $computedDenoms = null;
            if (! empty($denominations)) {
                $computedDenoms = $this->denominationService->calculateItems($tenantId, $currency?->id, $denominations);
                if ($openingFloatRaw !== null && $openingFloatRaw !== '') {
                    if (DenominationService::toMinor($openingFloatRaw) !== $computedDenoms['total_minor']) {
                        throw new UnprocessableEntityHttpException('Opening float amount does not match the denomination breakdown total.');
                    }
                }
                $openingFloatMinor = $computedDenoms['total_minor'];
            } else {
                if ($openingFloatRaw === null || $openingFloatRaw === '' || ! is_numeric($openingFloatRaw) || (float) $openingFloatRaw < 0) {
                    throw new UnprocessableEntityHttpException('Opening cash float must be a non-negative number.');
                }
                $openingFloatMinor = DenominationService::toMinor($openingFloatRaw);
            }

            $openingFloat = DenominationService::fromMinor($openingFloatMinor);

            // Pessimistic check before creating locks
            $existingCashierShift = PosRegisterShift::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('assigned_cashier_id', $cashierId)
                ->where('status', PosRegisterShift::STATUS_OPEN)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->first();

            if ($existingCashierShift) {
                throw new ConflictHttpException('Cashier already has an active open register shift.');
            }

            $existingTerminalShift = PosRegisterShift::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('terminal_id', $terminal->id)
                ->where('status', PosRegisterShift::STATUS_OPEN)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->first();

            if ($existingTerminalShift) {
                throw new ConflictHttpException('Selected POS register terminal already has an open shift.');
            }

            // Legacy compatibility: block new shifts only when the cashier has an
            // open legacy POS register that is NOT already linked to an open shift.
            // Legacy registers created by the new shift flow carry shift_id and are
            // already protected by the cashier/terminal open-shift checks above.
            // Blocking on any open legacy register (including shift-linked ones)
            // would prevent legitimate re-opening after a shift is closed, while
            // ignoring orphans would allow mixing old and new flows and strand
            // unlinked legacy registers when the shift is closed.
            $orphanLegacy = POSRegister::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $cashierId)
                ->whereNull('closed_at')
                ->whereNull('shift_id')
                ->lockForUpdate()
                ->first();

            if ($orphanLegacy) {
                throw new ConflictHttpException('Cashier already has an open legacy POS register entry.');
            }

            $now = now();
            $settings = $this->settingsService->getResolvedConfig($tenantId);

            // Dual-write legacy pos_register for backward compatibility with existing reports & ApprovalWorkflowService
            $legacy = POSRegister::create([
                'tenant_id' => $tenantId,
                'user_id' => $cashierId,
                'cash_in_hand' => $openingFloat,
                'terminal_id' => $terminal->id,
                'notes' => $notes,
                'active_user_lock' => "{$tenantId}:{$cashierId}",
            ]);

            $shift = PosRegisterShift::create([
                'tenant_id' => $tenantId,
                'legacy_pos_register_id' => $legacy->id,
                'terminal_id' => $terminal->id,
                'opened_by_user_id' => $actor->id,
                'assigned_cashier_id' => $cashierId,
                'currency_id' => $currency?->id,
                'status' => PosRegisterShift::STATUS_OPEN,
                'active_terminal_lock' => "term:{$tenantId}:{$terminal->id}",
                'active_cashier_lock' => "user:{$tenantId}:{$cashierId}",
                'opening_float' => $openingFloat,
                'expected_closing_cash' => $openingFloat,
                'is_blind_close' => (bool) $settings['blind_closing'],
                'opening_notes' => $notes,
                'opened_at' => $now,
            ]);

            $legacy->update(['shift_id' => $shift->id]);

            $cashCountId = null;
            if (! empty($denominations)) {
                $count = $this->denominationService->recordCashCount(
                    $tenantId,
                    $shift->id,
                    (int) $actor->id,
                    CashCount::CONTEXT_OPENING_FLOAT,
                    $denominations,
                    $currency?->id,
                    'pos_register_shift',
                    $shift->id,
                    $notes
                );
                $cashCountId = $count->id;
            }

            if ($openingFloatMinor > 0) {
                CashDrawerMovement::create([
                    'tenant_id' => $tenantId,
                    'shift_id' => $shift->id,
                    'actor_user_id' => $actor->id,
                    'movement_type' => CashDrawerMovement::TYPE_OPENING_FLOAT,
                    'direction' => CashDrawerMovement::DIRECTION_IN,
                    'amount' => $openingFloat,
                    'amount_minor' => $openingFloatMinor,
                    'reference_type' => 'pos_register_shift',
                    'reference_id' => $shift->id,
                    'reason_code' => 'opening_float',
                    'reason' => $notes ?: 'Shift opening float',
                    'cash_count_id' => $cashCountId,
                    'occurred_at' => $now,
                ]);
            }

            return $shift->fresh(['terminal', 'assignedCashier', 'currency']);
        });
    }

    public function recordMovement(
        PosRegisterShift $shift,
        User $actor,
        string $movementType,
        string $direction,
        float $amount,
        array $meta = []
    ): CashDrawerMovement {
        if (! in_array($direction, [CashDrawerMovement::DIRECTION_IN, CashDrawerMovement::DIRECTION_OUT], true)) {
            throw new UnprocessableEntityHttpException('Invalid cash drawer movement direction.');
        }

        $amountMinor = DenominationService::toMinor($amount);
        if ($amountMinor <= 0) {
            throw new UnprocessableEntityHttpException('Cash movement amount must be greater than zero.');
        }

        $requiresReason = in_array($movementType, [
            CashDrawerMovement::TYPE_CASH_IN,
            CashDrawerMovement::TYPE_CASH_OUT,
            CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT,
        ], true);

        $reason = isset($meta['reason']) ? trim((string) $meta['reason']) : null;
        if ($requiresReason && ($reason === null || mb_strlen($reason) < 3)) {
            throw new UnprocessableEntityHttpException('A reason (at least 3 characters) is required for cash in/out or adjustment entries.');
        }

        $idempotencyKey = $this->normalizeIdempotencyKey($meta['idempotency_key'] ?? null);
        $movementPayloadHash = $this->computeMovementPayloadHash($shift->id, $movementType, $direction, $amountMinor, $reason, $meta);

        $executeMovement = function () use ($shift, $actor, $movementType, $direction, $amountMinor, $reason, $idempotencyKey, $movementPayloadHash, $meta) {
            return DB::transaction(function () use ($shift, $actor, $movementType, $direction, $amountMinor, $reason, $idempotencyKey, $movementPayloadHash, $meta) {
                $lockedShift = PosRegisterShift::withoutGlobalScope('tenant')
                    ->whereKey($shift->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($idempotencyKey !== null) {
                    $existing = CashDrawerMovement::withoutGlobalScope('tenant')
                        ->where('tenant_id', $lockedShift->tenant_id)
                        ->where('actor_user_id', $actor->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existing) {
                        $this->assertMovementIdempotencyMatch($existing, $movementPayloadHash, $lockedShift->id, $movementType, $direction, $amountMinor);

                        return $existing;
                    }
                }

                if (! $lockedShift->isOpen() && $movementType !== CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT) {
                    throw new UnprocessableEntityHttpException('Cannot record cash movements on a closed POS shift.');
                }

                if ($lockedShift->status === PosRegisterShift::STATUS_RECONCILED) {
                    throw new UnprocessableEntityHttpException('Cannot modify a reconciled/locked POS shift.');
                }

                $cashCountId = $meta['cash_count_id'] ?? null;
                if (! empty($meta['denominations']) && is_array($meta['denominations'])) {
                    $context = $movementType === CashDrawerMovement::TYPE_CASH_OUT
                        ? CashCount::CONTEXT_CASH_OUT
                        : CashCount::CONTEXT_CASH_IN;
                    $count = $this->denominationService->recordCashCount(
                        $lockedShift->tenant_id,
                        $lockedShift->id,
                        (int) $actor->id,
                        $context,
                        $meta['denominations'],
                        $lockedShift->currency_id,
                        $meta['reference_type'] ?? null,
                        $meta['reference_id'] ?? null,
                        $reason
                    );
                    if ($count->total_minor !== $amountMinor) {
                        throw new UnprocessableEntityHttpException('Cash movement amount does not match the denomination breakdown.');
                    }
                    $cashCountId = $count->id;
                }

                $attributes = [
                    'tenant_id' => $lockedShift->tenant_id,
                    'shift_id' => $lockedShift->id,
                    'actor_user_id' => $actor->id,
                    'movement_type' => $movementType,
                    'direction' => $direction,
                    'amount' => DenominationService::fromMinor($amountMinor),
                    'amount_minor' => $amountMinor,
                    'tendered_amount' => isset($meta['tendered_amount']) ? (float) $meta['tendered_amount'] : null,
                    'change_amount' => isset($meta['change_amount']) ? (float) $meta['change_amount'] : null,
                    'reference_type' => $meta['reference_type'] ?? null,
                    'reference_id' => $meta['reference_id'] ?? null,
                    'reason_code' => $meta['reason_code'] ?? null,
                    'reason' => $reason,
                    'idempotency_key' => $idempotencyKey,
                    'cash_count_id' => $cashCountId,
                    'occurred_at' => $meta['occurred_at'] ?? now(),
                ];
                if (Schema::hasColumn('cash_drawer_movements', 'payload_hash')) {
                    $attributes['payload_hash'] = $movementPayloadHash;
                }

                try {
                    return CashDrawerMovement::create($attributes);
                } catch (QueryException $e) {
                    if ($idempotencyKey !== null && $this->isUniqueConstraintViolation($e)) {
                        $concurrent = CashDrawerMovement::withoutGlobalScope('tenant')
                            ->where('tenant_id', $lockedShift->tenant_id)
                            ->where('actor_user_id', $actor->id)
                            ->where('idempotency_key', $idempotencyKey)
                            ->first();
                        if ($concurrent) {
                            $this->assertMovementIdempotencyMatch($concurrent, $movementPayloadHash, $lockedShift->id, $movementType, $direction, $amountMinor);

                            return $concurrent;
                        }
                    }
                    throw $e;
                }
            });
        };

        if ($idempotencyKey !== null && Cache::getStore() instanceof LockProvider) {
            $lockKey = 'cd_mov_lock:' . $shift->tenant_id . ':' . $actor->id . ':' . hash('sha256', $idempotencyKey);
            $lock = Cache::lock($lockKey, 30);
            if (! $lock->get()) {
                throw new ConflictHttpException('Cash movement request is already being processed. Please wait.');
            }
            try {
                return $executeMovement();
            } finally {
                $lock->release();
            }
        }

        return $executeMovement();
    }

    /**
     * Authoritative minor-unit ledger summary for any shift (never mutates historical closed rows).
     */
    public function summarizeShift(PosRegisterShift $shift): array
    {
        $movements = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('shift_id', $shift->id)
            ->get();

        $openingMinor = 0;
        $cashSalesMinor = 0;
        $cashRefundsMinor = 0;
        $cashInMinor = 0;
        $cashOutMinor = 0;
        $reversalsMinor = 0;
        $adjustmentsInMinor = 0;
        $adjustmentsOutMinor = 0;

        foreach ($movements as $m) {
            $minor = (int) $m->amount_minor;
            match ($m->movement_type) {
                CashDrawerMovement::TYPE_OPENING_FLOAT => $openingMinor += $minor,
                CashDrawerMovement::TYPE_SALE_CASH => $cashSalesMinor += $minor,
                CashDrawerMovement::TYPE_REFUND_CASH => $cashRefundsMinor += $minor,
                CashDrawerMovement::TYPE_CASH_IN => $cashInMinor += $minor,
                CashDrawerMovement::TYPE_CASH_OUT => $cashOutMinor += $minor,
                CashDrawerMovement::TYPE_PAYMENT_REVERSAL => $reversalsMinor += $minor,
                CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT => $m->direction === CashDrawerMovement::DIRECTION_IN
                    ? ($adjustmentsInMinor += $minor)
                    : ($adjustmentsOutMinor += $minor),
                default => null,
            };
        }

        // Fallback if opening_float column was set without an opening_float movement row
        if ($openingMinor === 0 && (float) $shift->opening_float > 0) {
            $openingMinor = DenominationService::toMinor($shift->opening_float);
        }

        $expectedMinor = $openingMinor
            + $cashSalesMinor
            + $cashInMinor
            + $adjustmentsInMinor
            - $cashOutMinor
            - $cashRefundsMinor
            - $reversalsMinor
            - $adjustmentsOutMinor;

        return [
            'opening_float' => DenominationService::fromMinor($openingMinor),
            'cash_sales' => DenominationService::fromMinor($cashSalesMinor),
            'cash_refunds' => DenominationService::fromMinor($cashRefundsMinor),
            'cash_in' => DenominationService::fromMinor($cashInMinor),
            'cash_out' => DenominationService::fromMinor($cashOutMinor),
            'payment_reversals' => DenominationService::fromMinor($reversalsMinor),
            'adjustments_net' => DenominationService::fromMinor($adjustmentsInMinor - $adjustmentsOutMinor),
            'expected_closing_cash' => DenominationService::fromMinor($expectedMinor),
        ];
    }

    public function closeShift(PosRegisterShift $shift, User $actor, array $input): PosRegisterShift
    {
        return DB::transaction(function () use ($shift, $actor, $input) {
            $lockedShift = PosRegisterShift::withoutGlobalScope('tenant')
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedShift->isOpen()) {
                throw new UnprocessableEntityHttpException('POS register shift is already closed.');
            }

            $closedAt = Carbon::now();
            $denominations = is_array($input['denominations'] ?? null) ? $input['denominations'] : [];
            $countedRaw = $input['counted_closing_cash'] ?? $input['cash_in_hand_while_closing'] ?? null;

            $settings = $this->settingsService->getResolvedConfig($lockedShift->tenant_id);
            $countedMinor = 0;

            if (! empty($denominations)) {
                $count = $this->denominationService->recordCashCount(
                    $lockedShift->tenant_id,
                    $lockedShift->id,
                    (int) $actor->id,
                    CashCount::CONTEXT_CLOSING_COUNT,
                    $denominations,
                    $lockedShift->currency_id,
                    'pos_register_shift',
                    $lockedShift->id,
                    $input['notes'] ?? $input['closing_notes'] ?? null
                );
                $countedMinor = $count->total_minor;
                if ($countedRaw !== null && $countedRaw !== '' && DenominationService::toMinor($countedRaw) !== $countedMinor) {
                    throw new UnprocessableEntityHttpException('Counted closing cash does not match closing denomination total.');
                }
            } else {
                if ($countedRaw === null || $countedRaw === '' || ! is_numeric($countedRaw) || (float) $countedRaw < 0) {
                    throw new UnprocessableEntityHttpException('Counted closing cash must be a non-negative number.');
                }
                $countedMinor = DenominationService::toMinor($countedRaw);
            }

            $ledger = $this->summarizeShift($lockedShift);
            $expectedMinor = DenominationService::toMinor($ledger['expected_closing_cash']);

            // Combine ledger cash stats with payment method totals collected during this shift
            $registerSummary = $this->computeShiftMethodSnapshot($lockedShift, $closedAt);

            // Reconcile any active cash payments or refunds belonging to this shift that were not yet posted to cash_drawer_movements
            [$untrackedCashSalesMinor, $untrackedCashRefundsMinor] = $this->computeUntrackedShiftCashDeltas($lockedShift, $closedAt);

            $cashSalesMinor = DenominationService::toMinor($ledger['cash_sales']) + $untrackedCashSalesMinor;
            $cashRefundsMinor = DenominationService::toMinor($ledger['cash_refunds']) + $untrackedCashRefundsMinor;
            $cashSales = DenominationService::fromMinor($cashSalesMinor);
            $cashRefunds = DenominationService::fromMinor($cashRefundsMinor);

            $expectedMinor += $untrackedCashSalesMinor - $untrackedCashRefundsMinor;

            $expectedCash = DenominationService::fromMinor($expectedMinor);
            $countedCash = DenominationService::fromMinor($countedMinor);
            $varianceMinor = $countedMinor - $expectedMinor;
            $variance = DenominationService::fromMinor($varianceMinor);

            $needsReview = $settings['variance_tracking'] && $varianceMinor !== 0;
            $newStatus = $needsReview
                ? PosRegisterShift::STATUS_CLOSED_PENDING_REVIEW
                : PosRegisterShift::STATUS_RECONCILED;

            $closingNotes = $input['closing_notes'] ?? $input['notes'] ?? null;

            $lockedShift->update([
                'closed_by_user_id' => $actor->id,
                'approved_by_user_id' => $needsReview ? null : $actor->id,
                'status' => $newStatus,
                'active_terminal_lock' => null,
                'active_cashier_lock' => null,
                'expected_cash_sales' => $cashSales,
                'expected_cash_refunds' => $cashRefunds,
                'expected_cash_in' => $ledger['cash_in'],
                'expected_cash_out' => $ledger['cash_out'],
                'expected_closing_cash' => $expectedCash,
                'counted_closing_cash' => $countedCash,
                'cash_variance' => $variance,
                'method_totals_snapshot' => $registerSummary['payment_methods'] ?? [],
                'closing_notes' => $closingNotes,
                'closed_at' => $closedAt,
                'reconciled_at' => $needsReview ? null : $closedAt,
            ]);

            if ($lockedShift->legacy_pos_register_id) {
                POSRegister::withoutGlobalScope('tenant')
                    ->whereKey($lockedShift->legacy_pos_register_id)
                    ->update([
                        'closed_at' => $closedAt,
                        'cash_in_hand_while_closing' => $countedCash,
                        'cash_sales' => $cashSales,
                        'refunded_cash' => $cashRefunds,
                        'cash_in' => $ledger['cash_in'],
                        'cash_out' => $ledger['cash_out'],
                        'expected_closing_cash' => $expectedCash,
                        'cash_variance' => $variance,
                        'bank_transfer' => $registerSummary['today_sales_bank_transfer_payment'] ?? 0,
                        'cheque' => $registerSummary['today_sales_cheque_payment'] ?? 0,
                        'other' => $registerSummary['today_sales_other_payment'] ?? 0,
                        'total_sale' => $registerSummary['today_sales_amount'] ?? 0,
                        'total_return' => $registerSummary['today_sales_return_amount'] ?? 0,
                        'total_amount' => $registerSummary['today_sales_payment_amount'] ?? 0,
                        'notes' => $closingNotes,
                        'active_user_lock' => null,
                    ]);
            }

            return $lockedShift->fresh(['terminal', 'assignedCashier', 'closedBy', 'currency']);
        });
    }

    public function reconcileShift(PosRegisterShift $shift, User $supervisor, array $input): PosRegisterShift
    {
        return DB::transaction(function () use ($shift, $supervisor, $input) {
            $lockedShift = PosRegisterShift::withoutGlobalScope('tenant')
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShift->isOpen()) {
                throw new UnprocessableEntityHttpException('Close the register shift before reconciling.');
            }

            if ($lockedShift->status === PosRegisterShift::STATUS_RECONCILED) {
                throw new UnprocessableEntityHttpException('This shift has already been reconciled and locked.');
            }

            $isOwnerOrSuperAdmin = $supervisor->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
            if ((int) $lockedShift->assigned_cashier_id === (int) $supervisor->id && ! $isOwnerOrSuperAdmin) {
                throw new UnprocessableEntityHttpException('Cashiers cannot self-approve their own closing cash variance.');
            }

            $decision = $input['status'] ?? PosRegisterShift::STATUS_RECONCILED;
            if (! in_array($decision, [PosRegisterShift::STATUS_RECONCILED, PosRegisterShift::STATUS_DISPUTED], true)) {
                throw new UnprocessableEntityHttpException('Invalid reconciliation status.');
            }

            $notes = trim((string) ($input['approval_notes'] ?? $input['notes'] ?? ''));
            if ($notes === '') {
                throw new UnprocessableEntityHttpException('Approval notes are required when reconciling a shift.');
            }

            $previousStatus = $lockedShift->status;
            $previousCounted = $lockedShift->counted_closing_cash;
            $previousVariance = $lockedShift->cash_variance;
            $recountRaw = $input['recount_denominations'] ?? null;

            if ($previousStatus === PosRegisterShift::STATUS_DISPUTED) {
                if ($decision === PosRegisterShift::STATUS_DISPUTED) {
                    throw new UnprocessableEntityHttpException('This shift is already flagged as disputed and cannot be re-submitted.');
                }

                if (empty($input['resolve_dispute'])) {
                    throw new UnprocessableEntityHttpException('Disputed shifts require explicit dispute resolution approval (resolve_dispute).');
                }

                if (is_array($recountRaw) && ! empty($recountRaw)) {
                    throw new UnprocessableEntityHttpException('Original closing count and variance are locked on disputed shifts.');
                }

                if ((int) $lockedShift->approved_by_user_id === (int) $supervisor->id && ! $isOwnerOrSuperAdmin) {
                    throw new UnprocessableEntityHttpException('Dispute resolution requires a second supervisor or account owner review.');
                }
            } elseif (is_array($recountRaw) && ! empty($recountRaw)) {
                $recount = $this->denominationService->recordCashCount(
                    $lockedShift->tenant_id,
                    $lockedShift->id,
                    (int) $supervisor->id,
                    CashCount::CONTEXT_RECONCILIATION_RECOUNT,
                    $recountRaw,
                    $lockedShift->currency_id,
                    'pos_register_shift',
                    $lockedShift->id,
                    $notes
                );
                $varianceMinor = $recount->total_minor - DenominationService::toMinor($lockedShift->expected_closing_cash);
                $lockedShift->counted_closing_cash = $recount->total_amount;
                $lockedShift->cash_variance = DenominationService::fromMinor($varianceMinor);
            }

            $lockedShift->approved_by_user_id = $supervisor->id;
            $lockedShift->status = $decision;
            $lockedShift->approval_notes = $previousStatus === PosRegisterShift::STATUS_DISPUTED
                ? trim(($lockedShift->approval_notes ? $lockedShift->approval_notes . "\n[Dispute Resolved] " : '[Dispute Resolved] ') . $notes)
                : $notes;
            $lockedShift->reconciled_at = now();
            $lockedShift->save();

            if ($lockedShift->legacy_pos_register_id) {
                POSRegister::withoutGlobalScope('tenant')
                    ->whereKey($lockedShift->legacy_pos_register_id)
                    ->update([
                        'cash_in_hand_while_closing' => $lockedShift->counted_closing_cash,
                        'cash_variance' => $lockedShift->cash_variance,
                    ]);
            }

            $this->auditService->record(
                entityType: 'pos_register_shift',
                entityId: $lockedShift->id,
                action: $previousStatus === PosRegisterShift::STATUS_DISPUTED ? 'resolve_disputed_shift' : ('reconcile_' . $decision),
                actor: $supervisor,
                tenantId: $lockedShift->tenant_id,
                entityReference: 'SHIFT-' . $lockedShift->id,
                reason: $notes,
                beforeValues: [
                    'status' => $previousStatus,
                    'counted_closing_cash' => $previousCounted,
                    'cash_variance' => $previousVariance,
                ],
                afterValues: [
                    'status' => $decision,
                    'counted_closing_cash' => $lockedShift->counted_closing_cash,
                    'cash_variance' => $lockedShift->cash_variance,
                ]
            );

            return $lockedShift->fresh(['terminal', 'assignedCashier', 'closedBy', 'approvedBy']);
        });
    }

    public function recordDrawerEvent(User $actor, string $tenantId, array $input): CashDrawerEvent
    {
        $triggerType = $input['trigger_type'] ?? CashDrawerEvent::TRIGGER_MANUAL_OPEN;
        $executionMode = $input['execution_mode'] ?? CashDrawerEvent::EXECUTION_MANUAL;
        $status = $input['status'] ?? ($executionMode === CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS
            ? CashDrawerEvent::STATUS_HARDWARE_CONFIRMED
            : CashDrawerEvent::STATUS_MANUAL_RECORDED);

        $reason = isset($input['reason']) ? trim((string) $input['reason']) : null;
        if ($triggerType === CashDrawerEvent::TRIGGER_MANUAL_OPEN && ($reason === null || mb_strlen($reason) < 3)) {
            throw new UnprocessableEntityHttpException('A reason (at least 3 characters) is required for manual cash drawer opening.');
        }

        $shiftId = $input['shift_id'] ?? $this->getCurrentOpenShift($tenantId, (int) $actor->id)?->id;
        $idempotencyKey = $this->normalizeIdempotencyKey($input['idempotency_key'] ?? null);
        $errorMessage = isset($input['error_message']) ? mb_substr((string) $input['error_message'], 0, 500) : null;

        $payloadHash = hash('sha256', json_encode([
            'shift_id' => $shiftId !== null ? (int) $shiftId : null,
            'terminal_id' => isset($input['terminal_id']) ? (int) $input['terminal_id'] : null,
            'device_id' => isset($input['device_id']) ? (int) $input['device_id'] : null,
            'trigger_type' => $triggerType,
            'execution_mode' => $executionMode,
            'status' => $status,
            'reference_type' => $input['reference_type'] ?? null,
            'reference_id' => isset($input['reference_id']) ? (int) $input['reference_id'] : null,
            'reason' => $reason,
            'error_message' => $errorMessage,
        ]));

        $executeEvent = function () use ($actor, $tenantId, $shiftId, $input, $triggerType, $executionMode, $status, $reason, $errorMessage, $idempotencyKey, $payloadHash) {
            return DB::transaction(function () use ($actor, $tenantId, $shiftId, $input, $triggerType, $executionMode, $status, $reason, $errorMessage, $idempotencyKey, $payloadHash) {
                if ($idempotencyKey !== null) {
                    $existing = CashDrawerEvent::withoutGlobalScope('tenant')
                        ->where('tenant_id', $tenantId)
                        ->where('actor_user_id', $actor->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existing) {
                        $this->assertEventIdempotencyMatch($existing, $payloadHash, $shiftId, $triggerType, $executionMode, $status, $reason);

                        return $existing;
                    }
                }

                $attributes = [
                    'tenant_id' => $tenantId,
                    'shift_id' => $shiftId,
                    'terminal_id' => $input['terminal_id'] ?? null,
                    'device_id' => $input['device_id'] ?? null,
                    'actor_user_id' => $actor->id,
                    'trigger_type' => $triggerType,
                    'execution_mode' => $executionMode,
                    'status' => $status,
                    'reference_type' => $input['reference_type'] ?? null,
                    'reference_id' => $input['reference_id'] ?? null,
                    'reason' => $reason,
                    'error_message' => $errorMessage,
                    'idempotency_key' => $idempotencyKey,
                    'occurred_at' => now(),
                ];
                if (Schema::hasColumn('cash_drawer_events', 'payload_hash')) {
                    $attributes['payload_hash'] = $payloadHash;
                }

                try {
                    return CashDrawerEvent::create($attributes);
                } catch (QueryException $e) {
                    if ($idempotencyKey !== null && $this->isUniqueConstraintViolation($e)) {
                        $concurrent = CashDrawerEvent::withoutGlobalScope('tenant')
                            ->where('tenant_id', $tenantId)
                            ->where('actor_user_id', $actor->id)
                            ->where('idempotency_key', $idempotencyKey)
                            ->first();
                        if ($concurrent) {
                            $this->assertEventIdempotencyMatch($concurrent, $payloadHash, $shiftId, $triggerType, $executionMode, $status, $reason);

                            return $concurrent;
                        }
                    }
                    throw $e;
                }
            });
        };

        if ($idempotencyKey !== null && Cache::getStore() instanceof LockProvider) {
            $lockKey = 'cd_event_lock:' . $tenantId . ':' . $actor->id . ':' . hash('sha256', $idempotencyKey);
            $lock = Cache::lock($lockKey, 30);
            if (! $lock->get()) {
                throw new ConflictHttpException('Cash drawer event request is already being processed. Please wait.');
            }
            try {
                return $executeEvent();
            } finally {
                $lock->release();
            }
        }

        return $executeEvent();
    }

    private function normalizeIdempotencyKey(?string $rawKey): ?string
    {
        if ($rawKey === null) {
            return null;
        }
        $key = trim($rawKey);
        if ($key === '') {
            return null;
        }
        if (strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9_\-\.:]+$/', $key)) {
            throw new UnprocessableEntityHttpException('Invalid Idempotency-Key header format.');
        }

        return $key;
    }

    private function computeMovementPayloadHash(
        int $shiftId,
        string $movementType,
        string $direction,
        int $amountMinor,
        ?string $reason,
        array $meta
    ): string {
        return hash('sha256', json_encode([
            'shift_id' => $shiftId,
            'movement_type' => $movementType,
            'direction' => $direction,
            'amount_minor' => $amountMinor,
            'reason_code' => $meta['reason_code'] ?? null,
            'reason' => $reason,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => isset($meta['reference_id']) ? (int) $meta['reference_id'] : null,
            'denominations' => is_array($meta['denominations'] ?? null) ? $meta['denominations'] : null,
        ]));
    }

    private function assertMovementIdempotencyMatch(
        CashDrawerMovement $existing,
        string $payloadHash,
        int $shiftId,
        string $movementType,
        string $direction,
        int $amountMinor
    ): void {
        if ($existing->payload_hash !== null) {
            if ($existing->payload_hash !== $payloadHash) {
                throw new ConflictHttpException('Idempotency-Key has already been used with a different cash movement payload.');
            }

            return;
        }

        if (
            (int) $existing->shift_id !== $shiftId
            || $existing->movement_type !== $movementType
            || $existing->direction !== $direction
            || (int) $existing->amount_minor !== $amountMinor
        ) {
            throw new ConflictHttpException('Idempotency-Key has already been used with a different cash movement payload.');
        }
    }

    private function assertEventIdempotencyMatch(
        CashDrawerEvent $existing,
        string $payloadHash,
        ?int $shiftId,
        string $triggerType,
        string $executionMode,
        string $status,
        ?string $reason
    ): void {
        if ($existing->payload_hash !== null) {
            if ($existing->payload_hash !== $payloadHash) {
                throw new ConflictHttpException('Idempotency-Key has already been used with a different cash drawer event payload.');
            }

            return;
        }

        if (
            ($existing->shift_id !== null ? (int) $existing->shift_id : null) !== ($shiftId !== null ? (int) $shiftId : null)
            || $existing->trigger_type !== $triggerType
            || $existing->execution_mode !== $executionMode
            || $existing->status !== $status
            || $existing->reason !== $reason
        ) {
            throw new ConflictHttpException('Idempotency-Key has already been used with a different cash drawer event payload.');
        }
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return in_array($sqlState, ['23000', '23505', '19'], true);
    }

    public function computeShiftMethodSnapshot(PosRegisterShift $shift, Carbon $endDate): array
    {
        $startStr = $shift->opened_at->toDateTimeString();
        $endStr = $endDate->toDateTimeString();
        $cashierId = (int) $shift->assigned_cashier_id;

        return app(\App\Http\Controllers\API\POSRegisterAPIController::class)->getRegisterData(
            $startStr,
            $endStr,
            $cashierId,
            $shift->id
        );
    }

    /**
     * Identify cash sales payments and cash refunds within a shift that lack CashDrawerMovement ledger rows.
     * Preserves ledger adjustments and prevents double counting when Cash Drawer is toggled mid-shift.
     *
     * @return array{0: int, 1: int} [untrackedCashSalesMinor, untrackedCashRefundsMinor]
     */
    private function computeUntrackedShiftCashDeltas(PosRegisterShift $shift, Carbon $closedAt): array
    {
        $cashMethodIds = PaymentMethod::withoutGlobalScope('tenant')
            ->where('tenant_id', $shift->tenant_id)
            ->get()
            ->filter(fn (PaymentMethod $m) => $m->isCashMethod())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (empty($cashMethodIds)) {
            return [0, 0];
        }

        $startStr = $shift->opened_at->toDateTimeString();
        $endStr = $closedAt->toDateTimeString();
        $cashierId = (int) $shift->assigned_cashier_id;

        $shiftSaleIds = Sale::withoutGlobalScope('tenant')
            ->where('tenant_id', $shift->tenant_id)
            ->lifecycleActive()
            ->where('user_id', $cashierId)
            ->whereBetween('created_at', [$startStr, $endStr])
            ->pluck('id')
            ->all();

        $trackedSalePaymentIds = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('shift_id', $shift->id)
            ->where('movement_type', CashDrawerMovement::TYPE_SALE_CASH)
            ->where('reference_type', 'sales_payment')
            ->whereNotNull('reference_id')
            ->pluck('reference_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $trackedSaleIds = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('shift_id', $shift->id)
            ->where('movement_type', CashDrawerMovement::TYPE_SALE_CASH)
            ->where('reference_type', 'sale')
            ->whereNotNull('reference_id')
            ->pluck('reference_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $paymentQuery = SalesPayment::query()
            ->whereIn('payment_type', $cashMethodIds);

        if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
            $paymentQuery->where(function ($q) {
                $q->where('lifecycle_state', '!=', 'reversed')
                    ->orWhereNull('lifecycle_state');
            });
        }
        if (Schema::hasColumn('sales_payments', 'entry_type')) {
            $paymentQuery->where(function ($q) {
                $q->where('entry_type', 'payment')
                    ->orWhereNull('entry_type');
            });
        }

        $paymentQuery->where(function ($q) use ($shift, $shiftSaleIds, $startStr, $endStr) {
            if (Schema::hasColumn('sales_payments', 'shift_id')) {
                $q->where('shift_id', $shift->id);
                if (! empty($shiftSaleIds)) {
                    $q->orWhere(function ($inner) use ($shiftSaleIds, $startStr, $endStr) {
                        $inner->whereNull('shift_id')
                            ->whereIn('sale_id', $shiftSaleIds)
                            ->whereBetween('created_at', [$startStr, $endStr]);
                    });
                }
            } elseif (! empty($shiftSaleIds)) {
                $q->whereIn('sale_id', $shiftSaleIds)
                    ->whereBetween('created_at', [$startStr, $endStr]);
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        $untrackedCashSalesMinor = 0;
        foreach ($paymentQuery->get(['id', 'sale_id', 'amount']) as $payment) {
            if (in_array((int) $payment->id, $trackedSalePaymentIds, true)) {
                continue;
            }
            if (in_array((int) $payment->sale_id, $trackedSaleIds, true)) {
                continue;
            }
            $untrackedCashSalesMinor += DenominationService::toMinor($payment->amount);
        }

        $trackedReturnRows = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('shift_id', $shift->id)
            ->where('movement_type', CashDrawerMovement::TYPE_REFUND_CASH)
            ->where('reference_type', 'sale_return')
            ->whereNotNull('reference_id')
            ->get(['reference_id', 'amount_minor']);

        $trackedReturnMinorById = [];
        foreach ($trackedReturnRows as $trackedRow) {
            $refId = (int) $trackedRow->reference_id;
            $trackedReturnMinorById[$refId] = ($trackedReturnMinorById[$refId] ?? 0) + (int) $trackedRow->amount_minor;
        }

        $returnQuery = SaleReturn::withoutGlobalScope('tenant')
            ->where('tenant_id', $shift->tenant_id)
            ->lifecycleActive()
            ->where(function ($q) use ($shift, $shiftSaleIds, $startStr, $endStr) {
                if (Schema::hasColumn('sales_return', 'shift_id')) {
                    $q->where('shift_id', $shift->id);
                    if (! empty($shiftSaleIds)) {
                        $q->orWhere(function ($inner) use ($shiftSaleIds, $startStr, $endStr) {
                            $inner->whereNull('shift_id')
                                ->whereIn('sale_id', $shiftSaleIds)
                                ->whereBetween('created_at', [$startStr, $endStr]);
                        });
                    }
                } elseif (! empty($shiftSaleIds)) {
                    $q->whereIn('sale_id', $shiftSaleIds)
                        ->whereBetween('created_at', [$startStr, $endStr]);
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

        $untrackedCashRefundsMinor = 0;
        foreach ($returnQuery->get(['id', 'sale_id', 'payment_status', 'payment_type', 'refund_payment_method_id', 'paid_amount', 'grand_total']) as $ret) {
            $paid = (float) ($ret->paid_amount ?? 0);
            if ($paid <= 0 && (int) ($ret->payment_status ?? 0) === SaleReturn::PAID) {
                $paid = (float) ($ret->grand_total ?? 0);
            }
            if ($paid <= 0) {
                continue;
            }

            $methodId = $ret->refund_payment_method_id ?? $ret->payment_type;
            if (! $methodId && $ret->sale_id) {
                $methodId = Sale::withoutGlobalScope('tenant')->whereKey($ret->sale_id)->value('payment_type');
            }
            if ($methodId && in_array((int) $methodId, $cashMethodIds, true)) {
                $paidMinor = DenominationService::toMinor($paid);
                $alreadyTrackedMinor = (int) ($trackedReturnMinorById[(int) $ret->id] ?? 0);
                $untrackedCashRefundsMinor += max(0, $paidMinor - $alreadyTrackedMinor);
            }
        }

        return [$untrackedCashSalesMinor, $untrackedCashRefundsMinor];
    }
}
