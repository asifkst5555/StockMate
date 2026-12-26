<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateSaleRequest;
use App\Http\Requests\UpdateSaleRequest;
use App\Http\Resources\SaleCollection;
use App\Http\Resources\SaleResource;
use App\Models\CashCount;
use App\Models\Customer;
use App\Models\Hold;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Taxes;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
use App\Services\CashDrawer\DenominationService;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Schema;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SaleAPIController
 */
class SaleAPIController extends AppBaseController
{
    private const MUTABLE_SALE_UPDATE_FIELDS = [
        'customer_id',
        'warehouse_id',
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'discount_type',
        'discount_value',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'payment_type',
        'note',
        'notes',
        'status',
        'payment_status',
        'sale_items',
        'payment_details',
        'is_pos',
        'tendered_denominations',
        'denomination_breakdown',
        'change_denominations',
        'reason',
    ];

    private const MUTABLE_SALE_INPUT_FIELDS = [
        'customer_id',
        'warehouse_id',
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'discount_type',
        'discount_value',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'payment_type',
        'note',
        'notes',
        'status',
        'payment_status',
        'sale_items',
        'payment_details',
        'is_pos',
        'hold_ref_no',
        'quotation_id',
        'is_sale_created',
        'tendered_denominations',
        'denomination_breakdown',
        'change_denominations',
        'reason',
    ];

    /** @var saleRepository */
    private $saleRepository;

    public function __construct(SaleRepository $saleRepository)
    {
        $this->saleRepository = $saleRepository;
    }

    public function index(Request $request): SaleCollection
    {
        $perPage = getPageSize($request);

        $with = [
            'user:id,first_name,last_name,email',
            'customer',
            'warehouse',
            'saleItems.product.variationProduct.variationType',
            'payments.paymentMethod',
        ];
        if (Schema::hasTable('pos_register_shifts')) {
            $with[] = 'payments.shift.terminal';
        }
        if (Schema::hasTable('sales_return')) {
            $with[] = 'saleReturns';
        }

        $salesQuery = Sale::query()->with($with);

        SalesReportQueryService::applyFilters($salesQuery, $request);
        $this->applyTransactionLifecycleFilter($salesQuery, $request, 'sales');
        SalesReportQueryService::applySorting($salesQuery, $request);

        $page = max(1, (int) ($request->input('page.number') ?? $request->input('page', 1)));
        $sales = $salesQuery->paginate($perPage, ['*'], 'page', $page);

        SaleResource::usingWithCollection();

        $collection = new SaleCollection($sales);

        if ($request->boolean('include_summary')) {
            $collection->additional([
                'report_summary' => SalesReportQueryService::computeSummary($request),
            ]);
        }

        return $collection;
    }

