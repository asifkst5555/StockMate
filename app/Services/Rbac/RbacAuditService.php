<?php

namespace App\Services\Rbac;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RbacAuditService
{
    public function log(
        string $eventType,
        ?User $actor = null,
        ?int $targetRoleId = null,
        ?int $targetUserId = null,
        ?int $ownerUserId = null,
        ?int $storeId = null,
        ?string $tenantId = null,
        array $payload = []
    ): void {
        if (! Schema::hasTable('rbac_audit_logs')) {
            return;
        }

        DB::table('rbac_audit_logs')->insert([
            'tenant_id' => $tenantId ?? $actor?->tenant_id,
            'owner_user_id' => $ownerUserId,
            'store_id' => $storeId,
            'actor_user_id' => $actor?->id,
            'event_type' => $eventType,
            'target_role_id' => $targetRoleId,
            'target_user_id' => $targetUserId,
            'payload_json' => empty($payload) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }
}
