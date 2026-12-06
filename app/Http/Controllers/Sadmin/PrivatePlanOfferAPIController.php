<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreatePrivatePlanOfferRequest;
use App\Models\PrivatePlanOffer;
use App\Services\Subscription\PrivatePlanOfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrivatePlanOfferAPIController extends AppBaseController
{
    protected PrivatePlanOfferService $offerService;

    public function __construct(PrivatePlanOfferService $offerService)
    {
        $this->offerService = $offerService;
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = getPageSize($request);
        $search = $request->get('search');

        $query = PrivatePlanOffer::with(['plan.currency', 'targets.user', 'creator'])
            ->withCount(['targets', 'subscriptions']);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('offer_code', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active') && $request->get('is_active') !== '') {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('plan_id')) {
            $query->where('plan_id', (int) $request->get('plan_id'));
        }

        if ($request->filled('user_id')) {
            $targetUserId = (int) $request->get('user_id');
            $query->whereHas('targets', function ($tq) use ($targetUserId) {
                $tq->where('user_id', $targetUserId);
            });
        }

        $offers = $query->latest('id')->paginate($perPage);

        return $this->sendResponse($offers, 'Private offers retrieved successfully');
    }

    public function store(CreatePrivatePlanOfferRequest $request): JsonResponse
    {
        $input = $request->validated();
        $input['created_by'] = auth()->id();
        $input['redemptions_count'] = 0;

        $offer = PrivatePlanOffer::create($input);

        return $this->sendResponse($offer->load('plan.currency'), 'Private offer created successfully');
    }

    public function show(PrivatePlanOffer $privateOffer): JsonResponse
    {
        $privateOffer->load(['plan.currency', 'targets.user', 'creator', 'subscriptions.user']);

        return $this->sendResponse($privateOffer, 'Private offer retrieved successfully');
    }

    public function destroy(PrivatePlanOffer $privateOffer): JsonResponse
    {
        if ($privateOffer->redemptions_count > 0 || $privateOffer->subscriptions()->exists()) {
            return $this->sendError('Cannot delete an offer with existing redemptions. Deactivate or revoke targets instead.', 422);
        }

        $privateOffer->targets()->delete();
        $privateOffer->delete();

        return $this->sendSuccess('Private offer deleted successfully');
    }

    public function update(CreatePrivatePlanOfferRequest $request, PrivatePlanOffer $privateOffer): JsonResponse
    {
        $input = $request->validated();
        $privateOffer->update($input);

        return $this->sendResponse($privateOffer->load('plan.currency'), 'Private offer updated successfully');
    }

    public function toggleStatus(PrivatePlanOffer $privateOffer): JsonResponse
    {
        $privateOffer->update(['is_active' => ! $privateOffer->is_active]);

        return $this->sendResponse($privateOffer, 'Private offer status updated successfully');
    }

    public function assignTargets(Request $request, PrivatePlanOffer $privateOffer): JsonResponse
    {
        $validated = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'required|integer',
            'reason' => 'required|string|min:3',
        ]);

        try {
            $targets = $this->offerService->assignOfferToTargets(
                $privateOffer,
                $validated['user_ids'],
                auth()->user(),
                $validated['reason']
            );

            return $this->sendResponse($targets, 'Offer assigned to Account Owners successfully');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function revokeTarget(Request $request, PrivatePlanOffer $privateOffer): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer',
            'reason' => 'required|string|min:3',
        ]);

        try {
            $revoked = $this->offerService->revokeTarget(
                $privateOffer,
                (int) $validated['user_id'],
                auth()->user(),
                $validated['reason']
            );

            if (! $revoked) {
                return $this->sendError('Target assignment not found for this offer.', 404);
            }

            return $this->sendSuccess('Offer assignment revoked successfully');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }
}
