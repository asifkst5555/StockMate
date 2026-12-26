<?php

namespace App\Repositories;

use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalesPayment;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SalesPaymentRepository
 */
class SalesPaymentRepository extends BaseRepository
{
    private const MUTABLE_PAYMENT_FIELDS = [
        'payment_date',
        'payment_type',
        'amount',
        'received_amount',
        'reference',
    ];

    /**
     * @var string[]
     */
    protected $fieldSearchable = [
        'payment_date',
        'payment_type',
        'amount',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'sale_id',
        'payment_date',
        'payment_type',
        'amount',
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
        return SalesPayment::class;
    }

    private function validatePaymentMethod(mixed $rawPaymentType, string $tenantId): int
    {
        if (is_bool($rawPaymentType)) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }
        $methodId = null;
        if (is_int($rawPaymentType) && $rawPaymentType > 0) {
            $methodId = $rawPaymentType;
        } elseif (is_string($rawPaymentType) && preg_match('/^\d+$/', $rawPaymentType) === 1 && (int) $rawPaymentType > 0) {
            $methodId = (int) $rawPaymentType;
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
     * @return mixed
     */
    public function storeSalePayment($input, $sale)
    {
        try {
            DB::beginTransaction();

            $lockedSale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (in_array((string) ($lockedSale->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot record a payment on a voided or reversed sale.');
            }

            $tenantId = (string) ($lockedSale->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $safeInput = Arr::only((array) $input, self::MUTABLE_PAYMENT_FIELDS);
            $paymentMethodId = $this->validatePaymentMethod($safeInput['payment_type'] ?? null, $tenantId);

            $payAmount = isset($safeInput['amount']) ? (float) $safeInput['amount'] : 0.0;
            if ($payAmount <= 0 || ! is_finite($payAmount)) {
                throw new UnprocessableEntityHttpException('Payment amount must be greater than zero.');
            }

            $existAmount = (float) SalesPayment::whereSaleId($lockedSale->id)->sum('amount');
            $saleAmount = (float) $lockedSale->grand_total;
            $paidAmount = $existAmount + $payAmount;

            $paymentStatus = $paidAmount >= $saleAmount ? Sale::PAID : Sale::PARTIAL_PAID;

            $safeInput['payment_type'] = $paymentMethodId;
            $safeInput['sale_id'] = $lockedSale->id;
            $safeInput['amount'] = $payAmount;
            $salePayment = SalesPayment::create($safeInput);

            $lockedSale->update([
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'payment_type' => $paymentMethodId,
            ]);

            DB::commit();

            return $salePayment;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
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
    public function updateSalePayment($input, $salesPayment)
    {
        try {
            DB::beginTransaction();

            $lockedSale = Sale::whereKey($salesPayment->sale_id)->lockForUpdate()->firstOrFail();
            if (in_array((string) ($lockedSale->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot modify a payment on a voided or reversed sale.');
            }

            $tenantId = (string) ($lockedSale->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $safeInput = Arr::only((array) $input, self::MUTABLE_PAYMENT_FIELDS);
            if (array_key_exists('payment_type', $safeInput)) {
                $safeInput['payment_type'] = $this->validatePaymentMethod($safeInput['payment_type'], $tenantId);
            }

            $payAmount = isset($safeInput['amount']) ? (float) $safeInput['amount'] : (float) $salesPayment->amount;
            if ($payAmount <= 0 || ! is_finite($payAmount)) {
                throw new UnprocessableEntityHttpException('Payment amount must be greater than zero.');
            }
            $safeInput['amount'] = $payAmount;

            $existAmount = (float) $lockedSale->payments()->sum('amount');
            $saleAmount = (float) $lockedSale->grand_total;
            $paidAmount = ($existAmount - (float) $salesPayment->amount) + $payAmount;

            $paymentStatus = $paidAmount >= $saleAmount ? Sale::PAID : Sale::PARTIAL_PAID;

            $salesPayment->update($safeInput);

            $lockedSale->update([
                'payment_type' => $lockedSale->payments()->latest()->first()->payment_type ?? null,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
            ]);

            DB::commit();

            return $salesPayment;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
