<?php

namespace App\Services\Lifecycle;

use App\Models\LifecycleApprovalRequest;
use App\Models\POSRegister;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ApprovalWorkflowService
{
    public function requiresApproval(string $entityType, Model $record, string $action, User $actor, array $payload = []): bool
    {
        if (! Schema::hasTable('lifecycle_approval_requests')) {
            return false;
        }

        // Super Admin and Root Account Owner bypass maker-checker queuing unless explicitly forced in payload
        if (empty($payload['force_approval']) && $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
            return false;
        }

        // Closed POS register sale reversal ALWAYS requires supervisor approval for non-owners
        if ($entityType === 'sale' && $action === LifecycleAction::REVERSE && $this->isSaleInClosedRegister($record)) {
            return true;
        }

        $tenantId = (string) ($record->tenant_id ?? $actor->tenant_id ?? '');
        $globalEnabled = (bool) config('lifecycle.approval_workflow_enabled', false);
        $storeSettingEnabled = $this->getTenantBooleanSetting($tenantId, 'lifecycle_approval_enabled', $globalEnabled);

        if (! $storeSettingEnabled && empty($payload['force_approval'])) {
            return false;
        }

        return in_array($action, [
            LifecycleAction::REVERSE,
            LifecycleAction::VOID,
            LifecycleAction::HARD_DELETE,
        ], true) && in_array($entityType, [
            'sale',
            'sale_return',
            'sales_payment',
            'purchase',
            'purchase_return',
            'adjustment',
            'transfer',
            'expense',
            'store',
            'user',
        ], true);
    }

    public function createRequest(
        string $entityType,
        Model $record,
        string $action,
        User $actor,
        array $payload = []
    ): LifecycleApprovalRequest {
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw new UnprocessableEntityHttpException('A reason is required to request approval for this operation.');
        }

        $tenantId = $record->tenant_id ?? $actor->tenant_id;
        $storeId = $tenantId && Schema::hasTable('stores')
            ? Store::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->value('id')
            : null;

        $stateHash = $this->computeTargetStateHash($record);
        $hours = max(1, (int) config('lifecycle.approval_expiration_hours', 72));

        $actorRole = null;
        try {
            $eff = $actor->resolveEffectiveRoleCached();
            $actorRole = implode(',', $eff['role_names'] ?? []);
        } catch (\Throwable) {
        }

        $existing = LifecycleApprovalRequest::where('tenant_id', $tenantId)
            ->where('entity_type', $entityType)
            ->where('entity_id', (int) $record->getKey())
            ->where('action', $action)
            ->where('status', LifecycleApprovalRequest::STATUS_PENDING)
            ->first();

        if ($existing) {
            throw new ConflictHttpException('An approval request is already pending for this record and action.');
        }

        $sanitizedPayload = app(AuditPayloadSanitizer::class)->sanitize($payload) ?? [];

        return LifecycleApprovalRequest::create([
            'tenant_id' => $tenantId,
            'store_id' => $storeId ? (int) $storeId : null,
            'entity_type' => $entityType,
            'entity_id' => (int) $record->getKey(),
            'entity_reference' => $this->resolveReference($record),
            'action' => $action,
            'payload_json' => $sanitizedPayload,
            'reason' => mb_substr($reason, 0, 500),
            'target_state_hash' => $stateHash,
            'status' => LifecycleApprovalRequest::STATUS_PENDING,
            'requested_by' => (int) $actor->id,
            'requested_role' => $actorRole ?: null,
            'expires_at' => now()->addHours($hours),
        ]);
    }

    public function assertCanReview(LifecycleApprovalRequest $request, User $reviewer): void
    {
        $isAdminOrSuper = $reviewer->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
        if (! $isAdminOrSuper && ! $reviewer->can('approve_sensitive_operations')) {
            throw new AuthorizationException('You do not have permission to approve or reject sensitive lifecycle operations.');
        }

        if (! $reviewer->hasRole(Role::SUPER_ADMIN) && (string) $request->tenant_id !== (string) $reviewer->tenant_id) {
            throw new AuthorizationException('Cross-tenant approval actions are forbidden.');
        }

        if ((int) $request->requested_by === (int) $reviewer->id) {
            throw new UnprocessableEntityHttpException('Maker-checker policy forbids approving or rejecting your own request.');
        }

        if ($request->status !== LifecycleApprovalRequest::STATUS_PENDING) {
            throw new ConflictHttpException("Approval request is already {$request->status}.");
        }

        if ($request->expires_at && $request->expires_at->isPast()) {
            $request->update(['status' => LifecycleApprovalRequest::STATUS_EXPIRED]);
            throw new ConflictHttpException('Approval request has expired. Please submit a new request.');
        }
    }

    public function assertTargetStateUnchanged(LifecycleApprovalRequest $request, Model $record): void
    {
        if (! $request->target_state_hash) {
            return;
        }

        $currentHash = $this->computeTargetStateHash($record);
        if (! hash_equals($request->target_state_hash, $currentHash)) {
            throw new ConflictHttpException('The target record changed after the approval request was submitted. Please review and submit a new request.');
        }
    }

    public function computeTargetStateHash(Model $record): string
    {
        $fields = [
            'id' => $record->getKey(),
            'updated_at' => (string) ($record->updated_at ?? ''),
            'status' => $record->status ?? null,
            'payment_status' => $record->payment_status ?? null,
            'lifecycle_state' => $record->lifecycle_state ?? null,
            'grand_total' => $record->grand_total ?? ($record->amount ?? null),
            'is_active' => $record->is_active ?? null,
        ];

        return hash('sha256', json_encode($fields));
    }

    public function isSaleInClosedRegister(Model $sale): bool
    {
        if (! Schema::hasTable('pos_register') || ! $sale->user_id || ! $sale->created_at) {
            return false;
        }

        return POSRegister::withoutGlobalScope('tenant')
            ->where('tenant_id', $sale->tenant_id)
            ->where('user_id', $sale->user_id)
            ->whereNotNull('closed_at')
            ->where('created_at', '<=', $sale->created_at)
            ->where('closed_at', '>=', $sale->created_at)
            ->exists();
    }

    private function getTenantBooleanSetting(string $tenantId, string $key, bool $default): bool
    {
        if ($tenantId === '' || ! Schema::hasTable('settings')) {
            return $default;
        }

        $val = Setting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->value('value');

        if ($val === null) {
            return $default;
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    private function resolveReference(Model $record): ?string
    {
        foreach (['reference_code', 'reference', 'code', 'name', 'email', 'title'] as $attr) {
            if (! empty($record->{$attr})) {
                return mb_substr((string) $record->{$attr}, 0, 191);
            }
        }

        return '#' . $record->getKey();
    }
}
