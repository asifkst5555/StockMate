<?php

namespace App\Http\Controllers\API;

use App\Exports\ExpenseWarehouseReportExport;
use App\Exports\PaymentReportExport;
use App\Exports\ProductPurchaseReportExport;
use App\Exports\ProductPurchaseReturnReportExport;
use App\Exports\ProductSaleReportExport;
use App\Exports\ProductSaleReturnReportExport;
use App\Exports\PurchaseReportExport;
use App\Exports\PurchaseReturnWarehouseReportExport;
use App\Exports\PurchasesWarehouseReportExport;
use App\Exports\SaleReportExport;
use App\Exports\SaleReturnWarehouseReportExport;
use App\Exports\SalesWarehouseReportExport;
use App\Exports\StockReportExport;
use App\Exports\TopSellingProductReportExport;
use App\Http\Controllers\AppBaseController;
use App\Models\BaseUnit;
use App\Traits\Multitenantable;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SalesPayment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Repositories\CustomerRepository;
use App\Repositories\ManageStockRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\PurchaseReturnRepository;
use App\Repositories\SupplierRepository;
use App\Services\Reporting\PaymentReportQueryService;
use App\Services\Reporting\SalesReportQueryService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\QueryBuilder\QueryBuilder;
use Stancl\Tenancy\Database\TenantScope;

class ReportAPIController extends AppBaseController
{
    private $manageStockRepository;

    private $purchaseRepository;

    private $purchaseReturnRepository;

    private $supplierRepository;

    private $customerRepository;

    /**
     * ReportAPIController constructor.
     */
    public function __construct(
        ManageStockRepository $manageStockRepository,
        PurchaseRepository $purchaseRepository,
        PurchaseReturnRepository $purchaseReturnRepository,
        SupplierRepository $supplierRepository,
        CustomerRepository $customerRepository
    ) {
        $this->manageStockRepository = $manageStockRepository;
        $this->purchaseRepository = $purchaseRepository;
        $this->purchaseReturnRepository = $purchaseReturnRepository;
        $this->supplierRepository = $supplierRepository;
        $this->customerRepository = $customerRepository;
    }

    private function tenantExcelPath(string $filename): string
    {
        $tenantId = Auth::user()?->tenant_id ?? 'global';

        return 'excel/' . $tenantId . '/' . $filename;
    }

