<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Database\Eloquent\Model;

class PartyLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private SubscriptionQuotaService $quotaService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return ['customer', 'supplier'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        $modelClass = $entityType === 'customer' ? Customer::class : Supplier::class;

        return $this->resolveTenantScopedQuery($modelClass, $id, $actor, $lockForUpdate)->first();
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        if ($entityType === 'customer') {
            $this->assertPlanFeature($actor, 'pos_management');
            match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_customers', 'manage_customers']),
                LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['delete_customers', 'manage_customers']),
                LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_customers', 'archive_master_data', 'edit_customers', 'manage_customers']),
                LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_customers', 'restore_master_data', 'edit_customers', 'manage_customers']),
                default => $this->assertAnyPermission($actor, ['edit_customers', 'manage_customers']),
            };

            return;
        }

        $this->assertPlanFeature($actor, 'inventory_management');
        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['view_suppliers', 'manage_suppliers']),
            LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['delete_suppliers', 'manage_suppliers']),
            LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_suppliers', 'archive_master_data', 'edit_suppliers', 'manage_suppliers']),
            LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_suppliers', 'restore_master_data', 'edit_suppliers', 'manage_suppliers']),
            default => $this->assertAnyPermission($actor, ['edit_suppliers', 'manage_suppliers']),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        $quotaResource = $entityType === 'customer'
            ? SubscriptionQuotaService::RESOURCE_CUSTOMERS
            : SubscriptionQuotaService::RESOURCE_SUPPLIERS;

        return $this->handleGenericMasterLifecycle(
            entityType: $entityType,
            record: $record,
            action: $action,
            actor: $actor,
            payload: $payload,
            flagColumn: 'is_active',
            beforeRestoreCallback: function () use ($actor, $quotaResource) {
                $this->quotaService->assertCanCreate($actor, $quotaResource);
            }
        );
    }
}
