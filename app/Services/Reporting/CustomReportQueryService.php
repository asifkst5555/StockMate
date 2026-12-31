<?php

namespace App\Services\Reporting;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class CustomReportQueryService
{
    public const MAX_PREVIEW_ROWS = 100;
    public const MAX_EXPORT_ROWS = 50000;
    public const MAX_FILTER_CONDITIONS = 20;
    public const MAX_FILTER_DEPTH = 2;

    public function __construct(private ReportAuthorizationService $authService)
    {
    }

    /**
     * Execute a preview query (capped at 100 rows) for flat exports or grouped/aggregated reports.
     */
    public function preview(string $module, array $config, User $actor, int $storeId): array
    {
        return $this->execute($module, $config, $actor, $storeId, self::MAX_PREVIEW_ROWS);
    }

    /**
     * Execute a full dataset query (capped at 50,000 rows) for export generation.
     */
    public function fetchForExport(string $module, array $config, User $actor, int $storeId): array
    {
        return $this->execute($module, $config, $actor, $storeId, self::MAX_EXPORT_ROWS);
    }

    private function execute(string $module, array $config, User $actor, int $storeId, int $limit): array
    {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);
        $def = ReportModuleRegistry::getModuleDefinition($module);
        if (! $def) {
            throw new UnprocessableEntityHttpException("Invalid report module: {$module}");
        }

