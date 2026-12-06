<?php

namespace App\Services\Saas;

use App\Models\SaasEntitlementAuditLog;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ModuleRegistryService
{
    public function listModules()
    {
        return SaasModule::with(['features.dependencies', 'planEntitlements'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function createModule(array $data, User $actor, ?string $ip = null): SaasModule
    {
        return DB::transaction(function () use ($data, $actor, $ip) {
            $module = SaasModule::create($data);
            $this->logAudit($actor, 'module_created', 'saas_module', (string) $module->id, null, $module->toArray(), null, $ip);

            return $module->load('features');
        });
    }

    public function updateModule(SaasModule $module, array $data, User $actor, ?string $ip = null): SaasModule
    {
        return DB::transaction(function () use ($module, $data, $actor, $ip) {
            $previous = $module->toArray();
            $module->update($data);
            $this->logAudit($actor, 'module_updated', 'saas_module', (string) $module->id, $previous, $module->fresh()->toArray(), null, $ip);

            return $module->fresh('features');
        });
    }

    public function toggleModuleActive(SaasModule $module, User $actor, ?string $ip = null): SaasModule
    {
        if ($module->is_core && $module->is_active) {
            throw new DomainException('Core platform modules cannot be deactivated.');
        }

        return DB::transaction(function () use ($module, $actor, $ip) {
            $previous = ['is_active' => $module->is_active];
            $module->is_active = ! $module->is_active;
            $module->save();
            $this->logAudit($actor, 'module_toggled', 'saas_module', (string) $module->id, $previous, ['is_active' => $module->is_active], null, $ip);

            return $module->fresh('features');
        });
    }

    public function listFeatures()
    {
        return SaasFeature::with(['module', 'dependencies', 'dependents'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function createFeature(array $data, User $actor, ?string $ip = null): SaasFeature
    {
        return DB::transaction(function () use ($data, $actor, $ip) {
            $feature = SaasFeature::create($data);
            $this->logAudit($actor, 'feature_created', 'saas_feature', (string) $feature->id, null, $feature->toArray(), null, $ip);

            return $feature->load(['module', 'dependencies']);
        });
    }

    public function updateFeature(SaasFeature $feature, array $data, User $actor, ?string $ip = null): SaasFeature
    {
        return DB::transaction(function () use ($feature, $data, $actor, $ip) {
            $previous = $feature->toArray();
            $feature->update($data);
            $this->logAudit($actor, 'feature_updated', 'saas_feature', (string) $feature->id, $previous, $feature->fresh()->toArray(), null, $ip);

            return $feature->fresh(['module', 'dependencies']);
        });
    }

    public function toggleFeatureActive(SaasFeature $feature, User $actor, ?string $ip = null): SaasFeature
    {
        return DB::transaction(function () use ($feature, $actor, $ip) {
            $previous = ['is_active' => $feature->is_active];
            $feature->is_active = ! $feature->is_active;
            $feature->save();
            $this->logAudit($actor, 'feature_toggled', 'saas_feature', (string) $feature->id, $previous, ['is_active' => $feature->is_active], null, $ip);

            return $feature->fresh(['module', 'dependencies']);
        });
    }

    /**
     * Sync feature dependencies with strict self-loop and circular dependency detection.
     *
     * @param  int[]  $dependencyIds
     */
    public function syncFeatureDependencies(SaasFeature $feature, array $dependencyIds, User $actor, ?string $ip = null): SaasFeature
    {
        $cleanIds = array_values(array_unique(array_map('intval', $dependencyIds)));

        if (in_array((int) $feature->id, $cleanIds, true)) {
            throw new DomainException('A feature cannot depend on itself.');
        }

        // Check for circular dependencies via DFS
        foreach ($cleanIds as $depId) {
            if ($this->createsCycle((int) $feature->id, $depId)) {
                throw new DomainException('Circular feature dependency detected.');
            }
        }

        return DB::transaction(function () use ($feature, $cleanIds, $actor, $ip) {
            $previous = $feature->dependencies()->pluck('saas_features.id')->all();
            $feature->dependencies()->sync($cleanIds);
            $this->logAudit(
                $actor,
                'feature_dependencies_updated',
                'saas_feature',
                (string) $feature->id,
                ['dependency_ids' => $previous],
                ['dependency_ids' => $cleanIds],
                null,
                $ip
            );

            return $feature->fresh(['module', 'dependencies']);
        });
    }

    private function createsCycle(int $targetFeatureId, int $candidateDepId): bool
    {
        $visited = [];
        $stack = [$candidateDepId];

        while (! empty($stack)) {
            $current = array_pop($stack);
            if ($current === $targetFeatureId) {
                return true;
            }
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;

            $nextIds = DB::table('saas_feature_dependencies')
                ->where('feature_id', $current)
                ->pluck('depends_on_feature_id')
                ->all();

            foreach ($nextIds as $nextId) {
                if (! isset($visited[(int) $nextId])) {
                    $stack[] = (int) $nextId;
                }
            }
        }

        return false;
    }

    public function logAudit(
        ?User $actor,
        string $action,
        string $targetType,
        ?string $targetId,
        ?array $previousState,
        ?array $newState,
        ?string $reason = null,
        ?string $ip = null
    ): void {
        SaasEntitlementAuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'previous_state' => $previousState,
            'new_state' => $newState,
            'reason' => $reason,
            'ip_address' => $ip,
        ]);
    }
}
