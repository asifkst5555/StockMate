<?php

namespace App\Repositories;

use App\Models\Role;
use App\Services\Rbac\RbacAuditService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class RoleRepository
 */
class RoleRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'display_name',
        'created_at',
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
    public function model()
    {
        return Role::class;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Model
     */
    public function storeRole($input)
    {
        try {
            DB::beginTransaction();
            $input['display_name'] = $input['name'];
            $input['guard_name'] = 'web';

            $permissions = $input['resolved_permissions'] ?? $input['permissions'];
            unset($input['resolved_permissions']);

            if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'is_active')) {
                $input['is_active'] = $input['is_active'] ?? true;
            }

            /** @var Role $role */
            $role = Role::create($input);
            $role->syncPermissions($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            app(RbacAuditService::class)->log(
                'role_created',
                Auth::user(),
                (int) $role->id,
                null,
                $role->owner_user_id ? (int) $role->owner_user_id : null,
                $role->store_id ? (int) $role->store_id : null,
                $role->tenant_id,
                ['name' => $role->name, 'permission_count' => count($permissions)]
            );

            DB::commit();

            return $role->load('permissions');
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function updateRole($input, $id)
    {
        try {
            DB::beginTransaction();
            $input['display_name'] = $input['name'];
            $permissions = $input['resolved_permissions'] ?? $input['permissions'];
            unset($input['resolved_permissions']);

            /** @var Role $role */
            $role = Role::withoutGlobalScope('tenant')->findOrFail($id);
            $role->update($input);
            $role->syncPermissions($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            app(RbacAuditService::class)->log(
                'role_updated',
                Auth::user(),
                (int) $role->id,
                null,
                $role->owner_user_id ? (int) $role->owner_user_id : null,
                $role->store_id ? (int) $role->store_id : null,
                $role->tenant_id,
                ['name' => $role->name, 'permission_count' => count($permissions)]
            );

            DB::commit();

            return $role->load('permissions');
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }
}
