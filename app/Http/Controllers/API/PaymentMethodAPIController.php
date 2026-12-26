<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreatePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Http\Resources\PaymentMethodCollection;
use App\Http\Resources\PaymentMethodResource;
use App\Repositories\PaymentMethodRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Exception;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class PaymentMethodAPIController extends AppBaseController
{
    protected PaymentMethodRepository $paymentMethodRepository;

    public function __construct(PaymentMethodRepository $paymentMethodRepository)
    {
        $this->paymentMethodRepository = $paymentMethodRepository;
    }

    public function index(Request $request): PaymentMethodCollection
    {
        $perPage = getPageSize($request);
        $this->paymentMethodRepository->scopeQuery(function ($query) use ($request) {
            if ($request->filled('lifecycle_filter')) {
                $lf = strtolower(trim((string) $request->input('lifecycle_filter')));
                if ($lf === 'active') {
                    $query->where('status', 1);
                } elseif ($lf === 'archived') {
                    $query->where('status', 0);
                }
            }

            return $query;
        });
        $paymentMethods = $this->paymentMethodRepository->paginate($perPage);
        PaymentMethodResource::usingWithCollection();

        return new PaymentMethodCollection($paymentMethods);
    }

    public function store(CreatePaymentMethodRequest $request): PaymentMethodResource
    {
        try {
            DB::beginTransaction();
            $allowed = Schema::hasColumn('payment_methods', 'drawer_impact_type')
                ? ['name', 'status', 'drawer_impact_type']
                : ['name', 'status'];
            $input = Arr::only($request->validated(), $allowed);
            $paymentMethod = $this->paymentMethodRepository->create($input);
            DB::commit();
            return new PaymentMethodResource($paymentMethod);
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function show($id): PaymentMethodResource
    {
        $paymentMethod = $this->paymentMethodRepository->find($id);
        return new PaymentMethodResource($paymentMethod);
    }

    public function update(UpdatePaymentMethodRequest $request, $id): PaymentMethodResource
    {
        try {
            DB::beginTransaction();
            $allowed = Schema::hasColumn('payment_methods', 'drawer_impact_type')
                ? ['name', 'status', 'drawer_impact_type']
                : ['name', 'status'];
            $input = Arr::only($request->validated(), $allowed);
            $paymentMethod = $this->paymentMethodRepository->find($id);
            $updatedPaymentMethod = $this->paymentMethodRepository->update($input, $paymentMethod->id);
            DB::commit();
            return new PaymentMethodResource($updatedPaymentMethod);
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'payment_method',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function changeStatus($id): JsonResponse
    {
        $paymentMethod = $this->paymentMethodRepository->findOrFail($id);
        $action = $paymentMethod->status
            ? \App\Services\Lifecycle\LifecycleAction::ARCHIVE
            : \App\Services\Lifecycle\LifecycleAction::RESTORE;

        $result = app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)->execute(
            'payment_method',
            $paymentMethod->id,
            $action,
            auth()->user(),
            ['reason' => request()->input('reason')]
        );

        if (! $result->success) {
            return $result->toJsonResponse();
        }

        return $this->sendSuccess(__('messages.success.payment_method_status_updated'));
    }
}
