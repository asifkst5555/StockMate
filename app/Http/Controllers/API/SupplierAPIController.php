<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Http\Resources\SupplierCollection;
use App\Http\Resources\SupplierResource;
use App\Imports\SupplierImport;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Repositories\SupplierRepository;
use App\Services\SaleIdempotencyService;
use App\Services\SupplierLedger\PurchasePaymentService;
use App\Services\SupplierLedger\SupplierLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Intervention\Image\Facades\Image;
use Maatwebsite\Excel\Facades\Excel;
use Prettus\Validator\Exceptions\ValidatorException;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Class SupplierAPIController
 */
class SupplierAPIController extends AppBaseController
{
    /** @var SupplierRepository */
    private $supplierRepository;

    public function __construct(SupplierRepository $supplierRepository)
    {
        $this->supplierRepository = $supplierRepository;
    }

    public function index(Request $request): SupplierCollection
    {
        $perPage = getPageSize($request);
        $this->supplierRepository->scopeQuery(function ($query) use ($request) {
            $this->applyMasterLifecycleFilter($query, $request, 'suppliers', 'is_active');

            return $query;
        });
        $suppliers = $this->supplierRepository->paginate($perPage);
        SupplierResource::usingWithCollection();

        return new SupplierCollection($suppliers);
    }

