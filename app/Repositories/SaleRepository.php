<?php

namespace App\Repositories;

use App\Mail\MailSender;
use App\Models\Customer;
use App\Models\MailTemplate;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SaleRepository
 */
class SaleRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'date',
        'grand_total',
        'paid_amount',
        'created_at',
        'reference_code'
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'date',
        'grand_total',
        'paid_amount',
        'created_at',
        'reference_code'
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model(): string
    {
        return Sale::class;
    }

    public function storeSale($input): Sale
    {
        try {
            DB::beginTransaction();

            $input['date'] = $input['date'] ?? date('Y/m/d');
            $QuotationId = $input['quotation_id'] ?? null;
            if (empty($input['sale_items']) || ! is_array($input['sale_items'])) {
                throw new UnprocessableEntityHttpException('At least one sale item is required.');
            }
            $saleInputArray = Arr::only($input, [
                'customer_id',
                'tax_rate',
                'tax_amount',
                'discount',
                'discount_type',
                'discount_value',
                'shipping',
                'grand_total',
                'received_amount',
                'paid_amount',
                'payment_type',
                'note',
                'date',
                'status',
                'payment_status',
                'warehouse_id'
            ]);
            $saleInputArray['user_id'] = Auth::id();

            $isPosSale = ! empty($input['is_pos'])
                || ! empty($input['hold_ref_no'])
                || array_key_exists('payment_details', $input);

            $saleTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $warehouseQuery = \App\Models\Warehouse::withoutGlobalScopes()
                ->whereKey((int) ($saleInputArray['warehouse_id'] ?? 0));
            if ($saleTenantId !== '') {
                $warehouseQuery->where('tenant_id', $saleTenantId);
            }
            $warehouse = $warehouseQuery->lockForUpdate()->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }

            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                Auth::user(),
                (int) $warehouse->id
            );
            if ($saleTenantId === '') {
                $saleTenantId = (string) ($warehouse->tenant_id ?? '');
            }
            if ($saleTenantId === '') {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to create a sale.');
            }

            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            if ($isPosSale && ! (bool) ($warehouse->pos_enabled ?? true)) {
                throw new UnprocessableEntityHttpException('The selected warehouse is disabled for POS operations.');
            }

            $customerCheck = Customer::withoutGlobalScopes()
                ->where('tenant_id', $saleTenantId)
                ->whereKey((int) ($saleInputArray['customer_id'] ?? 0))
                ->first();
            if (! $customerCheck) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($customerCheck->is_active !== null && ! (bool) $customerCheck->is_active) {
                throw new UnprocessableEntityHttpException('Cannot create sale for an archived customer.');
            }

            $quotation = null;
            if ($QuotationId !== null && $QuotationId !== '' && $QuotationId !== false) {
                if (! is_numeric($QuotationId) || (int) $QuotationId <= 0) {
                    throw new UnprocessableEntityHttpException('Selected quotation is invalid for this store.');
                }
                $quotation = Quotation::withoutGlobalScopes()
                    ->where('tenant_id', $saleTenantId)
                    ->whereKey((int) $QuotationId)
                    ->lockForUpdate()
                    ->first();
                if (! $quotation) {
                    throw new UnprocessableEntityHttpException('Selected quotation is invalid for this store.');
                }
                if (in_array((string) ($quotation->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                    throw new UnprocessableEntityHttpException('Cannot convert a voided or reversed quotation into a sale.');
                }
                if ((bool) $quotation->is_sale_created) {
                    throw new UnprocessableEntityHttpException('This quotation has already been converted into a sale.');
                }
            }

            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);
            /** @var \App\Services\InventoryCostingService $costingService */
            $costingService = app(\App\Services\InventoryCostingService::class);

            $pairs = [];
            foreach ($input['sale_items'] as $saleItem) {
                $stockService->assertPositiveQuantity($saleItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                if (array_key_exists('warehouse_id', $saleItem) && $saleItem['warehouse_id'] !== null && $saleItem['warehouse_id'] !== '') {
                    if (! is_numeric($saleItem['warehouse_id']) || (int) $saleItem['warehouse_id'] !== (int) $saleInputArray['warehouse_id']) {
                        throw new UnprocessableEntityHttpException('Sale item warehouse_id must match the sale warehouse_id.');
                    }
                }
                $warehouseId = (int) $saleInputArray['warehouse_id'];
                $pairs[] = ['warehouse_id' => $warehouseId, 'product_id' => (int) ($saleItem['product_id'] ?? 0)];
            }
            $stockService->lockStockRows($pairs);

            /** @var Sale $sale */
            $sale = Sale::create($saleInputArray);

            if ($quotation) {
                $quotation->update([
                    'is_sale_created' => true,
                ]);
            }

            $sale = $this->storeSaleItems($sale, $input);
            $reference_code = $sale->reference_code ?? (getSettingValue('sale_code') . '_111' . $sale->id);

            $sale->load('saleItems');
            $saleItemsByIndex = $sale->saleItems->values();

            foreach ($input['sale_items'] as $idx => $saleItem) {
                $qty = $stockService->assertPositiveQuantity($saleItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                $warehouseId = (int) $saleInputArray['warehouse_id'];
                $productModel = $this->resolveTenantScopedProduct((int) ($saleItem['product_id'] ?? 0), null, $saleTenantId);
                if ($productModel->is_active !== null && ! (bool) $productModel->is_active) {
                    throw new UnprocessableEntityHttpException("Product '{$productModel->name}' is archived and cannot be sold.");
                }
                $stockService->assertSupportedUnitParity($productModel, $saleItem['sale_unit'] ?? null, 'sale');

                $costResult = $costingService->consumeFifo($warehouseId, (int) $saleItem['product_id'], $qty);
                $savedItem = $saleItemsByIndex->get($idx);
                if ($savedItem && (int) $savedItem->product_id === (int) $saleItem['product_id']) {
                    $savedItem->update(['product_cost' => $costResult['unit_cost']]);
                }

                $stockService->decrease(
                    $warehouseId,
                    (int) $saleItem['product_id'],
                    $qty,
                    'sale',
                    Sale::class,
                    (int) $sale->id,
                    $costResult['unit_cost'] ?? ($productModel ? (float) $productModel->product_cost : null)
                );
            }

            DB::commit();

            $this->generateSaleBarcodeSafely($sale, $reference_code);

            // Dispatch non-critical email/SMS notifications outside the DB transaction
            try {
                $mailTemplate = MailTemplate::where('type', MailTemplate::MAIL_TYPE_SALE)->first();
                $smsTemplate = SmsTemplate::where('type', SmsTemplate::SMS_TYPE_SALE)->first();
                $customer = Customer::whereId($sale->customer_id)->first();

                if ($customer && ((! empty($mailTemplate) && $mailTemplate->status == MailTemplate::ACTIVE) || (! empty($smsTemplate) && $smsTemplate->status == SmsTemplate::ACTIVE))) {
                    $subject = 'Customer sale';
                    $search = [
                        '{customer_name}',
                        '{sales_id}',
                        '{sales_date}',
                        '{sales_amount}',
                        '{paid_amount}',
                        '{due_amount}',
                        '{app_name}',
                    ];

                    $totalPayAmount = SalesPayment::whereSaleId($sale->id)->sum('amount');
                    $dueAmount = $sale->grand_total - $totalPayAmount;
                    $payAmount = $totalPayAmount;

                    if (($dueAmount < 0) || ($sale->payment_status == Sale::PAID)) {
                        $dueAmount = 0;
                        $payAmount = $sale->grand_total;
                    }

                    $replace = [
                        $customer->name,
                        $sale->reference_code,
                        $sale->date,
                        number_format($sale->grand_total, 2),
                        number_format($payAmount, 2),
                        number_format($dueAmount, 2),
                        getActiveStoreName(),
                    ];

                    if (! empty($mailTemplate) && $mailTemplate->status == MailTemplate::ACTIVE && ! empty($customer->email)) {
                        $data['data'] = str_replace($search, $replace, $mailTemplate->content);
                        Mail::to($customer->email)
                            ->send(new MailSender('emails.mail-sender', $subject, $data));
                    }

                    if (! empty($smsTemplate) && $smsTemplate->status == SmsTemplate::ACTIVE && ! empty($customer->phone)) {
                        $message = str_replace($search, $replace, $smsTemplate->content);
                        $client = new \GuzzleHttp\Client([
                            'timeout' => 5,
                            'connect_timeout' => 5,
                        ]);
                        $url = SmsSetting::where('key', 'url')->value('value');
                        $data = SmsSetting::where('key', 'payload')->value('value');
                        $data = preg_replace('/\s/', '', $data);
                        $data = json_decode($data, true);
                        $toKey = SmsSetting::where('key', 'mobile_key')->value('value');
                        $messageKey = SmsSetting::where('key', 'message_key')->value('value');

                        if ($url && is_array($data)) {
                            $data = replaceArrayValue($data, $toKey, $customer->phone);
                            $data = replaceArrayValue($data, $messageKey, $message);
                            $client->post($url, [
                                'timeout' => 5,
                                'connect_timeout' => 5,
                                'headers' => [
                                    'Content-Type' => 'application/json',
                                    'Accept' => 'application/json',
                                ],
                                'form_params' => [$data],
                            ]);
                        }
                    }
                }
            } catch (Exception $notifyException) {
                Log::warning('Sale notification failed after commit: ' . $notifyException->getMessage());
            }

            return $sale;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * Determine whether the authenticated user holds explicit permission to override catalog product prices (C1.5).
     *
     * Store Admins hold `manage_products` through their role permissions; sub-users without `manage_products`
     * are denied price overrides. Super Admin remains exempt.
     */
    private function canOverrideProductPrice(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole(\App\Models\Role::SUPER_ADMIN)) {
            return true;
        }

        return $user->can('manage_products');
    }

    /**
     * Resolve a product strictly within the active tenant scope (fail-closed if tenant context is missing).
     */
    private function resolveTenantScopedProduct(int $productId, ?Product $product = null, ?string $expectedTenantId = null): Product
    {
        $user = Auth::user();
        $isSuperAdmin = $user && $user->hasRole(\App\Models\Role::SUPER_ADMIN);
        $activeTenantId = $expectedTenantId !== null && $expectedTenantId !== ''
            ? $expectedTenantId
            : (string) (getActiveStore()?->tenant_id ?? $user?->tenant_id ?? '');

        if ((! $isSuperAdmin || ($expectedTenantId !== null && $expectedTenantId !== '')) && $activeTenantId === '') {
            throw new UnprocessableEntityHttpException('Active tenant context is required to resolve product pricing.');
        }

        if ($product) {
            if ((int) $product->id !== $productId) {
                $product = null;
            } elseif ($activeTenantId !== '' && (string) $product->tenant_id !== $activeTenantId) {
                throw new UnprocessableEntityHttpException('Product not found or does not belong to the active store.');
            }
        }

        if (! $product) {
            $query = Product::withoutGlobalScope('tenant')->whereKey($productId);
            if ($activeTenantId !== '') {
                $query->where('tenant_id', $activeTenantId);
            }
            $product = $query->first();
        }

        if (! $product) {
            throw new UnprocessableEntityHttpException('Product not found or does not belong to the active store.');
        }

        return $product;
    }

    private function resolvePriceType($rawPriceType): string
    {
        if ($rawPriceType === null || $rawPriceType === '') {
            return SaleItem::PRICE_TYPE_MRP;
        }

        $normalized = strtolower(trim((string) $rawPriceType));
        if (! in_array($normalized, SaleItem::VALID_PRICE_TYPES, true)) {
            throw new UnprocessableEntityHttpException('Invalid price type.');
        }

        return $normalized;
    }

    private function resolveTierPrice(Product $product, string $priceType): float
    {
        if ($priceType === SaleItem::PRICE_TYPE_SHOWROOM) {
            if ($product->showroom_price === null || $product->showroom_price === '') {
                throw new UnprocessableEntityHttpException("Showroom price is not configured for {$product->name}.");
            }

            return (float) $product->showroom_price;
        }

        if ($priceType === SaleItem::PRICE_TYPE_WHOLESALE) {
            if ($product->wholesale_price === null || $product->wholesale_price === '') {
                throw new UnprocessableEntityHttpException("Wholesale price is not configured for {$product->name}.");
            }

            return (float) $product->wholesale_price;
        }

        return (float) $product->product_price;
    }

    /**
     * @return mixed
     */
    public function calculationSaleItems($saleItem, ?Product $product = null)
    {
        $validator = Validator::make($saleItem, SaleItem::$rules);
        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        // C1.5 + Phase 3: Enforce explicit tenant-scoped product ownership & server-authoritative tier pricing
        $product = $this->resolveTenantScopedProduct((int) $saleItem['product_id'], $product);

        $priceType = $this->resolvePriceType($saleItem['price_type'] ?? null);
        $tierPrice = $this->resolveTierPrice($product, $priceType);

        $hasSubmittedPrice = isset($saleItem['product_price']) && $saleItem['product_price'] !== '' && $saleItem['product_price'] !== null;
        $submittedPrice = $hasSubmittedPrice ? (float) $saleItem['product_price'] : $tierPrice;

        if ($submittedPrice < 0) {
            throw new UnprocessableEntityHttpException('Product price cannot be negative.');
        }

        if (abs($submittedPrice - $tierPrice) > 0.0001 && ! $this->canOverrideProductPrice()) {
            throw new UnprocessableEntityHttpException('Unauthorized product price override.');
        }

        $saleItem['product_price'] = $this->canOverrideProductPrice() && $hasSubmittedPrice
            ? $submittedPrice
            : $tierPrice;
        $saleItem['price_type'] = $priceType;
        $saleItem['product_cost'] = (float) $product->product_cost;

        //discount calculation
        $perItemDiscountAmount = 0;
        $saleItem['net_unit_price'] = $saleItem['product_price'];
        if ($saleItem['discount_type'] == Sale::PERCENTAGE) {
            if ($saleItem['discount_value'] <= 100 && $saleItem['discount_value'] >= 0) {
                $saleItem['discount_amount'] = ($saleItem['discount_value'] * $saleItem['product_price'] / 100) * $saleItem['quantity'];
                $perItemDiscountAmount = $saleItem['discount_amount'] / $saleItem['quantity'];
                $saleItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException('Please enter discount value between 0 to 100.');
            }
        } elseif ($saleItem['discount_type'] == Sale::FIXED) {
            if ($saleItem['discount_value'] <= $saleItem['product_price'] && $saleItem['discount_value'] >= 0) {
                $saleItem['discount_amount'] = $saleItem['discount_value'] * $saleItem['quantity'];
                $perItemDiscountAmount = $saleItem['discount_amount'] / $saleItem['quantity'];
                $saleItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException("Please enter  discount's value between product's price.");
            }
        }

        //tax calculation
        $perItemTaxAmount = 0;
        if ($saleItem['tax_value'] <= 100 && $saleItem['tax_value'] >= 0) {
            if ($saleItem['tax_type'] == Sale::EXCLUSIVE) {
                $saleItem['tax_amount'] = (($saleItem['net_unit_price'] * $saleItem['tax_value']) / 100) * $saleItem['quantity'];
                $perItemTaxAmount = $saleItem['tax_amount'] / $saleItem['quantity'];
            } elseif ($saleItem['tax_type'] == Sale::INCLUSIVE) {
                $saleItem['tax_amount'] = ($saleItem['net_unit_price'] * $saleItem['tax_value']) / (100 + $saleItem['tax_value']) * $saleItem['quantity'];
                $perItemTaxAmount = $saleItem['tax_amount'] / $saleItem['quantity'];
                $saleItem['net_unit_price'] -= $perItemTaxAmount;
            }
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100 ');
        }
        $saleItem['sub_total'] = ($saleItem['net_unit_price'] + $perItemTaxAmount) * $saleItem['quantity'];

        return $saleItem;
    }

    /**
     * @return mixed
     */
    public function storeSaleItems($sale, $input)
    {
        foreach ($input['sale_items'] as $saleItem) {
            $product = $this->resolveTenantScopedProduct((int) ($saleItem['product_id'] ?? 0), null, $sale->tenant_id ? (string) $sale->tenant_id : null);

            if (isset($product->quantity_limit) && $saleItem['quantity'] > $product->quantity_limit) {
                throw new UnprocessableEntityHttpException('Please enter less than ' . $product->quantity_limit . ' quantity of ' . $product->name . ' product.');
            }
            $item = $this->calculationSaleItems($saleItem, $product);
            $saleItem = new SaleItem($item);
            $sale->saleItems()->save($saleItem);
        }

        $subTotalAmount = $sale->saleItems()->sum('sub_total');

        $orderDiscount = (float) ($input['discount'] ?? 0);
        if ($orderDiscount < 0) {
            throw new UnprocessableEntityHttpException('Discount amount cannot be negative.');
        }
        if ($orderDiscount <= $subTotalAmount) {
            $input['grand_total'] = $subTotalAmount - $orderDiscount;
        } else {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        if ($taxRate <= 100 && $taxRate >= 0) {
            $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['grand_total'] += $input['tax_amount'];
        $shipping = (float) ($input['shipping'] ?? 0);
        if ($shipping <= $input['grand_total'] && $shipping >= 0) {
            $input['grand_total'] += $shipping;
        } else {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }
        $input['discount'] = $orderDiscount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;

        if ($input['payment_status'] == Sale::UNPAID) {
            $input['paid_amount'] = null;
            $input['received_amount'] = 0;
            $input['payment_type'] = null;
            SalesPayment::whereSaleId($sale->id)->delete();
        } else {
            $paymentDetails = $input['payment_details'] ?? [];
            $totalAmount = 0.0;
            $tenantId = (string) ($sale->tenant_id ?? Auth::user()?->tenant_id ?? '');
            if (! empty($paymentDetails) && is_array($paymentDetails)) {
                foreach ($paymentDetails as $paymentDetail) {
                    if (! is_array($paymentDetail)) {
                        continue;
                    }
                    $rawAmount = (float) ($paymentDetail['amount'] ?? 0);
                    if ($rawAmount < 0 || ! is_finite($rawAmount)) {
                        throw new UnprocessableEntityHttpException('Payment amounts cannot be negative.');
                    }
                    if ($rawAmount == 0.0) {
                        continue;
                    }
                    $methodId = $this->resolveValidatedSalePaymentMethodId($paymentDetail['payment_type'] ?? null, $tenantId);
                    SalesPayment::create([
                        'sale_id' => $sale->id,
                        'reference' => $paymentDetail['reference'] ?? null,
                        'payment_date' => $paymentDetail['date'] ?? Carbon::now(),
                        'amount' => $rawAmount,
                        'received_amount' => (float) ($input['grand_total'] ?? 0),
                        'payment_type' => $methodId,
                    ]);
                    $totalAmount += $rawAmount;
                }
            }
            $input['paid_amount'] = $totalAmount;
            $input['payment_type'] = SalesPayment::whereSaleId($sale->id)->latest()->first()->payment_type ?? null;
            if (round($totalAmount, 2) >= round($input['grand_total'], 2)) {
                $input['payment_status'] = Sale::PAID;
            } else {
                $input['payment_status'] = Sale::PARTIAL_PAID;
            }
        }

        $input['reference_code'] = getSettingValue('sale_code') . '_111' . $sale->id;
        $sale->update(Arr::only($input, [
            'tax_rate',
            'tax_amount',
            'discount',
            'discount_type',
            'discount_value',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'payment_type',
            'payment_status',
            'reference_code',
        ]));

        return $sale;
    }

    /**
     * @return mixed
     */
    public function updateSale($input, $id)
    {
        try {
            DB::beginTransaction();
            $sale = Sale::whereKey($id)->lockForUpdate()->firstOrFail();
            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $saleTenantId = (string) ($sale->tenant_id ?? '');
            if ($saleTenantId === '' || ($activeTenantId !== '' && $saleTenantId !== $activeTenantId)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            }
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                Auth::user(),
                (int) $sale->warehouse_id
            );
            if (in_array((string) ($sale->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed sale.');
            }
            if (
                isset($input['warehouse_id'])
                && (int) $input['warehouse_id'] !== (int) $sale->warehouse_id
                && in_array((string) ($sale->lifecycle_state ?? 'posted'), ['posted', 'completed', ''], true)
            ) {
                throw new UnprocessableEntityHttpException('Changing warehouse on a posted sale is not supported; reverse and create a new sale instead.');
            }
            if (empty($input['sale_items']) || ! is_array($input['sale_items'])) {
                throw new UnprocessableEntityHttpException('At least one sale item is required.');
            }

            $targetCustomerId = (int) ($input['customer_id'] ?? $sale->customer_id);
            $customerCheck = Customer::withoutGlobalScopes()
                ->where('tenant_id', $saleTenantId)
                ->whereKey($targetCustomerId)
                ->first();
            if (! $customerCheck) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($targetCustomerId !== (int) $sale->customer_id && $customerCheck->is_active !== null && ! (bool) $customerCheck->is_active) {
                throw new UnprocessableEntityHttpException('Cannot assign sale to an archived customer.');
            }

            $beforeSnapshot = $sale->only(['customer_id', 'warehouse_id', 'grand_total', 'paid_amount', 'payment_status', 'status']);
            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);
            $saleItemIds = $sale->saleItems()->pluck('id')->toArray();
            $saleItmOldIds = [];
            foreach ($input['sale_items'] as $key => $saleItem) {
                $stockService->assertPositiveQuantity($saleItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                if (array_key_exists('warehouse_id', $saleItem) && $saleItem['warehouse_id'] !== null && $saleItem['warehouse_id'] !== '') {
                    if (! is_numeric($saleItem['warehouse_id']) || (int) $saleItem['warehouse_id'] !== (int) $sale->warehouse_id) {
                        throw new UnprocessableEntityHttpException('Sale item warehouse_id must match the sale warehouse_id.');
                    }
                }
                $product = $this->resolveTenantScopedProduct((int) ($saleItem['product_id'] ?? 0), null, $saleTenantId);
                $stockService->assertSupportedUnitParity($product, $saleItem['sale_unit'] ?? null, 'sale');

                if (isset($product->quantity_limit) && $saleItem['quantity'] > $product->quantity_limit) {
                    throw new UnprocessableEntityHttpException('Please enter less than ' . $product->quantity_limit . ' quantity of ' . $product->name . ' product.');
                }

                //get different ids & update
                $saleItmOldIds[$key] = $saleItem['sale_item_id'] ?? null;
                $saleItemArray = Arr::only($saleItem, [
                    'sale_item_id',
                    'product_id',
                    'product_price',
                    'net_unit_price',
                    'tax_type',
                    'tax_value',
                    'tax_amount',
                    'discount_type',
                    'discount_value',
                    'discount_amount',
                    'sale_unit',
                    'quantity',
                    'sub_total',
                ]);
                if (! is_null($saleItemArray['sale_item_id'] ?? null)) {
                    $this->updateItem($saleItemArray, $sale->warehouse_id, $sale);
                }
                //create new product items
                if (is_null($saleItemArray['sale_item_id'] ?? null)) {
                    if ($product->is_active !== null && ! (bool) $product->is_active) {
                        throw new UnprocessableEntityHttpException("Product '{$product->name}' is archived and cannot be sold.");
                    }
                    $saleItem = $this->calculationSaleItems($saleItem, $product);
                    $costResult = app(\App\Services\InventoryCostingService::class)->consumeFifo(
                        (int) $sale->warehouse_id,
                        (int) $saleItem['product_id'],
                        (float) $saleItem['quantity']
                    );
                    $saleItem['product_cost'] = $costResult['unit_cost'];
                    $saleItemArray = Arr::only($saleItem, [
                        'product_id',
                        'price_type',
                        'product_price',
                        'product_cost',
                        'net_unit_price',
                        'tax_type',
                        'tax_value',
                        'tax_amount',
                        'discount_type',
                        'discount_value',
                        'discount_amount',
                        'sale_unit',
                        'quantity',
                        'sub_total',
                    ]);
                    $sale->saleItems()->create($saleItemArray);
                    $stockService->decrease(
                        (int) $sale->warehouse_id,
                        (int) $saleItem['product_id'],
                        (float) $saleItem['quantity'],
                        'sale_update_add',
                        Sale::class,
                        (int) $sale->id,
                        $costResult['unit_cost'] ?? ((float) $product->product_cost)
                    );
                }
            }
            $removeItemIds = array_diff($saleItemIds, $saleItmOldIds);
            //delete remove product
            if (! empty(array_values($removeItemIds))) {
                $costingService = app(\App\Services\InventoryCostingService::class);
                foreach ($removeItemIds as $removeItemId) {
                    // remove quantity manage storage
                    $oldProduct = $sale->saleItems()->whereKey($removeItemId)->first();
                    if (! $oldProduct) {
                        continue;
                    }
                    $costingService->restoreLayer(
                        (int) $sale->warehouse_id,
                        (int) $oldProduct->product_id,
                        (float) $oldProduct->quantity,
                        $oldProduct->product_cost !== null ? (float) $oldProduct->product_cost : null,
                        'sale_update_reversal',
                        (int) $sale->id,
                        (int) $oldProduct->id,
                        now(),
                        $sale->tenant_id
                    );
                    $stockService->reverse(
                        (int) $sale->warehouse_id,
                        (int) $oldProduct->product_id,
                        (float) $oldProduct->quantity,
                        'sale_update_reversal',
                        Sale::class,
                        (int) $sale->id,
                        $oldProduct->product_cost !== null ? (float) $oldProduct->product_cost : null,
                        'Sale item removed (' . ($sale->reference_code ?? ('#' . $sale->id)) . ')'
                    );
                }
                $sale->saleItems()->whereIn('id', array_values($removeItemIds))->delete();
            }
            $sale = $this->updateSaleCalculation($input, $id);
            if (\Illuminate\Support\Facades\Schema::hasTable('lifecycle_audit_logs') && \Illuminate\Support\Facades\Auth::check()) {
                $rawReason = $input['reason'] ?? null;
                $normalizedReason = is_string($rawReason) ? trim($rawReason) : '';
                $auditReason = $normalizedReason !== '' ? $normalizedReason : 'Sale controlled correction';

                app(\App\Services\Lifecycle\LifecycleAuditService::class)->record(
                    entityType: 'sale',
                    entityId: $sale->id,
                    action: \App\Services\Lifecycle\LifecycleAction::CORRECT,
                    actor: \Illuminate\Support\Facades\Auth::user(),
                    tenantId: $sale->tenant_id,
                    entityReference: $sale->reference_code ?? ('#' . $sale->id),
                    reason: $auditReason,
                    beforeValues: $beforeSnapshot,
                    afterValues: $sale->only(['customer_id', 'warehouse_id', 'grand_total', 'paid_amount', 'payment_status', 'status'])
                );
            }
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($sale->tenant_id ? (string) $sale->tenant_id : null);
            DB::commit();

            $this->generateSaleBarcodeSafely($sale, $sale->reference_code);

            return $sale;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function updateItem($saleItem, $warehouseId, ?Sale $sale = null): bool
    {
        try {
            $saleProduct = $this->resolveTenantScopedProduct((int) ($saleItem['product_id'] ?? 0), null, $sale?->tenant_id ? (string) $sale->tenant_id : null);
            $saleItem = $this->calculationSaleItems($saleItem, $saleProduct);
            // SEC-A2: Resolve SaleItem strictly through the authorized parent Sale
            $oldItem = $sale
                ? $sale->saleItems()->whereKey($saleItem['sale_item_id'])->first()
                : SaleItem::whereKey($saleItem['sale_item_id'])->whereHas('sale')->first();
            if (! $oldItem) {
                throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Sale item not found.');
            }
            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);
            /** @var \App\Services\InventoryCostingService $costingService */
            $costingService = app(\App\Services\InventoryCostingService::class);
            $newQty = $stockService->assertPositiveQuantity($saleItem['quantity'] ?? null, 'Quantity must be greater than zero.');
            $oldQty = (float) $oldItem->quantity;
            $preservedCost = $oldItem->product_cost !== null
                ? (float) $oldItem->product_cost
                : ($saleItem['product_cost'] ?? null);

            if ($oldQty != $newQty) {
                $delta = $oldQty - $newQty; // positive restores stock, negative deducts additional stock
                if ($delta < 0) {
                    $extraQty = abs($delta);
                    $extraCost = $costingService->consumeFifo((int) $warehouseId, (int) $saleItem['product_id'], $extraQty);
                    $baseCost = $preservedCost ?? (float) ($extraCost['unit_cost'] ?? 0);
                    $saleItem['product_cost'] = round((($baseCost * $oldQty) + $extraCost['total_cost']) / $newQty, 6);
                } else {
                    $costingService->restoreLayer(
                        (int) $warehouseId,
                        (int) $saleItem['product_id'],
                        $delta,
                        $preservedCost !== null ? (float) $preservedCost : null,
                        'sale_update_reversal',
                        (int) ($sale?->id ?? $oldItem->sale_id),
                        (int) $oldItem->id,
                        now(),
                        $sale?->tenant_id
                    );
                    $saleItem['product_cost'] = $preservedCost;
                }

                $stockService->applyDelta(
                    (int) $warehouseId,
                    (int) $saleItem['product_id'],
                    $delta,
                    $delta > 0 ? 'sale_update_reversal' : 'sale_update_sub',
                    Sale::class,
                    (int) ($sale?->id ?? $oldItem->sale_id),
                    $saleItem['product_cost'] !== null ? (float) $saleItem['product_cost'] : null
                );
            } else {
                $saleItem['product_cost'] = $preservedCost;
            }
            unset($saleItem['sale_item_id'], $saleItem['sale_id']);
            $oldItem->update($saleItem);

            return true;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function updateSaleCalculation($input, $id)
    {
        $sale = Sale::findOrFail($id);
        $subTotalAmount = $sale->saleItems()->sum('sub_total');

        $orderDiscount = (float) ($input['discount'] ?? 0);
        if ($orderDiscount < 0) {
            throw new UnprocessableEntityHttpException('Discount amount cannot be negative.');
        }
        if ($orderDiscount > $subTotalAmount) {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        $input['grand_total'] = $subTotalAmount - $orderDiscount;
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        if ($taxRate > 100 || $taxRate < 0) {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;

        $input['grand_total'] += $input['tax_amount'];

        $shipping = (float) ($input['shipping'] ?? 0);
        if ($shipping > $input['grand_total'] || $shipping < 0) {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $input['grand_total'] += $shipping;
        $input['discount'] = $orderDiscount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;

        $sale->first();
        $saleExistGrandTotal = $sale->grand_total;

        if ($input['payment_status'] == Sale::UNPAID) {
            $input['paid_amount'] = null;
            $input['received_amount'] = 0;
            $input['payment_type'] = null;
            SalesPayment::whereSaleId($sale->id)->delete();
        } else {
            $paymentDetails = $input['payment_details'] ?? [];
            $totalAmount = 0.0;
            $tenantId = (string) ($sale->tenant_id ?? Auth::user()?->tenant_id ?? '');
            if (! empty($paymentDetails) && is_array($paymentDetails)) {
                $newPaymentIds = [];
                foreach ($paymentDetails as $paymentDetail) {
                    if (! is_array($paymentDetail)) {
                        continue;
                    }
                    $rawAmount = (float) ($paymentDetail['amount'] ?? 0);
                    if ($rawAmount < 0 || ! is_finite($rawAmount)) {
                        throw new UnprocessableEntityHttpException('Payment amounts cannot be negative.');
                    }
                    if ($rawAmount == 0.0) {
                        continue;
                    }
                    $methodId = $this->resolveValidatedSalePaymentMethodId($paymentDetail['payment_type'] ?? null, $tenantId);
                    if (! empty($paymentDetail['id'])) {
                        // SEC-A2: Resolve SalesPayment strictly through parent Sale (never reassign foreign payments)
                        $existingPayment = $sale->payments()->whereKey($paymentDetail['id'])->first();
                        if (! $existingPayment) {
                            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Sales payment not found.');
                        }
                        $existingPayment->update([
                            'reference' => $paymentDetail['reference'] ?? null,
                            'payment_date' => $paymentDetail['date'] ?? Carbon::now(),
                            'amount' => $rawAmount,
                            'received_amount' => (float) ($input['grand_total'] ?? 0),
                            'payment_type' => $methodId,
                        ]);
                        $newPaymentIds[] = $existingPayment->id;
                    } else {
                        $payment = SalesPayment::create([
                            'sale_id' => $sale->id,
                            'reference' => $paymentDetail['reference'] ?? null,
                            'payment_date' => $paymentDetail['date'] ?? Carbon::now(),
                            'amount' => $rawAmount,
                            'received_amount' => (float) ($input['grand_total'] ?? 0),
                            'payment_type' => $methodId,
                        ]);
                        $newPaymentIds[] = $payment->id;
                    }
                    $totalAmount += $rawAmount;
                }
                SalesPayment::whereSaleId($sale->id)->whereNotIn('id', $newPaymentIds)->delete();
            }
            $input['paid_amount'] = $totalAmount;
            $input['payment_type'] = SalesPayment::whereSaleId($sale->id)->latest()->first()->payment_type ?? null;
            if (round($totalAmount, 2) >= round($input['grand_total'], 2)) {
                $input['payment_status'] = Sale::PAID;
            } else {
                $input['payment_status'] = Sale::PARTIAL_PAID;
            }
        }

        $saleInputArray = Arr::only($input, [
            'customer_id',
            'warehouse_id',
            'tax_rate',
            'tax_amount',
            'discount',
            'discount_type',
            'discount_value',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'payment_type',
            'note',
            'date',
            'status',
            'payment_status',
        ]);
        $sale->update($saleInputArray);
        \App\Services\ProfitCalculationService::invalidateCacheForTenant($sale->tenant_id ? (string) $sale->tenant_id : null);

        return $sale;
    }

    /**
     * Resolve and validate a payment method ID from scalar or {value} object within tenant scope.
     */
    private function resolveValidatedSalePaymentMethodId(mixed $rawPaymentType, string $tenantId): int
    {
        $raw = is_array($rawPaymentType) ? ($rawPaymentType['value'] ?? null) : $rawPaymentType;
        if (is_bool($raw)) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }
        $methodId = null;
        if (is_int($raw) && $raw > 0) {
            $methodId = $raw;
        } elseif (is_string($raw) && preg_match('/^\d+$/', $raw) === 1 && (int) $raw > 0) {
            $methodId = (int) $raw;
        }
        if ($methodId === null) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        $query = PaymentMethod::query()->whereKey($methodId);
        if ($tenantId !== '' && Schema::hasColumn('payment_methods', 'tenant_id')) {
            $query->withoutGlobalScope('tenant')->where('tenant_id', $tenantId);
        }
        if (! $query->exists()) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        return $methodId;
    }

    /**
     * @param $input
     */
    private function generateSaleBarcodeSafely(Sale $sale, ?string $referenceCode): void
    {
        if (empty($referenceCode)) {
            return;
        }

        $sale['barcode_image_url'] = Storage::url('sales/barcode-' . $referenceCode . '.png');

        try {
            $this->generateBarcode($referenceCode);
        } catch (\Throwable $e) {
            Log::warning('Sale barcode generation failed after commit: ' . $e->getMessage(), [
                'sale_id' => $sale->id,
                'reference_code' => $referenceCode,
            ]);
        }
    }

    public function generateBarcode($code): bool
    {
        $generator = new BarcodeGeneratorPNG();
        $barcodeType = $generator::TYPE_CODE_128;

        Storage::disk(config('app.media_disc'))->put(
            'sales/barcode-' . $code . '.png',
            $generator->getBarcode($code, $barcodeType, 4, 70)
        );

        return true;
    }
}
