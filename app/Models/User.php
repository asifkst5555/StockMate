<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Notifications\ResetPasswordNotification;
use App\Services\Rbac\RoleResolutionService;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $email
 * @property string|null $phone
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $status
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\Spatie\Permission\Models\Permission[] $permissions
 * @property-read int|null $permissions_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\Spatie\Permission\Models\Role[] $roles
 * @property-read int|null $roles_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\Laravel\Sanctum\PersonalAccessToken[] $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\UserFactory factory(...$parameters)
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User permission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User role($roles, $guard = null)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereFirstName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLastName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 *
 * @property-read string $image_url
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection|Media[] $media
 * @property-read int|null $media_count
 * @property string $language
 *
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLanguage($value)
 *
 * @mixin \Eloquent
 */
class User extends Authenticatable implements HasMedia, JsonResourceful, CanResetPassword, MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, InteractsWithMedia, HasJsonResourcefulData, BelongsToTenant, Multitenantable;
    use HasRoles {
        hasPermissionTo as protected spatieHasPermissionTo;
        checkPermissionTo as protected spatieCheckPermissionTo;
        hasAnyPermission as protected spatieHasAnyPermission;
        getAllPermissions as protected spatieGetAllPermissions;
        hasRole as protected spatieHasRole;
        hasAnyRole as protected spatieHasAnyRole;
        hasAllRoles as protected spatieHasAllRoles;
        hasExactRoles as protected spatieHasExactRoles;
    }

    /**
     * Request/model-instance memoized effective role resolution keyed by tenant_id.
     * Cleared automatically when roles/permissions relations are unset.
     *
     * @var array{key: string, value: array}|null
     */
    protected ?array $effectiveRoleCache = null;

    public function resolveEffectiveRoleCached(): array
    {
        $requestId = app()->bound('request') ? spl_object_id(request()) : 'cli';
        $cacheKey = $requestId . ':' . ($this->tenant_id ?? '');
        if ($this->effectiveRoleCache !== null && $this->effectiveRoleCache['key'] === $cacheKey) {
            return $this->effectiveRoleCache['value'];
        }

        $resolved = app(RoleResolutionService::class)->resolveEffectiveRole($this);
        $this->effectiveRoleCache = [
            'key' => $cacheKey,
            'value' => $resolved,
        ];

        return $resolved;
    }

    public function unsetRelation($relation)
    {
        if ($relation === 'roles' || $relation === 'permissions') {
            $this->effectiveRoleCache = null;
        }

        return parent::unsetRelation($relation);
    }

    public function setRelation($relation, $value)
    {
        if ($relation === 'roles' || $relation === 'permissions') {
            $this->effectiveRoleCache = null;
        }

        return parent::setRelation($relation, $value);
    }

    /**
     * Resolve effective permissions strictly from the user's single active compatible role
     * for their active store (preventing inactive roles, cross-owner leakage, role unioning,
     * and direct model_has_permissions bypasses on staff accounts).
     */
    public function getAllPermissions(): Collection
    {
        return $this->resolveEffectiveRoleCached()['permissions'];
    }

    /**
     * Determine whether the user holds the given permission under their single resolved active role.
     *
     * @param  string|int|\Spatie\Permission\Contracts\Permission  $permission
     * @param  string|null  $guardName
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        if (! $effective['has_role']) {
            return false;
        }

        if ($permission instanceof \BackedEnum) {
            $permission = $permission->value;
        }

        $resolvedGuard = $guardName ?? $this->getDefaultGuardName();

        // Check resolved active-role DB permissions by name & guard first so a stale
        // or ID-shifted spatie.permission.cache never blocks an authorized active role.
        if (is_string($permission) && ! ctype_digit($permission)) {
            if ($effective['permissions']->contains(
                fn ($perm) => $perm->name === $permission && $perm->guard_name === $resolvedGuard
            )) {
                return true;
            }

            $this->filterPermission($permission, $guardName);

            return false;
        }

        if (is_int($permission)) {
            if ($effective['permissions']->contains(
                fn ($perm) => (int) $perm->getKey() === $permission && $perm->guard_name === $resolvedGuard
            )) {
                return true;
            }
        }

        $permissionModel = $this->filterPermission($permission, $guardName);

        return $effective['permissions']->contains('id', $permissionModel->getKey());
    }

    /**
     * Evaluate permission checks for Laravel Gate / PermissionMiddleware in-memory
     * against the active resolved role without triggering full Spatie cache hydration.
     *
     * @param  string|int|\Spatie\Permission\Contracts\Permission  $permission
     */
    public function checkPermissionTo($permission, $guardName = null): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        if (! $effective['has_role']) {
            return false;
        }

        if ($permission instanceof \BackedEnum) {
            $permission = $permission->value;
        }

        $resolvedGuard = $guardName ?? $this->getDefaultGuardName();
        if (is_string($permission) && ! ctype_digit($permission)) {
            return $effective['permissions']->contains(
                fn ($perm) => $perm->name === $permission && $perm->guard_name === $resolvedGuard
            );
        }

        if (is_int($permission)) {
            return $effective['permissions']->contains(
                fn ($perm) => (int) $perm->getKey() === $permission && $perm->guard_name === $resolvedGuard
            );
        }

        return $this->spatieCheckPermissionTo($permission, $guardName);
    }

    /**
     * Check any permission strictly under the resolved active role in-memory first
     * so checking multiple alternatives never triggers redundant Spatie cache loads.
     *
     * @param  string|int|\Spatie\Permission\Contracts\Permission|array|\Illuminate\Support\Collection  ...$permissions
     */
    public function hasAnyPermission(...$permissions): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        if (! $effective['has_role']) {
            return false;
        }

        $flat = [];
        foreach ($permissions as $item) {
            if ($item instanceof Collection || is_array($item)) {
                foreach ($item as $nested) {
                    $flat[] = $nested;
                }
            } else {
                $flat[] = $item;
            }
        }

        $resolvedGuard = $this->getDefaultGuardName();
        foreach ($flat as $perm) {
            if ($perm instanceof \BackedEnum) {
                $perm = $perm->value;
            }
            if (is_string($perm) && ! ctype_digit($perm)) {
                if ($effective['permissions']->contains(
                    fn ($p) => $p->name === $perm && $p->guard_name === $resolvedGuard
                )) {
                    return true;
                }
            } elseif (is_int($perm)) {
                if ($effective['permissions']->contains(
                    fn ($p) => (int) $p->getKey() === $perm && $p->guard_name === $resolvedGuard
                )) {
                    return true;
                }
            } elseif ($this->checkPermissionTo($perm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether the user holds the given role(s) strictly under their single
     * resolved active role (preventing deactivated/archived roles or store-mismatched
     * Role::ADMIN accounts from bypassing RBAC).
     *
     * @param  string|int|\BackedEnum|array|\Spatie\Permission\Contracts\Role|\Illuminate\Support\Collection  $roles
     */
    public function hasRole($roles, ?string $guard = null): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        $effectiveRole = $effective['role'] ?? null;

        if (! ($effective['has_role'] ?? false) || ! $effectiveRole instanceof \Spatie\Permission\Contracts\Role) {
            return false;
        }

        if ($guard !== null && $effectiveRole->guard_name !== $guard) {
            return false;
        }

        if ($roles instanceof \BackedEnum) {
            $roles = $roles->value;
        }

        if (is_string($roles) && str_contains($roles, '|')) {
            $roles = $this->convertPipeToArray($roles);
        }

        if (is_string($roles)) {
            return $effectiveRole->name === $roles;
        }

        if (is_int($roles)) {
            $roleKeyName = $effectiveRole->getKeyName();

            return (int) $effectiveRole->getAttribute($roleKeyName) === $roles;
        }

        if ($roles instanceof \Spatie\Permission\Contracts\Role) {
            $roleKeyName = $effectiveRole->getKeyName();

            return (string) $effectiveRole->getAttribute($roleKeyName) === (string) $roles->getAttribute($roles->getKeyName())
                && $effectiveRole->guard_name === $roles->guard_name;
        }

        if ($roles instanceof Collection || is_array($roles)) {
            foreach ($roles as $role) {
                if ($this->hasRole($role, $guard)) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function hasAnyRole(...$roles): bool
    {
        return $this->hasRole($roles);
    }

    public function hasAllRoles($roles, ?string $guard = null): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        if (! ($effective['has_role'] ?? false) || ! ($effective['role'] instanceof \Spatie\Permission\Contracts\Role)) {
            return false;
        }

        if ($roles instanceof \BackedEnum) {
            $roles = $roles->value;
        }

        if (is_string($roles) && str_contains($roles, '|')) {
            $roles = $this->convertPipeToArray($roles);
        }

        if (is_string($roles) || is_int($roles) || $roles instanceof \Spatie\Permission\Contracts\Role) {
            return $this->hasRole($roles, $guard);
        }

        if ($roles instanceof Collection || is_array($roles)) {
            $items = $roles instanceof Collection ? $roles->all() : $roles;
            if (empty($items)) {
                return false;
            }

            foreach ($items as $role) {
                if (! $this->hasRole($role, $guard)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    public function hasExactRoles($roles, ?string $guard = null): bool
    {
        $effective = $this->resolveEffectiveRoleCached();
        if (! ($effective['has_role'] ?? false) || ! ($effective['role'] instanceof \Spatie\Permission\Contracts\Role)) {
            return false;
        }

        if ($roles instanceof \BackedEnum) {
            $roles = $roles->value;
        }

        if (is_string($roles) && str_contains($roles, '|')) {
            $roles = $this->convertPipeToArray($roles);
        }

        if (is_string($roles) || is_int($roles) || $roles instanceof \Spatie\Permission\Contracts\Role) {
            return $this->hasRole($roles, $guard);
        }

        if ($roles instanceof Collection || is_array($roles)) {
            $items = array_values($roles instanceof Collection ? $roles->all() : $roles);

            return count($items) === 1 && $this->hasRole($items[0], $guard);
        }

        return false;
    }

    const JSON_API_TYPE = 'users';

    public const PATH = 'user_image';

    protected $appends = ['image_url'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'region',
        'password',
        'tenant_id',
        'language',
        'status',
        'email_verified_at',
    ];

    public static $rules = [
        'first_name' => 'required',
        'last_name' => 'required',
        'email' => 'required|email|unique:users',
        'phone' => 'required|numeric|unique:users',
        'password' => 'required|min:6',
        'confirm_password' => 'required|min:6|same:password',
        'image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:2048',
    ];

    /**
     * Normalize incoming local/E.164 Bangladesh and formatted international phone strings
     * into numeric storage digits without altering invalid non-numeric inputs.
     */
    public static function normalizePhoneForStorage(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return $trimmed;
        }

        $compact = preg_replace('/[\s\-()]/', '', $trimmed);
        if (preg_match('/^\+?8800?(1[3-9]\d{8})$/', $compact, $m)) {
            return '880' . $m[1];
        }
        if (preg_match('/^0(1[3-9]\d{8})$/', $compact, $m)) {
            return '880' . $m[1];
        }
        if (preg_match('/^\+(\d{6,19})$/', $compact, $m)) {
            return $m[1];
        }

        return $raw;
    }

    public function getImageUrlAttribute(): string
    {
        /** @var Media|null $media */
        $media = $this->getMedia(User::PATH)->last();
        if (! empty($media)) {
            $diskDriver = config("filesystems.disks.{$media->disk}.driver");
            if ($diskDriver === 'local') {
                $fullPath = $media->getPath();
                if (! is_string($fullPath) || ! file_exists($fullPath)) {
                    return '';
                }
            }

            return $media->getFullUrl();
        }

        return '';
    }

    public function getFullNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function prepareLinks(): array
    {
        return [
            'self' => route('users.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $subscriptionSummary = null;
        if ($this->relationLoaded('subscriptions')) {
            $activeSubscription = $this->subscriptions
                ->sortByDesc('id')
                ->first(fn ($subscription) => (int) $subscription->status === Subscription::ACTIVE);
            $subscriptionSummary = $activeSubscription ? [
                'id' => $activeSubscription->id,
                'plan_id' => $activeSubscription->plan_id,
                'plan_name' => $activeSubscription->plan?->name,
                'status' => $activeSubscription->status,
                'effective_status' => app(\App\Services\Subscription\SubscriptionLifecycleService::class)
                    ->evaluateLifecycleState($activeSubscription),
                'start_date' => $activeSubscription->start_date,
                'end_date' => $activeSubscription->end_date,
                'grace_period_ends_at' => $activeSubscription->grace_period_ends_at,
            ] : null;
        }

        $storeDetails = null;
        if ($this->relationLoaded('stores')) {
            $storeDetails = $this->stores
                ->filter(fn ($pivot) => $pivot->store !== null)
                ->map(fn ($pivot) => [
                    'id' => $pivot->store->id,
                    'name' => $pivot->store->name,
                    'tenant_id' => $pivot->store->tenant_id,
                    'status' => $pivot->store->status,
                ])
                ->values()
                ->all();
        }

        $fields = [
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'plan' => $this->subscriptions ? ($this->subscriptions->where('status', Subscription::ACTIVE)->first() ? $this->subscriptions->where('status', Subscription::ACTIVE)->first()->plan->name : null) : null,
            'plan_id' => $this->subscriptions ? ($this->subscriptions->where('status', Subscription::ACTIVE)->first() ? $this->subscriptions->where('status', Subscription::ACTIVE)->first()->plan->id : null) : null,
            'email_verified' => $this->email_verified_at ? true : false,
            'phone' => $this->phone,
            'region' => $this->region,
            'image' => $this->image_url,
            'role' => (function () {
                $effective = app(RoleResolutionService::class)->resolveEffectiveRole($this);
                if ($effective['role']) {
                    return [
                        'id' => $effective['role']->id,
                        'name' => $effective['role']->name,
                        'display_name' => $effective['role']->display_name ?: $effective['role']->name,
                        'template_key' => $effective['role']->template_key ?? null,
                        'is_system_preset' => (bool) ($effective['role']->is_system_preset ?? false),
                        'is_customized' => (bool) ($effective['role']->is_customized ?? false),
                    ];
                }

                return null;
            })(),
            'created_at' => $this->created_at,
            'language' => $this->language,
            'status' => $this->status ? true : false,
            'stores' => $this->stores ? $this->stores->pluck('store_id')->toArray() : null,
            'store_details' => $storeDetails,
            'subscription_summary' => $subscriptionSummary,
            'store_limit_override' => $this->store_limit_override,
            'store_limit_summary' => $this->hasRole(Role::ADMIN)
                ? app(\App\Services\StoreLimitService::class)->getStoreLimitSummary($this)
                : null,
        ];

        return $fields;
    }

    public function sendPasswordResetNotification($token)
    {
        $url = url('/reset-password/' . $token);

        $this->notify(new ResetPasswordNotification($url));
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function stores()
    {
        return $this->hasMany(UserStore::class);
    }

    public function tenant()
    {
        return $this->belongsTo(MultiTenant::class);
    }

    public function privateOfferTargets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PrivatePlanTarget::class, 'user_id');
    }

    public function systemNotifications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SystemNotification::class, 'user_id');
    }

    public function subscriptionAuditLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionAuditLog::class, 'user_id');
    }
}
