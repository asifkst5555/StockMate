<?php

namespace App\Repositories;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class QuotationRepository
 */
class QuotationRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'note',
        'created_at',
        'reference_code',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'received_amount',
        'note',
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
        return Quotation::class;
    }

    public function storeQuotation($input): Quotation
    {
        try {
            DB::beginTransaction();

            $items = $input['quotation_items'] ?? [];
            if (empty($items) || ! is_array($items)) {
                throw new UnprocessableEntityHttpException('At least one quotation item is required.');
            }

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $whQuery = Warehouse::withoutGlobalScopes()->whereKey((int) ($input['warehouse_id'] ?? 0));
            if ($activeTenantId !== '') {
                $whQuery->where('tenant_id', $activeTenantId);
            }
            $warehouse = $whQuery->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            $tenantId = $activeTenantId !== '' ? $activeTenantId : (string) ($warehouse->tenant_id ?? '');
            if ($tenantId === '') {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to create a quotation.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $customer = Customer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey((int) ($input['customer_id'] ?? 0))
                ->first();
            if (! $customer) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($customer->is_active !== null && ! (bool) $customer->is_active) {
                throw new UnprocessableEntityHttpException('Cannot create quotation for an archived customer.');
            }

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            foreach ($items as $quotationItem) {
                $stockService->assertPositiveQuantity($quotationItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                $product = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) ($quotationItem['product_id'] ?? 0))
                    ->first();
                if (! $product) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                if ($product->is_active !== null && ! (bool) $product->is_active) {
                    throw new UnprocessableEntityHttpException("Product '{$product->name}' is archived and cannot be quoted.");
                }
                $stockService->assertSupportedUnitParity($product, $quotationItem['sale_unit'] ?? null, 'sale');
            }

            $input['date'] = $input['date'] ?? date('Y/m/d');
            $input['note'] = $input['note'] ?? ($input['notes'] ?? null);
            $quotationInputArray = Arr::only($input, [
                'customer_id',
                'warehouse_id',
                'tax_rate',
                'tax_amount',
                'discount',
                'shipping',
                'grand_total',
                'received_amount',
                'paid_amount',
                'note',
                'date',
                'status',
            ]);

            /** @var Quotation $quotation */
            $quotation = Quotation::create($quotationInputArray);
            $quotation = $this->storeQuotationItems($quotation, $input);

            DB::commit();

            return $quotation;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function storeQuotationItems($quotation, $input)
    {
        foreach ($input['quotation_items'] as $quotationItem) {
            $item = $this->calculationQuotationItems($quotationItem);
            $quotationItem = new QuotationItem($item);
            $quotation->quotationItems()->save($quotationItem);
        }

        $subTotalAmount = (float) $quotation->quotationItems()->sum('sub_total');
        $discount = (float) ($input['discount'] ?? 0);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        $shipping = (float) ($input['shipping'] ?? 0);

        if ($discount >= 0 && $discount <= $subTotalAmount) {
            $input['grand_total'] = $subTotalAmount - $discount;
        } else {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        if ($taxRate <= 100 && $taxRate >= 0) {
            $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['grand_total'] += $input['tax_amount'];
        if ($shipping <= $input['grand_total'] && $shipping >= 0) {
            $input['grand_total'] += $shipping;
        } else {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $input['discount'] = $discount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;
        $input['reference_code'] = 'QA_111' . $quotation->id;
        $quotation->update(Arr::only($input, [
            'tax_rate',
            'tax_amount',
            'discount',
            'shipping',
            'grand_total',
            'reference_code',
        ]));

        return $quotation;
    }

    /**
     * @return mixed
     */
    public function calculationQuotationItems($quotationItem)
    {
        $validator = Validator::make($quotationItem, QuotationItem::$rules);
        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        $qty = (float) ($quotationItem['quantity'] ?? 0);
        if ($qty <= 0) {
            throw new UnprocessableEntityHttpException('Quantity must be greater than zero.');
        }

        $productPrice = (float) ($quotationItem['product_price'] ?? 0);
        $discountType = (int) ($quotationItem['discount_type'] ?? Sale::FIXED);
        $discountValue = (float) ($quotationItem['discount_value'] ?? 0);
        $rawTaxType = $quotationItem['tax_type'] ?? null;
        $taxType = $rawTaxType !== null ? (int) $rawTaxType : null;
        $taxValue = (float) ($quotationItem['tax_value'] ?? 0);

        //discount calculation
        $perItemDiscountAmount = 0;
        $quotationItem['product_price'] = $productPrice;
        $quotationItem['net_unit_price'] = $productPrice;
        $quotationItem['discount_type'] = $discountType;
        $quotationItem['discount_value'] = $discountValue;
        $quotationItem['tax_type'] = $taxType;
        $quotationItem['tax_value'] = $taxValue;

        if ($discountType == Sale::PERCENTAGE) {
            if ($discountValue <= 100 && $discountValue >= 0) {
                $quotationItem['discount_amount'] = ($discountValue * $productPrice / 100) * $qty;
                $perItemDiscountAmount = $quotationItem['discount_amount'] / $qty;
                $quotationItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException('Please enter discount value between 0 to 100.');
            }
        } elseif ($discountType == Sale::FIXED) {
            if ($discountValue <= $productPrice && $discountValue >= 0) {
                $quotationItem['discount_amount'] = $discountValue * $qty;
                $perItemDiscountAmount = $quotationItem['discount_amount'] / $qty;
                $quotationItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException("Please enter  discount's value between product's price.");
            }
        }

        //tax calculation
        $perItemTaxAmount = 0;
        if ($taxType === null) {
            $quotationItem['tax_amount'] = 0;
        } elseif ($taxValue <= 100 && $taxValue >= 0) {
            if ($taxType == Sale::EXCLUSIVE) {
                $quotationItem['tax_amount'] = (($quotationItem['net_unit_price'] * $taxValue) / 100) * $qty;
                $perItemTaxAmount = $quotationItem['tax_amount'] / $qty;
            } elseif ($taxType == Sale::INCLUSIVE) {
                $quotationItem['tax_amount'] = ($quotationItem['net_unit_price'] * $taxValue) / (100 + $taxValue) * $qty;
                $perItemTaxAmount = $quotationItem['tax_amount'] / $qty;
                $quotationItem['net_unit_price'] -= $perItemTaxAmount;
            }
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100 ');
        }
        $quotationItem['sub_total'] = ($quotationItem['net_unit_price'] + $perItemTaxAmount) * $qty;

        return $quotationItem;
    }

    /**
     * @return mixed
     */
    public function updateQuotation($input, $id)
    {
        try {
            DB::beginTransaction();
            $quotation = Quotation::whereKey($id)->lockForUpdate()->firstOrFail();

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $quotationTenantId = (string) ($quotation->tenant_id ?? '');
            if ($quotationTenantId === '' || ($activeTenantId !== '' && $quotationTenantId !== $activeTenantId)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            }

            if (in_array((string) ($quotation->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed quotation.');
            }
            if ((bool) $quotation->is_sale_created) {
                throw new UnprocessableEntityHttpException('Cannot edit a quotation that has already been converted to a sale.');
            }

            $items = $input['quotation_items'] ?? [];
            if (empty($items) || ! is_array($items)) {
                throw new UnprocessableEntityHttpException('At least one quotation item is required.');
            }

            $targetWarehouseId = (int) ($input['warehouse_id'] ?? $quotation->warehouse_id);
            $warehouse = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $quotationTenantId)
                ->whereKey($targetWarehouseId)
                ->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($targetWarehouseId !== (int) $quotation->warehouse_id && $warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $targetCustomerId = (int) ($input['customer_id'] ?? $quotation->customer_id);
            $customer = Customer::withoutGlobalScopes()
                ->where('tenant_id', $quotationTenantId)
                ->whereKey($targetCustomerId)
                ->first();
            if (! $customer) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($targetCustomerId !== (int) $quotation->customer_id && $customer->is_active !== null && ! (bool) $customer->is_active) {
                throw new UnprocessableEntityHttpException('Cannot assign quotation to an archived customer.');
            }

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            $quotationItemIds = QuotationItem::whereQuotationId($quotation->id)->pluck('id')->toArray();
            $quotationItmOldIds = [];
            foreach ($items as $key => $quotationItem) {
                $stockService->assertPositiveQuantity($quotationItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                $product = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $quotationTenantId)
                    ->whereKey((int) ($quotationItem['product_id'] ?? 0))
                    ->first();
                if (! $product) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                $stockService->assertSupportedUnitParity($product, $quotationItem['sale_unit'] ?? null, 'sale');

                $editItemId = $quotationItem['quotation_item_id'] ?? null;
                $quotationItmOldIds[$key] = $editItemId;
                $quotationItemArray = Arr::only($quotationItem, [
                    'quotation_item_id',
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
                if (! is_null($editItemId)) {
                    $this->updateItem($quotationItemArray, $targetWarehouseId, $quotation);
                } else {
                    if ($product->is_active !== null && ! (bool) $product->is_active) {
                        throw new UnprocessableEntityHttpException("Product '{$product->name}' is archived and cannot be quoted.");
                    }
                    $quotationItem = $this->calculationQuotationItems($quotationItem);
                    $quotationItemArray = Arr::only($quotationItem, [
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
                    $quotation->quotationItems()->create($quotationItemArray);
                }
            }
            $removeItemIds = array_diff($quotationItemIds, array_filter($quotationItmOldIds, static fn ($v) => ! is_null($v)));
            //delete remove product
            if (! empty(array_values($removeItemIds))) {
                $quotation->quotationItems()->whereIn('id', array_values($removeItemIds))->delete();
            }
            $input['note'] = $input['note'] ?? ($input['notes'] ?? $quotation->note);
            $quotation = $this->updateQuotationCalculation($input, $quotation);
            DB::commit();

            return $quotation;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function updateQuotationCalculation($input, $id)
    {
        $quotation = $id instanceof Quotation ? $id : Quotation::findOrFail($id);
        $subTotalAmount = (float) $quotation->quotationItems()->sum('sub_total');
        $discount = (float) ($input['discount'] ?? 0);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        $shipping = (float) ($input['shipping'] ?? 0);

        if ($discount > $subTotalAmount || $discount < 0) {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        $input['grand_total'] = $subTotalAmount - $discount;
        if ($taxRate > 100 || $taxRate < 0) {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;

        $input['grand_total'] += $input['tax_amount'];

        if ($shipping > $input['grand_total'] || $shipping < 0) {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $input['grand_total'] += $shipping;
        $input['discount'] = $discount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;

        $quotationInputArray = Arr::only($input, [
            'customer_id',
            'warehouse_id',
            'tax_rate',
            'tax_amount',
            'discount',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'note',
            'date',
            'status',
        ]);
        $quotation->update($quotationInputArray);

        return $quotation;
    }

    public function updateItem($quotationItem, $warehouseId, ?Quotation $quotation = null): bool
    {
        try {
            $quotationItem = $this->calculationQuotationItems($quotationItem);
            $item = $quotation
                ? $quotation->quotationItems()->whereKey($quotationItem['quotation_item_id'])->first()
                : QuotationItem::whereKey($quotationItem['quotation_item_id'])->whereHas('quotation')->first();
            if (! $item) {
                throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Quotation item not found.');
            }
            unset($quotationItem['quotation_item_id'], $quotationItem['quotation_id']);
            $item->update($quotationItem);

            return true;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
