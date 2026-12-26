<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Currency;
use App\Models\CurrencyDenomination;
use App\Services\CashDrawer\DenominationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DenominationAPIController extends AppBaseController
{
    public function __construct(private DenominationService $denominationService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        $currencyId = $request->filled('currency_id') ? (int) $request->input('currency_id') : null;
        $activeOnly = filter_var($request->input('active_only', false), FILTER_VALIDATE_BOOLEAN);

        $catalog = $this->denominationService->getStoreCatalog($tenantId ?: null, $currencyId, $activeOnly);

        return $this->sendResponse([
            'currency' => $catalog['currency'] ? [
                'id' => $catalog['currency']->id,
                'code' => $catalog['currency']->code,
                'symbol' => $catalog['currency']->symbol,
                'name' => $catalog['currency']->name,
            ] : null,
            'denominations' => $catalog['denominations']->map(fn (CurrencyDenomination $d) => [
                'id' => $d->id,
                'tenant_id' => $d->tenant_id,
                'currency_id' => $d->currency_id,
                'value' => $d->value,
                'value_minor' => $d->value_minor,
                'label' => $d->label,
                'type' => $d->type,
                'sort_order' => $d->sort_order,
                'is_active' => (bool) $d->is_active,
                'is_custom_override' => $d->tenant_id !== null,
            ])->values()->all(),
        ], 'Store denominations retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $validated = $request->validate([
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'value' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'label' => ['nullable', 'string', 'max:32'],
            'type' => ['required', 'string', 'in:note,coin'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $currency = $this->denominationService->resolveStoreCurrency(
            $tenantId,
            $validated['currency_id'] ?? null
        );
        if (! $currency) {
            return $this->sendError('Currency not found.', 404);
        }

        $valueMinor = DenominationService::toMinor($validated['value']);
        $valueFormatted = DenominationService::fromMinor($valueMinor);
        $label = trim((string) ($validated['label'] ?? (string) $valueFormatted));

        $record = CurrencyDenomination::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'currency_id' => $currency->id,
                'value_minor' => $valueMinor,
            ],
            [
                'value' => $valueFormatted,
                'label' => $label,
                'type' => $validated['type'],
                'sort_order' => $validated['sort_order'] ?? 0,
                'is_active' => $validated['is_active'] ?? true,
            ]
        );

        return $this->sendResponse($record, 'Denomination saved successfully.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:32'],
            'type' => ['nullable', 'string', 'in:note,coin'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $target = CurrencyDenomination::whereKey($id)->first();
        if (! $target) {
            return $this->sendError('Denomination not found.', 404);
        }

        if ($target->tenant_id !== null && $target->tenant_id !== $tenantId) {
            return $this->sendError('Forbidden: cross-tenant denomination access denied.', 403);
        }

        // Never mutate global template rows; materialize a tenant-scoped override
        if ($target->tenant_id === null) {
            $override = CurrencyDenomination::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'currency_id' => $target->currency_id,
                    'value_minor' => $target->value_minor,
                ],
                [
                    'value' => $target->value,
                    'label' => $validated['label'] ?? $target->label,
                    'type' => $validated['type'] ?? $target->type,
                    'sort_order' => $validated['sort_order'] ?? $target->sort_order,
                    'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) $target->is_active,
                ]
            );

            return $this->sendResponse($override, 'Store denomination preference updated successfully.');
        }

        $target->fill(array_filter([
            'label' => $validated['label'] ?? null,
            'type' => $validated['type'] ?? null,
            'sort_order' => $validated['sort_order'] ?? null,
        ], fn ($v) => $v !== null));
        if (array_key_exists('is_active', $validated)) {
            $target->is_active = (bool) $validated['is_active'];
        }
        $target->save();

        return $this->sendResponse($target, 'Denomination updated successfully.');
    }

    public function resetDefaults(Request $request): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $currencyId = $request->filled('currency_id') ? (int) $request->input('currency_id') : null;
        $currency = $this->denominationService->resolveStoreCurrency($tenantId, $currencyId);
        if (! $currency) {
            return $this->sendError('Currency not found.', 404);
        }

        CurrencyDenomination::where('tenant_id', $tenantId)
            ->where('currency_id', $currency->id)
            ->delete();

        $catalog = $this->denominationService->getStoreCatalog($tenantId, $currency->id);

        return $this->sendResponse([
            'currency' => [
                'id' => $currency->id,
                'code' => $currency->code,
                'symbol' => $currency->symbol,
            ],
            'denominations' => $catalog['denominations'],
        ], 'Denomination defaults restored successfully.');
    }
}
