<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\StoreCouponCodeRequest;
use App\Http\Requests\UpdateCouponCodeRequest;
use App\Http\Resources\CouponCodeCollection;
use App\Http\Resources\CouponCodeResource;
use App\Models\CouponCode;
use App\Repositories\CouponCodeRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class CouponCodeAPIController extends AppBaseController
{
    private const MUTABLE_ATTRIBUTES = [
        'name',
        'code',
        'start_date',
        'end_date',
        'how_many_time_can_use',
        'discount_type',
        'discount',
    ];

    /** @var CouponCodeRepository */
    private $couponCodeRepository;

    public function __construct(CouponCodeRepository $couponCodeRepository)
    {
        $this->couponCodeRepository = $couponCodeRepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $perPage = getPageSize($request);
        $couponCodes = $this->couponCodeRepository;
        $this->applyMasterLifecycleFilter($couponCodes, $request, 'coupon_codes', 'is_active');

        $couponCodes = $couponCodes->paginate($perPage);
        CouponCodeResource::usingWithCollection();

        return new CouponCodeCollection($couponCodes);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(StoreCouponCodeRequest $request)
    {
        $validated = $request->validated();
        $input = Arr::only($validated, self::MUTABLE_ATTRIBUTES);
        $couponCode = $this->couponCodeRepository->create($input);
        $couponCode->products()->sync($validated['products']);
        $couponCode->refresh()->load('products');

        return new CouponCodeResource($couponCode);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function edit(CouponCode $couponCode)
    {
        return new CouponCodeResource($couponCode);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateCouponCodeRequest $request, CouponCode $couponCode)
    {
        $validated = $request->validated();
        $input = Arr::only($validated, self::MUTABLE_ATTRIBUTES);
        $couponCode->update($input);
        $couponCode->products()->sync($validated['products']);
        $couponCode->refresh()->load('products');

        return new CouponCodeResource($couponCode);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(CouponCode $couponCode)
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'coupon_code',
                $couponCode->id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
