<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\PosRegisterTerminal;
use App\Rules\TenantPosEnabledWarehouse;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PosTerminalAPIController extends AppBaseController
{
    public function index(): JsonResponse
    {
        $terminals = PosRegisterTerminal::with('warehouse:id,name')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return $this->sendResponse($terminals, 'POS terminals retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required',
                'string',
                'max:32',
                'unique:pos_register_terminals,code,NULL,id,tenant_id,' . $tenantId,
            ],
            'warehouse_id' => ['nullable', 'integer', new TenantPosEnabledWarehouse()],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['warehouse_id'])) {
            SalesReportQueryService::assertWarehouseStoreAccess(Auth::user(), (int) $validated['warehouse_id']);
        }

        if (! empty($validated['is_default'])) {
            PosRegisterTerminal::where('tenant_id', $tenantId)->update(['is_default' => false]);
        }

        $terminal = PosRegisterTerminal::create([
            'tenant_id' => $tenantId,
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'is_default' => $validated['is_default'] ?? false,
        ]);

        return $this->sendResponse($terminal, 'POS terminal created successfully.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $terminal = PosRegisterTerminal::whereKey($id)->first();
        if (! $terminal) {
            return $this->sendError('POS terminal not found.', 404);
        }

        if (! empty($terminal->warehouse_id)) {
            SalesReportQueryService::assertWarehouseStoreAccess(Auth::user(), (int) $terminal->warehouse_id);
        }

        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $tenantId = (string) $terminal->tenant_id;
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                'unique:pos_register_terminals,code,' . $terminal->id . ',id,tenant_id,' . $tenantId,
            ],
            'warehouse_id' => ['nullable', 'integer', new TenantPosEnabledWarehouse()],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['warehouse_id'])) {
            SalesReportQueryService::assertWarehouseStoreAccess(Auth::user(), (int) $validated['warehouse_id']);
        }

        if (! empty($validated['is_default'])) {
            PosRegisterTerminal::where('tenant_id', $tenantId)
                ->where('id', '!=', $terminal->id)
                ->update(['is_default' => false]);
        }

        $terminal->fill($validated);
        if (isset($validated['code'])) {
            $terminal->code = strtoupper(trim($validated['code']));
        }
        $terminal->save();

        return $this->sendResponse($terminal, 'POS terminal updated successfully.');
    }
}
