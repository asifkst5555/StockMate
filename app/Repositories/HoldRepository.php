<?php

namespace App\Repositories;

use App\Models\Customer;
use App\Models\Hold;
use App\Models\HoldItem;
use App\Models\Product;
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
 * Class HoldRepository
 */
class HoldRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'reference_code',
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
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'reference_code',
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
        return Hold::class;
    }

    public function storeHold($input): Hold
    {
        try {
            DB::beginTransaction();

            $items = $input['hold_items'] ?? [];
            if (empty($items) || ! is_array($items)) {
                throw new UnprocessableEntityHttpException('At least one hold item is required.');
            }

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $warehouseId = (int) ($input['warehouse_id'] ?? 0);
            $whQuery = Warehouse::withoutGlobalScopes()->whereKey($warehouseId);
            if ($activeTenantId !== '') {
                $whQuery->where('tenant_id', $activeTenantId);
            }
            $warehouse = $whQuery->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            $tenantId = $activeTenantId !== '' ? $activeTenantId : (string) ($warehouse->tenant_id ?? '');
            if ($tenantId === '') {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to create a hold.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }
            if (! (bool) ($warehouse->pos_enabled ?? true)) {
                throw new UnprocessableEntityHttpException('The selected warehouse is disabled for POS operations.');
            }

            $customer = Customer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey((int) ($input['customer_id'] ?? 0))
                ->first();
            if (! $customer) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($customer->is_active !== null && ! (bool) $customer->is_active) {
                throw new UnprocessableEntityHttpException('Cannot create hold for an archived customer.');
            }

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            foreach ($items as $holdItem) {
                $stockService->assertPositiveQuantity($holdItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                if (array_key_exists('warehouse_id', $holdItem) && $holdItem['warehouse_id'] !== null && $holdItem['warehouse_id'] !== '') {
                    if (! is_numeric($holdItem['warehouse_id']) || (int) $holdItem['warehouse_id'] !== $warehouseId) {
                        throw new UnprocessableEntityHttpException('Hold item warehouse_id must match the hold warehouse_id.');
                    }
                }
                $product = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) ($holdItem['product_id'] ?? 0))
                    ->first();
                if (! $product) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                if ($product->is_active !== null && ! (bool) $product->is_active) {
                    throw new UnprocessableEntityHttpException("Product '{$product->name}' is archived and cannot be held.");
                }
                $stockService->assertSupportedUnitParity($product, $holdItem['sale_unit'] ?? null, 'sale');
            }

            if (! empty($input['reference_code'])) {
                $existReference = Hold::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('reference_code', $input['reference_code'])
                    ->lockForUpdate()
                    ->first();

                if (! empty($existReference)) {
                    $existReference->holdItems()->delete();
                    $existReference->delete();
                }
            }

            $input['date'] = $input['date'] ?? date('Y/m/d');
            $input['note'] = $input['note'] ?? ($input['notes'] ?? null);
            $holdInputArray = Arr::only($input, [
                'reference_code',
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
                'payment_status',
                'discount_type',
                'discount_value',
            ]);

            /** @var Hold $hold */
            $hold = Hold::create($holdInputArray);

            $hold = $this->storeHoldItems($hold, $input);

            DB::commit();

            return $hold;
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
    public function storeHoldItems($hold, $input)
    {
        foreach ($input['hold_items'] as $holdItem) {
            $item = $this->calculationHoldItems($holdItem);
            $holdItem = new HoldItem($item);
            $hold->holdItems()->save($holdItem);
        }

        $subTotalAmount = (float) $hold->holdItems()->sum('sub_total');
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

        $hold->update(Arr::only($input, [
            'tax_rate',
            'tax_amount',
            'discount',
            'discount_type',
            'discount_value',
            'shipping',
            'grand_total',
        ]));

        return $hold;
    }

    /**
     * @return mixed
     */
    public function calculationHoldItems($holdItem)
    {
        $validator = Validator::make($holdItem, HoldItem::$rules);
        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        $qty = (float) ($holdItem['quantity'] ?? 0);
        if ($qty <= 0) {
            throw new UnprocessableEntityHttpException('Quantity must be greater than zero.');
        }

        $productPrice = (float) ($holdItem['product_price'] ?? 0);
        $discountType = (int) ($holdItem['discount_type'] ?? Sale::FIXED);
        $discountValue = (float) ($holdItem['discount_value'] ?? 0);
        $rawTaxType = $holdItem['tax_type'] ?? null;
        $taxType = $rawTaxType !== null ? (int) $rawTaxType : null;
        $taxValue = (float) ($holdItem['tax_value'] ?? 0);

        //discount calculation
        $perItemDiscountAmount = 0;
        $holdItem['product_price'] = $productPrice;
        $holdItem['net_unit_price'] = $productPrice;
        $holdItem['discount_type'] = $discountType;
        $holdItem['discount_value'] = $discountValue;
        $holdItem['tax_type'] = $taxType;
        $holdItem['tax_value'] = $taxValue;

        if ($discountType == Sale::PERCENTAGE) {
            if ($discountValue <= 100 && $discountValue >= 0) {
                $holdItem['discount_amount'] = ($discountValue * $productPrice / 100) * $qty;
                $perItemDiscountAmount = $holdItem['discount_amount'] / $qty;
                $holdItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException('Please enter discount value between 0 to 100.');
            }
        } elseif ($discountType == Sale::FIXED) {
            if ($discountValue <= $productPrice && $discountValue >= 0) {
                $holdItem['discount_amount'] = $discountValue * $qty;
                $perItemDiscountAmount = $holdItem['discount_amount'] / $qty;
                $holdItem['net_unit_price'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException("Please enter  discount's value between product's price.");
            }
        }

        //tax calculation
        $perItemTaxAmount = 0;
        if ($taxType === null) {
            $holdItem['tax_amount'] = 0;
        } elseif ($taxValue <= 100 && $taxValue >= 0) {
            if ($taxType == Sale::EXCLUSIVE) {
                $holdItem['tax_amount'] = (($holdItem['net_unit_price'] * $taxValue) / 100) * $qty;
                $perItemTaxAmount = $holdItem['tax_amount'] / $qty;
            } elseif ($taxType == Sale::INCLUSIVE) {
                $holdItem['tax_amount'] = ($holdItem['net_unit_price'] * $taxValue) / (100 + $taxValue) * $qty;
                $perItemTaxAmount = $holdItem['tax_amount'] / $qty;
                $holdItem['net_unit_price'] -= $perItemTaxAmount;
            }
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100 ');
        }
        $holdItem['sub_total'] = ($holdItem['net_unit_price'] + $perItemTaxAmount) * $qty;

        return $holdItem;
    }

    /**
     * @return mixed
     */
    public function updateHold($input, $id)
    {
        try {
            DB::beginTransaction();
            $hold = Hold::whereKey($id)->lockForUpdate()->firstOrFail();

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $holdTenantId = (string) ($hold->tenant_id ?? '');
            if ($holdTenantId === '' || ($activeTenantId !== '' && $holdTenantId !== $activeTenantId)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            }

            $items = $input['hold_items'] ?? [];
            if (empty($items) || ! is_array($items)) {
                throw new UnprocessableEntityHttpException('At least one hold item is required.');
            }

            $targetWarehouseId = (int) ($input['warehouse_id'] ?? $hold->warehouse_id);
            $warehouse = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $holdTenantId)
                ->whereKey($targetWarehouseId)
                ->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }
            if (! (bool) ($warehouse->pos_enabled ?? true)) {
                throw new UnprocessableEntityHttpException('The selected warehouse is disabled for POS operations.');
            }

            $targetCustomerId = (int) ($input['customer_id'] ?? $hold->customer_id);
            $customer = Customer::withoutGlobalScopes()
                ->where('tenant_id', $holdTenantId)
                ->whereKey($targetCustomerId)
                ->first();
            if (! $customer) {
                throw new UnprocessableEntityHttpException('Selected customer is invalid for this store.');
            }
            if ($targetCustomerId !== (int) $hold->customer_id && $customer->is_active !== null && ! (bool) $customer->is_active) {
                throw new UnprocessableEntityHttpException('Cannot assign hold to an archived customer.');
            }

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            $holdItemIds = HoldItem::whereHoldId($hold->id)->pluck('id')->toArray();
            $HoldItmOldIds = [];
            foreach ($items as $key => $holdItem) {
                $stockService->assertPositiveQuantity($holdItem['quantity'] ?? null, 'Quantity must be greater than zero.');
                if (array_key_exists('warehouse_id', $holdItem) && $holdItem['warehouse_id'] !== null && $holdItem['warehouse_id'] !== '') {
                    if (! is_numeric($holdItem['warehouse_id']) || (int) $holdItem['warehouse_id'] !== $targetWarehouseId) {
                        throw new UnprocessableEntityHttpException('Hold item warehouse_id must match the hold warehouse_id.');
                    }
                }
                $product = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $holdTenantId)
                    ->whereKey((int) ($holdItem['product_id'] ?? 0))
                    ->first();
                if (! $product) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                $stockService->assertSupportedUnitParity($product, $holdItem['sale_unit'] ?? null, 'sale');

                $editItemId = $holdItem['hold_item_id'] ?? null;
                $HoldItmOldIds[$key] = $editItemId;
                $holdItemArray = Arr::only($holdItem, [
                    'hold_item_id',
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
                    $this->updateItem($holdItemArray, $targetWarehouseId, $hold);
                } else {
                    if ($product->is_active !== null && ! (bool) $product->is_active) {
                        throw new UnprocessableEntityHttpException("Product '{$product->name}' is archived and cannot be held.");
                    }
                    $holdItem = $this->calculationHoldItems($holdItem);
                    $holdItemArray = Arr::only($holdItem, [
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
                    $hold->holdItems()->create($holdItemArray);
                }
            }
            $removeItemIds = array_diff($holdItemIds, array_filter($HoldItmOldIds, static fn ($v) => ! is_null($v)));
            //delete remove product
            if (! empty(array_values($removeItemIds))) {
                $hold->holdItems()->whereIn('id', array_values($removeItemIds))->delete();
            }
            $input['note'] = $input['note'] ?? ($input['notes'] ?? $hold->note);
            $hold = $this->updateHoldCalculation($input, $hold);
            DB::commit();

            return $hold;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function updateItem($holdItem, $warehouseId, ?Hold $hold = null): bool
    {
        try {
            $holdItem = $this->calculationHoldItems($holdItem);

            $item = $hold
                ? $hold->holdItems()->whereKey($holdItem['hold_item_id'])->first()
                : HoldItem::whereKey($holdItem['hold_item_id'])->whereHas('hold')->first();
            if (! $item) {
                throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Hold item not found.');
            }

            unset($holdItem['hold_item_id'], $holdItem['hold_id']);
            $item->update($holdItem);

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
    public function updateHoldCalculation($input, $id)
    {
        $hold = $id instanceof Hold ? $id : Hold::findOrFail($id);
        $subTotalAmount = (float) $hold->holdItems()->sum('sub_total');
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

        $holdInputArray = Arr::only($input, [
            'reference_code',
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
            'note',
            'date',
            'status',
        ]);
        $hold->update($holdInputArray);

        return $hold;
    }
}
