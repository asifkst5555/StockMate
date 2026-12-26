<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateSalePaymentRequest;
use App\Http\Resources\SalesPaymentResource;
use App\Models\Sale;
use App\Models\SalesPayment;
use App\Repositories\SalesPaymentRepository;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class SalesPaymentAPIController extends AppBaseController
{
    /** @var SalesPaymentRepository */
    private $salesPaymentRepository;

    /**
     * SalesPaymentAPIController constructor.
     */
    public function __construct(SalesPaymentRepository $salesPaymentRepository)
    {
        $this->salesPaymentRepository = $salesPaymentRepository;
    }

    /**
     * @return array
     */
    public function getAllPayments(Sale $sale)
    {
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            auth()->user(),
            (int) $sale->warehouse_id
        );
        $data = [
            'sale_id' => $sale->id,
            'data' => $sale->payments,
        ];

        return $data;
    }

    private const MUTABLE_PAYMENT_INPUT_FIELDS = [
        'payment_date',
        'payment_type',
        'amount',
        'received_amount',
        'tendered_amount',
        'reference',
        'tendered_denominations',
        'denomination_breakdown',
        'change_denominations',
        'idempotency_key',
    ];

    public function createSalePayment(Sale $sale, CreateSalePaymentRequest $request): SalesPaymentResource
    {
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            auth()->user(),
            (int) $sale->warehouse_id
        );
        $input = $request->only(self::MUTABLE_PAYMENT_INPUT_FIELDS);

        $salePayment = $this->salesPaymentRepository->storeSalePayment($input, $sale);

        return new SalesPaymentResource($salePayment);
    }

    public function updateSalePayment(SalesPayment $salesPayment, Request $request)
    {
        // SEC-A2: Verify parent Sale belongs to current tenant (Sale uses Multitenantable)
        $sale = Sale::whereKey($salesPayment->sale_id)->first();
        if (! $sale) {
            return $this->sendError('Sales payment not found.', 404);
        }
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
            auth()->user(),
            (int) $sale->warehouse_id
        );

        // Prevent reassigning sale_id or injecting protected attributes via request payload
        $request->validate([
            'amount' => 'sometimes|numeric|gt:0',
            'received_amount' => 'sometimes|nullable|numeric|gt:0',
            'tendered_amount' => 'sometimes|nullable|numeric|gt:0',
        ]);
        $input = $request->only(self::MUTABLE_PAYMENT_INPUT_FIELDS);
        if (! isset($input['idempotency_key']) && $request->header('Idempotency-Key') !== null) {
            $input['idempotency_key'] = $request->header('Idempotency-Key');
        }

        $salePayment = $this->salesPaymentRepository->updateSalePayment($input, $salesPayment);

        return new SalesPaymentResource($salePayment);
    }

    public function deletePayment($id)
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'sales_payment',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
