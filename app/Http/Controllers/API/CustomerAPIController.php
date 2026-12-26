<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerCollection;
use App\Http\Resources\CustomerResource;
use App\Imports\CustomerImport;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SalesPayment;
use App\Repositories\CustomerRepository;
use Barryvdh\DomPDF\Facade\Pdf;
use Intervention\Image\Facades\Image;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Prettus\Validator\Exceptions\ValidatorException;

/**
 * Class CustomerAPIController
 */
class CustomerAPIController extends AppBaseController
{
    /** @var CustomerRepository */
    private $customerRepository;

    public function __construct(CustomerRepository $customerRepository)
    {
        $this->customerRepository = $customerRepository;
    }

    public function index(Request $request): CustomerCollection
    {
        $perPage = getPageSize($request);
        $this->customerRepository->scopeQuery(function ($query) use ($request) {
            $this->applyMasterLifecycleFilter($query, $request, 'customers', 'is_active');

            return $query;
        });
        $customers = $this->customerRepository->paginate($perPage);
        CustomerResource::usingWithCollection();

        return new CustomerCollection($customers);
    }

    /**
     * @throws ValidatorException
     */
    public function store(CreateCustomerRequest $request): CustomerResource
    {
        if (auth()->user()) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                auth()->user(),
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_CUSTOMERS
            );
        }

        $input = $request->only([
            'name',
            'email',
            'phone',
            'country',
            'city',
            'address',
            'dob',
        ]);
        $tenantId = getActiveStore()?->tenant_id ?? auth()->user()?->tenant_id;
        if ($tenantId) {
            $input['tenant_id'] = $tenantId;
        }
        if (! empty($input['dob'])) {
            $input['dob'] = $input['dob'] ?? date('Y/m/d');
        }
        $customer = $this->customerRepository->create($input);

        return new CustomerResource($customer);
    }

    public function show($id): CustomerResource
    {
        $customer = $this->customerRepository->find($id);

        return new CustomerResource($customer);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateCustomerRequest $request, $id): CustomerResource|JsonResponse
    {
        $existingCustomer = Customer::findOrFail($id);

        $storeId = null;
        if ($request->filled('store_id')) {
            $requestedStoreId = (int) $request->input('store_id');
            $store = \App\Models\Store::whereKey($requestedStoreId)->first();
            $actor = auth()->user();
            if (
                ! $store
                || (! $actor?->hasRole(\App\Models\Role::SUPER_ADMIN)
                    && (! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore($actor, $requestedStoreId)
                        || ($existingCustomer->tenant_id && (string) $store->tenant_id !== (string) $existingCustomer->tenant_id)))
            ) {
                return $this->sendError('Unauthorized access to this store.', 403);
            }
            $storeId = $requestedStoreId;
        }

        $input = $request->only([
            'name',
            'email',
            'phone',
            'country',
            'city',
            'address',
            'dob',
        ]);
        if (! empty($input['dob'])) {
            $input['dob'] = $input['dob'] ?? date('Y/m/d');
        }

        // Preserve hidden field values when editing existing customer
        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $input = $configService->preserveHiddenFields(
            'customer',
            $input,
            $existingCustomer,
            $storeId
        );

        $customer = $this->customerRepository->update($input, $id);

        return new CustomerResource($customer);
    }

    public function destroy($id): JsonResponse
    {
        if (getSettingValue('default_customer') == $id) {
            return $this->SendError(__('messages.error.default_customer_cant_delete'));
        }

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'customer',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function bestCustomersPdfDownload(): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $month = Carbon::now()->month;
        $tenantId = currentTenantId();
        $actor = auth()->user();

        $topCustomersQuery = Customer::withoutGlobalScope('tenant')
            ->leftJoin('sales', 'customers.id', '=', 'sales.customer_id');
        \App\Services\Reporting\SalesReportQueryService::applySaleStoreScopeToJoinedSales($topCustomersQuery, $actor);

        $topCustomers = $topCustomersQuery
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state'), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            })
            ->whereMonth('sales.date', $month)
            ->where('customers.tenant_id', $tenantId)
            ->select('customers.*', DB::raw('sum(sales.grand_total) as grand_total'))
            ->groupBy('customers.id')
            ->orderBy('grand_total', 'desc')
            ->latest()
            ->take(5)
            ->withCount([
                'sales' => function ($query) use ($tenantId, $actor) {
                    $query->where('sales.tenant_id', $tenantId)->lifecycleActive();
                    $eloquentQuery = $query instanceof \Illuminate\Database\Eloquent\Relations\Relation
                        ? $query->getQuery()
                        : $query;
                    \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess($eloquentQuery, $actor);
                }
            ])
            ->get();

        $data = [];

        if (Storage::exists('pdf/best-customers.pdf')) {
            Storage::delete('pdf/best-customers.pdf');
        }

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.best-customers-pdf' : 'pdf.best-customers-pdf';
        
        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('topCustomers', 'companyLogo'));

        $data['best_customers_pdf_url'] = \App\Services\ProtectedExportService::storePdf('best-customers', $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function pdfDownload(Customer $customer): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $customer = $customer->load([
            'sales' => function ($query) {
                \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
                    $query->getQuery(),
                    auth()->user()
                );
            },
            'sales.payments',
        ]);

        $salesData = [];

        $salesData['totalSale'] = $customer->sales->count();

        $salesData['totalAmount'] = $customer->sales->sum('grand_total');

        $salesData['totalPaid'] = 0;

        foreach ($customer->sales as $sale) {
            $salesData['totalPaid'] = $salesData['totalPaid'] + $sale->payments->sum('amount');
        }

        $salesData['totalSalesDue'] = $salesData['totalAmount'] - $salesData['totalPaid'];

        $data = [];

        if (Storage::exists('pdf/customers-report-' . $customer->id . '.pdf')) {
            Storage::delete('pdf/customers-report-' . $customer->id . '.pdf');
        }

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.customers-report-pdf' : 'pdf.customers-report-pdf';
        
        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('customer', 'companyLogo', 'salesData'));

        $data['customers_report_pdf_url'] = \App\Services\ProtectedExportService::storePdf('customers-report-' . $customer->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function customerSalesPdfDownload(Customer $customer): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $customer = $customer->load([
            'sales' => function ($query) {
                \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
                    $query->getQuery(),
                    auth()->user()
                );
            },
            'sales.payments',
        ]);

        $data = [];

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.customer-sales-pdf' : 'pdf.customer-sales-pdf';

        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('customer', 'companyLogo'));

        $data['customers_sales_pdf_url'] = \App\Services\ProtectedExportService::storePdf('customer-sales-' . $customer->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function customerQuotationsPdfDownload(Customer $customer): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $customer = $customer->load([
            'quotations' => function ($query) {
                \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
                    $query->getQuery(),
                    auth()->user()
                );
            },
        ]);

        $data = [];

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.customer-quotations-pdf' : 'pdf.customer-quotations-pdf';

        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('customer', 'companyLogo'));

        $data['customers_quotations_pdf_url'] = \App\Services\ProtectedExportService::storePdf('customer-quotations-' . $customer->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function customerReturnsPdfDownload(Customer $customer): JsonResponse
    {
        ini_set('memory_limit', '-1');
        $customer = $customer->load([
            'salesReturns' => function ($query) {
                \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
                    $query->getQuery(),
                    auth()->user()
                );
            },
        ]);

        $data = [];

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.customer-returns-pdf' : 'pdf.customer-returns-pdf';

        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('customer', 'companyLogo'));

        $data['customers_returns_pdf_url'] = \App\Services\ProtectedExportService::storePdf('customer-returns-' . $customer->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function customerPaymentsPdfDownload($id): JsonResponse
    {
        ini_set('memory_limit', '-1');
        // Enforce tenant-scoped customer ownership and store-level sale scope before exporting payments
        $customer = Customer::findOrFail($id);
        $salesQuery = Sale::whereCustomerId($customer->id);
        \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess($salesQuery, auth()->user());
        $saleIds = $salesQuery->pluck('id')->all();

        $payments = SalesPayment::whereIn('sale_id', $saleIds)->with('sale')->get();

        $data = [];

        $companyLogo = encodeStoreLogoDataUrl();

        $pdfViewPath = getLoginUserLanguage() == 'ar' ? 'pdf.ar.customer-payments-pdf' : 'pdf.customer-payments-pdf';

        // Use helper function for PDF generation with Arabic support
        $pdfContent = generatePDF($pdfViewPath, compact('payments', 'companyLogo'));

        $data['customers_payments_pdf_url'] = \App\Services\ProtectedExportService::storePdf('customer-payments-' . $customer->id, $pdfContent);

        return $this->sendResponse($data, 'pdf retrieved Successfully');
    }

    public function importCustomers(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120',
        ]);

        Excel::import(new CustomerImport(), $request->file('file'));

        return $this->sendSuccess(__('messages.success.customers_imported'));
    }
}
