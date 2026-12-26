<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreatePOSRegisterRequest;
use App\Http\Resources\POSRegisterCollection;
use App\Http\Resources\POSRegisterResource;
use App\Models\CashDrawerMovement;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Warehouse;
use App\Repositories\POSRegisterRepository;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\CashDrawer\DenominationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class POSRegisterAPIController extends AppBaseController
{
    public $posReg;

    public function __construct(POSRegisterRepository $posReg)
    {
        $this->posReg = $posReg;
    }

    public function entry(CreatePOSRegisterRequest $request)
    {
        $input = $request->only([
            'cash_in_hand',
            'opening_float',
            'warehouse_id',
            'terminal_id',
            'notes',
            'opening_notes',
            'denominations',
            'currency_id',
        ]);
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $warehouseId = isset($input['warehouse_id']) && $input['warehouse_id'] !== ''
            ? (int) $input['warehouse_id']
            : null;
        if ($warehouseId !== null) {
            $warehouse = Warehouse::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey($warehouseId)
                ->first();

            if (! $warehouse) {
                return $this->sendError('Selected warehouse is invalid for this store.', 422);
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                return $this->sendError('The selected warehouse is archived/inactive.', 422);
            }
            if (! (bool) ($warehouse->pos_enabled ?? true)) {
                return $this->sendError('The selected warehouse is disabled for POS operations.', 422);
            }
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess($actor, $warehouse->id);
        }

        if (Schema::hasTable('pos_register_shifts')) {
            try {
                app(CashDrawerShiftService::class)->openShift($actor, $tenantId, $input);
            } catch (ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            }

            return $this->sendSuccess('Register entry added successfully.');
        }

        $validatedTerminalId = null;
        if (isset($input['terminal_id']) && $input['terminal_id'] !== '') {
            if (! Schema::hasTable('pos_register_terminals')) {
                return $this->sendError('Selected POS register terminal is unavailable.', 422);
            }
            $terminal = PosRegisterTerminal::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey((int) $input['terminal_id'])
                ->where('is_active', true)
                ->first();
            if (! $terminal) {
                return $this->sendError('Selected POS register terminal is invalid or inactive for this store.', 422);
            }
            if ($warehouseId !== null && $terminal->warehouse_id !== null && (int) $terminal->warehouse_id !== $warehouseId) {
                return $this->sendError('Selected POS register terminal does not belong to the specified warehouse.', 422);
            }
            $validatedTerminalId = $terminal->id;
        }

        // Fallback if shift migration not present
        try {
            DB::transaction(function () use ($actor, $tenantId, $input, $validatedTerminalId) {
                $existing = POSRegister::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $actor->id)
                    ->whereNull('closed_at')
                    ->lockForUpdate()
                    ->exists();
                if ($existing) {
                    throw new ConflictHttpException('Cashier already has an open register entry.');
                }

                $cashInHand = (float) ($input['cash_in_hand'] ?? 0);
                if ($cashInHand < 0) {
                    throw new \InvalidArgumentException('Opening cash in hand cannot be negative.');
                }

                POSRegister::create([
                    'cash_in_hand' => $cashInHand,
                    'notes' => $input['notes'] ?? null,
                    'terminal_id' => $validatedTerminalId,
                    'user_id' => $actor->id,
                    'tenant_id' => $tenantId,
                    'active_user_lock' => "{$tenantId}:{$actor->id}",
                ]);
            });
        } catch (ConflictHttpException $e) {
            return $this->sendError($e->getMessage(), 409);
        }

        return $this->sendSuccess('Register entry added successfully.');
    }

    public function closeRegister(Request $request)
    {
        $request->validate([
            'cash_in_hand_while_closing' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $input = $request->only([
            'cash_in_hand_while_closing',
            'counted_closing_cash',
            'notes',
            'closing_notes',
            'denominations',
        ]);
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        if (Schema::hasTable('pos_register_shifts')) {
            $openShift = app(CashDrawerShiftService::class)->getCurrentOpenShift($tenantId, (int) $actor->id);
            if ($openShift) {
                app(CashDrawerShiftService::class)->closeShift($openShift, $actor, $input);
                return $this->sendSuccess('Register entry updated successfully.');
            }
        }

        $closed = DB::transaction(function () use ($actor, $tenantId, $input) {
            $register = POSRegister::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->first();

            if (! $register) {
                return null;
            }

            $startDate = $register->created_at->toDateTimeString();
            $closedAt = Carbon::now();
            $endDate = $closedAt->toDateTimeString();
            $data = $this->getRegisterData($startDate, $endDate, (int) $register->user_id, $register->shift_id ? (int) $register->shift_id : null);

            $openingMinor = DenominationService::toMinor($register->cash_in_hand ?? 0);
            $cashSalesMinor = DenominationService::toMinor($data['today_sales_cash_payment'] ?? 0);
            $cashInMinor = DenominationService::toMinor($data['cash_in'] ?? 0);
            $cashOutMinor = DenominationService::toMinor($data['cash_out'] ?? 0);
            $refundedCashMinor = DenominationService::toMinor($data['refunded_cash'] ?? 0);
            $expectedClosingMinor = $openingMinor + $cashSalesMinor + $cashInMinor - $cashOutMinor - $refundedCashMinor;
            $countedMinor = DenominationService::toMinor($input['cash_in_hand_while_closing'] ?? 0);

            $register->closed_at = $closedAt;
            $register->cash_in_hand_while_closing = DenominationService::fromMinor($countedMinor);
            $register->cash_sales = $data['today_sales_cash_payment'] ?? 0;
            $register->refunded_cash = $data['refunded_cash'] ?? 0;
            $register->cash_in = $data['cash_in'] ?? 0;
            $register->cash_out = $data['cash_out'] ?? 0;
            $register->expected_closing_cash = DenominationService::fromMinor($expectedClosingMinor);
            $register->cash_variance = DenominationService::fromMinor($countedMinor - $expectedClosingMinor);
            $register->bank_transfer = $data['today_sales_bank_transfer_payment'] ?? 0;
            $register->cheque = $data['today_sales_cheque_payment'] ?? 0;
            $register->other = $data['today_sales_other_payment'] ?? 0;
            $register->total_sale = $data['today_sales_amount'];
            $register->total_return = $data['today_sales_return_amount'];
            $register->total_amount = $data['today_sales_payment_amount'];
            $register->notes = $input['notes'] ?? null;
            $register->active_user_lock = null;
            $register->save();

            return $register;
        });

        if (! $closed) {
            return $this->sendError('Register entry not found.');
        }

        return $this->sendSuccess('Register entry updated successfully.');
    }

    public function getRegisterDetails(Request $request, $user = null)
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::user();
        if (! $actor) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $canViewExpected = $actor->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN])
            || $actor->hasAnyPermission([
                'view_all_pos_shifts',
                'approve_shift_reconciliation',
                'view_sales_reports',
                'manage_reports',
            ]);

        if ($user !== null && $user !== '') {
            $register = POSRegister::where('id', $user)->first();
            if (! $register) {
                if (POSRegister::withoutGlobalScope('tenant')->where('id', $user)->exists()) {
                    return $this->sendError('You are not authorized to inspect another store register.', 403);
                }

                return $this->sendError('Register entry not found.', 404);
            }

            if (
                ! $actor->hasRole(\App\Models\Role::SUPER_ADMIN)
                && (string) ($register->tenant_id ?? '') !== (string) ($actor->tenant_id ?? '')
            ) {
                return $this->sendError('You are not authorized to inspect another store register.', 403);
            }

            if ((int) $register->user_id !== (int) $actor->id && ! $canViewExpected) {
                return $this->sendError('You are not authorized to inspect another cashier register.', 403);
            }
        } else {
            if (
                ! $canViewExpected
                && ! $actor->hasAnyPermission(['view_pos_screen', 'manage_pos_screen', 'manage_sale'])
            ) {
                return $this->sendError('You are not authorized to inspect POS register details.', 403);
            }

            $register = POSRegister::where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->first();
        }

        $startDate = Carbon::now()->startOfDay()->toDateTimeString();
        $endDate = Carbon::now()->endOfDay()->toDateTimeString();

        if (! empty($register)) {
            $startDate = $register->created_at->toDateTimeString();
            if ($user && $register->closed_at) {
                $endDate = $register->closed_at->toDateTimeString();
            }
        }

        $shiftId = $register?->shift_id ? (int) $register->shift_id : null;
        if (! $shiftId && $register && Schema::hasTable('pos_register_shifts')) {
            $linkedShiftId = PosRegisterShift::withoutGlobalScope('tenant')
                ->where('legacy_pos_register_id', $register->id)
                ->value('id');
            $shiftId = $linkedShiftId ? (int) $linkedShiftId : null;
        }
        if (! $shiftId && $actor?->tenant_id && ! $user && Schema::hasTable('pos_register_shifts')) {
            $openShift = app(CashDrawerShiftService::class)->getCurrentOpenShift((string) $actor->tenant_id, (int) $actor->id);
            $shiftId = $openShift?->id;
        }

        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? $register?->tenant_id ?? '');
        $shiftModel = ($shiftId && Schema::hasTable('pos_register_shifts'))
            ? PosRegisterShift::withoutGlobalScope('tenant')->whereKey($shiftId)->first()
            : null;
        $isBlindClosing = ($tenantId !== '' && (app(CashDrawerSettingsService::class)->getResolvedConfig($tenantId)['blind_closing'] ?? false))
            || (bool) ($shiftModel?->is_blind_close ?? false);

        if ($isBlindClosing && ! $canViewExpected) {
            return $this->sendResponse([
                'shift_id' => $shiftId,
                'blind_closing' => true,
            ], 'Details retrieved successfully');
        }

        if ($user && $register) {
            $data = $this->getRegisterData($startDate, $endDate, (int) $register->user_id, $shiftId);
        } else {
            $data = $this->getRegisterData($startDate, $endDate, null, $shiftId);
        }

        $openingFloat = (float) ($register->cash_in_hand ?? 0);
        $data['cash_in_hand'] = $openingFloat;
        $data['cash_in'] = $data['cash_in'] ?? (float) ($register->cash_in ?? 0);
        $data['cash_out'] = $data['cash_out'] ?? (float) ($register->cash_out ?? 0);

        $expectedMinor = DenominationService::toMinor($openingFloat)
            + DenominationService::toMinor($data['todays_specific_sales_cash_payment'])
            + DenominationService::toMinor($data['cash_in'])
            - DenominationService::toMinor($data['cash_out'])
            - DenominationService::toMinor($data['refunded_cash']);

        $data['total_cash_amount'] = DenominationService::fromMinor($expectedMinor);
        $data['expected_closing_cash'] = $data['total_cash_amount'];
        $data['shift_id'] = $shiftId;

        return $this->sendResponse($data, 'Details retrieved successfully');
    }

    public function registerReport(Request $request)
    {
        $perPage = getPageSize($request);
        $input = $request->only(['user_id', 'start_date', 'end_date']);

        $register = $this->posReg->with(['user', 'tenant', 'terminal', 'shift']);

        if (! empty($input['user_id'])) {
            $register->where('user_id', $input['user_id']);
        }

        if (! empty($input['start_date'])) {
            $register->whereDate('created_at', '>=', $input['start_date']);
        }

        if (! empty($input['end_date'])) {
            $register->whereDate('closed_at', '<=', $input['end_date']);
        }

        $register->orderByDesc('created_at')->whereNotNull('closed_at');

        $register = $register->paginate($perPage);

        POSRegisterResource::usingWithCollection();

        return new POSRegisterCollection($register);
    }

    public function getRegisterData($startDate, $endDate, $user_id = null, ?int $shiftId = null)
    {
        $actorId = $user_id ?? Auth::id();

        $totalGrandTotalAmount = Sale::lifecycleActive()
            ->where('user_id', $actorId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('grand_total');

        $saleIds = Sale::lifecycleActive()
            ->where('user_id', $actorId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->pluck('id')
            ->toArray();

        $paymentQueryBase = function () use ($saleIds, $shiftId, $startDate, $endDate) {
            $q = SalesPayment::query();
            if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
                $q->where(function ($sub) {
                    $sub->where('lifecycle_state', '!=', 'reversed')
                        ->orWhereNull('lifecycle_state');
                });
            }
            if (Schema::hasColumn('sales_payments', 'entry_type')) {
                $q->where(function ($sub) {
                    $sub->where('entry_type', 'payment')
                        ->orWhereNull('entry_type');
                });
            }

            if ($shiftId !== null && Schema::hasColumn('sales_payments', 'shift_id')) {
                $q->where(function ($sub) use ($shiftId, $saleIds, $startDate, $endDate) {
                    $sub->where('shift_id', $shiftId);
                    if (! empty($saleIds)) {
                        $sub->orWhere(function ($inner) use ($saleIds, $startDate, $endDate) {
                            $inner->whereNull('shift_id')
                                ->whereIn('sale_id', $saleIds)
                                ->whereBetween('created_at', [$startDate, $endDate]);
                        });
                    }
                });
            } elseif (! empty($saleIds)) {
                $q->whereIn('sale_id', $saleIds)
                    ->whereBetween('created_at', [$startDate, $endDate]);
            } else {
                $q->whereRaw('1 = 0');
            }

            return $q;
        };

        $usedMethodIds = $paymentQueryBase()
            ->pluck('payment_type')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $paymentMethods = PaymentMethod::where(function ($q) use ($usedMethodIds) {
            $q->where('status', true);
            if (! empty($usedMethodIds)) {
                $q->orWhereIn('id', $usedMethodIds);
            }
        })->get();

        $data['payment_methods'] = [];
        $data['today_sales_cash_payment'] = 0.0;
        $data['todays_specific_sales_cash_payment'] = 0.0;
        $data['today_sales_cheque_payment'] = 0.0;
        $data['today_sales_bank_transfer_payment'] = 0.0;
        $data['today_sales_other_payment'] = 0.0;

        $cashMethods = $paymentMethods->filter(fn (PaymentMethod $m) => $m->isCashMethod());
        $cashMethodIds = $cashMethods->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $primaryCashMethod = $cashMethods->first();

        $totalCollectedMinor = 0;
        $cashCollectedMinor = 0;

        foreach ($paymentMethods as $paymentMethod) {
            $paymentAmount = (float) $paymentQueryBase()
                ->where('payment_type', $paymentMethod->id)
                ->sum('amount');

            $methodMinor = DenominationService::toMinor($paymentAmount);
            $totalCollectedMinor += $methodMinor;

            $data['payment_methods'][] = [
                'id' => $paymentMethod->id,
                'name' => $paymentMethod->name,
                'drawer_impact_type' => $paymentMethod->isCashMethod() ? PaymentMethod::IMPACT_CASH : PaymentMethod::IMPACT_NON_CASH,
                'amount' => $paymentAmount,
            ];

            if ($paymentMethod->isCashMethod()) {
                $cashCollectedMinor += $methodMinor;
                if ($primaryCashMethod && $paymentMethod->id === $primaryCashMethod->id) {
                    $data['today_sales_cash_payment'] = DenominationService::fromMinor($cashCollectedMinor);
                    $data['todays_specific_sales_cash_payment'] = DenominationService::fromMinor($cashCollectedMinor);
                }
            } elseif (strtolower($paymentMethod->name) === 'cheque') {
                $data['today_sales_cheque_payment'] = $paymentAmount;
            } elseif (strtolower($paymentMethod->name) === 'bank transfer') {
                $data['today_sales_bank_transfer_payment'] = $paymentAmount;
            } elseif (strtolower($paymentMethod->name) === 'other') {
                $data['today_sales_other_payment'] = $paymentAmount;
            }
        }

        // Accumulate total cash across all cash-type payment methods if multiple exist
        $data['today_sales_cash_payment'] = DenominationService::fromMinor($cashCollectedMinor);
        $data['todays_specific_sales_cash_payment'] = DenominationService::fromMinor($cashCollectedMinor);

        $data['today_sales_amount'] = (float) $totalGrandTotalAmount;

        $returnBaseQuery = SaleReturn::lifecycleActive();
        if ($shiftId !== null && Schema::hasColumn('sales_return', 'shift_id')) {
            $returnBaseQuery->where(function ($sub) use ($shiftId, $saleIds) {
                $sub->where('shift_id', $shiftId);
                if (! empty($saleIds)) {
                    $sub->orWhere(function ($inner) use ($saleIds) {
                        $inner->whereNull('shift_id')->whereIn('sale_id', $saleIds);
                    });
                }
            });
        } elseif (! empty($saleIds)) {
            $returnBaseQuery->whereIn('sale_id', $saleIds);
        } else {
            $returnBaseQuery->whereRaw('1 = 0');
        }

        $activeReturns = $returnBaseQuery->with(['sale.payments.paymentMethod'])->get();

        $totalReturnMinor = 0;
        $refundedCashMinor = 0;

        foreach ($activeReturns as $saleReturn) {
            $totalReturnMinor += DenominationService::toMinor($saleReturn->grand_total ?? 0);

            $isPaidReturn = ((int) ($saleReturn->payment_status ?? 0) === SaleReturn::PAID)
                || ((float) ($saleReturn->paid_amount ?? 0) > 0);
            if (! $isPaidReturn) {
                continue;
            }

            $refundedAmountMinor = ($saleReturn->paid_amount !== null && (float) $saleReturn->paid_amount > 0)
                ? DenominationService::toMinor($saleReturn->paid_amount)
                : DenominationService::toMinor($saleReturn->grand_total ?? 0);

            $explicitMethodId = $saleReturn->refund_payment_method_id ?? $saleReturn->payment_type;
            if ($explicitMethodId !== null) {
                if (in_array((int) $explicitMethodId, $cashMethodIds, true)) {
                    $refundedCashMinor += $refundedAmountMinor;
                }
                continue;
            }

            // Fallback if legacy return left payment_type NULL: inspect parent sale's cash payment method
            if ($saleReturn->sale) {
                $parentPayments = $saleReturn->sale->payments;
                if ($parentPayments && $parentPayments->isNotEmpty()) {
                    $saleCashMinor = 0;
                    foreach ($parentPayments as $sp) {
                        if ($sp->payment_type && in_array((int) $sp->payment_type, $cashMethodIds, true)) {
                            $saleCashMinor += DenominationService::toMinor($sp->amount ?? 0);
                        }
                    }
                    $refundedCashMinor += min($refundedAmountMinor, $saleCashMinor);
                } elseif ($saleReturn->sale->payment_type && in_array((int) $saleReturn->sale->payment_type, $cashMethodIds, true)) {
                    $refundedCashMinor += $refundedAmountMinor;
                }
            }
        }

        $data['today_sales_return_amount'] = DenominationService::fromMinor($totalReturnMinor);
        // Bug fix: keep actual collected payments on today_sales_payment_amount (do NOT overwrite with net sales)
        $data['today_sales_payment_amount'] = DenominationService::fromMinor($totalCollectedMinor);
        $data['today_net_sales_amount'] = DenominationService::fromMinor(
            DenominationService::toMinor($totalGrandTotalAmount) - $totalReturnMinor
        );
        $data['refunded_cash'] = DenominationService::fromMinor($refundedCashMinor);

        // Include cash_in and cash_out ledger totals if shift exists
        $cashInMinor = 0;
        $cashOutMinor = 0;
        if ($shiftId !== null && Schema::hasTable('cash_drawer_movements')) {
            $cashInMinor = (int) CashDrawerMovement::withoutGlobalScope('tenant')
                ->where('shift_id', $shiftId)
                ->where('movement_type', CashDrawerMovement::TYPE_CASH_IN)
                ->sum('amount_minor');
            $cashOutMinor = (int) CashDrawerMovement::withoutGlobalScope('tenant')
                ->where('shift_id', $shiftId)
                ->where('movement_type', CashDrawerMovement::TYPE_CASH_OUT)
                ->sum('amount_minor');
        }
        $data['cash_in'] = DenominationService::fromMinor($cashInMinor);
        $data['cash_out'] = DenominationService::fromMinor($cashOutMinor);

        return $data;
    }
}
