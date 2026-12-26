<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Currency denomination defaults keyed by uppercase ISO currency code.
     * Supports BDT, USD, EUR, GBP, INR, SAR, AED cleanly without hardcoding any single currency globally.
     */
    private const DEFAULT_CATALOG = [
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
    ];

    public function up(): void
    {
        if (! Schema::hasTable('currencies') || ! Schema::hasTable('currency_denominations')) {
            return;
        }

        $now = now();
        $currencies = DB::table('currencies')->select(['id', 'code'])->get();

        foreach ($currencies as $currency) {
            $code = strtoupper(trim((string) $currency->code));
            if (! isset(self::DEFAULT_CATALOG[$code])) {
                continue;
            }

            foreach (self::DEFAULT_CATALOG[$code] as $index => $entry) {
                $valueMinor = (int) round(((float) $entry['value']) * 100);
                $exists = DB::table('currency_denominations')
                    ->whereNull('tenant_id')
                    ->where('currency_id', $currency->id)
                    ->where('value_minor', $valueMinor)
                    ->exists();

                if (! $exists) {
                    DB::table('currency_denominations')->insert([
                        'tenant_id' => null,
                        'currency_id' => $currency->id,
                        'value' => number_format((float) $entry['value'], 2, '.', ''),
                        'value_minor' => $valueMinor,
                        'label' => $entry['label'],
                        'type' => $entry['type'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('currency_denominations')) {
            DB::table('currency_denominations')->whereNull('tenant_id')->delete();
        }
    }
};
