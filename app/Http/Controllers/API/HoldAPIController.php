<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateHoldRequest;
use App\Http\Requests\UpdateHoldRequest;
use App\Http\Resources\HoldCollection;
use App\Http\Resources\HoldResource;
use App\Models\Hold;
use App\Repositories\HoldRepository;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class HoldAPIController extends AppBaseController
{
    /** @var holdRepository */
    private $holdRepository;

    public function __construct(HoldRepository $holdRepository)
    {
        $this->holdRepository = $holdRepository;
    }

    public function index(): HoldCollection
    {
        $holds = $this->holdRepository->whereHas('warehouse', function ($query) {
            return $query;
        })->get();

        HoldResource::usingWithCollection();

        return new HoldCollection($holds);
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

    private const MUTABLE_HOLD_INPUT_FIELDS = [
        'reference_code',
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
        'note',
        'notes',
        'status',
        'payment_status',
        'hold_items',
    ];

    public function store(CreateHoldRequest $request): HoldResource
    {
        $input = $request->only(self::MUTABLE_HOLD_INPUT_FIELDS);
        $hold = $this->holdRepository->storeHold($input);

        return new HoldResource($hold);
    }

    public function show($id): HoldResource
    {
        $sale = Hold::whereHas('warehouse')->findOrFail($id);

        return new HoldResource($sale);
    }

    public function edit($id): HoldResource
    {
        $hold = Hold::whereHas('warehouse')->findOrFail($id);
        $hold = $hold->load('holdItems.product.stocks', 'warehouse');

        return new HoldResource($hold);
    }

    public function update(UpdateHoldRequest $request, $id): HoldResource
    {
        $hold = Hold::whereHas('warehouse')->findOrFail($id);
        $reference = $hold->reference_code;
        $input = $request->only(self::MUTABLE_HOLD_INPUT_FIELDS);

        if ($reference == $request->reference_code) {
            $hold = $this->holdRepository->updateHold($input, $id);

            return new HoldResource($hold);
        }

        $hold = $this->holdRepository->storeHold($input);

        return new HoldResource($hold);
    }

    public function destroy($id): JsonResponse
    {
        $hold = Hold::whereHas('warehouse')->findOrFail($id);

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'hold',
                $hold->id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
