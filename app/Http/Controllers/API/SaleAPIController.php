<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateSaleRequest;
use App\Http\Requests\UpdateSaleRequest;
use App\Http\Resources\SaleCollection;
use App\Http\Resources\SaleResource;
use App\Models\Customer;
use App\Models\Hold;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Taxes;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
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
    /** @var saleRepository */
    private $saleRepository;

    public function __construct(SaleRepository $saleRepository)
    {
        $this->saleRepository = $saleRepository;
    }

    public function index(Request $request): SaleCollection
    {
        $perPage = getPageSize($request);
        $search = trim((string) ($request->filter['search'] ?? ''));

        $sales = $this->saleRepository;
        if ($search !== '') {
            $customer = Customer::where('name', 'LIKE', "%$search%")->exists();
            $warehouse = Warehouse::where('name', 'LIKE', "%$search%")->exists();
            $products = Product::where('name', 'LIKE', "%$search%")->orWhere('code', 'LIKE', "%$search%")->exists();

            if ($customer) {
                $sales->whereHas('customer', function (Builder $q) use ($search) {
                    $q->where('name', 'LIKE', "%$search%");
                });
            }
            if ($warehouse) {
                $sales->whereHas('warehouse', function (Builder $q) use ($search) {
                    $q->where('name', 'LIKE', "%$search%");
                });
            }
            if ($products) {
                $sales->whereHas('saleItems', function (Builder $q) use ($search) {
                    $q->whereHas('product', function (Builder $q) use ($search) {
                        $q->where('name', 'LIKE', "%$search%")
                            ->orWhere('code', 'LIKE', "%$search%");
                    });
                });
            }
        }

        if ($request->get('start_date') && $request->get('end_date')) {
            $sales->whereBetween('date', [$request->get('start_date'), $request->get('end_date')]);
        }

        if ($request->get('warehouse_id')) {
            $sales->where('warehouse_id', $request->get('warehouse_id'));
        }

        if ($request->get('customer_id')) {
            $sales->where('customer_id', $request->get('customer_id'));
        }

        if ($request->get('status') && $request->get('status') != 'null') {
            $sales->Where('status', $request->get('status'));
        }

        if ($request->get('payment_status') && $request->get('payment_status') != 'null') {
            $sales->where('payment_status', $request->get('payment_status'));
        }

        if ($request->get('payment_type') && $request->get('payment_type') != 'null') {
            $sales->where('payment_type', $request->get('payment_type'));
        }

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

    public function store(CreateSaleRequest $request)
    {
        if (auth()->user()) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                auth()->user(),
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_MONTHLY_SALES
            );
        }

        $input = $request->all();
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
            if (isset($request->hold_ref_no)) {
                $holdExist = Hold::whereHas('warehouse')->whereReferenceCode($request->hold_ref_no)->first();
                if (!empty($holdExist)) {
                    $holdExist->delete();
                }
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
        $sale = $this->saleRepository->with([
            'saleItems.product.variationProduct.variationType',
            'customer',
            'warehouse',
            'payments',
        ])->find($id);

        return new SaleResource($sale);
    }

    public function edit(Sale $sale): SaleResource
    {
        $sale = $sale->load('saleItems.product.stocks', 'warehouse');

        return new SaleResource($sale);
    }

    public function update(UpdateSaleRequest $request, $id): SaleResource
    {
        $input = $request->all();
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
        try {
            DB::beginTransaction();
            $sale = Sale::with('saleItems')->where('id', $id)->lockForUpdate()->firstOrFail();

            // C2-B3-03: Block parent Sale deletion if any SaleReturn exists (prevents double stock & cascade erasure)
            if (SaleReturn::where('sale_id', $sale->id)->lockForUpdate()->exists()) {
                throw new UnprocessableEntityHttpException(
                    'Cannot delete sale: one or more sale returns exist for this sale. Please delete the sale returns first.'
                );
            }

            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);
            $pairs = [];
            foreach ($sale->saleItems as $saleItem) {
                $pairs[] = ['warehouse_id' => $sale->warehouse_id, 'product_id' => $saleItem->product_id];
            }
            $stockService->lockStockRows($pairs);

            $costingService = app(\App\Services\InventoryCostingService::class);
            foreach ($sale->saleItems as $saleItem) {
                $restoredUnitCost = $saleItem->product_cost !== null ? (float) $saleItem->product_cost : null;
                $costingService->restoreLayer(
                    (int) $sale->warehouse_id,
                    (int) $saleItem->product_id,
                    (float) $saleItem->quantity,
                    $restoredUnitCost,
                    'sale_delete_reversal',
                    (int) $sale->id,
                    (int) $saleItem->id,
                    now(),
                    $sale->tenant_id
                );
                $stockService->reverse(
                    (int) $sale->warehouse_id,
                    (int) $saleItem->product_id,
                    (float) $saleItem->quantity,
                    'sale_delete_reversal',
                    Sale::class,
                    (int) $sale->id,
                    $restoredUnitCost,
                    'Sale deletion reversal (' . ($sale->reference_code ?? ('#' . $sale->id)) . ')'
                );
            }
            if (File::exists(Storage::path('sales/barcode-' . $sale->reference_code . '.png'))) {
                File::delete(Storage::path('sales/barcode-' . $sale->reference_code . '.png'));
            }
            $saleRef = $sale->reference_code ?? ('#' . $sale->id);
            $saleTenantId = $sale->tenant_id;
            $saleTotal = (float) ($sale->grand_total ?? 0);
            $this->saleRepository->delete($sale->id);
            DB::commit();

            app(\App\Services\NotificationService::class)->notify([
                'tenant_id' => $saleTenantId,
                'category' => \App\Models\SystemNotification::CATEGORY_SALES,
                'event_type' => 'sale_deleted',
                'priority' => \App\Models\SystemNotification::PRIORITY_HIGH,
                'title' => 'Sale Deleted',
                'message' => sprintf('Sale %s (total %s) was deleted and stock reversed.', $saleRef, number_format($saleTotal, 2)),
                'action_url' => '/user/sales',
                'entity_type' => 'sale',
                'entity_id' => $id,
                'required_permission' => 'manage_sale',
            ]);

            return $this->sendSuccess('Sale Deleted successfully');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist
     * @throws \Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig
     */
    public function pdfDownload(Sale $sale): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $sale = $sale->load('customer', 'saleItems.product.variationProduct.variationType', 'payments');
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
        $sale = $sale->load('saleItems.product.variationProduct.variationType', 'warehouse', 'customer', 'payments');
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
        if (Product::canViewProductCost()) {
            $sale['profit_summary'] = app(\App\Services\ProfitCalculationService::class)->calculateSaleProfit($sale);
        }
        return $this->sendResponse($sale, 'Sale information retrieved successfully');
    }

    public function getSaleProductReport(Request $request): SaleCollection
    {
        $perPage = getPageSize($request);
        $productId = $request->get('product_id');
        $sales = $this->saleRepository->whereHas('saleItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['saleItems.product', 'customer']);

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
