<?php

namespace App\Models;

use App\Services\Rbac\RoleResolutionService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Traits\HasJsonResourcefulData;
use Spatie\Permission\Models\Role as roleModal;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * App\Models\Role
 *
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string $guard_name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\Spatie\Permission\Models\Permission[] $permissions
 * @property-read int|null $permissions_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\User[] $users
 * @property-read int|null $users_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Role newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Role newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Role permission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder|Role query()
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereDisplayName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereGuardName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Role whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Role extends roleModal
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant;

    protected $table = 'roles';

    protected static function booted()
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (Auth::hasUser()) {
                $authUser = Auth::user();
                $tenantId = $authUser->tenant_id;
                $hasOwnership = Schema::hasColumn('roles', 'owner_user_id');

                if ($hasOwnership) {
                    $ownerIds = app(RoleResolutionService::class)->resolveActorOwnerIds($authUser);
                    $builder->where(function (Builder $query) use ($tenantId, $ownerIds) {
                        $query->where(function (Builder $sys) {
                            $sys->whereNull('roles.tenant_id')->whereNull('roles.owner_user_id');
                        });

                        if (! empty($ownerIds)) {
                            $query->orWhereIn('roles.owner_user_id', $ownerIds);
                        }

                        if ($tenantId !== null && $tenantId !== '') {
                            $query->orWhere(function (Builder $legacy) use ($tenantId) {
                                $legacy->whereNull('roles.owner_user_id')
                                    ->where('roles.tenant_id', $tenantId);
                            });
                        }
                    });

                    return;
                }

                $builder->where(function (Builder $query) use ($tenantId) {
                    $query->whereNull('roles.tenant_id');
                    if ($tenantId !== null && $tenantId !== '') {
                        $query->orWhere('roles.tenant_id', $tenantId);
                    }
                });
            }
        });

        static::saving(function ($model) {
            $isProtectedSystem = in_array(strtolower((string) $model->name), [self::SUPER_ADMIN, self::ADMIN], true);
            $isPreset = Schema::hasColumn('roles', 'is_system_preset') && (bool) ($model->is_system_preset ?? false);

            if ($isProtectedSystem && empty($model->tenant_id) && empty($model->owner_user_id)) {
                if (Schema::hasColumn('roles', 'is_system')) {
                    $model->is_system = true;
                }
            } elseif (
                Auth::hasUser()
                && empty($model->tenant_id)
                && empty($model->owner_user_id)
                && ! $isProtectedSystem
                && ! $isPreset
            ) {
                $model->tenant_id = Auth::user()->tenant_id;
            }
        });
    }

    const JSON_API_TYPE = 'roles';

    public $guard_name = 'web';

    protected $fillable = [
        'name',
        'tenant_id',
        'owner_user_id',
        'store_id',
        'display_name',
        'template_key',
        'is_customized',
        'guard_name',
        'is_active',
        'is_system',
        'is_system_preset',
        'archived_at',
        'deactivated_at',
        'deactivated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_system' => 'boolean',
        'is_system_preset' => 'boolean',
        'is_customized' => 'boolean',
        'archived_at' => 'datetime',
        'deactivated_at' => 'datetime',
    ];

    const SUPER_ADMIN = 'superadmin';

    const ADMIN = 'admin';

    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:50',
            'permissions' => 'required|array|min:1',
            'store_id' => 'nullable|integer|exists:stores,id',
        ];
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('roles.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $templateMeta = \App\Services\Rbac\RoleTemplateRegistry::getTemplateMeta((string) $this->name);
        $isPreset = isset($this->is_system_preset) ? (bool) $this->is_system_preset : false;
        $isSystem = isset($this->is_system) ? (bool) $this->is_system : ($this->name === self::SUPER_ADMIN || $this->name === self::ADMIN);

        $fields = [
            'name' => $this->name,
            'display_name' => $this->display_name ?: ($templateMeta['display_name'] ?? $this->name),
            'description' => $templateMeta['description'] ?? null,
            'template_key' => $this->template_key ?? ($templateMeta['template_key'] ?? null),
            'is_admin_template' => (bool) ($templateMeta['is_admin_template'] ?? false),
            'is_customized' => isset($this->is_customized) ? (bool) $this->is_customized : false,
            'owner_user_id' => $this->owner_user_id ?? null,
            'store_id' => $this->store_id ?? null,
            'is_active' => isset($this->is_active) ? (bool) $this->is_active : true,
            'is_system' => $isSystem,
            'is_system_preset' => $isPreset,
            'is_default' => $this->name === self::SUPER_ADMIN || $this->name === self::ADMIN || $isPreset || $isSystem,
            'users_count' => isset($this->scoped_users_count) ? (int) $this->scoped_users_count : null,
            'permissions' => $this->permissions,
            'created_at' => $this->created_at,
        ];

        if ($this->relationLoaded('permissions')) {
            $assignedPermissions = $this->permissions->keyBy('id');
            $assignedPermissionIds = $assignedPermissions->keys()->all();

            $allChildPermissions = Permission::where(function ($query) {
                $query->where('name', 'like', 'edit_%')
                    ->orWhere('name', 'like', 'create_%')
                    ->orWhere('name', 'like', 'view_%')
                    ->orWhere('name', 'like', 'delete_%');
            })->get()->keyBy('name');

            $assignedManageNames = $this->permissions
                ->filter(fn ($permission) => Str::startsWith($permission->name, 'manage_'))
                ->pluck('name')
                ->all();

            $inferredManageNames = $this->permissions
                ->map(function ($permission) {
                    if (preg_match('/^(edit|create|view|delete)_(.+)$/', $permission->name, $matches)) {
                        return 'manage_' . $matches[2];
                    }

                    return null;
                })
                ->filter()
                ->all();

            $allManageNames = array_values(array_unique(array_merge($assignedManageNames, $inferredManageNames)));

            $managePermissions = Permission::whereIn('name', $allManageNames)->get();

            $groupedPermissions = $managePermissions->map(function ($permission) use ($assignedPermissionIds, $assignedPermissions, $allChildPermissions) {
                $module = Str::after($permission->name, 'manage_');
                $actions = ['edit', 'create', 'view', 'delete'];

                $childPermissions = collect($actions)->map(function ($action) use ($module, $assignedPermissionIds, $assignedPermissions, $allChildPermissions) {
                    $permissionName = "{$action}_{$module}";
                    $perm = $allChildPermissions->get($permissionName);

                    if (!$perm) return null;

                    $isAssigned = in_array($perm->id, $assignedPermissionIds);

                    $data = [
                        'id' => $perm->id,
                        'name' => $permissionName,
                        'selected' => $isAssigned,
                    ];

                    if ($isAssigned && isset($assignedPermissions[$perm->id]->pivot)) {
                        $data['pivot'] = [
                            'role_id' => $assignedPermissions[$perm->id]->pivot->role_id,
                            'permission_id' => $assignedPermissions[$perm->id]->pivot->permission_id,
                        ];
                    }

                    return $data;
                })->filter();

                return [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'display_name' => $permission->display_name,
                    'guard_name' => $permission->guard_name,
                    'selected' => in_array($permission->id, $assignedPermissionIds),
                    'child_permissions' => $childPermissions->values(),
                ];
            });

            $fields['permissions'] = $groupedPermissions->values();
            $fields['assigned_permissions'] = $this->permissions->map(function ($perm) {
                return [
                    'id' => $perm->id,
                    'name' => $perm->name,
                    'display_name' => $perm->display_name,
                    'category' => \App\Services\Rbac\RoleTemplateRegistry::categorizePermission((string) $perm->name),
                ];
            })->values();
            $fields['assigned_permission_names'] = $this->permissions->pluck('name')->values()->all();
            $fields['permission_groups'] = \App\Services\Rbac\RoleTemplateRegistry::groupPermissions($this->permissions);
        }

        return $fields;
    }
}
