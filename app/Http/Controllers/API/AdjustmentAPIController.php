<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CraeteAdjustmentRequest;
use App\Http\Requests\UpdateAdjustmentRequest;
use App\Http\Resources\AdjustmentCollection;
use App\Http\Resources\AdjustmentResource;
use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\ManageStock;
use App\Repositories\AdjustmentRepository;
use App\Services\StockMovementService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class AdjustmentAPIController extends AppBaseController
{
    /** @var AdjustmentRepository */
    private $adjustmentRepository;

    public function __construct(AdjustmentRepository $adjustmentRepository)
    {
        $this->adjustmentRepository = $adjustmentRepository;
    }

    public function index(Request $request): AdjustmentCollection
    {
        $this->authorizeModuleAction('adjustments', 'view');

        $perPage = getPageSize($request);
        $warehouseId = $request->get('warehouse_id');

        $this->adjustmentRepository->resetScope();
        $this->adjustmentRepository->scopeQuery(function ($query) use ($warehouseId, $request) {
            if ($warehouseId !== null && $warehouseId !== '' && $warehouseId !== 'null' && (int) $warehouseId > 0) {
                $query->where('warehouse_id', (int) $warehouseId);
            }
            $this->applyTransactionLifecycleFilter($query, $request, 'adjustments');

            return $query;
        });

        try {
            $adjustments = $this->adjustmentRepository->paginate($perPage);
        } finally {
            $this->adjustmentRepository->resetScope();
        }

        AdjustmentResource::usingWithCollection();

        return new AdjustmentCollection($adjustments);
    }

    public function store(CraeteAdjustmentRequest $request): AdjustmentResource
    {
        $this->authorizeModuleAction('adjustments', 'create');

        $input = $request->only(['warehouse_id', 'date', 'adjustment_items']);
        $adjustment = $this->adjustmentRepository->storeAdjustment($input);

        return new AdjustmentResource($adjustment);
    }

    public function show(Adjustment $adjustment): AdjustmentResource
    {
        $this->authorizeModuleAction('adjustments', 'view');

        $adjustment = $adjustment->load('adjustmentItems.product');

        return new AdjustmentResource($adjustment);
    }

    public function edit(Adjustment $adjustment): AdjustmentResource
    {
        $this->authorizeModuleAction('adjustments', 'edit');

        $adjustment = $adjustment->load('adjustmentItems.product.stocks', 'warehouse');

        return new AdjustmentResource($adjustment);
    }

    public function update(UpdateAdjustmentRequest $request, $id): AdjustmentResource
    {
        $this->authorizeModuleAction('adjustments', 'edit');

        $input = $request->only(['warehouse_id', 'date', 'adjustment_items']);
        $adjustment = $this->adjustmentRepository->updateAdjustment($input, $id);

        return new AdjustmentResource($adjustment);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(int $id)
    {
        $this->authorizeModuleAction('adjustments', 'delete');

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'adjustment',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
