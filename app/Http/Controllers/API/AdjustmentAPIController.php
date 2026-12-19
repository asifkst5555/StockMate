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
        if ($warehouseId !== null && $warehouseId !== '' && $warehouseId !== 'null' && (int) $warehouseId > 0) {
            $whId = (int) $warehouseId;
            $this->adjustmentRepository->scopeQuery(function ($query) use ($whId) {
                return $query->where('warehouse_id', $whId);
            });
        }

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

        $input = $request->all();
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

        $input = $request->all();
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

        try {
            DB::beginTransaction();

            $adjustment = Adjustment::with('adjustmentItems')
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);

            $pairs = [];
            foreach ($adjustment->adjustmentItems as $item) {
                $pairs[] = ['warehouse_id' => $adjustment->warehouse_id, 'product_id' => $item->product_id];
            }
            $stockService->lockStockRows($pairs);

            $costingService = app(\App\Services\InventoryCostingService::class);
            $note = 'Adjustment deletion reversal (' . ($adjustment->reference_code ?? ('#' . $adjustment->id)) . ')';

            foreach ($adjustment->adjustmentItems as $adjustmentItem) {
                $whId = (int) $adjustment->warehouse_id;
                $pid = (int) $adjustmentItem->product_id;
                $qty = (float) $adjustmentItem->quantity;

                if ((int) $adjustmentItem->method_type === AdjustmentItem::METHOD_ADDITION) {
                    $rev = $costingService->reduceOrReverseAdjustmentAdditionLayer(
                        (int) $adjustment->id,
                        (int) $adjustmentItem->id,
                        $whId,
                        $pid,
                        $qty
                    );

                    $stockService->reverse(
                        $whId,
                        $pid,
                        -$qty,
                        'adjustment_delete_reversal',
                        Adjustment::class,
                        (int) $adjustment->id,
                        $rev['unit_cost'],
                        $note,
                        'Cannot delete adjustment: insufficient stock available to reverse addition.'
                    );
                } else {
                    $fallbackCost = \App\Models\Product::withoutGlobalScope('tenant')
                        ->whereKey($pid)
                        ->value('product_cost');

                    $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
                        'adjustment_out_batch',
                        'adjustment_delete_reversal',
                        $whId,
                        $pid,
                        (int) $adjustment->id,
                        (int) $adjustmentItem->id,
                        $qty,
                        $fallbackCost !== null ? (float) $fallbackCost : null,
                        $adjustment->tenant_id
                    );

                    $stockService->reverse(
                        $whId,
                        $pid,
                        $qty,
                        'adjustment_delete_reversal',
                        Adjustment::class,
                        (int) $adjustment->id,
                        $restored['unit_cost'],
                        $note
                    );
                }
            }

            $costingService->clearBatchSnapshots('adjustment_out_batch', (int) $adjustment->id);

            $this->adjustmentRepository->delete($adjustment->id);
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($adjustment->tenant_id ? (string) $adjustment->tenant_id : null);

            DB::commit();

            return $this->sendSuccess('Adjustment delete successfully');
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
