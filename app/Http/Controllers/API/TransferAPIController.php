<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateTransferRequest;
use App\Http\Requests\UpdateTransferRequest;
use App\Http\Resources\TransferCollection;
use App\Http\Resources\TransferResource;
use App\Models\ManageStock;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Repositories\TransferRepository;
use App\Services\StockMovementService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class TransferAPIController extends AppBaseController
{
    /** @var transferRepository */
    private $transferRepository;

    public function __construct(TransferRepository $transferRepository)
    {
        $this->transferRepository = $transferRepository;
    }

    public function index(Request $request): TransferCollection
    {
        $this->authorizeModuleAction('transfers', 'view');

        $perPage = getPageSize($request);
        $status = $request->get('status');
        $fromWarehouseId = $request->get('from_warehouse_id');
        $toWarehouseId = $request->get('to_warehouse_id');

        $this->transferRepository->resetScope();
        $this->transferRepository->scopeQuery(function ($query) use ($status, $fromWarehouseId, $toWarehouseId, $request) {
            if ($status !== null && $status !== '' && $status !== 'null' && (int) $status > 0) {
                $query = $query->where('status', (int) $status);
            }
            if ($fromWarehouseId !== null && $fromWarehouseId !== '' && $fromWarehouseId !== 'null' && (int) $fromWarehouseId > 0) {
                $query = $query->where('from_warehouse_id', (int) $fromWarehouseId);
            }
            if ($toWarehouseId !== null && $toWarehouseId !== '' && $toWarehouseId !== 'null' && (int) $toWarehouseId > 0) {
                $query = $query->where('to_warehouse_id', (int) $toWarehouseId);
            }
            $this->applyTransactionLifecycleFilter($query, $request, 'transfers');

            return $query;
        });

        try {
            $transfers = $this->transferRepository->paginate($perPage);
        } finally {
            $this->transferRepository->resetScope();
        }

        TransferResource::usingWithCollection();

        return new TransferCollection($transfers);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    private const MUTABLE_TRANSFER_INPUT_FIELDS = [
        'from_warehouse_id',
        'to_warehouse_id',
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'note',
        'status',
        'transfer_items',
    ];

    public function store(CreateTransferRequest $request): TransferResource
    {
        $this->authorizeModuleAction('transfers', 'create');

        $input = $request->only(self::MUTABLE_TRANSFER_INPUT_FIELDS);
        $transfer = $this->transferRepository->storeTransfer($input);

        return new TransferResource($transfer);
    }

    public function show(Transfer $transfer)
    {
        $this->authorizeModuleAction('transfers', 'view');

        $transfer = $transfer->load('transferItems.product');

        return new TransferResource($transfer);
    }

    public function edit(Transfer $transfer): TransferResource
    {
        $this->authorizeModuleAction('transfers', 'edit');

        $transfer = $transfer->load('transferItems.product.stocks', 'fromWarehouse', 'toWarehouse');

        return new TransferResource($transfer);
    }

    public function update(UpdateTransferRequest $request, $id): TransferResource
    {
        $this->authorizeModuleAction('transfers', 'edit');

        $input = $request->only(self::MUTABLE_TRANSFER_INPUT_FIELDS);
        $transfer = $this->transferRepository->updateTransfer($input, $id);

        return new TransferResource($transfer);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Transfer  $transfer
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $this->authorizeModuleAction('transfers', 'delete');

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'transfer',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
