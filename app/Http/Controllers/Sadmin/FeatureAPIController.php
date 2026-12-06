<?php

namespace App\Http\Controllers\Sadmin;

use Illuminate\Http\Request;
use App\Http\Controllers\AppBaseController;
use App\Http\Resources\FeatureCollection;
use App\Http\Resources\FeatureResource;
use App\Models\Feature;
use App\Repositories\FeatureRepository;
use Exception;
use Illuminate\Support\Facades\DB;

class FeatureAPIController extends AppBaseController
{
    /** @var FeatureRepository */
    private $featureRepository;

    public function __construct(FeatureRepository $featureRepository)
    {
        $this->featureRepository = $featureRepository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): FeatureCollection
    {
        $perPage = getPageSize($request);
        $whyChooseUs = $this->featureRepository->paginate($perPage);
        FeatureResource::usingWithCollection();

        return new FeatureCollection($whyChooseUs);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Feature $feature)
    {
        $validated = $request->validate([
            'title' => 'required',
            'description' => 'required',
            'points' => 'required',
            'image' => 'nullable|file|image|mimes:jpeg,png,jpg,webp,gif|mimetypes:image/jpeg,image/png,image/webp,image/gif|max:2048',
        ]);

        try {
            DB::beginTransaction();

            $feature->update([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'points' => $validated['points'],
            ]);

            if (isset($validated['image']) && !empty($validated['image'])) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $feature,
                    $validated['image'],
                    Feature::IMAGE,
                    config('app.media_disc'),
                    null,
                    true
                );
            }

            DB::commit();

            return $this->sendSuccess(__('messages.success.feature_updated'));
        } catch (Exception $exception) {
            DB::rollBack();
            return $this->sendError($exception->getMessage());
        }
    }
}
