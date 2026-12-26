<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Atomic, tenant- and user-scoped Idempotency-Key guard for POS/Sales checkout (Phase C1.7).
 *
 * Guarantees:
 * - Requires a Cache store implementing LockProvider (never silently degrades to non-atomic).
 * - Prevents duplicate sales, duplicate payments, and double stock deduction under concurrent
 *   double-submits, network retries, or post-commit failures before HTTP response completion.
 * - Releases the key cleanly on pre-commit validation/server errors so corrected retries succeed.
 * - Verifies tenant & user ownership on every replay.
 */
class SaleIdempotencyService
{
    private const LOCK_TTL_SECONDS = 120;
    private const RECORD_TTL_SECONDS = 86400; // 24 hours

    /**
     * Validate and normalize an optional Idempotency-Key header.
     */
    public function normalizeKey(?string $rawKey): ?string
    {
        if ($rawKey === null) {
            return null;
        }

        $key = trim($rawKey);
        if ($key === '') {
            return null;
        }

        if (strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9_\-\.:]+$/', $key)) {
            throw new UnprocessableEntityHttpException('Invalid Idempotency-Key header format.');
        }

        return $key;
    }

    /**
     * Compute a deterministic SHA-256 hash of the checkout payload to detect key reuse with a different cart.
     */
    public function computePayloadHash(array $input): string
    {
        $canonical = [
            'customer_id' => $input['customer_id'] ?? null,
            'warehouse_id' => $input['warehouse_id'] ?? null,
            'discount' => (float) ($input['discount'] ?? 0),
            'tax_rate' => (float) ($input['tax_rate'] ?? 0),
            'shipping' => (float) ($input['shipping'] ?? 0),
            'payment_status' => $input['payment_status'] ?? null,
            'status' => $input['status'] ?? null,
            'received_amount' => isset($input['received_amount']) ? (float) $input['received_amount'] : null,
            'tendered_amount' => isset($input['tendered_amount']) ? (float) $input['tendered_amount'] : null,
            'change_amount' => isset($input['change_amount']) ? (float) $input['change_amount'] : null,
            'sale_items' => array_map(static function ($item) {
                return [
                    'product_id' => $item['product_id'] ?? null,
                    'quantity' => (float) ($item['quantity'] ?? 0),
                    'product_price' => isset($item['product_price']) ? (float) $item['product_price'] : null,
                    'discount_type' => $item['discount_type'] ?? null,
                    'discount_value' => (float) ($item['discount_value'] ?? 0),
                    'tax_type' => $item['tax_type'] ?? null,
                    'tax_value' => (float) ($item['tax_value'] ?? 0),
                ];
            }, is_array($input['sale_items'] ?? null) ? $input['sale_items'] : []),
            'payment_details' => array_map(static function ($detail) {
                return [
                    'amount' => (float) ($detail['amount'] ?? 0),
                    'tendered_amount' => isset($detail['tendered_amount']) ? (float) $detail['tendered_amount'] : null,
                    'payment_type' => $detail['payment_type']['value'] ?? ($detail['payment_type'] ?? null),
                ];
            }, is_array($input['payment_details'] ?? null) ? $input['payment_details'] : []),
            'tendered_denominations' => is_array($input['tendered_denominations'] ?? null) ? $input['tendered_denominations'] : null,
            'denomination_breakdown' => is_array($input['denomination_breakdown'] ?? null) ? $input['denomination_breakdown'] : null,
            'change_denominations' => is_array($input['change_denominations'] ?? null) ? $input['change_denominations'] : null,
        ];

        return hash('sha256', json_encode($canonical));
    }

    /**
     * Compute a deterministic SHA-256 hash of a purchase creation payload to detect key reuse with different data.
     */
    public function computePurchasePayloadHash(array $input): string
    {
        $canonical = [
            'supplier_id' => isset($input['supplier_id']) ? (int) $input['supplier_id'] : null,
            'warehouse_id' => isset($input['warehouse_id']) ? (int) $input['warehouse_id'] : null,
            'date' => $input['date'] ?? null,
            'discount' => (float) ($input['discount'] ?? 0),
            'tax_rate' => (float) ($input['tax_rate'] ?? 0),
            'shipping' => (float) ($input['shipping'] ?? 0),
            'payment_status' => isset($input['payment_status']) && $input['payment_status'] !== '' ? (int) $input['payment_status'] : null,
            'payment_type' => isset($input['payment_type']) && $input['payment_type'] !== '' ? (int) $input['payment_type'] : null,
            'paid_amount' => isset($input['paid_amount']) && $input['paid_amount'] !== '' ? (float) $input['paid_amount'] : null,
            'partial_amount' => isset($input['partial_amount']) && $input['partial_amount'] !== '' ? (float) $input['partial_amount'] : null,
            'received_amount' => isset($input['received_amount']) && $input['received_amount'] !== '' ? (float) $input['received_amount'] : null,
            'status' => isset($input['status']) ? (int) $input['status'] : null,
            'purchase_items' => array_map(static function ($item) {
                return [
                    'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                    'quantity' => (float) ($item['quantity'] ?? 0),
                    'product_cost' => isset($item['product_cost']) ? (float) $item['product_cost'] : null,
                    'discount_type' => $item['discount_type'] ?? null,
                    'discount_value' => (float) ($item['discount_value'] ?? 0),
                    'tax_type' => $item['tax_type'] ?? null,
                    'tax_value' => (float) ($item['tax_value'] ?? 0),
                    'purchase_unit' => isset($item['purchase_unit']) && $item['purchase_unit'] !== '' ? (int) $item['purchase_unit'] : null,
                ];
            }, is_array($input['purchase_items'] ?? null) ? $input['purchase_items'] : []),
        ];

        return hash('sha256', json_encode($canonical));
    }

    /**
     * Execute a sale creation callback under an atomic tenant+user-scoped idempotency lock.
     *
     * @param  callable(): Sale  $createSaleCallback  Must return the committed Sale model.
     * @param  callable(Sale): void|null  $afterCommitCallback  Optional post-commit side effects (e.g., hold cleanup).
     * @return array{sale: Sale, replayed: bool}
     */
    public function execute(
        User $user,
        string $idempotencyKey,
        array $input,
        callable $createSaleCallback,
        ?callable $afterCommitCallback = null
    ): array {
        $result = $this->executeGuarded(
            $user,
            'pos_sale_idempotency',
            $idempotencyKey,
            $this->computePayloadHash($input),
            Sale::class,
            'sale_id',
            'Checkout',
            $createSaleCallback,
            $afterCommitCallback
        );

        return ['sale' => $result['entity'], 'replayed' => $result['replayed']];
    }

    /**
     * Execute a purchase creation callback under the same atomic tenant+user-scoped idempotency lock.
     *
     * @param  callable(): Purchase  $createPurchaseCallback
     * @return array{purchase: Purchase, replayed: bool}
     */
    public function executePurchase(
        User $user,
        string $idempotencyKey,
        array $input,
        callable $createPurchaseCallback,
        ?callable $afterCommitCallback = null
    ): array {
        $result = $this->executeGuarded(
            $user,
            'purchase_idempotency',
            $idempotencyKey,
            $this->computePurchasePayloadHash($input),
            Purchase::class,
            'purchase_id',
            'Purchase',
            $createPurchaseCallback,
            $afterCommitCallback
        );

        return ['purchase' => $result['entity'], 'replayed' => $result['replayed']];
    }

    /**
     * Execute a supplier payment ledger mutation returning PurchasePayment under atomic idempotency lock.
     *
     * @param  callable(): PurchasePayment  $callback
     * @return array{payment: PurchasePayment, replayed: bool}
     */
    public function executeSupplierPayment(
        User $user,
        string $idempotencyKey,
        array $payload,
        callable $callback,
        string $scopePrefix = 'supplier_payment_idempotency'
    ): array {
        ksort($payload);
        $result = $this->executeGuarded(
            $user,
            $scopePrefix,
            $idempotencyKey,
            hash('sha256', json_encode($payload)),
            PurchasePayment::class,
            'payment_id',
            'SupplierPayment',
            $callback
        );

        return ['payment' => $result['entity'], 'replayed' => $result['replayed']];
    }

    /**
     * Execute a supplier allocation ledger mutation returning PurchasePaymentAllocation under atomic idempotency lock.
     *
     * @param  callable(): PurchasePaymentAllocation  $callback
     * @return array{allocation: PurchasePaymentAllocation, replayed: bool}
     */
    public function executeSupplierAllocation(
        User $user,
        string $idempotencyKey,
        array $payload,
        callable $callback,
        string $scopePrefix = 'supplier_alloc_idempotency'
    ): array {
        ksort($payload);
        $result = $this->executeGuarded(
            $user,
            $scopePrefix,
            $idempotencyKey,
            hash('sha256', json_encode($payload)),
            PurchasePaymentAllocation::class,
            'allocation_id',
            'SupplierAllocation',
            $callback
        );

        return ['allocation' => $result['entity'], 'replayed' => $result['replayed']];
    }

    /**
     * Shared atomic LockProvider + tenant/user-scoped idempotency execution engine.
     *
     * @return array{entity: mixed, replayed: bool}
     */
    private function executeGuarded(
        User $user,
        string $scopePrefix,
        string $idempotencyKey,
        string $payloadHash,
        string $modelClass,
        string $idField,
        string $label,
        callable $createCallback,
        ?callable $afterCommitCallback = null
    ): array {
        $store = Cache::getStore();
        if (! $store instanceof LockProvider) {
            throw new ServiceUnavailableHttpException(
                null,
                'Atomic idempotency locking is unavailable for the configured cache driver.'
            );
        }

        $tenantId = (string) ($user->tenant_id ?? 'global');
        $userId = (int) $user->id;
        $scopeHash = hash('sha256', $idempotencyKey);
        $recordKey = "{$scopePrefix}:{$tenantId}:{$userId}:{$scopeHash}";
        $lockKey = "{$scopePrefix}_lock:{$tenantId}:{$userId}:{$scopeHash}";

        $lock = Cache::lock($lockKey, self::LOCK_TTL_SECONDS);
        if (! $lock->get()) {
            throw new ConflictHttpException("{$label} request is already being processed. Please wait.");
        }

        $ownerToken = Str::random(32);
        $committed = false;

        try {
            $existing = Cache::get($recordKey);
            if (is_array($existing)) {
                if (($existing['status'] ?? null) === 'processing') {
                    throw new ConflictHttpException("{$label} request is already being processed. Please wait.");
                }

                if (($existing['status'] ?? null) === 'completed') {
                    if (($existing['payload_hash'] ?? '') !== $payloadHash) {
                        throw new ConflictHttpException("Idempotency key has already been used with a different {$label} payload.");
                    }

                    $replayed = $this->resolveAuthorizedReplayEntity($user, $existing, $modelClass, $idField, strtolower($label));

                    return ['entity' => $replayed, 'replayed' => true];
                }
            }

            Cache::put($recordKey, [
                'status' => 'processing',
                'owner_token' => $ownerToken,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'payload_hash' => $payloadHash,
                'started_at' => now()->timestamp,
            ], self::LOCK_TTL_SECONDS * 2);

            $entity = $createCallback();
            $committed = true;

            Cache::put($recordKey, [
                'status' => 'completed',
                $idField => (int) $entity->id,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'payload_hash' => $payloadHash,
                'completed_at' => now()->timestamp,
            ], self::RECORD_TTL_SECONDS);

            if ($afterCommitCallback !== null) {
                $afterCommitCallback($entity);
            }

            return ['entity' => $entity, 'replayed' => false];
        } catch (\Throwable $e) {
            if (! $committed) {
                $current = Cache::get($recordKey);
                if (is_array($current) && ($current['owner_token'] ?? null) === $ownerToken) {
                    Cache::forget($recordKey);
                }
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Verify cached replay ownership against both active tenant and authenticated user.
     */
    private function resolveAuthorizedReplayEntity(
        User $user,
        array $record,
        string $modelClass,
        string $idField,
        string $entityLabel
    ) {
        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $activeTenantId = (string) ($user->tenant_id ?? 'global');
        $entityId = (int) ($record[$idField] ?? 0);

        if (! $isSuperAdmin) {
            if (
                (string) ($record['tenant_id'] ?? '') !== $activeTenantId
                || (int) ($record['user_id'] ?? 0) !== (int) $user->id
            ) {
                throw new ConflictHttpException('Idempotency key replay denied for unauthorized tenant or user.');
            }
        }

        $query = $modelClass::whereKey($entityId);
        if (! $isSuperAdmin) {
            $query->where('tenant_id', $activeTenantId);
        }

        $entity = $query->first();
        if (! $entity) {
            throw new ConflictHttpException("Previously committed {$entityLabel} for this Idempotency-Key is no longer available.");
        }

        return $entity;
    }
}