    public function getWarehouseSaleReportExcel(Request $request): JsonResponse
    {
        $data['sale_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new SalesWarehouseReportExport, 'sale-report-excel');

        return $this->sendResponse($data, 'Sale Report retrieved successfully');
    }

    public function getWarehousePurchaseReportExcel(Request $request): JsonResponse
    {
        $data['purchase_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new PurchasesWarehouseReportExport, 'purchase-report-excel');

        return $this->sendResponse($data, 'purchase Report retrieved successfully');
    }

    public function getWarehouseSaleReturnReportExcel(Request $request): JsonResponse
    {
        $data['sale_return_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new SaleReturnWarehouseReportExport, 'sale-return-report-excel');

        return $this->sendResponse($data, 'sale return Report retrieved successfully');
    }

    public function getWarehousePurchaseReturnReportExcel(Request $request): JsonResponse
    {
        $data['purchase_return_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new PurchaseReturnWarehouseReportExport, 'purchase-return-report-excel');

        return $this->sendResponse($data, 'purchase return Report retrieved successfully');
    }

    public function getWarehouseExpenseReportExcel(Request $request): JsonResponse
    {
        $data['expense_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new ExpenseWarehouseReportExport, 'expense-report-excel');

        return $this->sendResponse($data, 'expenses Report retrieved successfully');
    }

    public function getSalesReportExcel(Request $request): JsonResponse
    {
        $data['total_sale_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new SaleReportExport, 'total-sales-report-excel');

        return $this->sendResponse($data, 'Sale Report retrieved successfully');
    }

    public function getPurchaseReportExcel(Request $request): JsonResponse
    {
        $data['total_purchase_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new PurchaseReportExport, 'purchases-report-excel');

        return $this->sendResponse($data, 'Purchase Report retrieved successfully');
    }

    public function getSellingProductReportExcel(): JsonResponse
    {
        $data['top_selling_product_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new TopSellingProductReportExport, 'top-selling-product-report-excel');

        return $this->sendResponse($data, 'Top selling product Report retrieved successfully');
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    public function getSellingProductReport(Request $request)
    {
        $perPage = getPageSize($request);
        $query = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('sales', 'sales.id', '=', 'sale_items.sale_id');
        SalesReportQueryService::applySaleStoreScopeToJoinedSales($query, Auth::user());
        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state')) {
            $query->where(function ($q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }
        if ($request->get('start_date') && $request->get('start_date') != 'null') {
            $startDate = Carbon::parse(request()->get('start_date'))->startOfDay()->toDateTimeString();
            $endDate = Carbon::parse(request()->get('end_date'))->endOfDay()->toDateTimeString();

            $query->whereBetween('sale_items.created_at', [$startDate, $endDate]);
        }

        $query->selectRaw('products.*, COALESCE(SUM(sale_items.sub_total),0) as grand_total')
            ->selectRaw('COALESCE(SUM(sale_items.quantity),0) as total_quantity')
            ->groupBy('products.id')
            ->orderBy('total_quantity', 'desc');

        $topSelling = $query->paginate($perPage);

        $topSellingProducts = [];
        foreach ($topSelling as $item) {
            $topSellingProducts[] = $item->prepareTopSellingReport();
            // if (isset($item->total_quantity) && $item->total_quantity != 0) {
            // }
        }

        return [
            'success' => true,
            'data' => $topSellingProducts,
            'total' => $topSelling->total(),
            'per_page' => $topSelling->perPage(),
            'current_page' => $topSelling->currentPage(),
        ];
    }

    public function stockReportExcel(Request $request): JsonResponse
    {
        $data['stock_report_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new StockReportExport, 'stock-report-excel');

        return $this->sendResponse($data, 'Stock Report retrieved successfully');
    }

    public function getProductSaleReportExport(): JsonResponse
    {
        $data['product_sale_report_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new ProductSaleReportExport, 'product-sales-report-excel');

        return $this->sendResponse($data, 'Product sales Report retrieved successfully');
    }

    public function getPurchaseProductReportExport(): JsonResponse
    {
        $data['product_purchase_report_url'] = \App\Services\ProtectedExportService::storeExcel(new ProductPurchaseReportExport, 'product-purchases-report-excel');

        return $this->sendResponse($data, 'Product purchases retrieved successfully');
    }

    public function getSaleReturnProductReportExport(): JsonResponse
    {
        $data['product_sale_return_report_url'] = \App\Services\ProtectedExportService::storeExcel(new ProductSaleReturnReportExport, 'product-sale-return-report-excel');

        return $this->sendResponse($data, 'Product sale returns retrieved successfully');
    }

    public function getPurchaseReturnProductReportExport(): JsonResponse
    {
        $data['product_purchase_return_report_url'] = \App\Services\ProtectedExportService::storeExcel(new ProductPurchaseReturnReportExport, 'product-purchase-return-report-excel');

        return $this->sendResponse($data, 'Product sale returns retrieved successfully');
    }

    public function getProductQuantity(Request $request): JsonResponse
    {
        $productId = $request->get('product_id');
        $product = ManageStock::whereProductId($productId)->with('warehouse', 'product')->get();
        $product->map(function ($stock) {
        $stock->product_unit_name = $stock->product->getProductUnitName();
        return $stock;
    });

        return $this->sendResponse($product, 'Product Quantity retrieved successfully');
    }

    /**
     * @param  null  $warehouseId
     */
    public function stockAlerts(Request $request, $warehouseId = null): JsonResponse
    {
        $perPage = getPageSize($request);
        $actor = Auth::user();
        $hasWarehouseFilter = $warehouseId !== null
            && $warehouseId !== ''
            && ! in_array(strtolower((string) $warehouseId), ['null', 'undefined', 'all'], true);

        if ($hasWarehouseFilter) {
            SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouseId);
        }

        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
        $manageStocks = $this->manageStockRepository->withWhereHas('warehouse', function ($wq) use ($allowedStoreIds) {
            if ($allowedStoreIds === []) {
                $wq->whereRaw('1 = 0');
            } elseif ($allowedStoreIds !== null) {
                $wq->whereIn('warehouses.store_id', $allowedStoreIds);
            }
        })->where('alert', true)->latest();
        if ($hasWarehouseFilter) {
            $manageStocks = $manageStocks->where('warehouse_id', (int) $warehouseId);
        }
        $countManageStocks = $manageStocks->count();
        $manageStocks = $manageStocks->paginate($perPage);

        $productResponse = [];

        $canViewCost = Product::canViewProductCost(Auth::user());

        foreach ($manageStocks as $stock) {
            $product = Product::where('id', $stock->product_id)->first();
            if (! $product) {
                continue;
            }
            if (! $canViewCost) {
                $product->makeHidden(['product_cost']);
            }
            $productUnitName = BaseUnit::whereId($product->product_unit)->value('name');
            $stock['product_unit_name'] = $productUnitName;
            $product->stock = $stock;
            $productResponse[] = $product;
        }

        return Response::json([
            [
                'success' => true,
                'data' => $productResponse,
                'manage_stocks' => $manageStocks,
                'message' => 'Stocks retrieved successfully',
                'total' => $countManageStocks,
            ],
        ]);
    }

    public function getTodaySalesOverallReport()
    {
        $data = [];
        $today = Carbon::today();
        $actor = Auth::user();

        $sumTodaySales = static function (string $column) use ($today, $actor) {
            $query = Sale::lifecycleActive()->where('date', $today);
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $actor);

            return $query->sum($column);
        };

        $salesDiscount = $sumTodaySales('discount');
        $salesTax = $sumTodaySales('tax_amount');
        $salesShippingAmount = $sumTodaySales('shipping');
        $totalGrandTotalAmount = $sumTodaySales('grand_total');

        $activeSaleScope = static fn ($query) => $query->lifecycleActive();
        $todayPaymentQuery = static function () use ($activeSaleScope, $actor, $today) {
            $query = SalesPayment::whereHas('sale', $activeSaleScope)
                ->whereDate('payment_date', $today);
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $actor, 'sale.warehouse');

            return $query;
        };
        $data['today_sales_cash_payment'] = $todayPaymentQuery()
            ->where('payment_type', SalesPayment::CASH)
            ->sum('amount');
        $data['today_sales_cheque_payment'] = $todayPaymentQuery()
            ->where('payment_type', SalesPayment::CHEQUE)
            ->sum('amount');
        $data['today_sales_bank_transfer_payment'] = $todayPaymentQuery()
            ->where('payment_type', SalesPayment::BANK_TRANSFER)
            ->sum('amount');
        $data['today_sales_other_payment'] = $todayPaymentQuery()
            ->where('payment_type', SalesPayment::OTHER)
            ->sum('amount');

        $data['today_sales_total_amount'] = $totalGrandTotalAmount;
        $todayReturnQuery = SaleReturn::lifecycleActive()->where('date', $today);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($todayReturnQuery, $actor);
        $data['today_sales_total_return_amount'] = $todayReturnQuery->sum('grand_total');
        $data['today_sales_payment_amount'] = $todayPaymentQuery()->sum('amount');

        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
        $applySaleStoreScope = static function (Builder $query) use ($allowedStoreIds): void {
            if ($allowedStoreIds === null) {
                return;
            }
            if ($allowedStoreIds === []) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereExists(function ($warehouseQuery) use ($allowedStoreIds) {
                $warehouseQuery->selectRaw('1')
                    ->from('warehouses')
                    ->whereColumn('warehouses.id', 'sales.warehouse_id')
                    ->whereIn('warehouses.store_id', $allowedStoreIds);
            });
        };

        $productsQuery = Product::leftJoin(
            'sale_items',
            'products.id',
            '=',
            'sale_items.product_id'
        )
            ->leftJoin('sales', 'sales.id', '=', 'sale_items.sale_id');
        $applySaleStoreScope($productsQuery);
        $productsData = $productsQuery
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state'), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            })
            ->whereDate('sale_items.created_at', $today)
            ->selectRaw('products.*, COALESCE(sum(sale_items.sub_total),0) grand_total')
            ->selectRaw('products.*, COALESCE(sum(sale_items.quantity),0) total_quantity')
            ->groupBy('products.id')
            ->get();

        $productsSold = [];
        $data['all_grand_total_amount'] = 0;

        foreach ($productsData as $key => $product) {
            $productsSold[] = $product->prepareProductReport();
            $data['all_grand_total_amount'] = $data['all_grand_total_amount'] + $product->grand_total;
        }
        $data['today_total_products_sold'] = $productsSold;

        $brandsQuery = Brand::leftJoin(
            'products',
            'brands.id',
            '=',
            'products.brand_id'
        )->leftJoin(
            'sale_items',
            'products.id',
            '=',
            'sale_items.product_id'
        )->leftJoin(
            'sales',
            'sales.id',
            '=',
            'sale_items.sale_id'
        );
        $applySaleStoreScope($brandsQuery);
        $data['today_brand_report'] = $brandsQuery
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state'), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            })
            ->whereDate('sale_items.created_at', $today)
            ->selectRaw('brands.*, COALESCE(sum(sale_items.sub_total),0) grand_total')
            ->selectRaw('brands.*, COALESCE(sum(sale_items.quantity),0) total_quantity')
            ->groupBy('brands.id')
            ->get();

        $data['all_tax_amount'] = $salesTax;
        $data['all_discount_amount'] = $salesDiscount;
        $data['all_shipping_amount'] = $salesShippingAmount;
        $data['all_grand_total_amount'] = $totalGrandTotalAmount;

        $cashInHand = 0;
        $register = POSRegister::where('user_id', Auth::id())
            ->whereNull('closed_at')
            ->first();
        if ($register) {
            $cashInHand = $register->cash_in_hand;
        }

        $data['cash_in_hand'] = $cashInHand;
        $data['total_cash_amount'] = $cashInHand + $data['today_sales_cash_payment'];

        return $this->sendResponse($data, 'Today sales register overall report retrieved successfully');
    }

    public function getSupplierReport(Request $request): JsonResponse
    {
        $perPage = getPageSize($request);
        $activePurchaseScope = static fn ($q) => $q->lifecycleActive();
        $suppliers = $this->supplierRepository
            ->withCount(['purchases' => $activePurchaseScope])
            ->withSum(['purchases' => $activePurchaseScope], 'grand_total')
            ->paginate($perPage);
        $ledgerService = app(\App\Services\SupplierLedger\SupplierLedgerService::class);

        foreach ($suppliers as $key => $supplier) {
            $summary = $ledgerService->computeSummary($supplier);
            $suppliers[$key]['total_grand_amount'] = round((float) ($supplier->purchases_sum_grand_total ?? 0), 2);
            $suppliers[$key]['opening_balance'] = $summary['opening_balance'];
            $suppliers[$key]['opening_balance_type'] = $summary['opening_balance_type'];
            $suppliers[$key]['total_paid_amount'] = $summary['cash_paid_total'];
            $suppliers[$key]['total_refunded_amount'] = $summary['cash_refunded_total'];
            $suppliers[$key]['advance_credit'] = $summary['credit_available'];
            $suppliers[$key]['total_due_amount'] = $summary['total_po_due'];
            $suppliers[$key]['statement_balance'] = $summary['statement_balance'];
        }

        return $this->sendResponse($suppliers, 'Suppliers  retrieved successfully');
    }

    public function getSupplierPurchasesReport($supplierId, Request $request): JsonResponse
    {
        Supplier::whereKey($supplierId)->firstOrFail();

        $perPage = getPageSize($request);

        $search = $request->filter['search'] ?? '';
        $supplier = Supplier::where('name', 'LIKE', "%$search%")->exists();
        $warehouse = Warehouse::where('name', 'LIKE', "%$search%")->exists();

        $purchases = QueryBuilder::for(Purchase::class)
            ->lifecycleActive()
            ->where('supplier_id', $supplierId)
            ->search($search)
            ->allowedSorts('reference_code', 'created_at')
            ->allowedFilters(['reference_code'])
            ->with('warehouse', 'supplier');

        if ($supplier || $warehouse) {
            $purchases->whereHas('supplier', function (Builder $q) use ($search, $supplier) {
                if ($supplier) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            })->whereHas('warehouse', function (Builder $q) use ($search, $warehouse) {
                if ($warehouse) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            });
        }

        $purchases = $purchases->paginate($perPage);

        return $this->sendResponse($purchases, 'Supplier purchases retrieved successfully');
    }

    public function getSupplierPurchasesReturnReport($supplierId, Request $request)
    {
        Supplier::whereKey($supplierId)->firstOrFail();

        $perPage = getPageSize($request);

        $search = $request->filter['search'] ?? '';
        $supplier = Supplier::where('name', 'LIKE', "%$search%")->exists();
        $warehouse = Warehouse::where('name', 'LIKE', "%$search%")->exists();
        $reference = PurchaseReturn::whereSupplierId($supplierId)->where(
            'reference_code',
            'LIKE',
            "%$search%"
        )->exists();

        $purchaseReturns = QueryBuilder::for(PurchaseReturn::class)
            ->lifecycleActive()
            ->where('supplier_id', $supplierId)
            ->with('warehouse', 'supplier');

        if ($supplier || $warehouse) {
            $purchaseReturns->whereHas('supplier', function (Builder $q) use ($search, $supplier) {
                if ($supplier) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            })->whereHas('warehouse', function (Builder $q) use ($search, $warehouse) {
                if ($warehouse) {
                    $q->where('name', 'LIKE', "%$search%");
                }
            });
        }

        if ($reference) {
            $purchaseReturns->where('reference_code', 'LIKE', "%$search%");
        }

        $purchaseReturns = $purchaseReturns->paginate($perPage);

        return $this->sendResponse($purchaseReturns, 'Supplier purchase returns retrieved successfully');
    }

    public function getSupplierInfo($supplierId)
    {
        $supplier = Supplier::whereKey($supplierId)->firstOrFail();

        $data = [];
        $purchases = Purchase::whereSupplierId($supplierId)->lifecycleActive();
        $purchaseReturns = PurchaseReturn::whereSupplierId($supplierId)->lifecycleActive();
        $summary = app(\App\Services\SupplierLedger\SupplierLedgerService::class)->computeSummary($supplier);

        $data['purchases_count'] = $purchases->count();
        $data['purchases_total_amount'] = $purchases->sum('grand_total');
        $data['purchases_returns_count'] = $purchaseReturns->count();
        $data['purchases_returns_total_amount'] = $purchaseReturns->sum('grand_total');
        $data['opening_balance'] = $summary['opening_balance'];
        $data['opening_balance_type'] = $summary['opening_balance_type'];
        $data['total_paid_amount'] = $summary['cash_paid_total'];
        $data['total_refunded_amount'] = $summary['cash_refunded_total'];
        $data['advance_credit'] = $summary['credit_available'];
        $data['total_due_amount'] = $summary['total_po_due'];
        $data['deposit_held_on_open_orders'] = $summary['deposit_held_on_open_orders'];
        $data['statement_balance'] = $summary['statement_balance'];

        return $this->sendResponse($data, 'Supplier info retrieved successfully');
    }

    public function getBestCustomersReport(Request $request): JsonResponse
    {
        $month = Carbon::now()->month;
        $actor = Auth::user();
        $topCustomersQuery = Customer::withoutGlobalScope('tenant')
            ->where('customers.tenant_id', $actor->tenant_id)
            ->leftJoin('sales', 'customers.id', '=', 'sales.customer_id');
        SalesReportQueryService::applySaleStoreScopeToJoinedSales($topCustomersQuery, $actor);

        $topCustomers = $topCustomersQuery
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state'), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            })
            ->whereMonth('sales.date', $month)
            ->select('customers.*', DB::raw('sum(sales.grand_total) as grand_total'))
            ->groupBy('customers.id')
            ->orderBy('grand_total', 'desc')
            ->latest()
            ->take(5)
            ->withCount([
                'sales' => static function ($q) use ($actor): void {
                    $q->lifecycleActive();
                    $eloquentQuery = $q instanceof \Illuminate\Database\Eloquent\Relations\Relation
                        ? $q->getQuery()
                        : $q;
                    SalesReportQueryService::scopeWarehouseQueryByStoreAccess($eloquentQuery, $actor);
                },
            ])
            ->get();

        $totalRecords = $topCustomers->count();

        return Response::json([
            'success' => true,
            'total_records' => $totalRecords,
            'top_customers' => $topCustomers,
            'message' => 'Best Customers report Retrieved Successfully',
        ]);
    }

    public function getProfitLossReport(Request $request)
    {
        $actor = Auth::user();
        if (! $actor || (
            ! $actor->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN])
            && ! $actor->can('manage_reports')
            && ! $actor->can('view_profit_loss_reports')
        )) {
            return $this->sendError('You are not authorized to view profit & loss reports.', 403);
        }

        $startDate = (string) ($request->get('start_date') ?: Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) ($request->get('end_date') ?: Carbon::now()->toDateString());

        try {
            $parsedStart = Carbon::createFromFormat('Y-m-d', $startDate);
            $parsedEnd = Carbon::createFromFormat('Y-m-d', $endDate);
            if (! $parsedStart || ! $parsedEnd || $parsedStart->format('Y-m-d') !== $startDate || $parsedEnd->format('Y-m-d') !== $endDate) {
                return $this->sendError('Invalid date format. Expected YYYY-MM-DD.', 422);
            }
            if ($parsedStart->gt($parsedEnd)) {
                return $this->sendError('The start_date cannot be after end_date.', 422);
            }
        } catch (\Throwable $e) {
            return $this->sendError('Invalid date range.', 422);
        }

        $rawWarehouse = $request->get('warehouse_id');
        $warehouseId = null;
        if ($rawWarehouse !== null && $rawWarehouse !== '' && $rawWarehouse !== 'null' && $rawWarehouse !== 'all') {
            if (! is_numeric($rawWarehouse) || (int) $rawWarehouse <= 0) {
                return $this->sendError('Invalid warehouse filter.', 422);
            }
            $warehouseId = (int) $rawWarehouse;
            if (! Warehouse::whereKey($warehouseId)->exists()) {
                return $this->sendError('You are not authorized to access data for this warehouse.', 403);
            }
            SalesReportQueryService::assertWarehouseStoreAccess($actor, $warehouseId);
        }
        if ($warehouseId === null && SalesReportQueryService::resolveAccessibleStoreIds($actor) !== null) {
            return $this->sendError('A warehouse filter is required for store-restricted users.', 422);
        }

        $data = app(\App\Services\ProfitCalculationService::class)->getProfitLossSummary(
            $startDate,
            $endDate,
            $warehouseId
        );

        return $this->sendResponse($data, 'Profit loss report info retrieved successfully');
    }

    public function getCustomerReport(Request $request)
    {
        $perPage = getPageSize($request);
        $actor = Auth::user();
        $storeScopedSales = static function ($query) use ($actor): void {
            $eloquentQuery = $query instanceof \Illuminate\Database\Eloquent\Relations\Relation
                ? $query->getQuery()
                : $query;
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($eloquentQuery, $actor);
        };
        $customers = $this->customerRepository
            ->withCount(['sales' => $storeScopedSales])
            ->with(['sales' => $storeScopedSales, 'sales.payments'])
            ->paginate($perPage);

        foreach ($customers as $key => $customer) {
            $activeSales = $customer->sales->filter(static fn (Sale $sale): bool => $sale->isLifecyclePosted());
            $totalPaidAmount = 0;
            $grandTotalAmount = $activeSales->sum('grand_total');
            $customers[$key]['sales_count'] = $activeSales->count();
            $customers[$key]['total_grand_amount'] = $grandTotalAmount;
            foreach ($activeSales as $sale) {
                $totalPaidAmount = $totalPaidAmount + $sale->payments->sum('amount');
            }
            $totalDueAmount = $grandTotalAmount - $totalPaidAmount;
            $customers[$key]['total_paid_amount'] = $totalPaidAmount;
            $customers[$key]['total_due_amount'] = $totalDueAmount;
        }

        return $this->sendResponse($customers, 'Customers all report retrieved successfully');
    }

    public function getCustomerPaymentsReport($id, Request $request): JsonResponse
    {
        $perPage = getPageSize($request);

        $saleQuery = Sale::lifecycleActive()->whereCustomerId($id);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleQuery, Auth::user());
        $saleIds = $saleQuery->pluck('id')->all();

        $payments = QueryBuilder::for(SalesPayment::class)
            ->whereIn('sale_id', $saleIds)
            ->with('sale')
            ->paginate($perPage);

        return $this->sendResponse($payments, 'Customers payments report retrieved successfully');
    }

    public function getCustomerInfo(Customer $customer)
    {
        $salesData = [];
        $activeSalesQuery = $customer->sales()->lifecycleActive()->with('payments');
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($activeSalesQuery->getQuery(), Auth::user());
        $activeSales = $activeSalesQuery->get();

        $salesData['totalSale'] = $activeSales->count();

        $salesData['totalAmount'] = $activeSales->sum('grand_total');

        $salesData['totalPaid'] = 0;

        foreach ($activeSales as $sale) {
            $salesData['totalPaid'] = $salesData['totalPaid'] + $sale->payments->sum('amount');
        }

        $salesData['totalSalesDue'] = $salesData['totalAmount'] - $salesData['totalPaid'];

        return $this->sendResponse($salesData, 'Customer info retrieved successfully');
    }

    public function getPaymentReport(Request $request): JsonResponse
    {
        $result = PaymentReportQueryService::paginateAndSummarize($request);

        return $this->sendResponse($result, 'Payment report retrieved successfully');
    }

    public function getPaymentReportExcel(Request $request): JsonResponse
    {
        $data['payment_excel_url'] = \App\Services\ProtectedExportService::storeExcel(new PaymentReportExport, 'payment-report-excel');

        return $this->sendResponse($data, 'Payment report excel retrieved successfully');
    }
}
