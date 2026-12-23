<?php

namespace App\Repositories;

use App\Models\Permission;
use Illuminate\Support\Str;
use App\Models\Subscription;
use Illuminate\Support\Facades\Auth;

/**
 * Class PermissionRepository
 */
class PermissionRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'display_name',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'name',
        'description',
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
        return Permission::class;
    }

    public function getPermission($perPage)
    {
        $user = Auth::user();
        $restrictedPermissions = $user
            ? app(\App\Services\PlanFeatureService::class)->getRestrictedPermissions($user)
            : [];

        $managePermissions = $this->model
            ->where('name', 'like', 'manage_%')
            ->whereNotIn('name', $restrictedPermissions)
            ->get();

        $allPermissions = Permission::all(['id', 'name']);

        $managePermissions->each(function ($permission) use ($allPermissions) {
            $module = Str::after($permission->name, 'manage_');

            $childPermissions = collect(['edit', 'create', 'view', 'delete'])->map(function ($action) use ($module, $allPermissions) {
                $name = "{$action}_{$module}";
                $match = $allPermissions->firstWhere('name', $name);

                if ($match) {
                    return [
                        'id' => $match->id,
                        'name' => $name,
                        'selected' => false,
                    ];
                }
                return null;
            })->filter()->values();

            $permission->child_permissions = $childPermissions;
        });

        return $managePermissions;

    }

    /**
     * Return standalone granular permissions (such as report analytics & export flags)
     * that do not map cleanly to a single view/create/edit/delete row.
     *
     * @return array<int, array{id: int, name: string, display_name: string, category: string}>
     */
    public function getExtraGranularPermissions(): array
    {
        $user = Auth::user();
        $restrictedPermissions = $user
            ? app(\App\Services\PlanFeatureService::class)->getRestrictedPermissions($user)
            : [];

        $reportGranularNames = [
            'view_operational_reports',
            'view_sales_reports',
            'view_profit_loss_reports',
            'view_cost_margin_reports',
            'view_stock_valuation_reports',
            'view_warehouse_valuation_reports',
            'view_customer_supplier_reports',
            'export_custom_reports',
        ];

        return Permission::query()
            ->whereIn('name', $reportGranularNames)
            ->whereNotIn('name', $restrictedPermissions)
            ->orderBy('id')
            ->get(['id', 'name', 'display_name'])
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'name' => $p->name,
                'display_name' => $p->display_name ?: $p->name,
                'category' => \App\Services\Rbac\RoleTemplateRegistry::categorizePermission((string) $p->name),
            ])
            ->values()
            ->all();
    }
}
