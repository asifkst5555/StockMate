<?php

namespace App\Services\Lifecycle;

use App\Models\LifecycleAuditLog;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Models\Transfer;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LifecycleAuditService
{
    public function __construct(private AuditPayloadSanitizer $sanitizer)
    {
    }

    public function record(
        string $entityType,
        int|string $entityId,
        string $action,
        ?User $actor = null,
        ?string $tenantId = null,
        ?int $storeId = null,
        ?string $entityReference = null,
        ?string $reason = null,
        ?array $beforeValues = null,
        ?array $afterValues = null,
        ?array $relatedTransactionIds = null,
        ?int $approvalRequestId = null,
        ?User $approvedBy = null,
        ?string $correlationId = null,
        ?Model $record = null
    ): ?LifecycleAuditLog {
        if (! Schema::hasTable('lifecycle_audit_logs')) {
            return null;
        }

        $resolvedTenantId = $tenantId ?? $actor?->tenant_id;
        $resolvedStoreId = $storeId ?? $this->resolveStoreId($resolvedTenantId, $record, $actor);

        $actorRole = null;
        if ($actor) {
            try {
                $effective = $actor->resolveEffectiveRoleCached();
                $actorRole = implode(',', $effective['role_names'] ?? []);
            } catch (\Throwable) {
                $actorRole = null;
            }
        }

        $approverRole = null;
        if ($approvedBy) {
            try {
                $effApprover = $approvedBy->resolveEffectiveRoleCached();
                $approverRole = implode(',', $effApprover['role_names'] ?? []);
            } catch (\Throwable) {
                $approverRole = null;
            }
        }

        $request = app()->bound('request') ? request() : null;
        $corrId = $this->resolveCorrelationId($correlationId);

        return LifecycleAuditLog::create([
            'tenant_id' => $resolvedTenantId,
            'store_id' => $resolvedStoreId,
            'actor_user_id' => $actor?->id,
            'actor_name' => $actor ? trim(($actor->first_name ?? '') . ' ' . ($actor->last_name ?? '')) : 'System',
            'actor_role' => $actorRole ?: null,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'entity_reference' => $entityReference,
            'action' => $action,
            'reason' => $reason !== null ? mb_substr(trim($reason), 0, 500) : null,
            'before_values' => $this->sanitizer->sanitize($beforeValues),
            'after_values' => $this->sanitizer->sanitize($afterValues),
            'related_transaction_ids' => $this->sanitizer->sanitize($relatedTransactionIds),
            'approval_request_id' => $approvalRequestId,
            'approved_by_user_id' => $approvedBy?->id,
            'approved_by_role' => $approverRole ?: null,
            'correlation_id' => $corrId,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    public function resolveCorrelationId(?string $correlationId = null): string
    {
        if ($correlationId !== null && trim($correlationId) !== '') {
            return trim($correlationId);
        }

        $request = app()->bound('request') ? request() : null;
        $headerCorrId = $request?->header('X-Correlation-ID');
        if (is_string($headerCorrId) && trim($headerCorrId) !== '') {
            return mb_substr(trim($headerCorrId), 0, 64);
        }

        return (string) Str::uuid();
    }

    /**
     * Resolve accurate store attribution without arbitrarily picking a tenant's first store.
     */
    public function resolveStoreId(?string $tenantId, ?Model $record = null, ?User $actor = null): ?int
    {
        if (! Schema::hasTable('stores')) {
            return null;
        }

        if ($record instanceof Store) {
            return (int) $record->getKey();
        }

        if ($record) {
            $directStoreId = $record->getAttribute('store_id');
            if (! empty($directStoreId) && is_numeric($directStoreId)) {
                return (int) $directStoreId;
            }

            $warehouseId = $this->resolveRecordWarehouseId($record);
            if ($warehouseId && Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'store_id')) {
                $warehouseStoreId = Warehouse::withoutGlobalScope('tenant')
                    ->whereKey($warehouseId)
                    ->value('store_id');
                if (! empty($warehouseStoreId) && is_numeric($warehouseStoreId)) {
                    return (int) $warehouseStoreId;
                }
            }

            if ($record instanceof User) {
                $userStoreId = $this->resolveUnambiguousUserStoreId((int) $record->id, $tenantId);
                if ($userStoreId !== null) {
                    return $userStoreId;
                }
            }
        }

        if ($actor) {
            $actorStoreId = $this->resolveUnambiguousUserStoreId((int) $actor->id, $tenantId);
            if ($actorStoreId !== null) {
                return $actorStoreId;
            }
        }

        if (! $tenantId) {
            return null;
        }

        // Only auto-resolve by tenant when there is a single unambiguous store for the tenant.
        $storeIds = Store::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->limit(2)
            ->pluck('id');

        if ($storeIds->count() === 1) {
            return (int) $storeIds->first();
        }

        return null;
    }

    private function resolveRecordWarehouseId(Model $record): ?int
    {
        $warehouseId = $record->getAttribute('warehouse_id');
        if (! empty($warehouseId) && is_numeric($warehouseId)) {
            return (int) $warehouseId;
        }

        if ($record instanceof Transfer) {
            $fromWh = $record->getAttribute('from_warehouse_id');
            if (! empty($fromWh) && is_numeric($fromWh)) {
                return (int) $fromWh;
            }
            $toWh = $record->getAttribute('to_warehouse_id');
            if (! empty($toWh) && is_numeric($toWh)) {
                return (int) $toWh;
            }
        }

        if ($record instanceof SalesPayment && ! empty($record->sale_id) && Schema::hasTable('sales')) {
            $saleWh = Sale::withoutGlobalScope('tenant')
                ->whereKey((int) $record->sale_id)
                ->value('warehouse_id');
            if (! empty($saleWh) && is_numeric($saleWh)) {
                return (int) $saleWh;
            }
        }

        $saleId = $record->getAttribute('sale_id');
        if (! empty($saleId) && Schema::hasTable('sales')) {
            $saleWh = Sale::withoutGlobalScope('tenant')
                ->whereKey((int) $saleId)
                ->value('warehouse_id');
            if (! empty($saleWh) && is_numeric($saleWh)) {
                return (int) $saleWh;
            }
        }

        $purchaseId = $record->getAttribute('purchase_id');
        if (! empty($purchaseId) && Schema::hasTable('purchases')) {
            $purchaseWh = Purchase::withoutGlobalScope('tenant')
                ->whereKey((int) $purchaseId)
                ->value('warehouse_id');
            if (! empty($purchaseWh) && is_numeric($purchaseWh)) {
                return (int) $purchaseWh;
            }
        }

        return null;
    }

    private function resolveUnambiguousUserStoreId(int $userId, ?string $tenantId): ?int
    {
        $userStoreTable = (new UserStore())->getTable();
        if (! Schema::hasTable($userStoreTable)) {
            return null;
        }

        $assignedStoreIds = UserStore::where('user_id', $userId)
            ->pluck('store_id')
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($assignedStoreIds->isEmpty()) {
            return null;
        }

        $query = Store::withoutGlobalScope('tenant')->whereIn('id', $assignedStoreIds->all());
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $matching = $query->limit(2)->pluck('id');
        if ($matching->count() === 1) {
            return (int) $matching->first();
        }

        return null;
    }
}
