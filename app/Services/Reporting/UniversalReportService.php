<?php

namespace App\Services\Reporting;

use App\Exports\UniversalReportDataSheet;
use App\Exports\UniversalReportXlsxExport;
use App\Models\Adjustment;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Documents\DocumentDataService;
use App\Services\ProtectedExportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

class UniversalReportService
{
    public const MAX_EXPORT_ROWS = 10000;

    public const MODULE_CONFIG = [
        'sales' => [
            'title' => 'SALES REPORT',
            'permissions' => ['manage_reports', 'view_sales_reports', 'view_sale', 'manage_sale'],
            'columns' => [
                'date' => ['label' => 'Date', 'type' => 'date'],
                'reference_code' => ['label' => 'Reference', 'type' => 'string'],
                'customer_name' => ['label' => 'Customer', 'type' => 'string'],
                'warehouse_name' => ['label' => 'Warehouse', 'type' => 'string'],
                'grand_total' => ['label' => 'Grand Total', 'type' => 'currency', 'align' => 'right'],
                'paid_amount' => ['label' => 'Paid', 'type' => 'currency', 'align' => 'right'],
                'due_amount' => ['label' => 'Due', 'type' => 'currency', 'align' => 'right'],
            ],
        ],
        'purchases' => [
            'title' => 'PURCHASE REPORT',
            'permissions' => ['manage_reports', 'view_cost_margin_reports', 'manage_purchase'],
            'columns' => [
                'date' => ['label' => 'Date', 'type' => 'date'],
                'reference_code' => ['label' => 'Reference', 'type' => 'string'],
                'supplier_name' => ['label' => 'Supplier', 'type' => 'string'],
                'warehouse_name' => ['label' => 'Warehouse', 'type' => 'string'],
                'grand_total' => ['label' => 'Grand Total', 'type' => 'currency', 'align' => 'right'],
                'paid_amount' => ['label' => 'Paid', 'type' => 'currency', 'align' => 'right'],
            ],
        ],
        'expenses' => [
            'title' => 'EXPENSE REPORT',
            'permissions' => ['manage_reports', 'view_operational_reports', 'manage_expenses'],
            'columns' => [
                'date' => ['label' => 'Date', 'type' => 'date'],
                'reference_code' => ['label' => 'Reference', 'type' => 'string'],
                'title' => ['label' => 'Title', 'type' => 'string'],
                'warehouse_name' => ['label' => 'Warehouse', 'type' => 'string'],
                'category_name' => ['label' => 'Category', 'type' => 'string'],
                'amount' => ['label' => 'Amount', 'type' => 'currency', 'align' => 'right'],
            ],
        ],
        'stock' => [
            'title' => 'STOCK REPORT',
            'permissions' => ['manage_reports', 'view_operational_reports', 'manage_products'],
            'columns' => [
                'code' => ['label' => 'Code', 'type' => 'string'],
                'product_name' => ['label' => 'Product', 'type' => 'string'],
                'warehouse_name' => ['label' => 'Warehouse', 'type' => 'string'],
                'quantity' => ['label' => 'Quantity', 'type' => 'number', 'align' => 'right'],
                'product_price' => ['label' => 'Price', 'type' => 'currency', 'align' => 'right'],
            ],
        ],
        'subscriptions' => [
            'title' => 'SUBSCRIPTION REPORT',
            'superadmin_only' => true,
            'permissions' => [],
            'columns' => [
                'user_name' => ['label' => 'Customer / Tenant', 'type' => 'string'],
                'plan_name' => ['label' => 'Plan', 'type' => 'string'],
                'status' => ['label' => 'Status', 'type' => 'string'],
                'start_date' => ['label' => 'Start Date', 'type' => 'date'],
                'end_date' => ['label' => 'End Date', 'type' => 'date'],
                'payable_amount' => ['label' => 'Amount', 'type' => 'currency', 'align' => 'right'],
            ],
        ],
        'audit_logs' => [
            'title' => 'SUBSCRIPTION AUDIT LOGS',
            'superadmin_only' => true,
            'permissions' => [],
            'columns' => [
                'created_at' => ['label' => 'Timestamp', 'type' => 'date'],
                'action_type' => ['label' => 'Action', 'type' => 'string'],
                'actor_email' => ['label' => 'Actor', 'type' => 'string'],
                'customer_email' => ['label' => 'Tenant / Customer', 'type' => 'string'],
                'reason' => ['label' => 'Reason', 'type' => 'string'],
            ],
        ],
    ];

