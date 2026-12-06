<?php

namespace App\Services\Importing\Handlers;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\ImportJob;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;

class MasterDataImportHandler
{
    public function __construct(private ImportLineageService $lineageService)
    {
    }

    public function validateRow(array $row, string $module): void
    {
        if (empty($row['name'])) {
            throw new \InvalidArgumentException(ucfirst($module) . ' name is required.');
        }

        if (in_array($module, ['customers', 'suppliers', 'warehouses'], true) && empty($row['phone'])) {
            throw new \InvalidArgumentException(ucfirst($module) . ' phone is required.');
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $module = $job->module;
        $this->validateRow($row, $module);

        $tenantId = (string) $job->tenant_id;
        $name = trim((string) $row['name']);

        [$modelClass, $existing, $payload] = match ($module) {
            'categories' => [
                ProductCategory::class,
                ProductCategory::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('name', $name)->first(),
                ['tenant_id' => $tenantId, 'name' => $name],
            ],
            'brands' => [
                Brand::class,
                Brand::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('name', $name)->first(),
                ['tenant_id' => $tenantId, 'name' => $name, 'description' => $row['description'] ?? null],
            ],
            'units' => [
                Unit::class,
                Unit::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('name', $name)->first(),
                [
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'short_name' => $row['short_name'] ?? strtolower(substr($name, 0, 5)),
                    'base_unit' => (int) ($row['base_unit'] ?? 1),
                ],
            ],
            'customers' => [
                Customer::class,
                Customer::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                    ->where(function ($q) use ($row, $name) {
                        if (! empty($row['email'])) {
                            $q->where('email', trim((string) $row['email']));
                        } else {
                            $q->where('name', $name);
                        }
                    })->first(),
                [
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'email' => $row['email'] ?? (strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name)) . '@imported.local'),
                    'phone' => (string) $row['phone'],
                    'country' => $row['country'] ?? 'N/A',
                    'city' => $row['city'] ?? 'N/A',
                    'address' => $row['address'] ?? 'N/A',
                ],
            ],
            'suppliers' => [
                Supplier::class,
                Supplier::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                    ->where(function ($q) use ($row, $name) {
                        if (! empty($row['email'])) {
                            $q->where('email', trim((string) $row['email']));
                        } else {
                            $q->where('name', $name);
                        }
                    })->first(),
                [
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'email' => $row['email'] ?? (strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name)) . '@imported.local'),
                    'phone' => (string) $row['phone'],
                    'country' => $row['country'] ?? 'N/A',
                    'city' => $row['city'] ?? 'N/A',
                    'address' => $row['address'] ?? 'N/A',
                ],
            ],
            'warehouses' => [
                Warehouse::class,
                Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('name', $name)->first(),
                [
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'phone' => (string) $row['phone'],
                    'country' => $row['country'] ?? 'N/A',
                    'city' => $row['city'] ?? 'N/A',
                    'email' => $row['email'] ?? null,
                    'zip_code' => $row['zip_code'] ?? null,
                ],
            ],
            default => throw new \InvalidArgumentException("Unsupported master data module: {$module}"),
        };

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate {$module} record: {$name}");
            }
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_SKIP) {
                return 'skipped';
            }

            $keys = array_keys($payload);
            $beforeSnapshot = array_intersect_key($existing->getAttributes(), array_flip($keys));
            $existing->update($payload);
            $afterSnapshot = array_intersect_key($existing->fresh()->getAttributes(), array_flip($keys));
            $this->lineageService->recordUpdated($job, $modelClass, $existing->id, $beforeSnapshot, $afterSnapshot);

            return 'updated';
        }

        if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_UPDATE) {
            throw new \InvalidArgumentException("Record not found for update_existing in {$module}: {$name}");
        }

        $created = $modelClass::create($payload);
        $this->lineageService->recordCreated($job, $modelClass, $created->id, $payload);

        return 'created';
    }
}
