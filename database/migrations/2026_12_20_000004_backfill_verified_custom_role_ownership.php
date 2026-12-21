<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const SNAPSHOT_EVENT = 'role_ownership_backfill_snapshot';

    private const APPLIED_EVENT = 'role_ownership_backfill_applied';

    private const SKIPPED_EVENT = 'role_ownership_backfill_skipped';

    public function up(): void
    {
        $this->assertPrerequisites();

        $roles = DB::table('roles')
            ->select(['id', 'name', 'tenant_id', 'owner_user_id', 'store_id', 'guard_name', 'is_system', 'is_system_preset'])
            ->orderBy('id')
            ->get();

        $candidates = $roles->filter(function ($role) {
            if ($role->owner_user_id !== null) {
                return false;
            }
            if ((bool) ($role->is_system ?? false) || (bool) ($role->is_system_preset ?? false)) {
                return false;
            }
            $normalized = strtolower(trim((string) $role->name));

            return ! in_array($normalized, ['superadmin', 'admin'], true);
        })->values();

        if ($candidates->isEmpty()) {
            return;
        }

        $storesById = DB::table('stores')
            ->select(['id', 'tenant_id', 'user_id'])
            ->get()
            ->keyBy('id');

        $storesByTenant = $storesById
            ->filter(fn ($s) => $s->tenant_id !== null && $s->tenant_id !== '')
            ->groupBy('tenant_id');

        $existingUserIds = DB::table('users')
            ->select(['id', 'tenant_id'])
            ->get()
            ->keyBy('id');

        $assignmentsByRole = DB::table('model_has_roles')
            ->where('model_type', 'App\\Models\\User')
            ->whereIn('role_id', $candidates->pluck('id')->all())
            ->get()
            ->groupBy('role_id');

        $userStoresByUser = DB::table('user_stores')
            ->select(['user_id', 'store_id'])
            ->get()
            ->groupBy('user_id');

        // Track already-occupied ownership uniqueness tuples from existing backfilled roles
        $occupiedTuples = [];
        foreach ($roles as $existing) {
            if ($existing->owner_user_id === null) {
                continue;
            }
            $tuple = $this->uniquenessTuple(
                (int) $existing->owner_user_id,
                $existing->store_id !== null ? (int) $existing->store_id : null,
                (string) $existing->name,
                (string) $existing->guard_name
            );
            $occupiedTuples[$tuple] = (int) $existing->id;
        }

        $planned = [];
        $skipped = [];

        foreach ($candidates as $role) {
            $tenantId = trim((string) ($role->tenant_id ?? ''));
            if ($tenantId === '') {
                $skipped[] = $this->skipRecord($role, 'MISSING_ROLE_TENANT_ID', []);
                continue;
            }

            $matchingStores = $storesByTenant->get($tenantId, collect());
            if ($matchingStores->count() === 0) {
                $skipped[] = $this->skipRecord($role, 'ORPHANED_ROLE_TENANT_NO_STORE', []);
                continue;
            }
            if ($matchingStores->count() > 1) {
                $skipped[] = $this->skipRecord($role, 'AMBIGUOUS_ROLE_TENANT_MULTIPLE_STORES', $matchingStores->pluck('id')->all());
                continue;
            }

            $sourceStore = $matchingStores->first();
            if ($sourceStore->user_id === null || ! $existingUserIds->has((int) $sourceStore->user_id)) {
                $skipped[] = $this->skipRecord($role, 'ORPHANED_SOURCE_STORE_OWNER', [(int) $sourceStore->id]);
                continue;
            }

            $ownerUserId = (int) $sourceStore->user_id;
            $evidenceStoreIds = [(int) $sourceStore->id];
            $skipReason = null;

            $roleUsers = $assignmentsByRole->get($role->id, collect());
            foreach ($roleUsers as $mhr) {
                $uid = (int) $mhr->model_id;
                $user = $existingUserIds->get($uid);
                if (! $user) {
                    $skipReason = 'ORPHANED_MODEL_HAS_ROLES_USER';
                    break;
                }

                $userHasStoreEvidence = false;
                $userTenant = trim((string) ($user->tenant_id ?? ''));
                if ($userTenant !== '') {
                    $userStoresByT = $storesByTenant->get($userTenant, collect());
                    if ($userStoresByT->count() !== 1) {
                        $skipReason = 'AMBIGUOUS_ASSIGNED_USER_TENANT_STORE';
                        break;
                    }
                    $activeStore = $userStoresByT->first();
                    if ((int) $activeStore->user_id !== $ownerUserId) {
                        $skipReason = 'CROSS_OWNER_ASSIGNED_USER_ACTIVE_STORE';
                        break;
                    }
                    $evidenceStoreIds[] = (int) $activeStore->id;
                    $userHasStoreEvidence = true;
                }

                $memberships = $userStoresByUser->get($uid, collect());
                foreach ($memberships as $us) {
                    $memberStore = $storesById->get((int) $us->store_id);
                    if (! $memberStore) {
                        $skipReason = 'ORPHANED_USER_STORES_REFERENCE';
                        break 2;
                    }
                    if ((int) $memberStore->user_id !== $ownerUserId) {
                        $skipReason = 'CROSS_OWNER_USER_STORES_MEMBERSHIP';
                        break 2;
                    }
                    $evidenceStoreIds[] = (int) $memberStore->id;
                    $userHasStoreEvidence = true;
                }

                if (! $userHasStoreEvidence) {
                    $skipReason = 'UNRESOLVED_ASSIGNED_USER_STORE';
                    break;
                }
            }

            if ($skipReason !== null) {
                $skipped[] = $this->skipRecord($role, $skipReason, array_values(array_unique($evidenceStoreIds)));
                continue;
            }

            $uniqueStoreIds = array_values(array_unique($evidenceStoreIds));
            sort($uniqueStoreIds);

            $isMultiStoreSameOwner = count($uniqueStoreIds) > 1;
            $targetStoreId = $isMultiStoreSameOwner ? null : (int) $sourceStore->id;
            $classification = $isMultiStoreSameOwner ? 'OWNER_GLOBAL_MULTI_STORE' : 'STORE_SPECIFIC_SINGLE_STORE';

            $tuple = $this->uniquenessTuple(
                $ownerUserId,
                $targetStoreId,
                (string) $role->name,
                (string) $role->guard_name
            );

            $planned[] = [
                'role_id' => (int) $role->id,
                'name' => (string) $role->name,
                'guard_name' => (string) $role->guard_name,
                'tenant_id' => $role->tenant_id,
                'before_owner_user_id' => $role->owner_user_id,
                'before_store_id' => $role->store_id,
                'owner_user_id' => $ownerUserId,
                'store_id' => $targetStoreId,
                'classification' => $classification,
                'evidence_store_ids' => $uniqueStoreIds,
                'tuple' => $tuple,
            ];
        }

        // Detect collisions against already-backfilled rows and among planned rows themselves
        $tupleGroups = [];
        foreach ($planned as $idx => $item) {
            $tupleGroups[$item['tuple']][] = $idx;
        }

        $safeUpdates = [];
        foreach ($planned as $idx => $item) {
            $tuple = $item['tuple'];
            $collidesExisting = array_key_exists($tuple, $occupiedTuples);
            $collidesSibling = count($tupleGroups[$tuple]) > 1;

            if ($collidesExisting || $collidesSibling) {
                $skipped[] = [
                    'role_id' => $item['role_id'],
                    'name' => $item['name'],
                    'guard_name' => $item['guard_name'],
                    'tenant_id' => $item['tenant_id'],
                    'reason' => $collidesExisting ? 'COLLISION_WITH_EXISTING_OWNED_ROLE' : 'COLLISION_AMONG_CANDIDATE_ROLES',
                    'target_owner_user_id' => $item['owner_user_id'],
                    'target_store_id' => $item['store_id'],
                    'evidence_store_ids' => $item['evidence_store_ids'],
                ];
                continue;
            }

            $safeUpdates[] = $item;
        }

        DB::transaction(function () use ($safeUpdates, $skipped): void {
            $now = now();

            // Mandatory audit snapshot before any role update executes
            DB::table('rbac_audit_logs')->insert([
                'tenant_id' => null,
                'owner_user_id' => null,
                'store_id' => null,
                'actor_user_id' => null,
                'event_type' => self::SNAPSHOT_EVENT,
                'target_role_id' => null,
                'target_user_id' => null,
                'payload_json' => json_encode([
                    'migration' => '2026_12_20_000004_backfill_verified_custom_role_ownership',
                    'planned_updates' => array_map(fn ($u) => array_diff_key($u, ['tuple' => true]), $safeUpdates),
                    'skipped_roles' => $skipped,
                ], JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
            ]);

            foreach ($safeUpdates as $item) {
                DB::table('roles')
                    ->where('id', $item['role_id'])
                    ->whereNull('owner_user_id')
                    ->update([
                        'owner_user_id' => $item['owner_user_id'],
                        'store_id' => $item['store_id'],
                    ]);

                DB::table('rbac_audit_logs')->insert([
                    'tenant_id' => $item['tenant_id'],
                    'owner_user_id' => $item['owner_user_id'],
                    'store_id' => $item['store_id'],
                    'actor_user_id' => null,
                    'event_type' => self::APPLIED_EVENT,
                    'target_role_id' => $item['role_id'],
                    'target_user_id' => null,
                    'payload_json' => json_encode([
                        'name' => $item['name'],
                        'classification' => $item['classification'],
                        'evidence_store_ids' => $item['evidence_store_ids'],
                        'before_owner_user_id' => $item['before_owner_user_id'],
                        'before_store_id' => $item['before_store_id'],
                    ], JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ]);
            }

            foreach ($skipped as $skip) {
                DB::table('rbac_audit_logs')->insert([
                    'tenant_id' => $skip['tenant_id'] ?? null,
                    'owner_user_id' => $skip['target_owner_user_id'] ?? null,
                    'store_id' => $skip['target_store_id'] ?? null,
                    'actor_user_id' => null,
                    'event_type' => self::SKIPPED_EVENT,
                    'target_role_id' => $skip['role_id'],
                    'target_user_id' => null,
                    'payload_json' => json_encode($skip, JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ]);

                Log::warning('RBAC custom role ownership backfill skipped role due to ambiguity or collision.', $skip);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'owner_user_id') || ! Schema::hasColumn('roles', 'store_id')) {
            return;
        }

        if (! Schema::hasTable('rbac_audit_logs')) {
            return;
        }

        $latestSnapshot = DB::table('rbac_audit_logs')
            ->where('event_type', self::SNAPSHOT_EVENT)
            ->orderByDesc('id')
            ->first();

        if (! $latestSnapshot || empty($latestSnapshot->payload_json)) {
            return;
        }

        $payload = json_decode((string) $latestSnapshot->payload_json, true);
        $applied = is_array($payload) ? ($payload['planned_updates'] ?? []) : [];
        if (empty($applied)) {
            return;
        }

        DB::transaction(function () use ($applied): void {
            $revertedIds = [];
            foreach ($applied as $item) {
                $roleId = $item['role_id'] ?? null;
                $ownerId = $item['owner_user_id'] ?? null;
                if (! $roleId || ! $ownerId) {
                    continue;
                }

                $query = DB::table('roles')
                    ->where('id', (int) $roleId)
                    ->where('owner_user_id', (int) $ownerId);

                if (array_key_exists('store_id', $item) && $item['store_id'] !== null) {
                    $query->where('store_id', (int) $item['store_id']);
                } else {
                    $query->whereNull('store_id');
                }

                $affected = $query->update([
                    'owner_user_id' => $item['before_owner_user_id'] ?? null,
                    'store_id' => $item['before_store_id'] ?? null,
                ]);
                if ($affected > 0) {
                    $revertedIds[] = (int) $roleId;
                }
            }

            if (! empty($revertedIds)) {
                DB::table('rbac_audit_logs')->insert([
                    'tenant_id' => null,
                    'owner_user_id' => null,
                    'store_id' => null,
                    'actor_user_id' => null,
                    'event_type' => 'role_ownership_backfill_reverted',
                    'target_role_id' => null,
                    'target_user_id' => null,
                    'payload_json' => json_encode([
                        'migration' => '2026_12_20_000004_backfill_verified_custom_role_ownership',
                        'reverted_role_ids' => $revertedIds,
                    ], JSON_UNESCAPED_SLASHES),
                    'created_at' => now(),
                ]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function assertPrerequisites(): void
    {
        $requiredTables = ['roles', 'stores', 'users', 'user_stores', 'model_has_roles', 'rbac_audit_logs'];
        foreach ($requiredTables as $table) {
            if (! Schema::hasTable($table)) {
                throw new \RuntimeException("Required RBAC table '{$table}' does not exist; aborting ownership backfill safely.");
            }
        }

        $requiredRoleCols = ['id', 'name', 'tenant_id', 'owner_user_id', 'store_id', 'guard_name', 'is_system', 'is_system_preset'];
        foreach ($requiredRoleCols as $col) {
            if (! Schema::hasColumn('roles', $col)) {
                throw new \RuntimeException("Required column 'roles.{$col}' does not exist (run 2026_12_20_000001 first).");
            }
        }

        foreach (['id', 'tenant_id', 'user_id'] as $col) {
            if (! Schema::hasColumn('stores', $col)) {
                throw new \RuntimeException("Required column 'stores.{$col}' does not exist.");
            }
        }
    }

    private function uniquenessTuple(int $ownerUserId, ?int $storeId, string $name, string $guardName): string
    {
        return $ownerUserId
            . ':' . ($storeId ?? 0)
            . ':' . mb_strtolower(trim($name), 'UTF-8')
            . ':' . mb_strtolower(trim($guardName), 'UTF-8');
    }

    private function skipRecord(object $role, string $reason, array $evidenceStoreIds): array
    {
        return [
            'role_id' => (int) $role->id,
            'name' => (string) $role->name,
            'guard_name' => (string) $role->guard_name,
            'tenant_id' => $role->tenant_id,
            'reason' => $reason,
            'evidence_store_ids' => $evidenceStoreIds,
        ];
    }
};
