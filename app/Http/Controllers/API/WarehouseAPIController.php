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
use App\Repositories\WarehouseRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Prettus\Validator\Exceptions\ValidatorException;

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
        $query = $this->warehouseRepository->newQuery();
        if ($request->has('pos_enabled') && filter_var($request->input('pos_enabled'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true) {
            $query->where('pos_enabled', true);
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
        $input = $request->all();
        $warehouse = $this->warehouseRepository->create($input);

        return new WarehouseResource($warehouse);
    }

    public function warehouseDetails($id)
    {
        $warehouses = ManageStock::where('warehouse_id', $id)->with('product')->get();

        $products = [];

        foreach ($warehouses as $warehouse) {
            $products[] = $warehouse->prepareWarehouseAttributes();
        }

        return $this->sendResponse($products, 'Products Retrived Successfully');
    }

    public function show($id): WarehouseResource
    {
        $warehouse = $this->warehouseRepository->find($id);

        return new WarehouseResource($warehouse);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateWarehouseRequest $request, $id): WarehouseResource
    {
        $input = $request->except(['pos_enabled']);
        $warehouse = $this->warehouseRepository->update($input, $id);

        if ($request->has('pos_enabled')) {
            $warehouse->pos_enabled = filter_var($request->input('pos_enabled'), FILTER_VALIDATE_BOOLEAN);
            $warehouse->save();
        }

        return new WarehouseResource($warehouse);
    }

    public function destroy($id): JsonResponse
    {
        $warehouse = \App\Models\Warehouse::whereKey($id)->firstOrFail();

        if (getSettingValue('default_warehouse') == $warehouse->id) {
            return $this->SendError(__('messages.error.default_warehouse_cant_delete'));
        }

        $useWarehouse = $this->warehouseRepository->warehouseCanDelete($warehouse->id);
        if ($useWarehouse) {
            return $this->sendError(__('messages.error.warehouse_cant_delete'));
        }
        $this->warehouseRepository->delete($warehouse->id);

        return $this->sendSuccess('Warehouse deleted successfully');
    }

    public function warehouseReport(Request $request)
    {
        $report = [];
        if ($request->get('warehouse_id') && ! empty($request->get('warehouse_id')) && $request->get('warehouse_id') != 'null') {
            $report['sale_count'] = Sale::whereWarehouseId($request->get('warehouse_id'))->count();
            $report['purchase_count'] = Purchase::whereWarehouseId($request->get('warehouse_id'))->count();
            $report['sale_return_count'] = SaleReturn::whereWarehouseId($request->get('warehouse_id'))->count();
            $report['purchase_return_count'] = PurchaseReturn::whereWarehouseId($request->get('warehouse_id'))->count();
        } else {
            $report['sale_count'] = Sale::count();
            $report['purchase_count'] = Purchase::WhereHas('warehouse')->count();
            $report['sale_return_count'] = SaleReturn::WhereHas('warehouse')->count();
            $report['purchase_return_count'] = PurchaseReturn::WhereHas('warehouse')->count();
        }

        return $this->sendResponse($report, '');
    }
}
