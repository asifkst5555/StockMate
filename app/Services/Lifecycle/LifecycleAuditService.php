<?php

namespace App\Services\Lifecycle;

use App\Models\LifecycleAuditLog;
use App\Models\Store;
use App\Models\User;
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
        ?string $correlationId = null
    ): ?LifecycleAuditLog {
        if (! Schema::hasTable('lifecycle_audit_logs')) {
            return null;
        }

        $resolvedTenantId = $tenantId ?? $actor?->tenant_id;
        $resolvedStoreId = $storeId ?? $this->resolveStoreId($resolvedTenantId);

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
        $corrId = $correlationId ?: ($request?->header('X-Correlation-ID') ?: (string) Str::uuid());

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
            'related_transaction_ids' => $relatedTransactionIds,
            'approval_request_id' => $approvalRequestId,
            'approved_by_user_id' => $approvedBy?->id,
            'approved_by_role' => $approverRole ?: null,
            'correlation_id' => $corrId,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    private function resolveStoreId(?string $tenantId): ?int
    {
        if (! $tenantId || ! Schema::hasTable('stores')) {
            return null;
        }

        $id = Store::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->value('id');

        return $id ? (int) $id : null;
    }
}
