<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserDashboardPreference;
use App\Models\Warehouse;
use App\Services\Rbac\RoleResolutionService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DashboardPreferenceService
{
    public function __construct(private RoleResolutionService $roleResolutionService)
    {
    }

    public function getAppTimezone(): string
    {
        $tz = (string) config('app.timezone', 'UTC');

        return $tz !== '' ? $tz : 'UTC';
    }

    public function resolveActiveAuthorizedStore(User $user): ?Store
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return null;
        }

        $store = $this->roleResolutionService->resolveActiveStore($user);
        if (! $store) {
            return null;
        }

        if (! $this->roleResolutionService->userBelongsToStore($user, $store)) {
            return null;
        }

        return $store;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getAuthorizedWarehouses(User $user, ?Store $activeStore): Collection
    {
        if ($user->hasRole(Role::SUPER_ADMIN) || ! $activeStore || ! Schema::hasTable('warehouses')) {
            return collect();
        }

        $query = Warehouse::withoutGlobalScope('tenant')
            ->where('tenant_id', $activeStore->tenant_id);

        if (Schema::hasColumn('warehouses', 'store_id')) {
            $query->where('store_id', $activeStore->id);
        }
        if (Schema::hasColumn('warehouses', 'status')) {
            $query->where('status', 1);
        }

        $columns = ['id', 'name'];
        if (Schema::hasColumn('warehouses', 'store_id')) {
            $columns[] = 'store_id';
        }
        if (Schema::hasColumn('warehouses', 'code')) {
            $columns[] = 'code';
        }

        return $query->orderBy('name')->get($columns)->map(fn (Warehouse $wh) => [
            'id' => (int) $wh->id,
            'name' => (string) $wh->name,
            'code' => $wh->code ?? null,
            'store_id' => isset($wh->store_id) ? (int) $wh->store_id : (int) $activeStore->id,
        ])->values();
    }

    /**
     * @return array{start_date: string, end_date: string}
     */
    public function resolvePresetDateRange(string $preset, ?string $timezone = null): array
    {
        $tz = $timezone ?: $this->getAppTimezone();
        $now = Carbon::now($tz);
        $today = $now->toDateString();

        return match ($preset) {
            UserDashboardPreference::DATE_RANGE_YESTERDAY => [
                'start_date' => $now->copy()->subDay()->toDateString(),
                'end_date' => $now->copy()->subDay()->toDateString(),
            ],
            UserDashboardPreference::DATE_RANGE_THIS_WEEK => [
                'start_date' => $now->copy()->startOfWeek(Carbon::SUNDAY)->toDateString(),
                'end_date' => $today,
            ],
            UserDashboardPreference::DATE_RANGE_LAST_WEEK => [
                'start_date' => $now->copy()->subWeek()->startOfWeek(Carbon::SUNDAY)->toDateString(),
                'end_date' => $now->copy()->subWeek()->endOfWeek(Carbon::SATURDAY)->toDateString(),
            ],
            UserDashboardPreference::DATE_RANGE_THIS_MONTH => [
                'start_date' => $now->copy()->startOfMonth()->toDateString(),
                'end_date' => $today,
            ],
            UserDashboardPreference::DATE_RANGE_LAST_MONTH => [
                'start_date' => $now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                'end_date' => $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            UserDashboardPreference::DATE_RANGE_THIS_YEAR => [
                'start_date' => $now->copy()->startOfYear()->toDateString(),
                'end_date' => $today,
            ],
            default => [
                'start_date' => $today,
                'end_date' => $today,
            ],
        };
    }

    public function normalizeVisibleWidgets(?array $raw): array
    {
        $defaults = UserDashboardPreference::DEFAULT_VISIBLE_WIDGETS;
        if (! is_array($raw)) {
            return $defaults;
        }

        $normalized = [];
        foreach ($defaults as $key => $defaultValue) {
            $normalized[$key] = array_key_exists($key, $raw)
                ? filter_var($raw[$key], FILTER_VALIDATE_BOOLEAN)
                : $defaultValue;
        }

        return $normalized;
    }

    public function getCapabilities(User $user): array
    {
        $isPrivileged = $user->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
        $canViewProfit = (Product::canViewProductCost($user) || $user->can('view_profit_loss_reports'))
            && ($isPrivileged || $user->can('manage_reports') || $user->can('view_profit_loss_reports'));
        $canViewSales = $isPrivileged || $user->can('manage_sale') || $user->can('view_sale');
        $canViewPurchases = $isPrivileged || $user->can('manage_purchase') || $user->can('view_purchase');
        $canManageStoreCustomization = $isPrivileged || $user->can('manage_setting');

        return [
            'can_view_profit' => (bool) $canViewProfit,
            'can_view_sales' => (bool) $canViewSales,
            'can_view_purchases' => (bool) $canViewPurchases,
            'can_manage_store_customization' => (bool) $canManageStoreCustomization,
        ];
    }

    public function buildPayloadForUser(User $user): array
    {
        $activeStore = $this->resolveActiveAuthorizedStore($user);
        $authorizedWarehouses = $this->getAuthorizedWarehouses($user, $activeStore);
        $authorizedWhIds = $authorizedWarehouses->pluck('id')->map(fn ($id) => (int) $id)->all();

        $pref = Schema::hasTable('user_dashboard_preferences')
            ? UserDashboardPreference::where('user_id', $user->id)->first()
            : null;

        $defaults = UserDashboardPreference::defaults();
        $defaultDateRange = $pref && in_array($pref->default_date_range, UserDashboardPreference::ALLOWED_DATE_RANGES, true)
            ? $pref->default_date_range
            : $defaults['default_date_range'];

        $rememberLastDate = $pref ? (bool) $pref->remember_last_date_range : false;
        $rememberLastWh = $pref ? (bool) $pref->remember_last_warehouse : false;
        $autoRefresh = $pref && in_array((int) $pref->auto_refresh_interval, UserDashboardPreference::ALLOWED_REFRESH_INTERVALS, true)
            ? (int) $pref->auto_refresh_interval
            : 0;
        $comparePrev = $pref ? (bool) $pref->compare_previous_period : false;
        $layoutDensity = $pref && in_array($pref->layout_density, UserDashboardPreference::ALLOWED_LAYOUT_DENSITIES, true)
            ? $pref->layout_density
            : UserDashboardPreference::LAYOUT_COMFORTABLE;
        $visibleWidgets = $this->normalizeVisibleWidgets($pref?->visible_widgets);

        // Resolve per-store warehouse preference safely within authorized store warehouses
        $storeWhMap = is_array($pref?->store_warehouse_preferences) ? $pref->store_warehouse_preferences : [];
        $storeKey = $activeStore ? (string) $activeStore->id : null;
        $storeEntry = ($storeKey !== null && isset($storeWhMap[$storeKey]) && is_array($storeWhMap[$storeKey]))
            ? $storeWhMap[$storeKey]
            : [];

        $defaultWarehouseId = 'all';
        if ($storeKey !== null && array_key_exists('default_warehouse_id', $storeEntry)) {
            $candidate = $storeEntry['default_warehouse_id'];
            if ($candidate !== null && $candidate !== 'all' && in_array((int) $candidate, $authorizedWhIds, true)) {
                $defaultWarehouseId = (int) $candidate;
            }
        } elseif ($pref && $pref->default_warehouse_mode === 'specific' && $pref->default_warehouse_id) {
            if (in_array((int) $pref->default_warehouse_id, $authorizedWhIds, true)) {
                $defaultWarehouseId = (int) $pref->default_warehouse_id;
            }
        }

        $lastWarehouseId = null;
        if ($storeKey !== null && array_key_exists('last_warehouse_id', $storeEntry)) {
            $candidateLast = $storeEntry['last_warehouse_id'];
            if ($candidateLast === 'all') {
                $lastWarehouseId = 'all';
            } elseif ($candidateLast !== null && in_array((int) $candidateLast, $authorizedWhIds, true)) {
                $lastWarehouseId = (int) $candidateLast;
            }
        }

        $effectiveWarehouseId = ($rememberLastWh && $lastWarehouseId !== null)
            ? $lastWarehouseId
            : $defaultWarehouseId;

        $tz = $this->getAppTimezone();
        $serverToday = Carbon::now($tz)->toDateString();

        $lastStartDate = $pref?->last_start_date ? Carbon::parse($pref->last_start_date)->toDateString() : null;
        $lastEndDate = $pref?->last_end_date ? Carbon::parse($pref->last_end_date)->toDateString() : null;
        $hasValidRememberedDate = $rememberLastDate
            && $lastStartDate !== null
            && $lastEndDate !== null
            && $lastStartDate <= $lastEndDate;

        if ($hasValidRememberedDate) {
            $effectiveRange = [
                'preset' => $pref->last_date_preset ?: 'custom',
                'start_date' => $lastStartDate,
                'end_date' => $lastEndDate,
                'source' => 'remembered',
            ];
        } else {
            $resolvedPreset = $this->resolvePresetDateRange($defaultDateRange, $tz);
            $effectiveRange = [
                'preset' => $defaultDateRange,
                'start_date' => $resolvedPreset['start_date'],
                'end_date' => $resolvedPreset['end_date'],
                'source' => 'default',
            ];
        }

        return [
            'preferences' => [
                'default_date_range' => $defaultDateRange,
                'remember_last_date_range' => $rememberLastDate,
                'last_date_preset' => $pref?->last_date_preset,
                'last_start_date' => $lastStartDate,
                'last_end_date' => $lastEndDate,
                'default_warehouse_mode' => $defaultWarehouseId === 'all' ? 'all' : 'specific',
                'default_warehouse_id' => $defaultWarehouseId,
                'last_warehouse_id' => $lastWarehouseId,
                'remember_last_warehouse' => $rememberLastWh,
                'auto_refresh_interval' => $autoRefresh,
                'compare_previous_period' => $comparePrev,
                'layout_density' => $layoutDensity,
                'visible_widgets' => $visibleWidgets,
                'effective_date_range' => $effectiveRange,
                'effective_warehouse_id' => $effectiveWarehouseId,
            ],
            'authorized_warehouses' => $authorizedWarehouses->all(),
            'active_store' => $activeStore ? [
                'id' => (int) $activeStore->id,
                'name' => (string) ($activeStore->display_name ?: $activeStore->name),
                'tenant_id' => (string) $activeStore->tenant_id,
            ] : null,
            'capabilities' => $this->getCapabilities($user),
            'timezone' => $tz,
            'server_today' => $serverToday,
        ];
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateForUser(User $user, array $input): array
    {
        $activeStore = $this->resolveActiveAuthorizedStore($user);
        $authorizedWarehouses = $this->getAuthorizedWarehouses($user, $activeStore);
        $authorizedWhIds = $authorizedWarehouses->pluck('id')->map(fn ($id) => (int) $id)->all();

        $pref = UserDashboardPreference::firstOrNew(['user_id' => $user->id]);

        if (array_key_exists('default_date_range', $input)) {
            $pref->default_date_range = (string) $input['default_date_range'];
        } elseif (! $pref->exists) {
            $pref->default_date_range = UserDashboardPreference::DATE_RANGE_TODAY;
        }

        if (array_key_exists('remember_last_date_range', $input)) {
            $pref->remember_last_date_range = (bool) $input['remember_last_date_range'];
            if (! $pref->remember_last_date_range) {
                $pref->last_date_preset = null;
                $pref->last_start_date = null;
                $pref->last_end_date = null;
            }
        }

        if (array_key_exists('remember_last_warehouse', $input)) {
            $pref->remember_last_warehouse = (bool) $input['remember_last_warehouse'];
        }

        if (array_key_exists('auto_refresh_interval', $input)) {
            $pref->auto_refresh_interval = (int) $input['auto_refresh_interval'];
        }

        if (array_key_exists('compare_previous_period', $input)) {
            $pref->compare_previous_period = (bool) $input['compare_previous_period'];
        }

        if (array_key_exists('layout_density', $input)) {
            $pref->layout_density = (string) $input['layout_density'];
        } elseif (! $pref->exists) {
            $pref->layout_density = UserDashboardPreference::LAYOUT_COMFORTABLE;
        }

        if (array_key_exists('visible_widgets', $input)) {
            $pref->visible_widgets = $this->normalizeVisibleWidgets($input['visible_widgets']);
        } elseif (! $pref->exists) {
            $pref->visible_widgets = UserDashboardPreference::DEFAULT_VISIBLE_WIDGETS;
        }

        if (array_key_exists('default_warehouse_id', $input)) {
            $rawWh = $input['default_warehouse_id'];
            $storeWhMap = is_array($pref->store_warehouse_preferences) ? $pref->store_warehouse_preferences : [];

            if ($rawWh === null || $rawWh === '' || $rawWh === 'all') {
                $pref->default_warehouse_mode = 'all';
                $pref->default_warehouse_id = null;
                if ($activeStore) {
                    $storeKey = (string) $activeStore->id;
                    $entry = isset($storeWhMap[$storeKey]) && is_array($storeWhMap[$storeKey]) ? $storeWhMap[$storeKey] : [];
                    $entry['default_warehouse_id'] = 'all';
                    $storeWhMap[$storeKey] = $entry;
                }
            } else {
                if (! is_numeric($rawWh) || (int) $rawWh <= 0) {
                    throw ValidationException::withMessages([
                        'default_warehouse_id' => ['Invalid default warehouse selection.'],
                    ]);
                }
                $whId = (int) $rawWh;
                if (! $activeStore || ! in_array($whId, $authorizedWhIds, true)) {
                    throw new AuthorizationException('You are not authorized to select this warehouse.');
                }
                $pref->default_warehouse_mode = 'specific';
                $pref->default_warehouse_id = $whId;
                $storeKey = (string) $activeStore->id;
                $entry = isset($storeWhMap[$storeKey]) && is_array($storeWhMap[$storeKey]) ? $storeWhMap[$storeKey] : [];
                $entry['default_warehouse_id'] = $whId;
                $storeWhMap[$storeKey] = $entry;
            }

            if ($activeStore && ! $pref->remember_last_warehouse) {
                $storeKey = (string) $activeStore->id;
                if (isset($storeWhMap[$storeKey]) && is_array($storeWhMap[$storeKey])) {
                    unset($storeWhMap[$storeKey]['last_warehouse_id']);
                }
            }

            $pref->store_warehouse_preferences = $storeWhMap;
        } elseif (! $pref->remember_last_warehouse && $activeStore) {
            $storeWhMap = is_array($pref->store_warehouse_preferences) ? $pref->store_warehouse_preferences : [];
            $storeKey = (string) $activeStore->id;
            if (isset($storeWhMap[$storeKey]['last_warehouse_id'])) {
                unset($storeWhMap[$storeKey]['last_warehouse_id']);
                $pref->store_warehouse_preferences = $storeWhMap;
            }
        }

        $pref->save();

        return $this->buildPayloadForUser($user);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateRememberedState(User $user, array $input): array
    {
        $pref = UserDashboardPreference::where('user_id', $user->id)->first();
        if (! $pref) {
            return $this->buildPayloadForUser($user);
        }

        $dirty = false;

        if ($pref->remember_last_date_range && array_key_exists('start_date', $input) && array_key_exists('end_date', $input)) {
            $start = trim((string) $input['start_date']);
            $end = trim((string) $input['end_date']);
            if ($start !== '' && $end !== '') {
                $startDt = Carbon::createFromFormat('Y-m-d', $start);
                $endDt = Carbon::createFromFormat('Y-m-d', $end);
                if (! $startDt || ! $endDt || $startDt->format('Y-m-d') !== $start || $endDt->format('Y-m-d') !== $end || $startDt->gt($endDt)) {
                    throw ValidationException::withMessages([
                        'date_range' => ['Invalid remembered date range.'],
                    ]);
                }
                $preset = isset($input['preset']) ? trim((string) $input['preset']) : null;
                $allowedPresets = array_merge(UserDashboardPreference::ALLOWED_DATE_RANGES, ['custom']);
                $pref->last_date_preset = ($preset && in_array($preset, $allowedPresets, true)) ? $preset : 'custom';
                $pref->last_start_date = $start;
                $pref->last_end_date = $end;
                $dirty = true;
            }
        }

        if ($pref->remember_last_warehouse && array_key_exists('warehouse_id', $input)) {
            $activeStore = $this->resolveActiveAuthorizedStore($user);
            if ($activeStore) {
                $authorizedWhIds = $this->getAuthorizedWarehouses($user, $activeStore)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $rawWh = $input['warehouse_id'];
                $storeWhMap = is_array($pref->store_warehouse_preferences) ? $pref->store_warehouse_preferences : [];
                $storeKey = (string) $activeStore->id;
                $entry = isset($storeWhMap[$storeKey]) && is_array($storeWhMap[$storeKey]) ? $storeWhMap[$storeKey] : [];

                if ($rawWh === null || $rawWh === '' || $rawWh === 'all') {
                    $entry['last_warehouse_id'] = 'all';
                } else {
                    $whId = (int) $rawWh;
                    if (! in_array($whId, $authorizedWhIds, true)) {
                        throw new AuthorizationException('You are not authorized to remember this warehouse.');
                    }
                    $entry['last_warehouse_id'] = $whId;
                }

                $storeWhMap[$storeKey] = $entry;
                $pref->store_warehouse_preferences = $storeWhMap;
                $dirty = true;
            }
        }

        if ($dirty) {
            $pref->save();
        }

        return $this->buildPayloadForUser($user);
    }

    public function resetForUser(User $user): array
    {
        if (Schema::hasTable('user_dashboard_preferences')) {
            UserDashboardPreference::where('user_id', $user->id)->delete();
        }

        return $this->buildPayloadForUser($user);
    }
}
