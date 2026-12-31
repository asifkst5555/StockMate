<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\ReportTemplate;
use App\Services\Documents\DocumentDataService;
use App\Services\Reporting\UniversalReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UniversalReportController extends AppBaseController
{
    public function preview(Request $request, UniversalReportService $service): JsonResponse
    {
        $validated = $this->validateReportRequest($request);
        $user = Auth::user();
        $dataset = $service->buildDataset($validated['module'], $validated, $user);

        return $this->sendResponse([
            'title' => $dataset['title'],
            'columns' => $dataset['columns'],
            'rows' => array_slice($dataset['rows'], 0, 200),
            'total_rows' => count($dataset['rows']),
            'totals' => $dataset['totals'],
            'filters' => $dataset['filters'],
            'store' => $dataset['store'],
        ], 'Report preview generated.');
    }

    public function export(Request $request, UniversalReportService $service): JsonResponse
    {
        $validated = $this->validateReportRequest($request, true);
        $user = Auth::user();
        $dataset = $service->buildDataset($validated['module'], $validated, $user);
        $format = strtolower((string) ($validated['format'] ?? 'xlsx'));
        $url = $service->exportToFile($dataset, $format, $validated['module']);

        return $this->sendResponse([
            'download_url' => $url,
            'format' => $format,
            'total_rows' => count($dataset['rows']),
        ], 'Report exported successfully.');
    }

    public function listTemplates(Request $request, UniversalReportService $service): JsonResponse
    {
        $module = (string) $request->query('module', '');
        $user = Auth::user();
        $service->assertAuthorized($module !== '' ? $module : 'custom', $user);

        $requestedStoreId = $request->query('store_id');
        $activeStoreId = 0;
        if ($requestedStoreId !== null && $requestedStoreId !== '' && is_numeric($requestedStoreId) && (int) $requestedStoreId > 0) {
            app(DocumentDataService::class)->resolveStoreMetaForReport($user, (int) $requestedStoreId);
            $activeStoreId = (int) $requestedStoreId;
        } elseif (! empty($user->store_id)) {
            $activeStoreId = (int) $user->store_id;
        } elseif ($activeStore = getActiveStore()) {
            $activeStoreId = (int) $activeStore->id;
        }

        $q = ReportTemplate::withoutGlobalScopes()
            ->where('tenant_id', (string) ($user->tenant_id ?? ''))
            ->where(function ($sub) use ($user, $activeStoreId) {
                $sub->where(function ($priv) use ($user, $activeStoreId) {
                    $priv->where('user_id', $user->id)
                        ->where('visibility', '!=', 'store_shared');
                    if ($activeStoreId > 0) {
                        $priv->where(function ($s) use ($activeStoreId) {
                            $s->where('store_id', $activeStoreId)
                                ->orWhere('store_id', 0);
                        });
                    }
                })->orWhere(function ($shared) use ($activeStoreId) {
                    $shared->where('visibility', 'store_shared');
                    if ($activeStoreId > 0) {
                        $shared->where('store_id', $activeStoreId);
                    }
                });
            });

        if ($module !== '') {
            $q->where('module', $module);
        }

        return $this->sendResponse($q->orderByDesc('id')->get(), 'Report templates retrieved.');
    }

    public function saveTemplate(Request $request, UniversalReportService $service): JsonResponse
    {
        $validated = $request->validate([
            'module' => 'required|string|max:64',
            'name' => 'required|string|max:191',
            'config_json' => 'required|array',
            'visibility' => 'nullable|in:private,store_shared',
            'store_id' => 'nullable|integer|min:1',
        ]);

        $user = Auth::user();
        $service->assertAuthorized($validated['module'], $user);

        $storeId = ! empty($validated['store_id'])
            ? (int) $validated['store_id']
            : (int) ($user->store_id ?: (getActiveStore()?->id ?? 0));
        if (! empty($validated['store_id'])) {
            app(DocumentDataService::class)->resolveStoreMetaForReport($user, $storeId);
        }

        $template = ReportTemplate::create([
            'tenant_id' => (string) ($user->tenant_id ?? ''),
            'store_id' => $storeId,
            'user_id' => $user->id,
            'name' => $validated['name'],
            'module' => $validated['module'],
            'config_json' => $validated['config_json'],
            'visibility' => $validated['visibility'] ?? 'private',
        ]);

        return $this->sendResponse($template, 'Report template saved.');
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        $template = ReportTemplate::withoutGlobalScopes()
            ->where('tenant_id', (string) ($user->tenant_id ?? ''))
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:191',
            'config_json' => 'sometimes|array',
            'visibility' => 'sometimes|in:private,store_shared',
        ]);

        $template->update($validated);
        return $this->sendResponse($template, 'Report template updated.');
    }

    public function deleteTemplate(int $id): JsonResponse
    {
        $user = Auth::user();
        $template = ReportTemplate::withoutGlobalScopes()
            ->where('tenant_id', (string) ($user->tenant_id ?? ''))
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $template->delete();
        return $this->sendSuccess('Report template deleted.');
    }

    private function validateReportRequest(Request $request, bool $requireFormat = false): array
    {
        return $request->validate([
            'module' => 'required|string|max:64',
            'format' => $requireFormat ? 'required|string|in:pdf,xlsx,csv' : 'nullable|string|in:pdf,xlsx,csv',
            'title' => 'nullable|string|max:191',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'warehouse_id' => 'nullable',
            'store_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:191',
            'selected_columns' => 'nullable|array',
            'sort_by' => 'nullable|string|max:64',
            'sort_dir' => 'nullable|in:asc,desc',
            'group_by' => 'nullable|string|max:64',
            'filters' => 'nullable|array',
            'columns' => 'nullable|array',
            'rows' => 'nullable|array',
        ]);
    }
}