    /**
     * @throws ValidatorException
     */
    public function store(CreateSupplierRequest $request): SupplierResource
    {
        if (auth()->user()) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                auth()->user(),
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_SUPPLIERS
            );
        }

        $input = $request->except(['tenant_id', 'id', 'opening_balance_updated_by']);
        if (auth()->user()?->tenant_id) {
            $input['tenant_id'] = auth()->user()->tenant_id;
        }
        if (array_key_exists('opening_balance', $input)) {
            $obAmt = round((float) $input['opening_balance'], 2);
            if ($obAmt < 0) {
                return $this->sendError('Opening balance cannot be negative.', 422);
            }
            $input['opening_balance'] = $obAmt;
            $input['opening_balance_type'] = ($input['opening_balance_type'] ?? Supplier::OPENING_PAYABLE) === Supplier::OPENING_ADVANCE
                ? Supplier::OPENING_ADVANCE
                : Supplier::OPENING_PAYABLE;
            $input['opening_balance_updated_by'] = auth()->id();
        }
        $supplier = $this->supplierRepository->create($input);

        return new SupplierResource($supplier);
    }

    public function show($id): SupplierResource
    {
        $supplier = $this->supplierRepository->find($id);

        return new SupplierResource($supplier);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateSupplierRequest $request, $id): SupplierResource
    {
        $input = $request->except([
            'tenant_id',
            'id',
            'opening_balance',
            'opening_balance_type',
            'opening_balance_date',
            'opening_balance_notes',
            'opening_balance_updated_by',
        ]);

        // Preserve hidden field values when editing existing supplier
        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $input = $configService->preserveHiddenFields(
            'supplier',
            $input,
            Supplier::find($id),
            $request->filled('store_id') ? (int) $request->input('store_id') : null
        );

        $supplier = $this->supplierRepository->update($input, $id);

        if ($request->hasAny(['opening_balance', 'opening_balance_type', 'opening_balance_date', 'opening_balance_notes'])) {
            $supplier = app(PurchasePaymentService::class)->updateOpeningBalance(
                (int) $supplier->id,
                $request->only(['opening_balance', 'opening_balance_type', 'opening_balance_date', 'opening_balance_notes']),
                Auth::user()
            );
        }

        return new SupplierResource($supplier);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'supplier',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function importSuppliers(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            Excel::import(new SupplierImport(), $request->file('file'));
        });

        return $this->sendSuccess(__('messages.success.suppliers_imported'));
    }

    public function pdfDownload(Supplier $supplier): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $supplier = $supplier->load('purchases');

        $purchasesData = [];

        $purchasesData['totalPurchase'] = $supplier->purchases->count();

        $purchasesData['totalAmount'] = $supplier->purchases->sum('grand_total');

        $data = [];

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.suppliers-report-pdf' : 'pdf.suppliers-report-pdf';
        $pdfContent = generatePDF($pdfViewPath, compact('supplier', 'companyLogo', 'purchasesData'));
        $data['suppliers_report_pdf_url'] = \App\Services\ProtectedExportService::storePdf('suppliers-report-' . $supplier->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function ledger($id, SupplierLedgerService $ledgerService): JsonResponse
    {
        $supplier = Supplier::whereKey($id)->firstOrFail();
        $summary = $ledgerService->computeSummary($supplier);

        $payments = PurchasePayment::withoutGlobalScopes()
            ->with(['paymentMethod', 'purchaseReturn', 'allocations.purchase'])
            ->where('tenant_id', (string) $supplier->tenant_id)
            ->where('supplier_id', $supplier->id)
            ->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(static function (PurchasePayment $pp): array {
                $allocs = $pp->allocations
                    ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                    ->where('allocation_type', '!=', PurchasePaymentAllocation::TYPE_REVERSAL);
                $allocatedSum = round((float) $allocs->sum('amount'), 2);

                return [
                    'id' => (int) $pp->id,
                    'reference' => $pp->reference,
                    'entry_type' => $pp->entry_type,
                    'status' => $pp->status,
                    'payment_date' => $pp->payment_date?->format('Y-m-d') ?? (string) $pp->payment_date,
                    'payment_type' => $pp->payment_type,
                    'payment_method_name' => $pp->paymentMethod?->name ?? '',
                    'purchase_return_id' => $pp->purchase_return_id,
                    'purchase_return_reference' => $pp->purchaseReturn?->reference_code,
                    'reverses_payment_id' => $pp->reverses_payment_id,
                    'amount' => round((float) $pp->amount, 2),
                    'allocated_amount' => $allocatedSum,
                    'unallocated_amount' => $pp->entry_type === PurchasePayment::ENTRY_PAYMENT && $pp->status === PurchasePayment::STATUS_POSTED
                        ? round(max(0.0, (float) $pp->amount - $allocatedSum), 2)
                        : 0.0,
                    'notes' => $pp->notes,
                    'created_at' => $pp->created_at?->toISOString(),
                ];
            })
            ->values();

        $allocations = PurchasePaymentAllocation::withoutGlobalScopes()
            ->with(['purchase', 'payment', 'purchaseReturn'])
            ->where('tenant_id', (string) $supplier->tenant_id)
            ->where('supplier_id', $supplier->id)
            ->orderBy('id', 'desc')
            ->get()
            ->map(static function (PurchasePaymentAllocation $a): array {
                return [
                    'id' => (int) $a->id,
                    'allocation_type' => $a->allocation_type,
                    'target_type' => $a->target_type,
                    'purchase_id' => $a->purchase_id,
                    'purchase_reference' => $a->purchase?->reference_code,
                    'payment_id' => $a->payment_id,
                    'payment_reference' => $a->payment?->reference,
                    'purchase_return_id' => $a->purchase_return_id,
                    'purchase_return_reference' => $a->purchaseReturn?->reference_code,
                    'reverses_allocation_id' => $a->reverses_allocation_id,
                    'status' => $a->status,
                    'amount' => round((float) $a->amount, 2),
                    'notes' => $a->notes,
                    'created_at' => $a->created_at?->toISOString(),
                ];
            })
            ->values();

        $openPurchases = collect($summary['purchase_breakdown'] ?? [])
            ->filter(static fn (array $row): bool => (float) $row['due_amount'] > SupplierLedgerService::EPSILON)
            ->values();

        return $this->sendResponse([
            'supplier' => [
                'id' => (int) $supplier->id,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'city' => $supplier->city,
                'country' => $supplier->country,
                'address' => $supplier->address,
                'opening_balance' => round((float) ($supplier->opening_balance ?? 0), 2),
                'opening_balance_type' => $supplier->opening_balance_type ?? Supplier::OPENING_PAYABLE,
                'opening_balance_date' => $supplier->opening_balance_date?->format('Y-m-d'),
                'opening_balance_notes' => $supplier->opening_balance_notes,
            ],
            'summary' => $summary,
            'open_purchases' => $openPurchases,
            'payments' => $payments,
            'allocations' => $allocations,
        ], 'Supplier ledger retrieved successfully.');
    }

    public function updateOpeningBalance($id, Request $request, PurchasePaymentService $paymentService, SupplierLedgerService $ledgerService): JsonResponse
    {
        $supplier = Supplier::whereKey($id)->firstOrFail();

        $validated = $request->validate([
            'opening_balance' => 'required|numeric|min:0',
            'opening_balance_type' => 'required|in:payable,advance',
            'opening_balance_date' => 'nullable|date',
            'opening_balance_notes' => 'nullable|string|max:1000',
        ]);

        $updated = $paymentService->updateOpeningBalance((int) $supplier->id, $validated, Auth::user());

        return $this->sendResponse([
            'supplier' => $updated->prepareAttributes(),
            'summary' => $ledgerService->computeSummary($updated),
        ], 'Supplier opening balance updated successfully.');
    }

    public function recordPayment(
        $id,
        Request $request,
        PurchasePaymentService $paymentService,
        SupplierLedgerService $ledgerService,
        SaleIdempotencyService $idempotencyService
    ): JsonResponse {
        $supplier = Supplier::whereKey($id)->firstOrFail();

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'nullable|date',
            'payment_type' => [
                'bail',
                'nullable',
                'integer',
                new \App\Rules\TenantExists('payment_methods'),
                function (string $attribute, mixed $value, \Closure $fail) use ($supplier): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (
                        is_bool($value)
                        || (! is_int($value) && ! (is_string($value) && preg_match('/^\d+$/', $value) === 1))
                        || (int) $value <= 0
                    ) {
                        $fail("The selected {$attribute} is invalid.");

                        return;
                    }

                    $actor = Auth::user();
                    $actorTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
                    $supplierTenantId = (string) ($supplier->tenant_id ?? '');

                    if ($actorTenantId !== '' && $supplierTenantId !== '' && $actorTenantId !== $supplierTenantId) {
                        $fail("The selected {$attribute} is invalid.");

                        return;
                    }

                    $expectedTenantId = $supplierTenantId !== '' ? $supplierTenantId : $actorTenantId;
                    if (
                        $expectedTenantId === ''
                        || ! \Illuminate\Support\Facades\DB::table('payment_methods')
                            ->where('id', (int) $value)
                            ->where('tenant_id', $expectedTenantId)
                            ->exists()
                    ) {
                        $fail("The selected {$attribute} is invalid.");
                    }
                },
            ],
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'allocations' => 'nullable|array',
            'allocations.*.target_type' => 'required_with:allocations|in:purchase,opening_payable',
            'allocations.*.purchase_id' => 'nullable|integer',
            'allocations.*.amount' => 'required_with:allocations|numeric|gt:0',
            'allocations.*.notes' => 'nullable|string|max:500',
        ]);

        $idempotencyKey = $idempotencyService->normalizeKey($request->header('Idempotency-Key'));
        $actor = Auth::user();

        if ($idempotencyKey !== null && $actor) {
            try {
                $payload = array_merge($validated, ['supplier_id' => (int) $supplier->id]);
                $result = $idempotencyService->executeSupplierPayment(
                    $actor,
                    $idempotencyKey,
                    $payload,
                    fn (): PurchasePayment => $paymentService->recordPayment((int) $supplier->id, $validated, $actor)
                );
            } catch (ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            } catch (ServiceUnavailableHttpException $e) {
                return $this->sendError($e->getMessage(), 503);
            }

            $response = response()->json([
                'success' => true,
                'message' => 'Supplier payment recorded successfully.',
                'data' => [
                    'payment' => $result['payment']->load(['paymentMethod', 'allocations.purchase']),
                    'summary' => $ledgerService->computeSummary($supplier->fresh()),
                ],
            ], $result['replayed'] ? 200 : 201);

            return $result['replayed']
                ? $response->header('X-Idempotency-Replayed', 'true')
                : $response;
        }

        $payment = $paymentService->recordPayment((int) $supplier->id, $validated, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Supplier payment recorded successfully.',
            'data' => [
                'payment' => $payment,
                'summary' => $ledgerService->computeSummary($supplier->fresh()),
            ],
        ], 201);
    }

    public function applyCredit(
        $id,
        Request $request,
        PurchasePaymentService $paymentService,
        SupplierLedgerService $ledgerService,
        SaleIdempotencyService $idempotencyService
    ): JsonResponse {
        $supplier = Supplier::whereKey($id)->firstOrFail();

        $validated = $request->validate([
            'source_type' => 'required|in:payment,opening_advance,return_credit',
            'payment_id' => 'nullable|integer',
            'purchase_return_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
            'allocations' => 'required|array|min:1',
            'allocations.*.target_type' => 'required|in:purchase,opening_payable',
            'allocations.*.purchase_id' => 'nullable|integer',
            'allocations.*.amount' => 'required|numeric|gt:0',
            'allocations.*.notes' => 'nullable|string|max:500',
        ]);

        $idempotencyKey = $idempotencyService->normalizeKey($request->header('Idempotency-Key'));
        $actor = Auth::user();

        if ($idempotencyKey !== null && $actor) {
            try {
                $payload = array_merge($validated, ['supplier_id' => (int) $supplier->id]);
                $result = $idempotencyService->executeSupplierAllocation(
                    $actor,
                    $idempotencyKey,
                    $payload,
                    static function () use ($paymentService, $supplier, $validated, $actor): PurchasePaymentAllocation {
                        $created = $paymentService->applyCredit((int) $supplier->id, $validated, $actor);

                        return $created[0];
                    },
                    'supplier_apply_credit_idempotency'
                );
            } catch (ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            } catch (ServiceUnavailableHttpException $e) {
                return $this->sendError($e->getMessage(), 503);
            }

            $response = response()->json([
                'success' => true,
                'message' => 'Supplier credit applied successfully.',
                'data' => [
                    'allocation' => $result['allocation'],
                    'summary' => $ledgerService->computeSummary($supplier->fresh()),
                ],
            ], $result['replayed'] ? 200 : 201);

            return $result['replayed']
                ? $response->header('X-Idempotency-Replayed', 'true')
                : $response;
        }

        $allocations = $paymentService->applyCredit((int) $supplier->id, $validated, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Supplier credit applied successfully.',
            'data' => [
                'allocations' => $allocations,
                'summary' => $ledgerService->computeSummary($supplier->fresh()),
            ],
        ], 201);
    }

    public function reversePayment(
        $paymentId,
        Request $request,
        PurchasePaymentService $paymentService,
        SupplierLedgerService $ledgerService,
        SaleIdempotencyService $idempotencyService
    ): JsonResponse {
        $payment = PurchasePayment::whereKey($paymentId)->firstOrFail();
        $notes = $request->input('notes');
        $idempotencyKey = $idempotencyService->normalizeKey($request->header('Idempotency-Key'));
        $actor = Auth::user();

        if ($idempotencyKey !== null && $actor) {
            try {
                $result = $idempotencyService->executeSupplierPayment(
                    $actor,
                    $idempotencyKey,
                    ['action' => 'reverse_payment', 'payment_id' => (int) $payment->id, 'notes' => $notes],
                    fn (): PurchasePayment => $paymentService->reversePayment((int) $payment->id, $notes, $actor),
                    'supplier_payment_reverse_idempotency'
                );
            } catch (ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            } catch (ServiceUnavailableHttpException $e) {
                return $this->sendError($e->getMessage(), 503);
            }

            $supplier = Supplier::whereKey($payment->supplier_id)->first();
            $response = response()->json([
                'success' => true,
                'message' => 'Supplier payment reversed successfully.',
                'data' => [
                    'reversal' => $result['payment'],
                    'summary' => $supplier ? $ledgerService->computeSummary($supplier) : null,
                ],
            ], 200);

            return $result['replayed']
                ? $response->header('X-Idempotency-Replayed', 'true')
                : $response;
        }

        $reversal = $paymentService->reversePayment((int) $payment->id, $notes, $actor);
        $supplier = Supplier::whereKey($payment->supplier_id)->first();

        return $this->sendResponse([
            'reversal' => $reversal,
            'summary' => $supplier ? $ledgerService->computeSummary($supplier) : null,
        ], 'Supplier payment reversed successfully.');
    }

    public function reverseAllocation(
        $allocationId,
        Request $request,
        PurchasePaymentService $paymentService,
        SupplierLedgerService $ledgerService,
        SaleIdempotencyService $idempotencyService
    ): JsonResponse {
        $alloc = PurchasePaymentAllocation::whereKey($allocationId)->firstOrFail();
        $notes = $request->input('notes');
        $idempotencyKey = $idempotencyService->normalizeKey($request->header('Idempotency-Key'));
        $actor = Auth::user();

        if ($idempotencyKey !== null && $actor) {
            try {
                $result = $idempotencyService->executeSupplierAllocation(
                    $actor,
                    $idempotencyKey,
                    ['action' => 'reverse_allocation', 'allocation_id' => (int) $alloc->id, 'notes' => $notes],
                    fn (): PurchasePaymentAllocation => $paymentService->reverseAllocation((int) $alloc->id, $notes, $actor),
                    'supplier_alloc_reverse_idempotency'
                );
            } catch (ConflictHttpException $e) {
                return $this->sendError($e->getMessage(), 409);
            } catch (ServiceUnavailableHttpException $e) {
                return $this->sendError($e->getMessage(), 503);
            }

            $supplier = Supplier::whereKey($alloc->supplier_id)->first();
            $response = response()->json([
                'success' => true,
                'message' => 'Allocation reversed successfully.',
                'data' => [
                    'reversal' => $result['allocation'],
                    'summary' => $supplier ? $ledgerService->computeSummary($supplier) : null,
                ],
            ], 200);

            return $result['replayed']
                ? $response->header('X-Idempotency-Replayed', 'true')
                : $response;
        }

        $reversal = $paymentService->reverseAllocation((int) $alloc->id, $notes, $actor);
        $supplier = Supplier::whereKey($alloc->supplier_id)->first();

        return $this->sendResponse([
            'reversal' => $reversal,
            'summary' => $supplier ? $ledgerService->computeSummary($supplier) : null,
        ], 'Allocation reversed successfully.');
    }
}
