<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateVariationRequest;
use App\Http\Requests\UpdateVariationRequest;
use App\Http\Resources\VariationCollection;
use App\Http\Resources\VariationResource;
use App\Models\variation;
use App\Repositories\VariationRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class VariationAPIController extends AppBaseController
{

    /** @var  VariationRepository */
    protected $variationRepository;

    public function __construct(VariationRepository $variationRepo)
    {
        $this->variationRepository = $variationRepo;
    }

    public function index(Request $request)
    {
        $perPage = getPageSize($request);
        $variations = $this->variationRepository;
        $this->applyMasterLifecycleFilter($variations, $request, 'variations', 'is_active');
        $variations = $variations->paginate($perPage);

        VariationResource::usingWithCollection();

        return new VariationCollection($variations);
    }

    public function show(Variation $variation)
    {
        return new VariationResource($variation);
    }

    public function store(CreateVariationRequest $request)
    {
        $input = Arr::only($request->validated(), [
            'name',
            'variation_types',
        ]);
        $variation = $this->variationRepository->store($input);

        return new VariationResource($variation);
    }

    public function update(UpdateVariationRequest $request, $id)
    {
        $input = Arr::only($request->validated(), [
            'name',
            'variation_types',
            'deleted_variation_types',
        ]);

        $variation = $this->variationRepository->update($input, $id);

        return new VariationResource($variation);
    }

    public function destroy($id)
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'variation',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
