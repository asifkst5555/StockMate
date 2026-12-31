<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateUnitRequest;
use App\Http\Requests\UpdateUnitRequest;
use App\Http\Resources\UnitCollection;
use App\Http\Resources\UnitResource;
use App\Repositories\UnitRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Prettus\Validator\Exceptions\ValidatorException;

/**
 * Class UnitAPIController
 */
class UnitAPIController extends AppBaseController
{
    /**
     * @var UnitRepository
     */
    private $unitRepository;

    public function __construct(UnitRepository $unitRepository)
    {
        $this->unitRepository = $unitRepository;
    }

    public function index(Request $request): UnitCollection
    {
        $perPage = getPageSize($request);
        $units = $this->unitRepository;
        $this->applyMasterLifecycleFilter($units, $request, 'units', 'is_active');

        if ($request->get('base_unit')) {
            $units->where('base_unit', $request->get('base_unit'));
        }

        $units = $units->paginate($perPage);

        UnitResource::usingWithCollection();

        return new UnitCollection($units);
    }

    /**
     * @throws ValidatorException
     */
    public function store(CreateUnitRequest $request): UnitResource
    {
        $input = Arr::only($request->validated(), ['name', 'short_name', 'base_unit']);
        $unit = $this->unitRepository->create($input);

        return new UnitResource($unit);
    }

    public function show($id): UnitResource
    {
        $unit = $this->unitRepository->find($id);

        return new UnitResource($unit);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateUnitRequest $request, $id): UnitResource
    {
        $input = Arr::only($request->validated(), ['name', 'short_name', 'base_unit']);
        $unit = $this->unitRepository->update($input, $id);

        return new UnitResource($unit);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'unit',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
