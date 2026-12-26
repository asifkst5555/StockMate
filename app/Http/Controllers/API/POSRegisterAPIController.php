<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreatePOSRegisterRequest;
use App\Http\Resources\POSRegisterCollection;
use App\Http\Resources\POSRegisterResource;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Warehouse;
use App\Repositories\POSRegisterRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
            'notes',
            'opening_notes',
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

        $cashInHand = (float) ($input['cash_in_hand'] ?? $input['opening_float'] ?? 0);
        if ($cashInHand < 0) {
            return $this->sendError('Opening cash in hand cannot be negative.', 422);
        }

        DB::transaction(function () use ($actor, $tenantId, $input, $cashInHand): void {
            $existing = POSRegister::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->exists();

            if ($existing) {
                throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('A POS register is already open for this cashier.');
            }

            POSRegister::create([
                'cash_in_hand' => $cashInHand,
                'notes' => $input['notes'] ?? ($input['opening_notes'] ?? null),
                'user_id' => $actor->id,
                'tenant_id' => $tenantId,
            ]);
        });

        return $this->sendSuccess('Register entry added successfully.');
    }

    public function closeRegister(Request $request)
    {
        $request->validate([
            'cash_in_hand_while_closing' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);
        $input = $request->only(['cash_in_hand_while_closing', 'notes']);
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $register = POSRegister::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->id)
            ->whereNull('closed_at')
            ->first();

        if (! $register) {
            return $this->sendError('Register entry not found.');
        }

        $startDate = $register->created_at->toDateTimeString();
        $endDate = Carbon::now()->endOfDay()->toDateTimeString();
        $data = $this->getRegisterData($startDate, $endDate);

        $register->closed_at = Carbon::now();
        $register->cash_in_hand_while_closing = $input['cash_in_hand_while_closing'] ?? 0;
        $register->bank_transfer = $data['today_sales_bank_transfer_payment'] ?? 0;
        $register->cheque = $data['today_sales_cheque_payment'] ?? 0;
        $register->other = $data['today_sales_other_payment'] ?? 0;
        $register->total_sale = $data['today_sales_amount'];
        $register->total_return = $data['today_sales_return_amount'];
        $register->total_amount = $data['today_sales_payment_amount'];
        $register->notes = $input['notes'] ?? null;
        $register->save();

        return $this->sendSuccess('Register entry updated successfully.');
    }

    public function getRegisterDetails(Request $request, $user = null)
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::user();
        $register = $user ? POSRegister::where('id', $user) : POSRegister::where('user_id', Auth::id());

        if (! $user) {
            $register->whereNull('closed_at');
        }

        $register = $register->first();

        if (
            $register
            && (int) $register->user_id !== (int) Auth::id()
            && $actor
            && ! $actor->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN])
            && ! $actor->hasAnyPermission(['manage_pos_screen', 'manage_sale', 'view_sales_reports', 'manage_reports'])
        ) {
            return $this->sendError('You are not authorized to inspect another cashier register.', 403);
        }

        $startDate = Carbon::now()->startOfDay()->toDateTimeString();
        $endDate = Carbon::now()->endOfDay()->toDateTimeString();

        if (! empty($register)) {
            $startDate = $register->created_at->toDateTimeString();
            if ($user && $register->closed_at) {
                $endDate = $register->closed_at->toDateTimeString();
            }
        }

        if ($user && $register) {
            $data = $this->getRegisterData($startDate, $endDate, $register->user_id);
        } else {
            $data = $this->getRegisterData($startDate, $endDate);
        }

        $data['cash_in_hand'] = $register->cash_in_hand ?? 0;
        $data['total_cash_amount'] = $data['cash_in_hand'] + $data['todays_specific_sales_cash_payment'] - $data['refunded_cash'];

        return $this->sendResponse($data, 'Details retrieved successfully');
    }

    public function registerReport(Request $request)
    {
        $perPage = getPageSize($request);
        $search = $request->filter['search'] ?? '';
        $input = $request->all();

        $register = $this->posReg;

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

    public function getRegisterData($startDate, $endDate, $user_id = null)
    {
        $totalGrandTotalAmount = Sale::lifecycleActive()
            ->where('user_id', $user_id ?? Auth::id())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('grand_total');

        $saleIds = Sale::lifecycleActive()
            ->where('user_id', $user_id ?? Auth::id())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->pluck('id')
            ->toArray();

        $usedMethodIds = ! empty($saleIds)
            ? SalesPayment::whereIn('sale_id', $saleIds)
                ->whereBetween('created_at', [$startDate, $endDate])
                ->pluck('payment_type')
                ->filter()
                ->unique()
                ->values()
                ->all()
            : [];

        // Include all active payment methods plus any archived methods already used in this shift
        $paymentMethods = PaymentMethod::where(function ($q) use ($usedMethodIds) {
            $q->where('status', true);
            if (! empty($usedMethodIds)) {
                $q->orWhereIn('id', $usedMethodIds);
            }
        })->get();

        // Initialize payment methods array for dynamic display
        $data['payment_methods'] = [];
        
        // Initialize default values to prevent undefined key errors
        $data['today_sales_cash_payment'] = 0;
        $data['todays_specific_sales_cash_payment'] = 0;
        $data['today_sales_cheque_payment'] = 0;
        $data['today_sales_bank_transfer_payment'] = 0;
        $data['today_sales_other_payment'] = 0;
        
        // Find cash payment method by checking common cash identifiers or the first payment method as fallback
        $cashPaymentMethod = $paymentMethods->first(function ($method) {
            $name = strtolower($method->name);
            return in_array($name, ['cash', 'efectivo', 'contant', 'bargeld', 'gotówka', 'наличные']);
        }) ?? $paymentMethods->first(); // Use first payment method as fallback if no cash found

        // Calculate totals for each payment method
        foreach ($paymentMethods as $paymentMethod) {
            $paymentAmount = SalesPayment::whereIn('sale_id', $saleIds)
                ->whereBetween('created_at', [$startDate, $endDate])
                ->where('payment_type', $paymentMethod->id)
                ->sum('amount');

            // Add to payment methods array
            $data['payment_methods'][] = [
                'id' => $paymentMethod->id,
                'name' => $paymentMethod->name,
                'amount' => $paymentAmount
            ];

            // For backward compatibility with existing POS register fields
            // Use the identified cash payment method or fallback logic
            if ($cashPaymentMethod && $paymentMethod->id === $cashPaymentMethod->id) {
                $data['today_sales_cash_payment'] = $paymentAmount;
                $data['todays_specific_sales_cash_payment'] = $paymentAmount;
            } elseif (strtolower($paymentMethod->name) === 'cheque') {
                $data['today_sales_cheque_payment'] = $paymentAmount;
            } elseif (strtolower($paymentMethod->name) === 'bank transfer') {
                $data['today_sales_bank_transfer_payment'] = $paymentAmount;
            } elseif (strtolower($paymentMethod->name) === 'other') {
                $data['today_sales_other_payment'] = $paymentAmount;
            }
        }

        $data['today_sales_amount'] = $totalGrandTotalAmount;

        $data['today_sales_return_amount'] = SaleReturn::lifecycleActive()
            ->whereIn('sale_id', $saleIds)
            ->sum('grand_total');

        $data['today_sales_payment_amount'] = SalesPayment::whereIn('sale_id', $saleIds)
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->sum('amount');

        $data['today_sales_payment_amount'] = $data['today_sales_amount'] - $data['today_sales_return_amount'];
        $data['refunded_cash'] = SaleReturn::lifecycleActive()
            ->whereIn('sale_id', $saleIds)
            ->whereHas('sale', function (Builder $query) {
                $query->where('payment_type', Sale::CASH);
            })
            ->sum('grand_total');

        return $data;
    }
}