        $columns = array_values((array) ($config['columns'] ?? []));
        $groupBy = array_values((array) ($config['group_by'] ?? []));
        $aggregations = (array) ($config['aggregations'] ?? []);
        $metrics = array_values((array) ($config['metrics'] ?? []));
        $filters = (array) ($config['filters'] ?? []);
        $selectedIds = array_values(array_filter(array_map('intval', (array) ($config['selected_ids'] ?? []))));
        $dateGrouping = $config['date_grouping'] ?? null;
        $sortBy = $config['sort_by'] ?? null;
        $sortDir = strtolower((string) ($config['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $this->validatePermissionsForRequest($module, $columns, $groupBy, $aggregations, $metrics, $actor);

        $table = $def['table'];
        $query = $this->buildBaseQuery($module, $table, (string) $store->tenant_id, (int) $store->id);
        if (empty($config['include_inactive_lifecycle']) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'lifecycle_state')) {
            $query->where(function (Builder $q) use ($table) {
                $q->whereNotIn("{$table}.lifecycle_state", ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull("{$table}.lifecycle_state");
            });
        }

        if (! empty($selectedIds)) {
            $query->whereIn("{$table}.id", $selectedIds);
        }

        if (! empty($filters)) {
            $this->applyFilterTree($query, $module, $table, $filters, 1);
        }

        $isGrouped = ! empty($groupBy) || ! empty($aggregations) || ! empty($metrics) || ! empty($dateGrouping);

        if ($isGrouped) {
            return $this->executeGroupedQuery($query, $module, $table, $groupBy, $aggregations, $metrics, $dateGrouping, $sortBy, $sortDir, $limit, $actor);
        }

        return $this->executeFlatQuery($query, $module, $table, $columns, $sortBy, $sortDir, $limit, $def);
    }

    private function validatePermissionsForRequest(
        string $module,
        array $columns,
        array $groupBy,
        array $aggregations,
        array $metrics,
        User $actor
    ): void {
        foreach (array_merge($columns, $groupBy) as $field) {
            if (! ReportModuleRegistry::isFieldAllowedForUser($module, (string) $field, $actor)) {
                throw new UnprocessableEntityHttpException("Field '{$field}' is not allowed or you lack permission.");
            }
        }

        foreach ($aggregations as $agg) {
            $fn = strtolower((string) ($agg['function'] ?? ''));
            $field = (string) ($agg['field'] ?? '');
            if (! ReportModuleRegistry::isValidAggregation($fn)) {
                throw new UnprocessableEntityHttpException("Invalid aggregation function: {$fn}");
            }
            if ($field !== '*' && ! ReportModuleRegistry::isFieldAllowedForUser($module, $field, $actor)) {
                throw new UnprocessableEntityHttpException("Aggregation field '{$field}' is not allowed.");
            }
        }

        foreach ($metrics as $metric) {
            if (! ReportModuleRegistry::isMetricAllowedForUser($module, (string) $metric, $actor)) {
                throw new UnprocessableEntityHttpException("Calculated metric '{$metric}' is not allowed or you lack permission.");
            }
        }
    }

    private function buildBaseQuery(string $module, string $table, string $tenantId, int $storeId): Builder
    {
        $query = DB::table($table)->where("{$table}.tenant_id", $tenantId);

        if ($module === 'sales') {
            $query->leftJoin('sale_items', 'sale_items.sale_id', '=', 'sales.id')
                ->leftJoin('products', 'products.id', '=', 'sale_items.product_id');
        } elseif ($module === 'inventory_stock') {
            $query->leftJoin('products', 'products.id', '=', 'manage_stocks.product_id');
        } elseif ($module === 'returns') {
            $query->whereExists(function (Builder $warehouseQuery) use ($tenantId, $storeId) {
                $warehouseQuery->selectRaw('1')
                    ->from('warehouses')
                    ->whereColumn('warehouses.id', 'sales_return.warehouse_id')
                    ->where('warehouses.tenant_id', $tenantId)
                    ->where('warehouses.store_id', $storeId);
            });
        }

        return $query;
    }

    private function applyFilterTree(Builder $query, string $module, string $table, array $filterNode, int $depth, int &$count = 0): void
    {
        if ($depth > self::MAX_FILTER_DEPTH) {
            throw new UnprocessableEntityHttpException('Filter nesting depth exceeds maximum allowed.');
        }

        // Support either flat list of conditions OR { logic: 'AND'|'OR', conditions: [...] }
        if (isset($filterNode['conditions']) && is_array($filterNode['conditions'])) {
            $logic = strtoupper((string) ($filterNode['logic'] ?? 'AND')) === 'OR' ? 'or' : 'and';
            $query->where(function (Builder $sub) use ($filterNode, $logic, $module, $table, $depth, &$count) {
                foreach ($filterNode['conditions'] as $child) {
                    if (isset($child['conditions'])) {
                        $subMethod = $logic === 'or' ? 'orWhere' : 'where';
                        $sub->{$subMethod}(function (Builder $nested) use ($child, $module, $table, $depth, &$count) {
                            $this->applyFilterTree($nested, $module, $table, $child, $depth + 1, $count);
                        });
                    } else {
                        $this->applyCondition($sub, $module, $table, $child, $logic, $count);
                    }
                }
            });
            return;
        }

        foreach ($filterNode as $cond) {
            if (is_array($cond)) {
                $this->applyCondition($query, $module, $table, $cond, 'and', $count);
            }
        }
    }

    private function applyCondition(Builder $query, string $module, string $table, array $cond, string $boolean, int &$count): void
    {
        $count++;
        if ($count > self::MAX_FILTER_CONDITIONS) {
            throw new UnprocessableEntityHttpException('Maximum filter conditions exceeded.');
        }

        $field = (string) ($cond['field'] ?? '');
        $operator = (string) ($cond['operator'] ?? '=');
        $value = $cond['value'] ?? null;

        $def = ReportModuleRegistry::getModuleDefinition($module);
        if (! $def || empty($def['fields'][$field]['filterable'])) {
            throw new UnprocessableEntityHttpException("Filterable field '{$field}' is not allowed.");
        }
        if (! ReportModuleRegistry::isValidOperator($operator)) {
            throw new UnprocessableEntityHttpException("Invalid filter operator: {$operator}");
        }

        $col = $this->resolveColumn($module, $table, $field);
        $method = $boolean === 'or' ? 'orWhere' : 'where';

        if ($operator === 'is_null') {
            $value ? $query->{$method . 'Null'}($col) : $query->{$method . 'NotNull'}($col);
        } elseif ($operator === 'between' && is_array($value) && count($value) === 2) {
            $query->{$method . 'Between'}($col, [$value[0], $value[1]]);
        } elseif ($operator === 'in' && is_array($value)) {
            $query->{$method . 'In'}($col, $value);
        } elseif ($operator === 'contains') {
            $query->{$method}($col, 'LIKE', '%' . (string) $value . '%');
        } else {
            $query->{$method}($col, $operator, $value);
        }
    }

    private function executeFlatQuery(
        Builder $query,
        string $module,
        string $table,
        array $columns,
        ?string $sortBy,
        string $sortDir,
        int $limit,
        array $def
    ): array {
        if (empty($columns)) {
            $columns = array_keys(array_slice($def['fields'], 0, 5, true));
        }

        $selects = ["{$table}.id as id"];
        foreach ($columns as $field) {
            $selects[] = $this->resolveColumn($module, $table, $field) . " as {$field}";
        }

        $query->select($selects);
        if ($sortBy && isset($def['fields'][$sortBy])) {
            $query->orderBy($this->resolveColumn($module, $table, $sortBy), $sortDir);
        } else {
            $query->orderByDesc("{$table}.id");
        }

        $rows = $query->limit($limit)->get()->map(fn ($r) => (array) $r)->all();

        return [
            'columns' => $columns,
            'rows' => $rows,
            'row_count' => count($rows),
            'is_grouped' => false,
        ];
    }

    private function executeGroupedQuery(
        Builder $query,
        string $module,
        string $table,
        array $groupBy,
        array $aggregations,
        array $metrics,
        ?string $dateGrouping,
        ?string $sortBy,
        string $sortDir,
        int $limit,
        User $actor
    ): array {
        $selects = [];
        $groupCols = [];
        $outCols = [];

        if ($dateGrouping && in_array($dateGrouping, ['day', 'week', 'month', 'year'], true)) {
            $dateCol = "{$table}.date";
            $expr = match ($dateGrouping) {
                'year' => "DATE_FORMAT({$dateCol}, '%Y')",
                'month' => "DATE_FORMAT({$dateCol}, '%Y-%m')",
                'week' => "DATE_FORMAT({$dateCol}, '%x-W%v')",
                default => "DATE({$dateCol})",
            };
            $selects[] = DB::raw("{$expr} as date_bucket");
            $groupCols[] = DB::raw($expr);
            $outCols[] = 'date_bucket';
        }

        foreach ($groupBy as $field) {
            $col = $this->resolveColumn($module, $table, $field);
            $selects[] = "{$col} as {$field}";
            $groupCols[] = $col;
            $outCols[] = $field;
        }

        foreach ($aggregations as $agg) {
            $fn = strtoupper((string) $agg['function']);
            $field = (string) $agg['field'];
            $alias = strtolower($fn) . '_' . ($field === '*' ? 'rows' : $field);
            $target = $field === '*' ? "{$table}.id" : $this->resolveColumn($module, $table, $field);
            $selects[] = DB::raw("{$fn}({$target}) as {$alias}");
            $outCols[] = $alias;
        }

        // Calculated metrics for sales (respecting actual vs estimated cost distinction)
        if ($module === 'sales' && ! empty($metrics)) {
            $canCost = Product::canViewProductCost($actor);
            if (in_array('revenue', $metrics, true)) {
                $selects[] = DB::raw("COALESCE(SUM(sale_items.sub_total), 0) as revenue");
                $outCols[] = 'revenue';
            }
            if ($canCost && in_array('actual_cost', $metrics, true)) {
                $selects[] = DB::raw("COALESCE(SUM(CASE WHEN sale_items.product_cost IS NOT NULL THEN sale_items.product_cost * sale_items.quantity ELSE 0 END), 0) as actual_cost");
                $outCols[] = 'actual_cost';
            }
            if ($canCost && in_array('estimated_cost', $metrics, true)) {
                $selects[] = DB::raw("COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL THEN COALESCE(products.product_cost, 0) * sale_items.quantity ELSE 0 END), 0) as estimated_cost");
                $outCols[] = 'estimated_cost';
            }
            if ($canCost && in_array('gross_profit', $metrics, true)) {
                $selects[] = DB::raw("COALESCE(SUM(sale_items.sub_total), 0) - COALESCE(SUM(COALESCE(sale_items.product_cost, products.product_cost, 0) * sale_items.quantity), 0) as gross_profit");
                $outCols[] = 'gross_profit';
            }
            if ($canCost && in_array('profit_margin', $metrics, true)) {
                $selects[] = DB::raw("CASE WHEN COALESCE(SUM(sale_items.sub_total), 0) > 0 THEN ROUND(((COALESCE(SUM(sale_items.sub_total), 0) - COALESCE(SUM(COALESCE(sale_items.product_cost, products.product_cost, 0) * sale_items.quantity), 0)) / SUM(sale_items.sub_total)) * 100, 2) ELSE 0 END as profit_margin");
                $outCols[] = 'profit_margin';
            }
        }

        if (empty($selects)) {
            $selects[] = DB::raw("COUNT({$table}.id) as count_rows");
            $outCols[] = 'count_rows';
        }

        $query->select($selects);
        if (! empty($groupCols)) {
            $query->groupBy($groupCols);
        }
        if ($sortBy && in_array($sortBy, $outCols, true)) {
            $query->orderBy($sortBy, $sortDir);
        }

        $rows = $query->limit($limit)->get()->map(fn ($r) => (array) $r)->all();

        return [
            'columns' => $outCols,
            'rows' => $rows,
            'row_count' => count($rows),
            'is_grouped' => true,
        ];
    }

    private function resolveColumn(string $module, string $table, string $field): string
    {
        if ($module === 'sales') {
            return match ($field) {
                'price_type', 'product_id', 'quantity', 'product_cost' => "sale_items.{$field}",
                'product_category_id', 'brand_id' => "products.{$field}",
                default => "{$table}.{$field}",
            };
        }

        if ($module === 'inventory_stock' && $field === 'unit_cost') {
            return 'products.product_cost';
        }

        return "{$table}.{$field}";
    }
}
