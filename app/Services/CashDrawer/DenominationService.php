<?php

namespace App\Services\CashDrawer;

use App\Models\CashCount;
use App\Models\CashCountItem;
use App\Models\Currency;
use App\Models\CurrencyDenomination;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class DenominationService
{
    public const DEFAULT_CATALOG = [
        'BDT' => [
            ['value' => 1000.00, 'label' => '1000', 'type' => 'note'],
            ['value' => 500.00, 'label' => '500', 'type' => 'note'],
            ['value' => 200.00, 'label' => '200', 'type' => 'note'],
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'coin'],
            ['value' => 2.00, 'label' => '2', 'type' => 'coin'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
        ],
        'USD' => [
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'note'],
            ['value' => 1.00, 'label' => '1', 'type' => 'note'],
            ['value' => 0.25, 'label' => '0.25', 'type' => 'coin'],
            ['value' => 0.10, 'label' => '0.10', 'type' => 'coin'],
            ['value' => 0.05, 'label' => '0.05', 'type' => 'coin'],
            ['value' => 0.01, 'label' => '0.01', 'type' => 'coin'],
        ],
        'EUR' => [
            ['value' => 500.00, 'label' => '500', 'type' => 'note'],
            ['value' => 200.00, 'label' => '200', 'type' => 'note'],
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'note'],
            ['value' => 2.00, 'label' => '2', 'type' => 'coin'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
            ['value' => 0.50, 'label' => '0.50', 'type' => 'coin'],
        ],
        'GBP' => [
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'note'],
            ['value' => 2.00, 'label' => '2', 'type' => 'coin'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
            ['value' => 0.50, 'label' => '0.50', 'type' => 'coin'],
            ['value' => 0.20, 'label' => '0.20', 'type' => 'coin'],
            ['value' => 0.10, 'label' => '0.10', 'type' => 'coin'],
        ],
        'INR' => [
            ['value' => 500.00, 'label' => '500', 'type' => 'note'],
            ['value' => 200.00, 'label' => '200', 'type' => 'note'],
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'coin'],
            ['value' => 2.00, 'label' => '2', 'type' => 'coin'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
        ],
        'SAR' => [
            ['value' => 500.00, 'label' => '500', 'type' => 'note'],
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'note'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
            ['value' => 0.50, 'label' => '0.50', 'type' => 'coin'],
        ],
        'AED' => [
            ['value' => 1000.00, 'label' => '1000', 'type' => 'note'],
            ['value' => 500.00, 'label' => '500', 'type' => 'note'],
            ['value' => 200.00, 'label' => '200', 'type' => 'note'],
            ['value' => 100.00, 'label' => '100', 'type' => 'note'],
            ['value' => 50.00, 'label' => '50', 'type' => 'note'],
            ['value' => 20.00, 'label' => '20', 'type' => 'note'],
            ['value' => 10.00, 'label' => '10', 'type' => 'note'],
            ['value' => 5.00, 'label' => '5', 'type' => 'note'],
            ['value' => 1.00, 'label' => '1', 'type' => 'coin'],
        ],
    ];

    public static function toMinor(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function fromMinor(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function formatLabel(float $value, ?string $symbol = null): string
    {
        $formatted = fmod($value, 1.0) === 0.0
            ? number_format($value, 0, '.', '')
            : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $symbol ? ($symbol . $formatted) : $formatted;
    }

    /**
     * Format persisted cash count snapshots without reconstructing missing records from current settings.
     */
    public static function formatCashCountsForApi(Collection $counts, string $fallbackCurrencySymbol = ''): array
    {
        $hasLabelCol = Schema::hasColumn('cash_count_items', 'label');
        $hasCurrencySymbolCol = Schema::hasColumn('cash_counts', 'currency_symbol');
        $hasCurrencyCodeCol = Schema::hasColumn('cash_counts', 'currency_code');

        return $counts->map(function (CashCount $count) use (
            $fallbackCurrencySymbol,
            $hasLabelCol,
            $hasCurrencySymbolCol,
            $hasCurrencyCodeCol
        ) {
            $currencySymbol = $hasCurrencySymbolCol ? ($count->currency_symbol ?? null) : null;
            if (! $currencySymbol && $count->relationLoaded('currency') && $count->currency) {
                $currencySymbol = $count->currency->symbol;
            }
            $currencySymbol = $currencySymbol ?: $fallbackCurrencySymbol;

            $currencyCode = $hasCurrencyCodeCol ? ($count->currency_code ?? null) : null;
            if (! $currencyCode && $count->relationLoaded('currency') && $count->currency) {
                $currencyCode = $count->currency->code;
            }

            $items = $count->items->map(function (CashCountItem $item) use ($hasLabelCol, $currencySymbol) {
                $snapshotLabel = $hasLabelCol ? ($item->label ?? null) : null;
                $denomLabel = $item->relationLoaded('denomination') ? ($item->denomination?->label ?? null) : null;
                $resolvedLabel = $snapshotLabel ?: ($denomLabel ?: self::formatLabel((float) $item->denomination_value));

                return [
                    'id' => $item->id,
                    'denomination_id' => $item->denomination_id,
                    'label' => $resolvedLabel,
                    'display_label' => $currencySymbol !== '' ? ($currencySymbol . $resolvedLabel) : $resolvedLabel,
                    'denomination_value' => (float) $item->denomination_value,
                    'value_minor' => (int) $item->value_minor,
                    'denomination_type' => $item->denomination_type,
                    'quantity' => (int) $item->quantity,
                    'subtotal' => (float) $item->subtotal,
                    'subtotal_minor' => (int) $item->subtotal_minor,
                ];
            })->sortByDesc('value_minor')->values()->all();

            return [
                'id' => $count->id,
                'shift_id' => $count->shift_id,
                'currency_id' => $count->currency_id,
                'currency_code' => $currencyCode,
                'currency_symbol' => $currencySymbol,
                'context' => $count->context,
                'reference_type' => $count->reference_type,
                'reference_id' => $count->reference_id,
                'total_amount' => (float) $count->total_amount,
                'total_minor' => (int) $count->total_minor,
                'counted_by_user_id' => $count->counted_by_user_id,
                'counted_at' => $count->counted_at,
                'notes' => $count->notes,
                'items' => $items,
            ];
        })->values()->all();
    }

    public function resolveStoreCurrency(?string $tenantId, ?int $requestedCurrencyId = null): ?Currency
    {
        if (! Schema::hasTable('currencies')) {
            return null;
        }

        if ($requestedCurrencyId) {
            $explicit = Currency::whereKey($requestedCurrencyId)->first();
            if ($explicit) {
                return $explicit;
            }
        }

        if ($tenantId && Schema::hasTable('settings')) {
            $currencyId = Setting::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('key', 'currency')
                ->value('value');

            if ($currencyId) {
                $storeCurrency = Currency::whereKey((int) $currencyId)->first();
                if ($storeCurrency) {
                    return $storeCurrency;
                }
            }
        }

        return Currency::where('code', 'USD')->first() ?? Currency::orderBy('id')->first();
    }

    public function ensureGlobalDefaultsForCurrency(Currency $currency): void
    {
        if (! Schema::hasTable('currency_denominations')) {
            return;
        }

        $code = strtoupper(trim((string) $currency->code));
        $preset = self::DEFAULT_CATALOG[$code] ?? null;
        if (! $preset) {
            return;
        }

        foreach ($preset as $index => $entry) {
            $valueMinor = self::toMinor($entry['value']);
            $exists = CurrencyDenomination::query()
                ->whereNull('tenant_id')
                ->where('currency_id', $currency->id)
                ->where('value_minor', $valueMinor)
                ->exists();

            if (! $exists) {
                CurrencyDenomination::create([
                    'tenant_id' => null,
                    'currency_id' => $currency->id,
                    'value' => self::fromMinor($valueMinor),
                    'value_minor' => $valueMinor,
                    'label' => $entry['label'],
                    'type' => $entry['type'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            }
        }
    }

    public function getStoreCatalog(?string $tenantId, ?int $currencyId = null, bool $activeOnly = false): array
    {
        $currency = $this->resolveStoreCurrency($tenantId, $currencyId);
        if (! $currency || ! Schema::hasTable('currency_denominations')) {
            return ['currency' => $currency, 'denominations' => collect()];
        }

        $this->ensureGlobalDefaultsForCurrency($currency);

        $rows = CurrencyDenomination::query()
            ->where('currency_id', $currency->id)
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('tenant_id');
                if ($tenantId) {
                    $q->orWhere('tenant_id', $tenantId);
                }
            })
            ->orderBy('sort_order')
            ->orderByDesc('value_minor')
            ->get();

        // Tenant-scoped row for the same value_minor overrides the global default
        $mergedByMinor = [];
        foreach ($rows as $row) {
            $minorKey = (int) $row->value_minor;
            if (! isset($mergedByMinor[$minorKey]) || $row->tenant_id !== null) {
                $mergedByMinor[$minorKey] = $row;
            }
        }

        /** @var Collection $collection */
        $collection = collect(array_values($mergedByMinor))
            ->sortByDesc('value_minor')
            ->values();

        if ($activeOnly) {
            $collection = $collection->filter(fn (CurrencyDenomination $d) => (bool) $d->is_active)->values();
        }

        return [
            'currency' => $currency,
            'denominations' => $collection,
        ];
    }

    public function calculateItems(?string $tenantId, ?int $currencyId, array $rawItems): array
    {
        $catalog = $this->getStoreCatalog($tenantId, $currencyId, false);
        /** @var Currency|null $currency */
        $currency = $catalog['currency'];
        /** @var Collection $denominations */
        $denominations = $catalog['denominations'];
        $byId = $denominations->keyBy('id');
        $byMinor = $denominations->keyBy('value_minor');

        $computedItems = [];
        $totalMinor = 0;

        foreach ($rawItems as $raw) {
            if (! is_array($raw)) {
                throw new UnprocessableEntityHttpException('Invalid denomination entry payload.');
            }

            $quantity = $raw['quantity'] ?? 0;
            if (! is_numeric($quantity) || (int) $quantity != $quantity || (int) $quantity < 0) {
                throw new UnprocessableEntityHttpException('Denomination quantity must be a non-negative integer.');
            }
            $qty = (int) $quantity;

            $matched = null;
            $valueMinor = null;
            $denomType = CurrencyDenomination::TYPE_NOTE;

            if (! empty($raw['denomination_id'])) {
                $matched = $byId->get((int) $raw['denomination_id']);
                if (! $matched) {
                    throw new UnprocessableEntityHttpException('Selected denomination is not valid for this store currency.');
                }
                if (! $matched->is_active && $qty > 0) {
                    throw new UnprocessableEntityHttpException('Cannot use an inactive denomination (' . $matched->label . ').');
                }
                $valueMinor = (int) $matched->value_minor;
                $denomType = $matched->type;
            } elseif (isset($raw['value']) && is_numeric($raw['value'])) {
                $valueFloat = (float) $raw['value'];
                if ($valueFloat <= 0) {
                    throw new UnprocessableEntityHttpException('Denomination value must be positive.');
                }
                $valueMinor = self::toMinor($valueFloat);
                $matched = $byMinor->get($valueMinor);
                if (! $matched) {
                    throw new UnprocessableEntityHttpException('Denomination value ' . $valueFloat . ' is not configured for this store currency.');
                }
                if (! $matched->is_active && $qty > 0) {
                    throw new UnprocessableEntityHttpException('Cannot use an inactive denomination (' . $matched->label . ').');
                }
                $denomType = $matched->type;
            } else {
                throw new UnprocessableEntityHttpException('Each denomination entry must reference denomination_id or value.');
            }

            if ($qty === 0) {
                continue;
            }

            $subtotalMinor = $valueMinor * $qty;
            $totalMinor += $subtotalMinor;

            $computedItems[] = [
                'denomination_id' => $matched?->id,
                'denomination_value' => self::fromMinor($valueMinor),
                'value_minor' => $valueMinor,
                'denomination_type' => $denomType,
                'label' => $matched?->label ?? self::formatLabel(self::fromMinor($valueMinor)),
                'quantity' => $qty,
                'subtotal' => self::fromMinor($subtotalMinor),
                'subtotal_minor' => $subtotalMinor,
            ];
        }

        return [
            'currency' => $currency,
            'total_minor' => $totalMinor,
            'total_amount' => self::fromMinor($totalMinor),
            'items' => $computedItems,
        ];
    }

    public function recordCashCount(
        string $tenantId,
        ?int $shiftId,
        int $countedByUserId,
        string $context,
        array $rawItems,
        ?int $currencyId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null
    ): CashCount {
        $calculated = $this->calculateItems($tenantId, $currencyId, $rawItems);

        return DB::transaction(function () use (
            $tenantId,
            $shiftId,
            $countedByUserId,
            $context,
            $calculated,
            $referenceType,
            $referenceId,
            $notes
        ) {
            $countPayload = [
                'tenant_id' => $tenantId,
                'shift_id' => $shiftId,
                'currency_id' => $calculated['currency']?->id,
                'context' => $context,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'total_amount' => $calculated['total_amount'],
                'total_minor' => $calculated['total_minor'],
                'counted_by_user_id' => $countedByUserId,
                'notes' => $notes,
                'counted_at' => now(),
            ];
            if (Schema::hasColumn('cash_counts', 'currency_code')) {
                $countPayload['currency_code'] = $calculated['currency']?->code;
            }
            if (Schema::hasColumn('cash_counts', 'currency_symbol')) {
                $countPayload['currency_symbol'] = $calculated['currency']?->symbol;
            }

            $count = CashCount::create($countPayload);
            $hasItemLabelCol = Schema::hasColumn('cash_count_items', 'label');

            foreach ($calculated['items'] as $item) {
                $itemPayload = $item;
                if (! $hasItemLabelCol) {
                    unset($itemPayload['label']);
                }
                CashCountItem::create(array_merge($itemPayload, [
                    'cash_count_id' => $count->id,
                ]));
            }

            return $count->load('items');
        });
    }
}
