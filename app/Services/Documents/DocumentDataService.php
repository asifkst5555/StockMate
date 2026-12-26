<?php

namespace App\Services\Documents;

use App\Models\CashCount;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Reporting\SalesReportQueryService;
use App\Services\CashDrawer\DenominationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DocumentDataService
{
    /**
     * Resolve a normalized, tenant-isolated document payload for PDF generation
     * with branding resolved strictly from the transaction's owning store/tenant.
     *
     * @throws AuthorizationException
     */
    public function resolve(
        string $documentType,
        ?int $documentId,
        ?array $reportPayload,
        User $user,
        ?int $storeId = null
    ): array {
        return match ($documentType) {
            'sale' => $this->buildFromRecord(
                $this->findTenantScoped(Sale::class, $documentId, $user, [
                    'user:id,first_name,last_name',
                    'customer',
                    'saleItems.product',
                    'payments.paymentMethod',
                    'payments.shift.terminal',
                ]),
                fn (Sale $r, array $store) => $this->fromSale($r, $store)
            ),
            'purchase' => $this->buildFromRecord(
                $this->findTenantScoped(Purchase::class, $documentId, $user, ['supplier', 'purchaseItems.product']),
                fn (Purchase $r, array $store) => $this->fromPurchase($r, $store)
            ),
            'quotation' => $this->buildFromRecord(
                $this->findTenantScoped(Quotation::class, $documentId, $user, ['customer', 'quotationItems.product']),
                fn (Quotation $r, array $store) => $this->fromQuotation($r, $store)
            ),
            'sale_return' => $this->buildFromRecord(
                $this->findTenantScoped(SaleReturn::class, $documentId, $user, [
                    'customer',
                    'saleReturnItems.product',
                    'refundPaymentMethod',
                    'shift.terminal',
                    'sale.user:id,first_name,last_name',
                ]),
                fn (SaleReturn $r, array $store) => $this->fromSaleReturn($r, $store)
            ),
            'purchase_return' => $this->buildFromRecord(
                $this->findTenantScoped(PurchaseReturn::class, $documentId, $user, ['supplier', 'purchaseReturnItems.product']),
                fn (PurchaseReturn $r, array $store) => $this->fromPurchaseReturn($r, $store)
            ),
            'transfer' => $this->buildFromRecord(
                $this->findTenantScoped(Transfer::class, $documentId, $user, ['fromWarehouse', 'toWarehouse', 'transferItems.product']),
                fn (Transfer $r, array $store) => $this->fromTransfer($r, $store)
            ),
            'expense' => $this->buildFromRecord(
                $this->findTenantScoped(Expense::class, $documentId, $user, ['warehouse', 'expenseCategory']),
                fn (Expense $r, array $store) => $this->fromExpense($r, $store)
            ),
            'report' => $this->fromReportPayload(
                $reportPayload ?? [],
                $this->resolveStoreMetaForReport($user, $storeId)
            ),
            default => abort(422, 'Unsupported document type.'),
        };
    }

    private function buildFromRecord($record, callable $mapper): array
    {
        $storeMeta = $this->resolveStoreMeta((string) ($record->tenant_id ?? ''), $record->store_id ?? null);
        return $mapper($record, $storeMeta);
    }

    private function findTenantScoped(string $modelClass, ?int $id, User $user, array $with = [])
    {
        if (! $id) {
            abort(422, 'Document ID is required.');
        }

        $record = $modelClass::findOrFail($id);

        if (! $user->hasRole('superadmin') && (
            (string) ($user->tenant_id ?? '') === ''
            || (string) ($record->tenant_id ?? '') !== (string) $user->tenant_id
        )) {
            throw new AuthorizationException('Cross-tenant document access is forbidden.');
        }

        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds !== null) {
            try {
                if ($record instanceof Transfer) {
                    $warehouseIds = array_values(array_filter([
                        $record->from_warehouse_id ? (int) $record->from_warehouse_id : null,
                        $record->to_warehouse_id ? (int) $record->to_warehouse_id : null,
                    ]));
                    if (empty($warehouseIds)) {
                        throw new AuthorizationException('Unauthorized store transfer document access.');
                    }
                    foreach ($warehouseIds as $warehouseId) {
                        SalesReportQueryService::assertWarehouseStoreAccess($user, $warehouseId);
                    }
                } elseif (isset($record->warehouse_id) && (int) $record->warehouse_id > 0) {
                    SalesReportQueryService::assertWarehouseStoreAccess($user, (int) $record->warehouse_id);
                } elseif ($record instanceof Expense) {
                    $recordStoreId = ! empty($record->store_id) ? (int) $record->store_id : null;
                    if (! $recordStoreId || ! in_array($recordStoreId, $allowedStoreIds, true)) {
                        throw new AuthorizationException('Unauthorized store expense document access.');
                    }
                } else {
                    throw new AuthorizationException('Unauthorized store document access.');
                }
            } catch (AccessDeniedHttpException $e) {
                throw new AuthorizationException($e->getMessage(), 0, $e);
            }
        }

        return ! empty($with) ? $record->load($with) : $record;
    }

    /**
     * Resolve branding for report exports, honoring explicit store_id for Super Admin
     * while enforcing tenant isolation for store users.
     *
     * @throws AuthorizationException
     */
    public function resolveStoreMetaForReport(User $user, ?int $storeId): array
    {
        if ($storeId) {
            $store = Store::findOrFail($storeId);
            if (! $user->hasRole('superadmin')) {
                if ((string) ($user->tenant_id ?? '') === '' || (string) ($store->tenant_id ?? '') !== (string) $user->tenant_id) {
                    throw new AuthorizationException('Cross-tenant store branding access is forbidden.');
                }

                if (! $this->userCanAccessStore($user, $store)) {
                    throw new AuthorizationException('Unauthorized store branding access.');
                }
            }

            return $this->resolveStoreMeta((string) ($store->tenant_id ?? ''), $store->id);
        }

        if ($user->hasRole('superadmin')) {
            return $this->resolveStoreMeta((string) ($user->tenant_id ?? ''), null);
        }

        $fallbackStoreId = ! empty($user->store_id) ? (int) $user->store_id : null;

        return $this->resolveStoreMeta((string) ($user->tenant_id ?? ''), $fallbackStoreId);
    }

    private function userCanAccessStore(User $user, Store $store): bool
    {
        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds === null) {
            return true;
        }

        return in_array((int) $store->id, $allowedStoreIds, true);
    }

    /**
     * Resolve store branding strictly from the owning tenant/store's settings.
     * Never falls back to another tenant's logo or static session cache.
     */
    public function resolveStoreMeta(string $tenantId = '', ?int $storeId = null): array
    {
        $resolvedTenantId = $tenantId;
        $storeModel = null;

        if ($storeId && class_exists(Store::class)) {
            $storeModel = Store::find($storeId);
            if ($storeModel && $resolvedTenantId === '') {
                $resolvedTenantId = (string) ($storeModel->tenant_id ?? '');
            }
        } elseif ($resolvedTenantId !== '' && class_exists(Store::class)) {
            $storeModel = Store::where('tenant_id', $resolvedTenantId)->first();
        }

        $settings = [];
        if ($resolvedTenantId !== '' && class_exists(Setting::class)) {
            $settings = Setting::withoutGlobalScopes()
                ->where('tenant_id', $resolvedTenantId)
                ->whereIn('key', [
                    'company_name',
                    'store_name',
                    'store_address',
                    'address',
                    'store_phone',
                    'phone',
                    'store_email',
                    'email',
                    'store_postcode',
                    'city',
                    'country',
                    'website',
                    'tax_number',
                    'vat_number',
                    'store_logo',
                    'currency',
                    'currency_symbol',
                    'notes',
                    'show_logo_in_receipt',
                    'show_address',
                    'show_phone',
                    'show_email',
                ])
                ->pluck('value', 'key')
                ->all();
        }

        $showLogo = $storeModel?->show_logo !== null
            ? (bool) $storeModel->show_logo
            : (($settings['show_logo_in_receipt'] ?? '1') == '1');
        $showAddress = $storeModel?->show_address !== null
            ? (bool) $storeModel->show_address
            : (($settings['show_address'] ?? '1') == '1');
        $showContact = $storeModel?->show_contact !== null
            ? (bool) $storeModel->show_contact
            : ((($settings['show_phone'] ?? '1') == '1') || (($settings['show_email'] ?? '1') == '1'));

        $rawLogo = trim((string) ($storeModel?->logo_path ?: ($settings['store_logo'] ?? '')));
        $safeLogo = '';
        if ($showLogo && $rawLogo !== '' && ! str_contains($rawLogo, '..') && function_exists('encodeStoreLogoDataUrl')) {
            $safeLogo = encodeStoreLogoDataUrl($rawLogo);
        }

        $name = trim((string) (
            $storeModel?->display_name
            ?: ($settings['company_name'] ?? '')
            ?: $storeModel?->name
            ?: ($settings['store_name'] ?? '')
        ));

        $address = $storeModel
            ? $storeModel->formattedAddress($settings)
            : trim((string) ($settings['store_address'] ?? $settings['address'] ?? ''));

        $phone = trim((string) ($storeModel?->phone ?: ($settings['store_phone'] ?? $settings['phone'] ?? '')));
        $altPhone = trim((string) ($storeModel?->alt_phone ?? ''));
        $email = trim((string) ($storeModel?->email ?: ($settings['store_email'] ?? $settings['email'] ?? '')));
        $website = trim((string) ($storeModel?->website ?: ($settings['website'] ?? '')));
        $taxNumber = trim((string) ($storeModel?->bin_vat_number ?: $storeModel?->tin_number ?: ($settings['vat_number'] ?? $settings['tax_number'] ?? '')));
        $currencySymbol = trim((string) (
            $storeModel?->currency?->symbol
            ?: (! empty($settings['currency']) && class_exists(\App\Models\Currency::class) ? \App\Models\Currency::where('id', $settings['currency'])->value('symbol') : '')
            ?: ($settings['currency_symbol'] ?? '')
        ));

        return [
            'name' => $name !== '' ? $name : 'Store',
            'address' => $showAddress ? $address : '',
            'phone' => $showContact ? $phone : '',
            'alt_phone' => $showContact ? $altPhone : '',
            'email' => $showContact ? $email : '',
            'website' => $website,
            'tax_number' => $taxNumber,
            'business_registration_number' => trim((string) ($storeModel?->business_registration_number ?? '')),
            'logo' => $safeLogo,
            'currency' => $currencySymbol ?: '৳',
            'header_text' => trim((string) ($storeModel?->invoice_header_text ?? '')),
            'footer_text' => trim((string) ($storeModel?->invoice_footer_text ?: ($settings['notes'] ?? ''))),
            'show_logo' => $showLogo,
            'show_address' => $showAddress,
            'show_contact' => $showContact,
            'default_print_format' => $storeModel?->default_print_format ?: 'a4',
        ];
    }

    private function fromSale(Sale $sale, array $store): array
    {
        $items = $sale->saleItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->product_price,
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) $item->sub_total,
        ])->values()->all();

        $appliedMinor = 0;
        $cashTenderedMinor = 0;
        $changeReturnedMinor = 0;
        $methodNames = [];
        $allocations = [];
        $registerName = null;

        foreach ($sale->payments as $payment) {
            $isReversed = ($payment->lifecycle_state ?? 'posted') === 'reversed'
                || ($payment->entry_type ?? 'payment') === 'reversal';
            $rowAppliedMinor = DenominationService::toMinor($payment->amount ?? 0);
            $appliedMinor += $rowAppliedMinor;
            if ($isReversed) {
                continue;
            }

            $method = $payment->relationLoaded('paymentMethod') ? $payment->paymentMethod : null;
            $isCash = $method ? $method->isCashMethod() : ((int) $payment->payment_type === Sale::CASH);
            $methodName = $method?->name ?? ($isCash ? 'Cash' : 'Other');
            $methodNames[] = $methodName;

            $tenderedMinor = $isCash
                ? DenominationService::toMinor($payment->tendered_amount ?? $payment->received_amount ?? $payment->amount ?? 0)
                : $rowAppliedMinor;
            $changeMinor = $isCash
                ? DenominationService::toMinor($payment->change_amount ?? max(0, DenominationService::fromMinor($tenderedMinor - $rowAppliedMinor)))
                : 0;

            if ($isCash) {
                $cashTenderedMinor += $tenderedMinor;
                $changeReturnedMinor += $changeMinor;
            }

            if ($registerName === null && $payment->relationLoaded('shift') && $payment->shift?->relationLoaded('terminal')) {
                $registerName = $payment->shift->terminal?->name;
            }

            $allocations[] = [
                'method' => $methodName,
                'is_cash' => $isCash,
                'applied' => DenominationService::fromMinor($rowAppliedMinor),
                'tendered' => $isCash ? DenominationService::fromMinor($tenderedMinor) : null,
                'change' => $isCash ? DenominationService::fromMinor($changeMinor) : 0.0,
            ];
        }

        $paid = DenominationService::fromMinor($appliedMinor);
        $grandMinor = DenominationService::toMinor($sale->grand_total ?? 0);
        $due = DenominationService::fromMinor(max(0, $grandMinor - $appliedMinor));
        $cashierName = $sale->relationLoaded('user') && $sale->user
            ? trim(($sale->user->first_name ?? '') . ' ' . ($sale->user->last_name ?? ''))
            : '';

        $denominations = [];
        if (request()->boolean('include_denominations') && Schema::hasTable('cash_counts')) {
            $paymentIds = $sale->payments->pluck('id')->all();
            $counts = CashCount::with(['items.denomination', 'currency'])
                ->where('context', CashCount::CONTEXT_CHECKOUT_TENDERED)
                ->where(function ($q) use ($sale, $paymentIds) {
                    $q->where(fn ($sub) => $sub->where('reference_type', 'sale')->where('reference_id', $sale->id));
                    if (! empty($paymentIds)) {
                        $q->orWhere(fn ($sub) => $sub->where('reference_type', 'sales_payment')->whereIn('reference_id', $paymentIds));
                    }
                })
                ->get();
            $denominations = DenominationService::formatCashCountsForApi($counts, (string) ($store['currency'] ?? ''));
        }

        return [
            'title' => 'SALES INVOICE',
            'reference' => $sale->reference_code ?? ('SA-' . $sale->id),
            'date' => (string) ($sale->date ?? $sale->created_at?->format('Y-m-d')),
            'status' => $paid >= (float) $sale->grand_total ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
            'cashier' => $cashierName !== '' ? $cashierName : null,
            'register' => $registerName,
            'store' => $store,
            'party' => $sale->customer ? [
                'label' => 'Customer',
                'name' => $sale->customer->name,
                'phone' => $sale->customer->phone ?? '',
                'email' => $sale->customer->email ?? '',
                'address' => $sale->customer->address ?? '',
            ] : null,
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($sale->discount ?? 0),
                'tax' => (float) ($sale->tax_amount ?? 0),
                'shipping' => (float) ($sale->shipping ?? 0),
                'grandTotal' => (float) $sale->grand_total,
            ],
            'payment' => [
                'paid' => $paid,
                'applied' => $paid,
                'tendered' => DenominationService::fromMinor($cashTenderedMinor),
                'change' => DenominationService::fromMinor($changeReturnedMinor),
                'due' => $due,
                'method_summary' => ! empty($methodNames) ? implode(', ', array_values(array_unique($methodNames))) : null,
                'allocations' => $allocations,
                'denominations' => $denominations,
            ],
            'notes' => $sale->note ?? '',
        ];
    }

    private function fromPurchase(Purchase $purchase, array $store): array
    {
        $items = $purchase->purchaseItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->product_cost,
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) $item->sub_total,
        ])->values()->all();

        $allocs = \App\Models\PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_id', $purchase->id)
            ->where('target_type', \App\Models\PurchasePaymentAllocation::TARGET_PURCHASE)
            ->where('status', \App\Models\PurchasePaymentAllocation::STATUS_POSTED)
            ->get();
        $cashPaid = $allocs->isNotEmpty()
            ? round((float) $allocs->whereIn('allocation_type', [
                \App\Models\PurchasePaymentAllocation::TYPE_PAYMENT,
                \App\Models\PurchasePaymentAllocation::TYPE_OPENING_ADVANCE,
            ])->sum('amount'), 2)
            : round((float) ($purchase->paid_amount ?? $purchase->partial_amount ?? 0), 2);
        $returnCredit = $allocs->isNotEmpty()
            ? round((float) $allocs->where('allocation_type', \App\Models\PurchasePaymentAllocation::TYPE_RETURN_CREDIT)->sum('amount'), 2)
            : 0.0;
        $due = round(max(0.0, (float) $purchase->grand_total - $cashPaid - $returnCredit), 2);

        return [
            'title' => 'PURCHASE ORDER',
            'reference' => $purchase->reference_code ?? ('PU-' . $purchase->id),
            'date' => (string) ($purchase->date ?? $purchase->created_at?->format('Y-m-d')),
            'status' => 'Purchase',
            'store' => $store,
            'party' => $purchase->supplier ? [
                'label' => 'Supplier',
                'name' => $purchase->supplier->name,
                'phone' => $purchase->supplier->phone ?? '',
                'email' => $purchase->supplier->email ?? '',
                'address' => $purchase->supplier->address ?? '',
            ] : null,
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($purchase->discount ?? 0),
                'tax' => (float) ($purchase->tax_amount ?? 0),
                'shipping' => (float) ($purchase->shipping ?? 0),
                'grandTotal' => (float) $purchase->grand_total,
            ],
            'payment' => [
                'paid' => $cashPaid,
                'return_credit' => $returnCredit,
                'due' => $due,
            ],
            'notes' => $purchase->note ?? $purchase->notes ?? '',
        ];
    }

    private function fromQuotation(Quotation $quotation, array $store): array
    {
        $items = $quotation->quotationItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->product_price,
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) $item->sub_total,
        ])->values()->all();

        return [
            'title' => 'QUOTATION',
            'reference' => $quotation->reference_code ?? ('QT-' . $quotation->id),
            'date' => (string) ($quotation->date ?? $quotation->created_at?->format('Y-m-d')),
            'status' => 'Quotation',
            'store' => $store,
            'party' => $quotation->customer ? [
                'label' => 'Customer',
                'name' => $quotation->customer->name,
                'phone' => $quotation->customer->phone ?? '',
                'email' => $quotation->customer->email ?? '',
                'address' => $quotation->customer->address ?? '',
            ] : null,
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($quotation->discount ?? 0),
                'tax' => (float) ($quotation->tax_amount ?? 0),
                'shipping' => (float) ($quotation->shipping ?? 0),
                'grandTotal' => (float) $quotation->grand_total,
            ],
            'notes' => $quotation->note ?? '',
        ];
    }

    private function fromSaleReturn(SaleReturn $saleReturn, array $store): array
    {
        $items = $saleReturn->saleReturnItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->product_price,
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) $item->sub_total,
        ])->values()->all();

        $refunded = (float) ($saleReturn->paid_amount ?? 0);
        $grandTotal = (float) ($saleReturn->grand_total ?? 0);
        if ($refunded <= 0 && (int) ($saleReturn->payment_status ?? 0) === SaleReturn::PAID) {
            $refunded = $grandTotal;
        }
        $methodName = $saleReturn->relationLoaded('refundPaymentMethod') && $saleReturn->refundPaymentMethod
            ? $saleReturn->refundPaymentMethod->name
            : (((int) $saleReturn->payment_type === SaleReturn::CASH || ! $saleReturn->payment_type) ? 'Cash' : 'Other');
        $cashierName = $saleReturn->relationLoaded('sale') && $saleReturn->sale?->relationLoaded('user') && $saleReturn->sale->user
            ? trim(($saleReturn->sale->user->first_name ?? '') . ' ' . ($saleReturn->sale->user->last_name ?? ''))
            : '';

        return [
            'title' => 'SALES RETURN',
            'reference' => $saleReturn->reference_code ?? ('SR-' . $saleReturn->id),
            'date' => (string) ($saleReturn->date ?? $saleReturn->created_at?->format('Y-m-d')),
            'status' => $refunded >= $grandTotal ? 'Paid' : ($refunded > 0 ? 'Partial' : 'Unpaid'),
            'cashier' => $cashierName !== '' ? $cashierName : null,
            'store' => $store,
            'party' => $saleReturn->customer ? [
                'label' => 'Customer',
                'name' => $saleReturn->customer->name,
                'phone' => $saleReturn->customer->phone ?? '',
            ] : null,
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($saleReturn->discount ?? 0),
                'tax' => (float) ($saleReturn->tax_amount ?? 0),
                'shipping' => (float) ($saleReturn->shipping ?? 0),
                'grandTotal' => $grandTotal,
            ],
            'payment' => [
                'paid' => $refunded,
                'applied' => $refunded,
                'tendered' => 0.0,
                'change' => 0.0,
                'due' => max(0.0, round($grandTotal - $refunded, 2)),
                'method_summary' => $methodName,
                'allocations' => [],
                'denominations' => [],
            ],
            'notes' => $saleReturn->note ?? '',
        ];
    }

    private function fromPurchaseReturn(PurchaseReturn $purchaseReturn, array $store): array
    {
        $items = $purchaseReturn->purchaseReturnItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->product_cost,
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) $item->sub_total,
        ])->values()->all();

        return [
            'title' => 'PURCHASE RETURN',
            'reference' => $purchaseReturn->reference_code ?? ('PR-' . $purchaseReturn->id),
            'date' => (string) ($purchaseReturn->date ?? $purchaseReturn->created_at?->format('Y-m-d')),
            'status' => 'Returned',
            'store' => $store,
            'party' => $purchaseReturn->supplier ? [
                'label' => 'Supplier',
                'name' => $purchaseReturn->supplier->name,
                'phone' => $purchaseReturn->supplier->phone ?? '',
            ] : null,
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($purchaseReturn->discount ?? 0),
                'tax' => (float) ($purchaseReturn->tax_amount ?? 0),
                'shipping' => (float) ($purchaseReturn->shipping ?? 0),
                'grandTotal' => (float) $purchaseReturn->grand_total,
            ],
            'notes' => $purchaseReturn->note ?? '',
        ];
    }

    private function fromTransfer(Transfer $transfer, array $store): array
    {
        $items = $transfer->transferItems->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'sku' => $item->product?->code ?? '',
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) ($item->product_price ?? 0),
            'discount' => (float) ($item->discount_amount ?? 0),
            'tax' => (float) ($item->tax_amount ?? 0),
            'subtotal' => (float) ($item->sub_total ?? 0),
        ])->values()->all();

        return [
            'title' => 'WAREHOUSE TRANSFER',
            'reference' => $transfer->reference_code ?? ('TR-' . $transfer->id),
            'date' => (string) ($transfer->date ?? $transfer->created_at?->format('Y-m-d')),
            'status' => 'Transfer',
            'store' => $store,
            'party' => [
                'label' => 'Route',
                'name' => trim(($transfer->fromWarehouse?->name ?? 'Source') . ' -> ' . ($transfer->toWarehouse?->name ?? 'Destination')),
            ],
            'items' => $items,
            'summary' => [
                'subtotal' => (float) collect($items)->sum('subtotal'),
                'discount' => (float) ($transfer->discount ?? 0),
                'tax' => (float) ($transfer->tax_amount ?? 0),
                'shipping' => (float) ($transfer->shipping ?? 0),
                'grandTotal' => (float) ($transfer->grand_total ?? 0),
            ],
            'notes' => $transfer->note ?? '',
        ];
    }

    private function fromExpense(Expense $expense, array $store): array
    {
        return [
            'title' => 'EXPENSE VOUCHER',
            'reference' => $expense->reference_code ?? ('EX-' . $expense->id),
            'date' => (string) ($expense->date ?? $expense->created_at?->format('Y-m-d')),
            'status' => $expense->expenseCategory?->name ?? 'Expense',
            'store' => $store,
            'party' => $expense->warehouse ? [
                'label' => 'Warehouse',
                'name' => $expense->warehouse->name,
            ] : null,
            'items' => [[
                'name' => $expense->title ?: ($expense->expenseCategory?->name ?? 'Expense Entry'),
                'sku' => $expense->reference_code ?? '',
                'quantity' => 1,
                'unit_price' => (float) $expense->amount,
                'discount' => 0,
                'tax' => 0,
                'subtotal' => (float) $expense->amount,
            ]],
            'summary' => [
                'subtotal' => (float) $expense->amount,
                'grandTotal' => (float) $expense->amount,
            ],
            'notes' => $expense->details ?? '',
        ];
    }

    private function fromReportPayload(array $payload, array $store): array
    {
        return [
            'title' => $payload['title'] ?? 'REPORT',
            'reference' => $payload['reference'] ?? '',
            'date' => $payload['date'] ?? now()->format('Y-m-d'),
            'store' => $store,
            'filters' => $payload['filters'] ?? [],
            'columns' => $payload['columns'] ?? [],
            'rows' => $payload['rows'] ?? [],
            'summary' => $payload['summary'] ?? [],
            'notes' => $payload['notes'] ?? '',
        ];
    }
}
