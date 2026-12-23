<?php

namespace App\Repositories;

use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class UserRepository
 */
class UserRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'created_at',
        //        'roles.name',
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
        return User::class;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function storeUser($input)
    {
        try {
            DB::beginTransaction();
            $safeUserData = [
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'region' => $input['region'] ?? null,
                'password' => Hash::make($input['password']),
                'email_verified_at' => now(),
                'status' => 1,
            ];
            if (empty($input['role_id']) || ! is_numeric($input['role_id'])) {
                throw new UnprocessableEntityHttpException('A valid role is required.');
            }
            $assignedRole = Role::withoutGlobalScope('tenant')->findOrFail((int) $input['role_id']);
            $resolver = app(\App\Services\Rbac\RoleResolutionService::class);
            if (
                in_array(strtolower((string) $assignedRole->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
                || ! $resolver->isRoleActive($assignedRole)
            ) {
                throw new UnprocessableEntityHttpException('The selected role is inactive, archived, or protected.');
            }
            if (! empty($input['custom_role_spec']) && is_array($input['custom_role_spec'])) {
                $assignedRole = $this->createCustomizedUserRole($input['custom_role_spec'], $resolver);
            }
            $user = $this->create($safeUserData);
            $user->syncRoles([$assignedRole]);
            $user->syncPermissions([]);
            if (isset($input['image']) && ! empty($input['image'])) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc')
                );
            }

            $storeIds = $input['stores'] ?? [];
            if (is_string($storeIds)) {
                $storeIds = array_values(array_filter(array_map('intval', array_map('trim', explode(',', $storeIds)))));
            }
            if (! empty($storeIds)) {
                UserStore::where('user_id', $user->id)->delete();
                foreach ($storeIds as $storeId) {
                    UserStore::create([
                        'user_id' => $user->id,
                        'store_id' => (int) $storeId,
                    ]);
                }

                $store = Store::find($storeIds[0]);
                if ($store) {
                    $user->update([
                        'tenant_id' => $store->tenant_id,
                    ]);
                }
            }

            app(\App\Services\Rbac\RbacAuditService::class)->log(
                'user_role_assigned',
                auth()->user(),
                (int) $assignedRole->id,
                (int) $user->id,
                $assignedRole->owner_user_id ? (int) $assignedRole->owner_user_id : null,
                $assignedRole->store_id ? (int) $assignedRole->store_id : null,
                $user->tenant_id,
                ['role_name' => $assignedRole->name, 'stores' => $storeIds]
            );

            DB::commit();

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function updateUser($input, $id)
    {
        try {
            DB::beginTransaction();
            $user = User::withoutGlobalScope('tenant')->findOrFail($id);
            $safeUserData = array_intersect_key($input, array_flip([
                'first_name',
                'last_name',
                'email',
                'phone',
                'region',
            ]));
            $user->update($safeUserData);

            if (isset($input['role_id']) || ! empty($input['custom_role_spec'])) {
                if (! empty($input['custom_role_spec']) && is_array($input['custom_role_spec'])) {
                    $resolver = app(\App\Services\Rbac\RoleResolutionService::class);
                    $assignedRole = $this->createCustomizedUserRole($input['custom_role_spec'], $resolver);
                } else {
                    $assignedRole = Role::withoutGlobalScope('tenant')->findOrFail((int) $input['role_id']);
                    $resolver = app(\App\Services\Rbac\RoleResolutionService::class);
                    if (
                        in_array(strtolower((string) $assignedRole->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
                        || ! $resolver->isRoleActive($assignedRole)
                    ) {
                        throw new UnprocessableEntityHttpException('The selected role is inactive, archived, or protected.');
                    }
                }
                $user->syncRoles([$assignedRole]);
                $user->syncPermissions([]);

                app(\App\Services\Rbac\RbacAuditService::class)->log(
                    'user_role_changed',
                    auth()->user(),
                    (int) $assignedRole->id,
                    (int) $user->id,
                    $assignedRole->owner_user_id ? (int) $assignedRole->owner_user_id : null,
                    $assignedRole->store_id ? (int) $assignedRole->store_id : null,
                    $user->tenant_id,
                    ['role_name' => $assignedRole->name]
                );
            }
            if (isset($input['image']) && $input['image']) {
                $user['image_url'] = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc'),
                    null,
                    true
                );
            }

            $storeIds = $input['stores'] ?? [];
            if (is_string($storeIds)) {
                $storeIds = array_values(array_filter(array_map('intval', array_map('trim', explode(',', $storeIds)))));
            }
            if (! empty($storeIds)) {
                UserStore::where('user_id', $user->id)->delete();
                foreach ($storeIds as $storeId) {
                    UserStore::create([
                        'user_id' => $user->id,
                        'store_id' => (int) $storeId,
                    ]);
                }

                $currentStoreId = $user->tenant?->store_id;
                if (! $currentStoreId || ! in_array((int) $currentStoreId, $storeIds, true)) {
                    $tenant = MultiTenant::where('store_id', $storeIds[0])->first();
                    if ($tenant) {
                        $user->update([
                            'tenant_id' => $tenant->id,
                        ]);
                    }
                }
            }

            DB::commit();

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return User|\Illuminate\Contracts\Auth\Authenticatable|null
     */
    public function updateUserProfile($input)
    {
        try {
            DB::beginTransaction();
            // SEC-04: Strictly allowlist safe profile fields only
            $safeProfileData = array_intersect_key($input, array_flip([
                'first_name',
                'last_name',
                'email',
                'phone',
            ]));

            $user = Auth::user();
            $user->update($safeProfileData);

            if (! empty($input['image']) && $input['image'] instanceof UploadedFile && $input['image']->isValid()) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc'),
                    null,
                    true
                );
            }
            DB::commit();

            $user->unsetRelation('media');
            $user->load('media');

            return $user;
        } catch (\Exception $e) {
            DB::rollBack();

            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getUsers($perPage)
    {
        $loginUserId = Auth::id();
        $returnAll = request()->get('returnAll') == 'true';

        if (Auth::user()->hasRole(Role::ADMIN)) {
            $userStore = UserStore::where('user_id', $loginUserId)->first();
            $storeUserId = $userStore ? $userStore->store->user_id : $loginUserId;

            $allStoreTenants = Store::where('user_id', $storeUserId)->pluck('tenant_id')->toArray();

            if (!empty($allStoreTenants)) {
                $query = $this->withoutGlobalScope('tenant')
                    ->whereIn('tenant_id', $allStoreTenants);
            } else {
                $query = $this;
            }

            if (!$returnAll) {
                $query->where('id', '!=', $loginUserId);
            }

            if($perPage == 0){
                return $query->get();
            }

            return $query->paginate($perPage);
        }

        // Non-admin users: exclude Admin and Super Admin accounts, while still showing roleless users for assignment
        $query = $this->whereDoesntHave('roles', function ($q) {
            $q->whereIn('name', [Role::ADMIN, Role::SUPER_ADMIN]);
        });

        if (!$returnAll) {
            $query->where('id', '!=', Auth::id());
        }

        return $query->paginate($perPage);
    }

    public function updatePassword(array $input): User
    {
        /** @var User $user */
        $user = Auth::user();
        if (! Hash::check($input['current_password'], $user->password)) {
            throw new UnprocessableEntityHttpException(__('messages.error.current_password_not_match'));
        }
        $input['password'] = Hash::make($input['new_password']);
        $user->update($input);

        return $user;
    }
    public function updateUserPassword(array $input): User
    {
        /** @var User $user */
        $currentLoggedInUser = Auth::user();
        $user = $this->withoutGlobalScope('tenant')->find(id: $input['user_id']);

        if ($user->hasRole(Role::SUPER_ADMIN)) {
            throw new UnprocessableEntityHttpException(__('messages.error.user_cant_updated'));
        }
        if($user->id == $currentLoggedInUser->id){
            throw new UnprocessableEntityHttpException(__('messages.error.user_cant_updated'));
        }
        $user->update([
            'password' => Hash::make($input['password']),
        ]);

        return $user;
    }

    /**
     * Create a dedicated custom role for a user whose permissions were customized during
     * provisioning/editing, leaving predefined templates untouched for all other users.
     */
    private function createCustomizedUserRole(array $spec, \App\Services\Rbac\RoleResolutionService $resolver): Role
    {
        $attrs = [
            'name' => $spec['name'],
            'display_name' => $spec['name'],
            'guard_name' => 'web',
            'tenant_id' => $spec['tenant_id'] ?? null,
            'is_system' => false,
        ];

        if ($resolver->hasPresetColumns()) {
            $attrs['template_key'] = $spec['template_key'] ?? null;
            $attrs['is_customized'] = true;
            $attrs['is_system_preset'] = false;
        }
        if ($resolver->hasOwnershipColumns()) {
            $attrs['owner_user_id'] = $spec['owner_user_id'] ?? null;
            $attrs['store_id'] = $spec['store_id'] ?? null;
            $attrs['is_active'] = true;
        }

        /** @var Role $customRole */
        $customRole = Role::withoutGlobalScope('tenant')->create($attrs);
        $customRole->syncPermissions($spec['permission_ids'] ?? []);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $customRole->fresh('permissions');
    }
}
