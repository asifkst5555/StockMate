<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseCollection;
use App\Http\Resources\WarehouseResource;
use App\Models\ManageStock;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Warehouse;
use App\Repositories\WarehouseRepository;
use App\Services\Reporting\SalesReportQueryService;
use App\Services\Reporting\WarehouseInventoryValuationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Prettus\Validator\Exceptions\ValidatorException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Class WarehouseAPIController
 */
class WarehouseAPIController extends AppBaseController
{
    /**
     * @var WarehouseRepository
     */
    private $warehouseRepository;

    public function __construct(WarehouseRepository $warehouseRepository)
    {
        $this->warehouseRepository = $warehouseRepository;
    }

    public function index(Request $request): WarehouseCollection
    {
        $perPage = getPageSize($request);
        $query = Warehouse::query()->with('store:id,name,display_name');

        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($request->user());
        if ($allowedStoreIds === []) {
            $query->whereRaw('1 = 0');
        } elseif ($allowedStoreIds !== null) {
            $query->whereIn('store_id', $allowedStoreIds);
        }

        if ($request->filled('store_id')) {
            $query->where('store_id', (int) $request->input('store_id'));
        }
        if ($request->filled('warehouse_type')) {
            $query->where('warehouse_type', trim((string) $request->input('warehouse_type')));
        }
        if ($request->filled('lifecycle_filter')) {
            $lf = strtolower(trim((string) $request->input('lifecycle_filter')));
            if ($lf === 'active') {
                $query->where(function ($q) {
                    $q->where('status', 1)->orWhereNull('status');
                });
            } elseif ($lf === 'archived') {
                $query->where('status', 0);
            }
        }
        if ($request->has('status') && $request->input('status') !== '' && $request->input('status') !== null) {
            $statusVal = filter_var($request->input('status'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($statusVal !== null) {
                $query->where('status', $statusVal ? 1 : 0);
            }
        }
        if ($request->has('pos_enabled') && $request->input('pos_enabled') !== '' && $request->input('pos_enabled') !== null) {
            $posVal = filter_var($request->input('pos_enabled'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($posVal !== null) {
                $query->where('pos_enabled', $posVal ? 1 : 0);
            }
        }

        $search = trim((string) ($request->input('filter.search') ?? $request->input('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('code', 'like', '%' . $search . '%')
                    ->orWhere('city', 'like', '%' . $search . '%')
                    ->orWhereHas('store', function ($sq) use ($search) {
                        $sq->where('name', 'like', '%' . $search . '%')
                            ->orWhere('display_name', 'like', '%' . $search . '%');
                    });
            });
        }

        $warehouses = $query->paginate($perPage);
        WarehouseResource::usingWithCollection();

        return new WarehouseCollection($warehouses);
    }

    /**
     * @throws ValidatorException
     */
    public function store(CreateWarehouseRequest $request): WarehouseResource
    {
        $user = auth()->user();
        if ($user) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                $user,
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_WAREHOUSES
            );
        }

        $tenantId = $user?->tenant_id;
        if (empty($tenantId)) {
            abort(403, 'Tenant context is required to create a warehouse.');
        }

        $input = $request->only([
            'name',
            'code',
            'phone',
            'country',
            'city',
            'address',
            'warehouse_type',
            'email',
            'zip_code',
        ]);
        foreach (['code', 'phone', 'country', 'city', 'address', 'email', 'zip_code'] as $nullableKey) {
            if (array_key_exists($nullableKey, $input) && $input[$nullableKey] === '') {
                $input[$nullableKey] = null;
            }
        }
        if (empty($input['warehouse_type'])) {
            $input['warehouse_type'] = 'branch';
        }
        if ($request->has('status')) {
            $input['status'] = filter_var($request->input('status'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($request->filled('store_id')) {
            $targetStoreId = (int) $request->input('store_id');
            $ownsStore = \App\Models\Store::whereKey($targetStoreId)
                ->where('tenant_id', $tenantId)
                ->exists();
            if (
                ! $ownsStore
                || ! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore($user, $targetStoreId)
            ) {
                abort(403, 'Selected store does not belong to the active tenant.');
            }
            $input['store_id'] = $targetStoreId;
        } else {
            $resolvedStoreId = \App\Services\DynamicForm\DynamicFormValidationService::resolveStoreId();
            if (
                ! $resolvedStoreId
                || ! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore($user, $resolvedStoreId)
                || ! \App\Models\Store::whereKey($resolvedStoreId)->where('tenant_id', $tenantId)->exists()
            ) {
                abort(403, 'An accessible store context is required to create a warehouse.');
            }
            $input['store_id'] = $resolvedStoreId;
        }

        $warehouse = new Warehouse($input);
        $warehouse->tenant_id = $tenantId;
        if ($request->has('pos_enabled')) {
            $warehouse->pos_enabled = filter_var($request->input('pos_enabled'), FILTER_VALIDATE_BOOLEAN);
        }
        $warehouse->save();
        $warehouse->load('store:id,name,display_name');

        return new WarehouseResource($warehouse);
    }

    public function warehouseDetails($id)
    {
        Warehouse::whereKey($id)->firstOrFail();
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $id);
        $warehouses = ManageStock::where('warehouse_id', $id)->with('product')->get();

        $products = [];

        foreach ($warehouses as $warehouse) {
            $products[] = $warehouse->prepareWarehouseAttributes();
        }

        return $this->sendResponse($products, 'Products Retrived Successfully');
    }

    public function show($id): WarehouseResource
    {
        $warehouse = Warehouse::with('store:id,name,display_name')->whereKey($id)->firstOrFail();
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $warehouse->id);

        return new WarehouseResource($warehouse);
    }

    public function toggleStatus($id): WarehouseResource
    {
        $warehouse = Warehouse::with('store:id,name,display_name')->whereKey($id)->firstOrFail();
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $warehouse->id);
        $warehouse->status = ! (bool) ($warehouse->status ?? true);
        $warehouse->save();

        return new WarehouseResource($warehouse->fresh('store:id,name,display_name'));
    }

    public function warehouseOverview(Request $request, $id): JsonResponse
    {
        $warehouse = Warehouse::with('store:id,name,display_name')->whereKey($id)->firstOrFail();
        $user = auth()->user();
        SalesReportQueryService::assertWarehouseStoreAccess($user, (int) $warehouse->id);
        $canViewCost = $user && \App\Models\Product::canViewProductCost($user);

        $stockRows = ManageStock::where('warehouse_id', $warehouse->id)
            ->with(['product:id,name,code,product_cost,stock_alert,product_unit,main_product_id'])
            ->orderByDesc('quantity')
            ->get();

        $totalProducts = $stockRows->count();
        $totalQuantity = (float) $stockRows->sum('quantity');
        $lowStockCount = $stockRows->filter(function ($row) {
            $alertThreshold = (float) ($row->product?->stock_alert ?? 0);

            return (bool) $row->alert || ($alertThreshold > 0 && (float) $row->quantity <= $alertThreshold);
        })->count();

        $stockValuation = $canViewCost
            ? round((float) $stockRows->sum(fn ($row) => (float) $row->quantity * (float) ($row->product?->product_cost ?? 0)), 2)
            : null;

        $inventory = $stockRows->take(100)->map(function ($row) use ($canViewCost) {
            $unitCost = (float) ($row->product?->product_cost ?? 0);
            $qty = (float) $row->quantity;

            return [
                'product_id' => $row->product_id,
                'product_name' => $row->product?->name ?? 'Product #' . $row->product_id,
                'sku' => $row->product?->code ?? '',
                'quantity' => $qty,
                'stock_alert' => (float) ($row->product?->stock_alert ?? 0),
                'is_low_stock' => (bool) $row->alert,
                'stock_value' => $canViewCost ? round($qty * $unitCost, 2) : null,
            ];
        })->values();

        $movements = \App\Models\StockMovement::where('warehouse_id', $warehouse->id)
            ->with('product:id,name,code')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'product_name' => $m->product?->name ?? 'Product #' . $m->product_id,
                'sku' => $m->product?->code ?? '',
                'type' => $m->type,
                'quantity_change' => (float) $m->quantity_change,
                'quantity_after' => (float) $m->quantity_after,
                'reference' => trim((string) (($m->reference_type ? class_basename($m->reference_type) . ' #' : '') . ($m->reference_id ?? ''))),
                'date' => optional($m->created_at)->toDateTimeString(),
            ]);

        $adjustments = \App\Models\Adjustment::where('warehouse_id', $warehouse->id)
            ->latest('id')
            ->limit(15)
            ->get(['id', 'reference_code', 'date', 'total_products', 'created_at']);

        $transfers = \App\Models\Transfer::where(function ($q) use ($warehouse) {
            $q->where('from_warehouse_id', $warehouse->id)
                ->orWhere('to_warehouse_id', $warehouse->id);
        })
            ->with(['fromWarehouse:id,name', 'toWarehouse:id,name'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'reference_code' => $t->reference_code,
                'date' => $t->date?->format('Y-m-d') ?? (string) $t->date,
                'from_warehouse' => $t->fromWarehouse?->name ?? '',
                'to_warehouse' => $t->toWarehouse?->name ?? '',
                'status' => $t->status,
                'grand_total' => (float) $t->grand_total,
            ]);

        $purchases = Purchase::where('warehouse_id', $warehouse->id)
            ->with('supplier:id,name')
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'reference_code' => $p->reference_code,
                'date' => (string) $p->date,
                'supplier_name' => $p->supplier?->name ?? '',
                'grand_total' => (float) $p->grand_total,
                'status' => $p->status,
            ]);

        return $this->sendResponse([
            'warehouse' => (new WarehouseResource($warehouse))->toArray($request),
            'summary' => [
                'total_products' => $totalProducts,
                'total_stock_quantity' => round($totalQuantity, 2),
                'low_stock_products' => $lowStockCount,
                'stock_valuation' => $stockValuation,
                'valuation_authorized' => $canViewCost,
            ],
            'inventory' => $inventory,
            'recent_movements' => $movements,
            'adjustments' => $adjustments,
            'transfers' => $transfers,
            'purchases' => $purchases,
        ], 'Warehouse overview retrieved successfully.');
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateWarehouseRequest $request, $id): WarehouseResource
    {
        $warehouse = Warehouse::whereKey($id)->firstOrFail();
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $warehouse->id);
        $input = $request->only([
            'name',
            'code',
            'phone',
            'country',
            'city',
            'address',
            'warehouse_type',
            'email',
            'zip_code',
        ]);
        foreach (['code', 'phone', 'country', 'city', 'address', 'warehouse_type', 'email', 'zip_code'] as $nullableKey) {
            if (array_key_exists($nullableKey, $input) && $input[$nullableKey] === '') {
                $input[$nullableKey] = null;
            }
        }

        $storeId = \App\Services\DynamicForm\DynamicFormValidationService::resolveStoreId(
            $request->filled('store_id')
                ? (int) $request->input('store_id')
                : ($warehouse->store_id ? (int) $warehouse->store_id : null)
        );

        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $input = $configService->preserveHiddenFields('warehouse', $input, $warehouse, $storeId);
        if (array_key_exists('warehouse_type', $input) && empty($input['warehouse_type'])) {
            $input['warehouse_type'] = $warehouse->warehouse_type ?: 'branch';
        }

        if ($request->filled('store_id')) {
            $targetStoreId = (int) $request->input('store_id');
            $ownsStore = \App\Models\Store::whereKey($targetStoreId)
                ->where('tenant_id', $warehouse->tenant_id)
                ->exists();
            if (
                ! $ownsStore
                || ! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore(auth()->user(), $targetStoreId)
            ) {
                abort(403, 'Selected store does not belong to the warehouse tenant.');
            }
            $input['store_id'] = $targetStoreId;
        }

        $warehouse->fill($input);

        if ($request->has('pos_enabled')) {
            $warehouse->pos_enabled = filter_var($request->input('pos_enabled'), FILTER_VALIDATE_BOOLEAN);
        }
        if ($request->has('status')) {
            $warehouse->status = filter_var($request->input('status'), FILTER_VALIDATE_BOOLEAN);
        }
        $warehouse->save();
        $warehouse->load('store:id,name,display_name');

        return new WarehouseResource($warehouse);
    }

    public function destroy($id): JsonResponse
    {
        $warehouse = \App\Models\Warehouse::whereKey($id)->firstOrFail();
        SalesReportQueryService::assertWarehouseStoreAccess(auth()->user(), (int) $warehouse->id);

        if (getSettingValue('default_warehouse') == $warehouse->id) {
            return $this->SendError(__('messages.error.default_warehouse_cant_delete'));
        }

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'warehouse',
                $warehouse->id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function warehouseReport(Request $request)
    {
        $report = [];
        $user = $request->user();
        $rawWarehouseId = $request->get('warehouse_id');
        if ($rawWarehouseId && ! in_array(strtolower((string) $rawWarehouseId), ['null', 'undefined', 'all'], true)) {
            $warehouseId = (int) $rawWarehouseId;
            SalesReportQueryService::assertWarehouseStoreAccess($user, $warehouseId);
            $report['sale_count'] = Sale::lifecycleActive()->whereWarehouseId($warehouseId)->count();
            $report['purchase_count'] = Purchase::lifecycleActive()->whereWarehouseId($warehouseId)->count();
            $report['sale_return_count'] = SaleReturn::lifecycleActive()->whereWarehouseId($warehouseId)->count();
            $report['purchase_return_count'] = PurchaseReturn::lifecycleActive()->whereWarehouseId($warehouseId)->count();
        } else {
            $saleQ = Sale::lifecycleActive();
            $purchaseQ = Purchase::lifecycleActive()->WhereHas('warehouse');
            $saleReturnQ = SaleReturn::lifecycleActive()->WhereHas('warehouse');
            $purchaseReturnQ = PurchaseReturn::lifecycleActive()->WhereHas('warehouse');

            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleQ, $user, 'warehouse');
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($purchaseQ, $user, 'warehouse');
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleReturnQ, $user, 'warehouse');
            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($purchaseReturnQ, $user, 'warehouse');

            $report['sale_count'] = $saleQ->count();
            $report['purchase_count'] = $purchaseQ->count();
            $report['sale_return_count'] = $saleReturnQ->count();
            $report['purchase_return_count'] = $purchaseReturnQ->count();
        }

        return $this->sendResponse($report, '');
    }

    public function inventoryValuation(Request $request, WarehouseInventoryValuationService $valuationService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->sendError('Unauthorized.', 401);
        }

        $rawWarehouseId = $request->get('warehouse_id');
        $warehouseId = ($rawWarehouseId !== null && $rawWarehouseId !== '' && $rawWarehouseId !== 'null' && $rawWarehouseId !== 'all')
            ? (int) $rawWarehouseId
            : null;

        try {
            $data = $valuationService->getValuation($user, $warehouseId);
        } catch (AccessDeniedHttpException $exception) {
            return $this->sendError($exception->getMessage(), 403);
        }

        return $this->sendResponse($data, 'Warehouse inventory valuation retrieved successfully.');
    }
}
