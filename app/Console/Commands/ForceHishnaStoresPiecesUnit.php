<?php

namespace App\Console\Commands;

use App\Services\Unit\HishnaPiecesUnitService;
use Illuminate\Console\Command;

class ForceHishnaStoresPiecesUnit extends Command
{
    protected $signature = 'stockmate:force-hishna-pieces-unit {--dry-run : Report affected counts without modifying the database}';

    protected $description = 'Standardize all existing products in Store 1062 (Lounge By Hishna) and Store 1063 (Hishna Agro Food) to canonical Pieces (pc) unit.';

    public function handle(HishnaPiecesUnitService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stores = $service->resolveTargetStores();

        if ($stores->isEmpty()) {
            $this->warn('No target stores found matching Store IDs 1062 / 1063.');

            return self::SUCCESS;
        }

        $this->info($dryRun
            ? '[DRY RUN] Inspecting Hishna stores for Pieces (pc) unit standardization...'
            : 'Applying canonical Pieces (pc) unit standardization for Hishna stores...');

        $rows = [];
        foreach ($stores as $store) {
            $result = $service->standardizeStoreProducts($store, $dryRun);
            $rows[] = [
                $result['store_id'],
                $result['store_name'],
                $result['tenant_id'],
                "{$result['canonical_unit_id']} ({$result['canonical_unit_name']} / {$result['canonical_unit_short_name']})",
                $result['main_products_total'],
                $result['main_products_needing_update'],
                $result['main_products_updated'],
                $result['products_total'],
                $result['products_needing_update'],
                $result['products_updated'],
            ];
        }

        $this->table(
            [
                'Store ID',
                'Store Name',
                'Tenant ID',
                'Canonical Unit',
                'Main Total',
                'Main Need Update',
                'Main Updated',
                'Products Total',
                'Products Need Update',
                'Products Updated',
            ],
            $rows
        );

        return self::SUCCESS;
    }
}
