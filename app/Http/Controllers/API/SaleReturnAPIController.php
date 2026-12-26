<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateSaleReturnRequest;
use App\Http\Requests\UpdateSaleReturnRequest;
use App\Http\Resources\SaleReturnCollection;
use App\Http\Resources\SaleReturnResource;
use App\Models\CashDrawerMovement;
use App\Models\Customer;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Models\Taxes;
use App\Models\Warehouse;
use App\Repositories\SaleReturnRepository;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\CashDrawer\DenominationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class SaleReturnAPIController extends AppBaseController
{
    /**
     * @var SaleReturnRepository
     */
    private $saleReturnRepository;

    /**
     * SaleReturnAPIController constructor.
     */
    public function __construct(SaleReturnRepository $saleReturnRepository)
    {
        $this->saleReturnRepository = $saleReturnRepository;
    }

    public function index(Request $request): SaleReturnCollection
    {
        $perPage = getPageSize($request);
        $search = $request->filter['search'] ?? '';
        $customer = (Customer::where('name', 'LIKE', "%$search%")->get()->count() != 0);
        $warehouse = (Warehouse::where('name', 'LIKE', "%$search%")->get()->count() != 0);
        $salesReturn = SaleReturn::query();
        if ($customer || $warehouse) {
            $salesReturn->whereHas('customer', function (Builder $q) use ($search, $customer) {
                if ($customer) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            })->whereHas('warehouse', function (Builder $q) use ($search, $warehouse) {
                if ($warehouse) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            });
        }

        if ($request->get('start_date') && $request->get('end_date')) {
            $salesReturn->whereBetween('date', [$request->get('start_date'), $request->get('end_date')]);
        }

        if ($request->get('warehouse_id')) {
            $salesReturn->where('warehouse_id', $request->get('warehouse_id'));
        }

        if ($request->get('customer_id')) {
            $salesReturn->where('customer_id', $request->get('customer_id'));
        }

        if ($request->get('status') && $request->get('status') != 'null') {
            $salesReturn->Where('status', $request->get('status'));
        }

        if ($request->get('payment_status') && $request->get('payment_status') != 'null') {
            $salesReturn->where('payment_status', $request->get('payment_status'));
        }

        \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
            $salesReturn,
            Auth::user(),
            'warehouse'
        );
        $this->applyTransactionLifecycleFilter($salesReturn, $request, 'sales_return');

        $salesReturn = $salesReturn->paginate($perPage);

        SaleReturnResource::usingWithCollection();

        return new SaleReturnCollection($salesReturn);
    }

    private const MUTABLE_SALE_RETURN_INPUT_FIELDS = [
        'customer_id',
        'warehouse_id',
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'payment_type',
        'payment_status',
        'note',
        'notes',
        'status',
        'sale_id',
        'sale_return_items',
    ];

    public function store(CreateSaleReturnRequest $request): SaleReturnResource
    {
        $input = $request->only(self::MUTABLE_SALE_RETURN_INPUT_FIELDS);
        if (! empty($input['warehouse_id'])) {
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                Auth::user(),
                (int) $input['warehouse_id']
            );
        }
        $saleReturn = $this->saleReturnRepository->storeSaleReturn($input);

        app(\App\Services\NotificationService::class)->notify([
            'tenant_id' => $saleReturn->tenant_id,
            'category' => \App\Models\SystemNotification::CATEGORY_SALES,
            'event_type' => 'sale_return_created',
            'priority' => \App\Models\SystemNotification::PRIORITY_HIGH,
            'title' => 'Sales Return Created',
            'message' => sprintf('Sales return %s recorded for %s.', $saleReturn->reference_code ?? ('#' . $saleReturn->id), number_format((float) ($saleReturn->grand_total ?? 0), 2)),
            'action_url' => '/user/sale-return',
            'entity_type' => 'sale_return',
            'entity_id' => $saleReturn->id,
            'required_permission' => 'manage_sale_return',
        ]);

        return new SaleReturnResource($saleReturn);
    }

    public function show($id): SaleReturnResource
    {
        $saleReturn = SaleReturn::findOrFail($id);
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $saleReturn->warehouse_id
        );

        return new SaleReturnResource($saleReturn);
    }

    public function edit(SaleReturn $salesReturn): SaleReturnResource
    {
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $salesReturn->warehouse_id
        );
        $salesReturn = $salesReturn->load('saleReturnItems.product', 'warehouse');

        return new SaleReturnResource($salesReturn);
    }

    public function editBySale($saleId)
    {
        $salesReturn = SaleReturn::where('sale_id', $saleId)->first();
        if (empty($salesReturn)) {
            return $this->sendError('Sale Return is not created');
        }
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $salesReturn->warehouse_id
        );
        $salesReturn = $salesReturn->load('saleReturnItems', 'saleReturnItems.product', 'warehouse');

        return new SaleReturnResource($salesReturn);
    }

    public function update(UpdateSaleReturnRequest $request, $id): SaleReturnResource
    {
        $existing = SaleReturn::findOrFail($id);
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $existing->warehouse_id
        );
        $input = $request->only(self::MUTABLE_SALE_RETURN_INPUT_FIELDS);
        if (! empty($input['warehouse_id'])) {
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                Auth::user(),
                (int) $input['warehouse_id']
            );
        }
        $saleReturn = $this->saleReturnRepository->updateSaleReturn($input, $id);

        return new SaleReturnResource($saleReturn);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'sale_return',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function saleReturnInfo(SaleReturn $salesReturn): JsonResponse
    {
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $salesReturn->warehouse_id
        );
        $salesReturn = $salesReturn->load(
            'saleReturnItems.product',
            'warehouse',
            'customer',
            'refundPaymentMethod',
            'shift.terminal',
            'cashDrawerMovements',
            'sale:id,reference_code,grand_total,user_id',
            'sale.user:id,first_name,last_name'
        );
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
        $salesReturn->company_info = $companyInfo;
        if (! \App\Models\Product::canViewProductCost()) {
            foreach ($salesReturn->saleReturnItems as $item) {
                $item->makeHidden(['product_cost']);
                if ($item->relationLoaded('product') && $item->product) {
                    $item->product->makeHidden(['product_cost']);
                }
            }
        }

        return $this->sendResponse($salesReturn, 'Sale Return information retrieved successfully');
    }

    /**
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig
     */
    public function pdfDownload(SaleReturn $saleReturn): JsonResponse
    {
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            Auth::user(),
            (int) $saleReturn->warehouse_id
        );
        ini_set('memory_limit', '-1');
        $saleReturn = $saleReturn->load('customer', 'saleReturnItems.product', 'refundPaymentMethod', 'shift.terminal', 'sale.user');
        $data = [];
        if (Storage::exists('pdf/sale_return-' . $saleReturn->reference_code . '.pdf')) {
            Storage::delete('pdf/sale_return-' . $saleReturn->reference_code . '.pdf');
        }
        $companyLogo = encodeStoreLogoDataUrl();

        $taxes = Taxes::where('status', 1)->get();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.sale-return-pdf' : 'pdf.sale-return-pdf';
        
        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('saleReturn', 'companyLogo', 'taxes'));

        $data['sale_return_pdf_url'] = \App\Services\ProtectedExportService::storePdf('sale_return-' . $saleReturn->reference_code, $pdfContent);

        return $this->sendResponse($data, 'Sale return pdf retrieved Successfully');
    }

    public function getSaleReturnProductReport(Request $request): SaleReturnCollection
    {
        $perPage = getPageSize($request);
        $productId = $request->get('product_id');
        $saleReturns = SaleReturn::lifecycleActive()->whereHas('saleReturnItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['saleReturnItems.product', 'customer']);
        \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
            $saleReturns,
            Auth::user(),
            'warehouse'
        );

        $saleReturns = $saleReturns->paginate($perPage);

        SaleReturnResource::usingWithCollection();

        return new SaleReturnCollection($saleReturns);
    }

    public function markAsPaid(int $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $saleReturn = SaleReturn::whereKey($id)->lockForUpdate()->firstOrFail();

            $actor = Auth::user();
            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
            $returnTenantId = (string) ($saleReturn->tenant_id ?? '');
            if ($returnTenantId === '' || ($activeTenantId !== '' && $returnTenantId !== $activeTenantId)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            }
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                $actor,
                (int) $saleReturn->warehouse_id
            );
            $tenantId = $returnTenantId;

            $grandTotal = (float) ($saleReturn->grand_total ?? 0);
            $previousPaid = (float) ($saleReturn->paid_amount ?? 0);

            if ((int) $saleReturn->payment_status === SaleReturn::PAID && round($previousPaid, 6) >= round($grandTotal, 6)) {
                DB::commit();

                return $this->sendSuccess('Mark as paid successfully');
            }

            $refundMethodId = (\Illuminate\Support\Facades\Schema::hasColumn('sales_return', 'refund_payment_method_id')
                && $saleReturn->refund_payment_method_id !== null
                && $saleReturn->refund_payment_method_id !== '')
                ? $saleReturn->refund_payment_method_id
                : $saleReturn->payment_type;
            $methodModel = null;
            if ($refundMethodId !== null && $refundMethodId !== '') {
                $methodModel = PaymentMethod::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) $refundMethodId)
                    ->first();
                if (! $methodModel) {
                    throw new UnprocessableEntityHttpException('Selected refund payment method is invalid for this store.');
                }
            }

            $deltaPaid = max(0.0, $grandTotal - $previousPaid);
            $activeShift = ($tenantId !== '' && $actor && Schema::hasTable('pos_register_shifts'))
                ? app(CashDrawerShiftService::class)->getCurrentOpenShift($tenantId, (int) $actor->id)
                : null;
            if (! $activeShift && ! empty($saleReturn->shift_id) && Schema::hasTable('pos_register_shifts')) {
                $returnShift = \App\Models\PosRegisterShift::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) $saleReturn->shift_id)
                    ->first();
                if ($returnShift && $returnShift->isOpen()) {
                    $activeShift = $returnShift;
                }
            }

            $updates = [
                'payment_status' => SaleReturn::PAID,
                'paid_amount' => $grandTotal,
            ];
            if ($activeShift && empty($saleReturn->shift_id) && Schema::hasColumn('sales_return', 'shift_id')) {
                $updates['shift_id'] = $activeShift->id;
            }
            if (
                ! empty($saleReturn->payment_type)
                && empty($saleReturn->refund_payment_method_id)
                && $methodModel
                && Schema::hasColumn('sales_return', 'refund_payment_method_id')
            ) {
                $updates['refund_payment_method_id'] = $methodModel->id;
            }
            if ($methodModel && ($saleReturn->payment_type === null || $saleReturn->payment_type === '')) {
                $updates['payment_type'] = $methodModel->id;
            }
            $saleReturn->update($updates);

            if (
                $deltaPaid > 0
                && $activeShift
                && $actor
                && app(CashDrawerSettingsService::class)->isEnabled($tenantId)
                && Schema::hasTable('cash_drawer_movements')
            ) {
                $isCashRefund = false;
                if ($refundMethodId !== null && $refundMethodId !== '') {
                    $isCashRefund = (bool) ($methodModel && $methodModel->isCashMethod());
                } elseif ($saleReturn->sale_id) {
                    $salePaymentType = Sale::withoutGlobalScope('tenant')
                        ->where('tenant_id', $tenantId)
                        ->whereKey($saleReturn->sale_id)
                        ->value('payment_type');
                    if ($salePaymentType) {
                        $saleMethodModel = PaymentMethod::withoutGlobalScope('tenant')
                            ->where('tenant_id', $tenantId)
                            ->whereKey((int) $salePaymentType)
                            ->first();
                        $isCashRefund = (bool) ($saleMethodModel && $saleMethodModel->isCashMethod());
                    }
                }

                $alreadyLoggedMinor = (int) CashDrawerMovement::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->where('movement_type', CashDrawerMovement::TYPE_REFUND_CASH)
                    ->where('reference_type', 'sale_return')
                    ->where('reference_id', $saleReturn->id)
                    ->sum('amount_minor');

                $deltaRefundMinor = max(
                    0,
                    min(
                        DenominationService::toMinor($deltaPaid),
                        DenominationService::toMinor($grandTotal) - $alreadyLoggedMinor
                    )
                );

                if ($isCashRefund && $deltaRefundMinor > 0) {
                    app(CashDrawerShiftService::class)->recordMovement(
                        $activeShift,
                        $actor,
                        CashDrawerMovement::TYPE_REFUND_CASH,
                        CashDrawerMovement::DIRECTION_OUT,
                        DenominationService::fromMinor($deltaRefundMinor),
                        [
                            'reference_type' => 'sale_return',
                            'reference_id' => $saleReturn->id,
                            'reason' => 'Sale return cash refund settled #' . ($saleReturn->reference_code ?: $saleReturn->id),
                        ]
                    );
                }
            }

            DB::commit();

            return $this->sendSuccess('Mark as paid successfully');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