    public function __construct(private DocumentDataService $documentDataService)
    {
    }

    public function assertAuthorized(string $module, User $user): void
    {
        $meta = self::MODULE_CONFIG[$module] ?? null;
        if ($meta && ! empty($meta['superadmin_only']) && ! $user->hasRole(Role::SUPER_ADMIN)) {
            throw new AuthorizationException('Super Admin authorization required.');
        }

        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return;
        }

        $fallbackPerms = str_contains(strtolower($module), 'profit')
            ? ['manage_reports', 'view_profit_loss_reports']
            : [
                'manage_reports',
                'export_custom_reports',
                'view_operational_reports',
                'view_sales_reports',
                'view_profit_loss_reports',
                'view_cost_margin_reports',
                'view_customer_supplier_reports',
            ];

        $perms = $meta['permissions'] ?? $fallbackPerms;
        if (! $user->hasAnyPermission($perms)) {
            throw new AuthorizationException('Unauthorized to access this report.');
        }
    }

    /**
     * Build the full matching dataset (beyond pagination), applying allowlisted columns,
     * filters, sorting, and grouping with subtotals.
     */
    public function buildDataset(string $module, array $params, User $user): array
    {
        $this->assertAuthorized($module, $user);

        $meta = self::MODULE_CONFIG[$module] ?? null;
        $allowlistedCols = $meta['columns'] ?? [];

        if ($meta !== null) {
            $rawRows = $this->queryAuthoritativeRows($module, $params, $user);
        } else {
            // Summary/custom report payload mode (e.g. Profit & Loss, Best Customers, Top Selling)
            $rawRows = is_array($params['rows'] ?? null) ? $params['rows'] : [];
            if (empty($allowlistedCols) && is_array($params['columns'] ?? null)) {
                foreach ($params['columns'] as $c) {
                    $k = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($c['key'] ?? ''));
                    if ($k !== '') {
                        $allowlistedCols[$k] = [
                            'label' => (string) ($c['label'] ?? $k),
                            'type' => in_array($c['type'] ?? 'string', ['string', 'number', 'currency', 'date'], true)
                                ? $c['type']
                                : 'string',
                            'align' => ($c['align'] ?? 'left') === 'right' ? 'right' : 'left',
                        ];
                    }
                }
            }
        }

        // Validate selected columns against allowlist
        $requestedKeys = is_array($params['selected_columns'] ?? null) && count($params['selected_columns']) > 0
            ? $params['selected_columns']
            : array_keys($allowlistedCols);

        $selectedColumns = [];
        foreach ($requestedKeys as $key) {
            if (isset($allowlistedCols[$key])) {
                $selectedColumns[] = array_merge(['key' => $key], $allowlistedCols[$key]);
            }
        }
        if (empty($selectedColumns)) {
            foreach ($allowlistedCols as $key => $info) {
                $selectedColumns[] = array_merge(['key' => $key], $info);
            }
        }

        // Apply sorting against allowlisted column
        $sortBy = (string) ($params['sort_by'] ?? '');
        $sortDir = strtolower((string) ($params['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($sortBy !== '' && isset($allowlistedCols[$sortBy])) {
            usort($rawRows, function ($a, $b) use ($sortBy, $sortDir) {
                $va = $a[$sortBy] ?? '';
                $vb = $b[$sortBy] ?? '';
                $cmp = (is_numeric($va) && is_numeric($vb))
                    ? ((float) $va <=> (float) $vb)
                    : strcmp((string) $va, (string) $vb);
                return $sortDir === 'asc' ? $cmp : -$cmp;
            });
        }

        // Compute numeric totals across all matching rows
        $totals = [];
        foreach ($selectedColumns as $col) {
            if (in_array($col['type'], ['currency', 'number'], true)) {
                $sum = 0.0;
                foreach ($rawRows as $r) {
                    $v = $r[$col['key']] ?? 0;
                    if (is_numeric($v)) {
                        $sum += (float) $v;
                    }
                }
                $totals[$col['label']] = round($sum, 2);
            }
        }

        // Optional grouping with subtotal rows
        $groupBy = (string) ($params['group_by'] ?? '');
        if ($groupBy !== '' && isset($allowlistedCols[$groupBy]) && count($rawRows) > 0) {
            $rawRows = $this->applyGrouping($rawRows, $selectedColumns, $groupBy);
        }

        $storeId = isset($params['store_id']) ? (int) $params['store_id'] : null;
        $storeMeta = $this->documentDataService->resolveStoreMetaForReport($user, $storeId);

        return [
            'title' => (string) ($params['title'] ?? $meta['title'] ?? 'CUSTOM REPORT'),
            'columns' => $selectedColumns,
            'rows' => $rawRows,
            'totals' => $totals,
            'filters' => is_array($params['filters'] ?? null) ? $params['filters'] : [],
            'store' => $storeMeta,
        ];
    }

    private function applyGrouping(array $rows, array $columns, string $groupBy): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $gKey = (string) ($row[$groupBy] ?? 'Other');
            $groups[$gKey][] = $row;
        }

        $groupedRows = [];
        $firstKey = $columns[0]['key'] ?? $groupBy;

        foreach ($groups as $groupVal => $items) {
            foreach ($items as $item) {
                $groupedRows[] = $item;
            }
            $subtotalRow = [];
            foreach ($columns as $col) {
                $k = $col['key'];
                if ($k === $firstKey) {
                    $subtotalRow[$k] = "Subtotal ({$groupVal})";
                } elseif (in_array($col['type'], ['currency', 'number'], true)) {
                    $subtotalRow[$k] = round(array_sum(array_map(fn ($i) => is_numeric($i[$k] ?? null) ? (float) $i[$k] : 0.0, $items)), 2);
                } else {
                    $subtotalRow[$k] = '';
                }
            }
            $groupedRows[] = $subtotalRow;
        }

        return $groupedRows;
    }

    private function queryAuthoritativeRows(string $module, array $params, User $user): array
    {
        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $tenantId = (string) ($user->tenant_id ?? '');
        if ($isSuperAdmin) {
            if (! empty($params['store_id'])) {
                $store = Store::findOrFail((int) $params['store_id']);
                $tenantId = (string) ($store->tenant_id ?? '');
            } else {
                $tenantId = (string) ($user->tenant_id ?? '');
            }
        }

        $startDate = $params['start_date'] ?? null;
        $endDate = $params['end_date'] ?? null;
        $warehouseId = ! empty($params['warehouse_id']) && ! in_array(strtolower((string) $params['warehouse_id']), ['all', 'null', 'undefined'], true)
            ? (int) $params['warehouse_id']
            : null;
        $search = trim((string) ($params['search'] ?? ''));

        if (in_array($module, ['sales', 'purchases', 'expenses', 'stock'], true)) {
            if ($tenantId === '') {
                return [];
            }
            if (! $isSuperAdmin && $warehouseId) {
                SalesReportQueryService::assertWarehouseStoreAccess($user, $warehouseId);
            }
        }

        if ($module === 'sales') {
            $q = Sale::withoutGlobalScopes()
                ->lifecycleActive()
                ->with([
                    'customer' => fn ($cq) => $cq->withoutGlobalScope('tenant'),
                    'warehouse' => fn ($wq) => $wq->withoutGlobalScope('tenant'),
                ])
                ->where('tenant_id', $tenantId);
            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            } elseif ($startDate) {
                $q->whereDate('date', '>=', $startDate);
            } elseif ($endDate) {
                $q->whereDate('date', '<=', $endDate);
            }
            if ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            }
            if (! $isSuperAdmin) {
                SalesReportQueryService::scopeWarehouseQueryByStoreAccess($q, $user, 'warehouse');
            }
            if ($search !== '') {
                $q->where('reference_code', 'like', "%{$search}%");
            }
            return $q->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (Sale $s) => [
                'date' => (string) $s->date,
                'reference_code' => (string) $s->reference_code,
                'customer_name' => (string) ($s->customer?->name ?? 'Walk-in'),
                'warehouse_name' => (string) ($s->warehouse?->name ?? ''),
                'grand_total' => (float) $s->grand_total,
                'paid_amount' => (float) ($s->paid_amount ?? 0),
                'due_amount' => max(0.0, (float) $s->grand_total - (float) ($s->paid_amount ?? 0)),
            ])->all();
        }

        if ($module === 'purchases') {
            $q = Purchase::withoutGlobalScopes()
                ->lifecycleActive()
                ->with([
                    'supplier' => fn ($sq) => $sq->withoutGlobalScope('tenant'),
                    'warehouse' => fn ($wq) => $wq->withoutGlobalScope('tenant'),
                ])
                ->where('tenant_id', $tenantId);
            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            } elseif ($startDate) {
                $q->whereDate('date', '>=', $startDate);
            } elseif ($endDate) {
                $q->whereDate('date', '<=', $endDate);
            }
            if ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            }
            if (! $isSuperAdmin) {
                SalesReportQueryService::scopeWarehouseQueryByStoreAccess($q, $user, 'warehouse');
            }
            if ($search !== '') {
                $q->where('reference_code', 'like', "%{$search}%");
            }
            return $q->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (Purchase $p) => [
                'date' => (string) $p->date,
                'reference_code' => (string) $p->reference_code,
                'supplier_name' => (string) ($p->supplier?->name ?? ''),
                'warehouse_name' => (string) ($p->warehouse?->name ?? ''),
                'grand_total' => (float) $p->grand_total,
                'paid_amount' => (float) ($p->paid_amount ?? 0),
            ])->all();
        }

        if ($module === 'expenses') {
            $q = Expense::withoutGlobalScopes()
                ->lifecycleActive()
                ->with([
                    'warehouse' => fn ($wq) => $wq->withoutGlobalScope('tenant'),
                    'expenseCategory' => fn ($eq) => $eq->withoutGlobalScope('tenant'),
                ])
                ->where('tenant_id', $tenantId);
            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            } elseif ($startDate) {
                $q->whereDate('date', '>=', $startDate);
            } elseif ($endDate) {
                $q->whereDate('date', '<=', $endDate);
            }
            if ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            }
            if (! $isSuperAdmin) {
                SalesReportQueryService::scopeWarehouseQueryByStoreAccess($q, $user, 'warehouse', true);
            }
            if ($search !== '') {
                $q->where(function ($sub) use ($search) {
                    $sub->where('reference_code', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%");
                });
            }
            return $q->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (Expense $e) => [
                'date' => (string) $e->date,
                'reference_code' => (string) ($e->reference_code ?? ('EX-' . $e->id)),
                'title' => (string) ($e->title ?? ''),
                'warehouse_name' => (string) ($e->warehouse?->name ?? ''),
                'category_name' => (string) ($e->expenseCategory?->name ?? ''),
                'amount' => (float) $e->amount,
            ])->all();
        }

        if ($module === 'stock') {
            $q = ManageStock::withoutGlobalScopes()
                ->with([
                    'product' => fn ($pq) => $pq->withoutGlobalScope('tenant'),
                    'warehouse' => fn ($wq) => $wq->withoutGlobalScope('tenant'),
                ])
                ->where('tenant_id', $tenantId);
            if ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            }
            if (! $isSuperAdmin) {
                SalesReportQueryService::scopeWarehouseQueryByStoreAccess($q, $user, 'warehouse');
            }
            if ($search !== '') {
                $q->whereHas('product', function ($pq) use ($search) {
                    $pq->withoutGlobalScope('tenant')
                        ->where(function ($sub) use ($search) {
                            $sub->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            }
            return $q->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (ManageStock $st) => [
                'code' => (string) ($st->product?->code ?? ''),
                'product_name' => (string) ($st->product?->name ?? ''),
                'warehouse_name' => (string) ($st->warehouse?->name ?? ''),
                'quantity' => (float) $st->quantity,
                'product_price' => (float) ($st->product?->product_price ?? 0),
            ])->all();
        }

        if ($module === 'subscriptions') {
            $q = Subscription::with([
                'user' => fn ($uq) => $uq->withoutGlobalScope('tenant'),
                'plan',
            ]);
            if (! empty($params['store_id']) && $tenantId !== '') {
                $q->whereHas('user', fn ($uq) => $uq->withoutGlobalScope('tenant')->where('tenant_id', $tenantId));
            }
            if ($startDate && $endDate) {
                $q->whereBetween('start_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            } elseif ($startDate) {
                $q->whereDate('start_date', '>=', $startDate);
            } elseif ($endDate) {
                $q->whereDate('start_date', '<=', $endDate);
            }
            if ($search !== '') {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('user', function ($uq) use ($search) {
                        $uq->withoutGlobalScope('tenant')
                            ->where(function ($inner) use ($search) {
                                $inner->where('email', 'like', "%{$search}%")
                                    ->orWhere('first_name', 'like', "%{$search}%");
                            });
                    })->orWhereHas('plan', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%");
                    });
                });
            }
            return $q->orderByDesc('id')->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (Subscription $sub) => [
                'user_name' => (string) ($sub->user?->email ?? $sub->user?->first_name ?? ''),
                'plan_name' => (string) ($sub->plan?->name ?? ''),
                'status' => (string) $sub->status,
                'start_date' => (string) ($sub->start_date ?? ''),
                'end_date' => (string) ($sub->end_date ?? ''),
                'payable_amount' => (float) ($sub->payable_amount ?? $sub->plan_amount ?? 0),
            ])->all();
        }

        if ($module === 'audit_logs') {
            $q = SubscriptionAuditLog::with([
                'actor' => fn ($aq) => $aq->withoutGlobalScope('tenant'),
                'user' => fn ($uq) => $uq->withoutGlobalScope('tenant'),
            ]);
            if (! empty($params['store_id']) && $tenantId !== '') {
                $q->whereHas('user', fn ($uq) => $uq->withoutGlobalScope('tenant')->where('tenant_id', $tenantId));
            }
            if ($startDate && $endDate) {
                $q->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            } elseif ($startDate) {
                $q->where('created_at', '>=', $startDate . ' 00:00:00');
            } elseif ($endDate) {
                $q->where('created_at', '<=', $endDate . ' 23:59:59');
            }
            if ($search !== '') {
                $q->where(function ($sub) use ($search) {
                    $sub->where('action_type', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('actor', fn ($aq) => $aq->withoutGlobalScope('tenant')->where('email', 'like', "%{$search}%"))
                        ->orWhereHas('user', fn ($uq) => $uq->withoutGlobalScope('tenant')->where('email', 'like', "%{$search}%"));
                });
            }
            return $q->orderByDesc('id')->limit(self::MAX_EXPORT_ROWS)->get()->map(fn (SubscriptionAuditLog $log) => [
                'created_at' => (string) $log->created_at,
                'action_type' => (string) ($log->action_type ?? ''),
                'actor_email' => (string) ($log->actor?->email ?? 'System'),
                'customer_email' => (string) ($log->user?->email ?? ''),
                'reason' => (string) ($log->reason ?? ''),
            ])->all();
        }

        return [];
    }

    public function exportToFile(array $dataset, string $format, string $module): string
    {
        $slug = preg_replace('/[^A-Za-z0-9\-_]/', '-', $module) . '-' . now()->format('YmdHis');

        if ($format === 'xlsx') {
            $export = new UniversalReportXlsxExport(
                $dataset['title'],
                $dataset['columns'],
                $dataset['rows'],
                [
                    'store_name' => $dataset['store']['name'] ?? 'StockMate',
                    'filters' => $dataset['filters'],
                    'totals' => $dataset['totals'],
                ]
            );
            return ProtectedExportService::storeExcel($export, "Report-{$slug}");
        }

        if ($format === 'csv') {
            $raw = $this->renderCsv($dataset['columns'], $dataset['rows']);
            $path = ProtectedExportService::buildProtectedPath('csv', "Report-{$slug}", 'csv');
            Storage::disk(ProtectedExportService::diskName())->put($path, $raw);
            return route('private-files.download', ['path' => $path]);
        }

        // PDF via existing Universal PDF pipeline
        $pdfDoc = [
            'title' => $dataset['title'],
            'date' => now()->format('Y-m-d'),
            'store' => $dataset['store'],
            'filters' => $dataset['filters'],
            'columns' => $dataset['columns'],
            'rows' => $dataset['rows'],
            'summary' => [
                'grandTotal' => reset($dataset['totals']) !== false ? reset($dataset['totals']) : null,
            ],
        ];
        $pdfContent = generatePDF('pdf.universal-document-pdf', [
            'doc' => $pdfDoc,
            'format' => 'a4',
        ], ['paper' => 'a4', 'orientation' => 'portrait', 'mpdf' => ['format' => 'A4']]);

        return ProtectedExportService::storePdf("Report-{$slug}", $pdfContent);
    }

    public function renderCsv(array $columns, array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        // UTF-8 BOM for Excel Bangla Unicode compatibility
        fwrite($fh, "\xEF\xBB\xBF");

        fputcsv($fh, array_map(fn ($c) => (string) ($c['label'] ?? $c['key'] ?? ''), $columns));
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $col) {
                $val = (string) ($row[$col['key']] ?? '');
                $line[] = UniversalReportDataSheet::neutralizeFormula($val);
            }
            fputcsv($fh, $line);
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return (string) $csv;
    }

    private function storeProtectedArtifact(string $relativePath, string $content): string
    {
        Storage::disk('local_protected')->put($relativePath, $content);
        if (method_exists(ProtectedExportService::class, 'signedUrl')) {
            return ProtectedExportService::signedUrl($relativePath);
        }
        return route('api.universal-report-download', ['path' => base64_encode($relativePath)]);
    }
}
