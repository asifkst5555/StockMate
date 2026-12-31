<?php

namespace App\Services\AI\Tools;

use App\Models\Role;
use App\Models\Warehouse;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\Reporting\SalesReportQueryService;
use Carbon\Carbon;
use InvalidArgumentException;

class ToolArgumentValidator
{
    /** @var array<string, array<int, int>> */
    private static array $warehouseScopeCache = [];

    /**
     * Resolve validated [startDate, endDate] strings (YYYY-MM-DD), clamped to 366 days max.
     *
     * @param  array<string, mixed>  $args
     * @return array{start: string, end: string, days: int, period_label: string}
     */
    public function resolveDateRange(array $args, string $defaultPreset = 'today'): array
    {
        $preset = strtolower(trim((string) ($args['period'] ?? $defaultPreset)));
        $now = Carbon::now();

        if (! empty($args['start_date']) || ! empty($args['end_date'])) {
            $start = ! empty($args['start_date'])
                ? Carbon::parse((string) $args['start_date'])->startOfDay()
                : Carbon::now()->startOfMonth();
            $end = ! empty($args['end_date'])
                ? Carbon::parse((string) $args['end_date'])->endOfDay()
                : Carbon::now()->endOfDay();
            $label = 'custom';
        } else {
            [$start, $end, $label] = match ($preset) {
                'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay(), 'yesterday'],
                'week', 'this_week', 'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay(), 'last_7_days'],
                'month', 'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'this_month'],
                'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth(), 'last_month'],
                'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'last_30_days'],
                default => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'today'],
            };
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $days = $start->diffInDays($end) + 1;
        if ($days > 366) {
            throw new InvalidArgumentException('Date range cannot exceed 366 days.');
        }

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days' => $days,
            'period_label' => $label,
        ];
    }

    /**
     * Resolve and strictly verify optional warehouse_id against authenticated tenant + store scope.
     *
     * @param  array<string, mixed>  $args
     * @return array{warehouse_id: ?int, warehouse_ids: ?array<int, int>}
     */
    public function resolveWarehouseScope(array $args, AICopilotContext $context): array
    {
        $requestedId = isset($args['warehouse_id']) && is_numeric($args['warehouse_id']) && (int) $args['warehouse_id'] > 0
            ? (int) $args['warehouse_id']
            : null;

        $accessibleWarehouseIds = null;
        if (! $context->isSuperAdmin) {
            $reqId = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
            $storeSig = implode(',', $context->authorizedStoreIds);
            $cacheKey = "{$reqId}:{$context->tenantId}:{$context->user->id}:{$storeSig}";

            if (! app()->environment('testing') && isset(self::$warehouseScopeCache[$cacheKey])) {
                $accessibleWarehouseIds = self::$warehouseScopeCache[$cacheKey];
            } else {
                $query = Warehouse::withoutGlobalScopes()->where('tenant_id', $context->tenantId);
                if (! $context->user->hasRole(Role::ADMIN) && ! empty($context->authorizedStoreIds)) {
                    $query->whereIn('store_id', $context->authorizedStoreIds);
                }
                $accessibleWarehouseIds = $query->pluck('id')->map(fn ($id) => (int) $id)->all();

                if (! app()->environment('testing')) {
                    if (count(self::$warehouseScopeCache) > 64) {
                        self::$warehouseScopeCache = [];
                    }
                    self::$warehouseScopeCache[$cacheKey] = $accessibleWarehouseIds;
                }
            }
        }

        if ($requestedId !== null) {
            $warehouse = Warehouse::withoutGlobalScopes()
                ->where('id', $requestedId)
                ->when(! $context->isSuperAdmin, fn ($q) => $q->where('tenant_id', $context->tenantId))
                ->first();

            if (! $warehouse) {
                throw new InvalidArgumentException('Requested warehouse does not belong to your store.');
            }

            if (is_array($accessibleWarehouseIds) && ! in_array($requestedId, $accessibleWarehouseIds, true)) {
                throw new InvalidArgumentException('You are not authorized to access this warehouse.');
            }

            try {
                SalesReportQueryService::assertWarehouseStoreAccess($context->user, $requestedId);
            } catch (\Throwable $e) {
                throw new InvalidArgumentException('Warehouse access denied.');
            }
        }

        return [
            'warehouse_id' => $requestedId,
            'warehouse_ids' => $accessibleWarehouseIds,
        ];
    }

    public function clampLimit(mixed $limit, int $default = 10, int $max = 30): int
    {
        if (! is_numeric($limit)) {
            return $default;
        }

        return max(1, min($max, (int) $limit));
    }

    public function sanitizeSearch(mixed $value, int $maxLen = 100): string
    {
        $str = trim((string) ($value ?? ''));

        return mb_substr(preg_replace('/[%_]+/u', ' ', $str) ?? '', 0, $maxLen);
    }
}