    public function store(CreateSaleRequest $request)
    {
        if (auth()->user()) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                auth()->user(),
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_MONTHLY_SALES
            );
        }

        $input = $request->only(self::MUTABLE_SALE_INPUT_FIELDS);
        if (! empty($input['warehouse_id'])) {
            SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $input['warehouse_id']);
        }
        if (isset($input['payment_status']) && $input['payment_status'] != Sale::UNPAID) {
            $grand_total = floatval($input['grand_total'] ?? 0);
            $paymentDetails = $input['payment_details'] ?? [];

            if (empty($paymentDetails) || !is_array($paymentDetails)) {
                throw new UnprocessableEntityHttpException('Payment details are required when payment status is PAID.');
            }

            $totalAmount = collect($paymentDetails)->sum(function ($detail) {
                return floatval($detail['amount'] ?? 0);
            });
        }

        $cleanupHold = function () use ($request): void {
            $holdRef = $request->input('hold_ref_no');
            if (is_string($holdRef) && trim($holdRef) !== '') {
                DB::transaction(function () use ($holdRef): void {
                    $tenantId = getActiveStore()?->tenant_id ?? \Illuminate\Support\Facades\Auth::user()?->tenant_id;
                    $query = Hold::whereHas('warehouse')->where('reference_code', trim($holdRef));
                    if (! empty($tenantId)) {
                        $query->withoutGlobalScopes()->where('tenant_id', $tenantId);
                    }
                    $holdExist = $query->lockForUpdate()->first();
                    if (! empty($holdExist)) {
                        $holdExist->holdItems()->delete();
                        $holdExist->delete();
                    }
                });
            }
        };

        $idempotencyService = app(\App\Services\SaleIdempotencyService::class);
        $idempotencyKey = $idempotencyService->normalizeKey($request->header('Idempotency-Key'));

        if ($idempotencyKey !== null && \Illuminate\Support\Facades\Auth::user()) {
            try {
                $result = $idempotencyService->execute(
                    \Illuminate\Support\Facades\Auth::user(),
                    $idempotencyKey,
                    $input,
                    fn () => $this->saleRepository->storeSale($input),
                    fn () => $cleanupHold()
                );
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            } catch (\Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException $e) {
                return $this->sendError($e->getMessage(), 503);
            }

            $resource = new SaleResource($result['sale']);
            if ($result['replayed']) {
                return $resource->response()
                    ->setStatusCode(200)
                    ->header('X-Idempotency-Replayed', 'true');
            }

            $this->dispatchSaleNotification($result['sale'], 'sale_completed');
            return $resource;
        }

        $sale = $this->saleRepository->storeSale($input);
        $cleanupHold();
        $this->dispatchSaleNotification($sale, 'sale_completed');

        return new SaleResource($sale);
    }

    public function show($id): SaleResource
    {
        $sale = Sale::findOrFail($id);
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $sale->warehouse_id);
        $with = [
            'user:id,first_name,last_name,email',
            'saleItems.product.variationProduct.variationType',
            'customer',
            'warehouse',
            'payments.paymentMethod',
        ];
        if (Schema::hasTable('pos_register_shifts')) {
            $with[] = 'payments.shift.terminal';
        }
        if (Schema::hasTable('sales_return')) {
            $with[] = 'saleReturns.refundPaymentMethod';
        }
        $sale->load($with);

        return new SaleResource($sale);
    }

    public function edit(Sale $sale): SaleResource
    {
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $sale->warehouse_id);
        $sale = $sale->load('saleItems.product.stocks', 'warehouse');

        return new SaleResource($sale);
    }

    public function update(UpdateSaleRequest $request, $id): SaleResource
    {
        $existingSale = Sale::findOrFail($id);
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $existingSale->warehouse_id);
        $input = $request->only(self::MUTABLE_SALE_UPDATE_FIELDS);
        if (! empty($input['warehouse_id'])) {
            SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $input['warehouse_id']);
        }
        if (isset($input['payment_status']) && $input['payment_status'] != Sale::UNPAID) {
            $grand_total = floatval($input['grand_total'] ?? 0);
            $paymentDetails = $input['payment_details'] ?? [];

            if (empty($paymentDetails) || !is_array($paymentDetails)) {
                throw new UnprocessableEntityHttpException('Payment details are required when payment status is PAID.');
            }

            $totalAmount = collect($paymentDetails)->sum(function ($detail) {
                return floatval($detail['amount'] ?? 0);
            });

            // if ($totalAmount > $grand_total) {
            //     throw new UnprocessableEntityHttpException('Total payment amount cannot be greater than the grand total.');
            // }

            // if ($totalAmount < $grand_total) {
            //     throw new UnprocessableEntityHttpException('Total payment amount should be equal to grand total.');
            // }
        }
        $sale = $this->saleRepository->updateSale($input, $id);

        return new SaleResource($sale);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'sale',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    /**
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig
     */
    public function pdfDownload(Sale $sale): JsonResponse
    {
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $sale->warehouse_id);
        ini_set('memory_limit', '-1');
        $with = [
            'user:id,first_name,last_name,email',
            'customer',
            'saleItems.product.variationProduct.variationType',
            'payments.paymentMethod',
        ];
        if (Schema::hasTable('pos_register_shifts')) {
            $with[] = 'payments.shift.terminal';
        }
        $sale = $sale->load($with);
        $data = [];
        if (Storage::exists('pdf/Sale-' . $sale->reference_code . '.pdf')) {
            Storage::delete('pdf/Sale-' . $sale->reference_code . '.pdf');
        }
        $companyLogo = encodeStoreLogoDataUrl();

        $taxes = Taxes::where('status', 1)->get();

        $lang = getLoginUserLanguage();
        app()->setLocale($lang);
        $pdfViewPath = $lang == 'ar' ? 'pdf.ar.sale-pdf' : 'pdf.sale-pdf';
        
        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('sale', 'companyLogo', 'taxes'));

        $data['sale_pdf_url'] = \App\Services\ProtectedExportService::storePdf('Sale-' . $sale->reference_code, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    private function dispatchSaleNotification(Sale $sale, string $eventType): void
    {
        $ref = $sale->reference_code ?? ('#' . $sale->id);
        app(\App\Services\NotificationService::class)->notify([
            'tenant_id' => $sale->tenant_id,
            'category' => \App\Models\SystemNotification::CATEGORY_SALES,
            'event_type' => $eventType,
            'priority' => \App\Models\SystemNotification::PRIORITY_NORMAL,
            'title' => 'New Sale Completed',
            'message' => sprintf('Sale %s completed for %s.', $ref, number_format((float) ($sale->grand_total ?? 0), 2)),
            'action_url' => '/user/sales/detail/' . $sale->id,
            'entity_type' => 'sale',
            'entity_id' => $sale->id,
            'required_permission' => 'manage_sale',
            'dedupe_key' => 'sale_completed:' . $sale->id,
            'dedupe_minutes' => 5,
        ]);
    }

    public function saleInfo(Sale $sale): JsonResponse
    {
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $sale->warehouse_id);
        $with = [
            'user:id,first_name,last_name,email',
            'saleItems.product.variationProduct.variationType',
            'warehouse',
            'customer',
            'payments.paymentMethod',
        ];
        if (Schema::hasTable('pos_register_shifts')) {
            $with[] = 'payments.shift.terminal';
        }
        if (Schema::hasTable('sales_return')) {
            $with[] = 'saleReturns.refundPaymentMethod';
            if (Schema::hasTable('pos_register_shifts')) {
                $with[] = 'saleReturns.shift.terminal';
            }
            if (Schema::hasTable('cash_drawer_movements')) {
                $with[] = 'saleReturns.cashDrawerMovements';
            }
        }
        $sale = $sale->load($with);
        $keyName = [
            'store_email',
            'store_name',
            'store_phone',
            'store_address',
        ];
        $companyInfo = Setting::whereIn('key', $keyName)->pluck('value', 'key')->toArray();
        if (getActiveStoreName()) {
            $companyInfo['store_name'] = getActiveStoreName();
        }
        $sale->company_info = $companyInfo;
        $sale['barcode_url'] = Storage::url('sales/barcode-' .  $sale->reference_code . '.png');

        $cashierName = trim(($sale->user?->first_name ?? '') . ' ' . ($sale->user?->last_name ?? ''));
        $sale['cashier'] = [
            'id' => $sale->user?->id,
            'name' => $cashierName !== '' ? $cashierName : null,
        ];

        $paymentIds = $sale->payments->pluck('id')->all();
        $formattedCounts = [];
        if (Schema::hasTable('cash_counts')) {
            $counts = CashCount::with(['items.denomination', 'currency'])
                ->where(function ($q) use ($sale, $paymentIds) {
                    $q->where(function ($inner) use ($sale) {
                        $inner->where('reference_type', 'sale')->where('reference_id', $sale->id);
                    });
                    if (! empty($paymentIds)) {
                        $q->orWhere(function ($inner) use ($paymentIds) {
                            $inner->where('reference_type', 'sales_payment')->whereIn('reference_id', $paymentIds);
                        });
                    }
                })
                ->orderBy('id')
                ->get();
            $currencySymbol = getCurrencyCode() ?? '';
            $formattedCounts = DenominationService::formatCashCountsForApi($counts, (string) $currencySymbol);
        }

        $saleCountTendered = collect($formattedCounts)
            ->first(fn ($c) => $c['reference_type'] === 'sale' && $c['context'] === CashCount::CONTEXT_CHECKOUT_TENDERED);
        $saleCountChange = collect($formattedCounts)
            ->first(fn ($c) => $c['reference_type'] === 'sale' && $c['context'] === CashCount::CONTEXT_CHECKOUT_CHANGE);

        $cashAppliedMinor = 0;
        $nonCashAppliedMinor = 0;
        $cashTenderedMinor = 0;
        $changeReturnedMinor = 0;
        $netAppliedMinor = 0;
        $primaryRegister = null;
        $firstCashPaymentAssigned = false;

        $salePaymentStatusInt = (int) ($sale->payment_status ?? Sale::UNPAID);
        $salePaymentStatusLabel = match ($salePaymentStatusInt) {
            Sale::PAID => 'Paid',
            Sale::PARTIAL_PAID => 'Partial',
            default => 'Unpaid',
        };

        $allocations = $sale->payments->map(function ($payment) use (
            $cashierName,
            $salePaymentStatusInt,
            $salePaymentStatusLabel,
            $formattedCounts,
            $saleCountTendered,
            $saleCountChange,
            &$cashAppliedMinor,
            &$nonCashAppliedMinor,
            &$cashTenderedMinor,
            &$changeReturnedMinor,
            &$netAppliedMinor,
            &$primaryRegister,
            &$firstCashPaymentAssigned
        ) {
            $isReversed = ($payment->lifecycle_state ?? 'posted') === 'reversed'
                || ($payment->entry_type ?? 'payment') === 'reversal';
            $method = $payment->relationLoaded('paymentMethod') ? $payment->paymentMethod : null;
            $isCash = $method ? $method->isCashMethod() : ((int) $payment->payment_type === Sale::CASH);

            $appliedMinor = DenominationService::toMinor($payment->amount ?? 0);
            $tenderedRaw = $isCash
                ? ($payment->tendered_amount ?? $payment->received_amount ?? $payment->amount ?? 0)
                : ($payment->amount ?? 0);
            $tenderedMinor = DenominationService::toMinor($tenderedRaw);
            $changeMinor = $isCash
                ? DenominationService::toMinor($payment->change_amount ?? max(0, (float) $tenderedRaw - (float) ($payment->amount ?? 0)))
                : 0;

            $netAppliedMinor += $appliedMinor;
            if (! $isReversed) {
                if ($isCash) {
                    $cashAppliedMinor += $appliedMinor;
                    $cashTenderedMinor += $tenderedMinor;
                    $changeReturnedMinor += $changeMinor;
                } else {
                    $nonCashAppliedMinor += $appliedMinor;
                }
            }

            $shift = $payment->relationLoaded('shift') ? $payment->shift : null;
            $terminal = $shift && $shift->relationLoaded('terminal') ? $shift->terminal : null;
            if ($primaryRegister === null && ($shift || $terminal)) {
                $primaryRegister = [
                    'terminal_id' => $terminal?->id,
                    'terminal_name' => $terminal?->name,
                    'terminal_code' => $terminal?->code,
                    'shift_id' => $shift?->id,
                    'shift_reference' => $shift?->reference_code ?? ($shift ? ('SH-' . $shift->id) : null),
                ];
            }

            $denomSnapshot = null;
            $changeDenomSnapshot = null;
            if ($isCash) {
                $paymentSpecificTendered = collect($formattedCounts)
                    ->first(fn ($c) => $c['reference_type'] === 'sales_payment' && (int) $c['reference_id'] === (int) $payment->id && $c['context'] === CashCount::CONTEXT_CHECKOUT_TENDERED);
                $paymentSpecificChange = collect($formattedCounts)
                    ->first(fn ($c) => $c['reference_type'] === 'sales_payment' && (int) $c['reference_id'] === (int) $payment->id && $c['context'] === CashCount::CONTEXT_CHECKOUT_CHANGE);

                if ($paymentSpecificTendered) {
                    $denomSnapshot = $paymentSpecificTendered;
                    $changeDenomSnapshot = $paymentSpecificChange;
                } elseif (! $firstCashPaymentAssigned && $saleCountTendered) {
                    $denomSnapshot = $saleCountTendered;
                    $changeDenomSnapshot = $saleCountChange;
                    $firstCashPaymentAssigned = true;
                }
            }

            return [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'payment_date' => $payment->payment_date,
                'payment_type' => $payment->payment_type,
                'payment_method_name' => $method?->name ?? ((int) $payment->payment_type === Sale::CASH ? 'Cash' : 'Other'),
                'is_cash' => $isCash,
                'amount_applied' => DenominationService::fromMinor($appliedMinor),
                'cash_tendered' => $isCash ? DenominationService::fromMinor($tenderedMinor) : null,
                'change_returned' => $isCash ? DenominationService::fromMinor($changeMinor) : null,
                'entry_type' => $payment->entry_type ?? 'payment',
                'lifecycle_state' => $payment->lifecycle_state ?? 'posted',
                'payment_status' => $isReversed ? 'reversed' : $salePaymentStatusInt,
                'payment_status_label' => $isReversed ? 'Reversed' : $salePaymentStatusLabel,
                'cashier_name' => $cashierName !== '' ? $cashierName : null,
                'terminal_name' => $terminal?->name,
                'shift_id' => $payment->shift_id,
                'shift_reference' => $shift?->reference_code ?? ($shift ? ('SH-' . $shift->id) : null),
                'denominations' => $denomSnapshot,
                'change_denominations' => $changeDenomSnapshot,
            ];
        })->values()->all();

        $refundedMinor = 0;
        $refundHistory = $sale->relationLoaded('saleReturns') ? $sale->saleReturns->map(function (SaleReturn $ret) use (&$refundedMinor) {
            $isActive = ! in_array((string) ($ret->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true);
            $paid = (float) ($ret->paid_amount ?? 0);
            if ($paid <= 0 && (int) ($ret->payment_status ?? 0) === SaleReturn::PAID) {
                $paid = (float) ($ret->grand_total ?? 0);
            }
            if ($isActive) {
                $refundedMinor += DenominationService::toMinor($paid);
            }

            $methodName = $ret->relationLoaded('refundPaymentMethod') && $ret->refundPaymentMethod
                ? $ret->refundPaymentMethod->name
                : (((int) $ret->payment_type === SaleReturn::CASH || ! $ret->payment_type) ? 'Cash' : 'Other');
            $shift = $ret->relationLoaded('shift') ? $ret->shift : null;
            $terminal = $shift && $shift->relationLoaded('terminal') ? $shift->terminal : null;

            return [
                'id' => $ret->id,
                'reference_code' => $ret->reference_code,
                'date' => optional($ret->date)->format('Y-m-d') ?? (string) $ret->date,
                'grand_total' => (float) ($ret->grand_total ?? 0),
                'paid_amount' => $paid,
                'payment_status' => (int) ($ret->payment_status ?? SaleReturn::UNPAID),
                'lifecycle_state' => $ret->lifecycle_state ?? 'posted',
                'refund_payment_method_id' => $ret->refund_payment_method_id ?? $ret->payment_type,
                'refund_payment_method_name' => $methodName,
                'shift_id' => $ret->shift_id,
                'shift_reference' => $shift?->reference_code ?? ($shift ? ('SH-' . $shift->id) : null),
                'terminal_name' => $terminal?->name,
                'cash_drawer_movements' => $ret->relationLoaded('cashDrawerMovements')
                    ? $ret->cashDrawerMovements->map(fn ($m) => [
                        'id' => $m->id,
                        'movement_type' => $m->movement_type,
                        'direction' => $m->direction,
                        'amount' => (float) $m->amount,
                        'reason' => $m->reason,
                        'created_at' => $m->created_at,
                    ])->values()->all()
                    : [],
            ];
        })->values()->all() : [];

        $grandTotalMinor = DenominationService::toMinor($sale->grand_total ?? 0);
        $dueMinor = max(0, $grandTotalMinor - $netAppliedMinor);

        $sale['register'] = $primaryRegister;
        $sale['payment_allocations'] = $allocations;
        $sale['cash_counts'] = $formattedCounts;
        $sale['refund_history'] = $refundHistory;
        $sale['payment_summary'] = [
            'grand_total' => DenominationService::fromMinor($grandTotalMinor),
            'applied_total' => DenominationService::fromMinor($netAppliedMinor),
            'cash_applied_total' => DenominationService::fromMinor($cashAppliedMinor),
            'non_cash_applied_total' => DenominationService::fromMinor($nonCashAppliedMinor),
            'cash_tendered_total' => DenominationService::fromMinor($cashTenderedMinor),
            'change_returned_total' => DenominationService::fromMinor($changeReturnedMinor),
            'due_amount' => DenominationService::fromMinor($dueMinor),
            'refunded_total' => DenominationService::fromMinor($refundedMinor),
            'payment_status' => (int) ($sale->payment_status ?? Sale::UNPAID),
        ];

        if (Product::canViewProductCost()) {
            $sale['profit_summary'] = app(\App\Services\ProfitCalculationService::class)->calculateSaleProfit($sale);
        } else {
            foreach ($sale->saleItems as $item) {
                $item->makeHidden(['product_cost']);
                if ($item->relationLoaded('product') && $item->product) {
                    $item->product->makeHidden(['product_cost']);
                }
            }
        }
        return $this->sendResponse($sale, 'Sale information retrieved successfully');
    }

    public function getSaleProductReport(Request $request): SaleCollection
    {
        $perPage = getPageSize($request);
        $productId = $request->get('product_id');
        $sales = Sale::lifecycleActive()->whereHas('saleItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['saleItems.product', 'customer']);

        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($sales, auth()->user(), 'warehouse');

        $sales->with([
            'user',
            'customer',
            'warehouse',
            'saleItems.product.variationProduct.variationType',
            'payments',
        ]);

        $sales = $sales->paginate($perPage);

        SaleResource::usingWithCollection();

        return new SaleCollection($sales);
    }
}
