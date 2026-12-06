<?php

namespace App\Services;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportQueueService
{
    /**
     * Get the private disk name for protected import uploads.
     */
    public function diskName(): string
    {
        return (string) config('filesystems.protected', 'local_protected');
    }

    /**
     * Validate and resolve the store for the authenticated user.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function validateAndResolveStore(?int $requestedStoreId, User $user): Store
    {
        $userId = $user->id;
        $tenantId = $user->tenant_id;

        if ($requestedStoreId !== null) {
            $store = Store::find($requestedStoreId);

            if (! $store) {
                throw ValidationException::withMessages([
                    'store_id' => ['The selected store is invalid.'],
                ]);
            }

            // Tenant boundary verification
            if ($tenantId && $store->tenant_id && $tenantId !== $store->tenant_id) {
                throw new AuthorizationException('User is not authorized for the requested store.');
            }

            // User-to-store authorization check
            $isOwner = ((int) $store->user_id === (int) $userId);
            $isAssigned = UserStore::where('user_id', $userId)
                ->where('store_id', $store->id)
                ->exists();
            $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);

            if (! $isOwner && ! $isAssigned && ! $isSuperAdmin) {
                throw new AuthorizationException('User is not authorized for the requested store.');
            }

            return $store;
        }

        // Auto-resolve primary store if not explicitly passed by client
        $store = Store::where('user_id', $userId)->first();

        if (! $store) {
            $assigned = UserStore::where('user_id', $userId)->first();
            if ($assigned) {
                $store = $assigned->store;
            }
        }

        if (! $store && $tenantId) {
            $store = Store::where('tenant_id', $tenantId)->first();
        }

        if (! $store) {
            throw ValidationException::withMessages([
                'store_id' => ['No active store found or assigned to this user.'],
            ]);
        }

        return $store;
    }

    /**
     * Store the uploaded file in private protected storage and count total rows.
     *
     * @throws ValidationException
     */
    public function storePrivateUpload(UploadedFile $file, ?string $tenantId): array
    {
        $allowedExtensions = ['csv', 'txt', 'xlsx', 'xls'];
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'csv');

        if (! in_array($extension, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded file must be a file of type: csv, txt, xlsx, xls.'],
            ]);
        }

        $disk = $this->diskName();
        $safeTenant = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) ($tenantId ?: 'global'));
        $nonce = bin2hex(random_bytes(16));
        $fileName = "{$nonce}.{$extension}";
        $directory = "{$safeTenant}/imports/products";

        $storedPath = Storage::disk($disk)->putFileAs($directory, $file, $fileName);

        if (! $storedPath) {
            throw new \RuntimeException('Failed to save uploaded import file to private storage.');
        }

        $totalRows = $this->countFileRows($disk, $storedPath, $extension);

        return [
            'disk' => $disk,
            'path' => $storedPath,
            'original_name' => $file->getClientOriginalName(),
            'total_rows' => $totalRows,
        ];
    }

    /**
     * Count rows safely without loading the full file into memory.
     */
    public function countFileRows(string $disk, string $relPath, string $extension): int
    {
        $fullPath = Storage::disk($disk)->path($relPath);

        if (! file_exists($fullPath)) {
            return 0;
        }

        if (in_array($extension, ['csv', 'txt'], true)) {
            $handle = fopen($fullPath, 'r');
            if ($handle === false) {
                return 0;
            }

            $count = 0;
            // Skip header row
            if (fgetcsv($handle) !== false) {
                while (fgetcsv($handle) !== false) {
                    $count++;
                }
            }
            fclose($handle);

            return $count;
        }

        // For XLSX/XLS, inspect worksheet metadata via listWorksheetInfo
        try {
            $reader = IOFactory::createReaderForFile($fullPath);
            $reader->setReadDataOnly(true);
            $info = $reader->listWorksheetInfo($fullPath);
            $total = (int) ($info[0]['totalRows'] ?? 0);

            return max(0, $total - 1); // exclude header row
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Prepare, validate store access, save private file, and create tracking record.
     * Includes orphan file protection if tracking record creation fails.
     *
     * @throws AuthenticationException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function prepareAndStoreUpload(Request $request): ProductImport
    {
        $user = Auth::user();
        if (! $user) {
            throw new AuthenticationException('Unauthenticated.');
        }

        $store = $this->validateAndResolveStore($request->input('store_id'), $user);
        $uploadInfo = $this->storePrivateUpload($request->file('file'), $user->tenant_id);

        $chunkSize = (int) config('inventory.chunk_size', 100);
        $totalChunks = $uploadInfo['total_rows'] > 0
            ? (int) ceil($uploadInfo['total_rows'] / $chunkSize)
            : 0;

        try {
            return ProductImport::create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'store_id' => $store->id,
                'file_path' => $uploadInfo['path'],
                'file_name' => $uploadInfo['original_name'],
                'disk' => $uploadInfo['disk'],
                'status' => ProductImport::STATUS_PENDING,
                'total_rows' => $uploadInfo['total_rows'],
                'processed_rows' => 0,
                'successful_rows' => 0,
                'failed_rows' => 0,
                'current_chunk' => 0,
                'total_chunks' => $totalChunks,
            ]);
        } catch (\Throwable $e) {
            // Delete uploaded private file if tracking record creation fails (Orphan file protection)
            Storage::disk($uploadInfo['disk'])->delete($uploadInfo['path']);
            throw $e;
        }
    }

    /**
     * Clean up private import file if needed.
     */
    public function cleanupImportFile(ProductImport $import): bool
    {
        $disk = $import->disk ?: $this->diskName();
        if ($import->file_path && Storage::disk($disk)->exists($import->file_path)) {
            return Storage::disk($disk)->delete($import->file_path);
        }

        return false;
    }

    /**
     * Whitelist row catalog attributes for error payload storage.
     */
    public function whitelistRowData(array $row): array
    {
        return [
            'name'           => (string) ($row[0] ?? ''),
            'code'           => (string) ($row[1] ?? ''),
            'category'       => (string) ($row[2] ?? ''),
            'brand'          => (string) ($row[3] ?? ''),
            'barcode_symbol' => (string) ($row[4] ?? ''),
            'product_cost'   => (string) ($row[5] ?? ''),
            'product_price'  => (string) ($row[6] ?? ''),
            'product_unit'   => (string) ($row[7] ?? ''),
            'sale_unit'      => (string) ($row[8] ?? ''),
            'purchase_unit'  => (string) ($row[9] ?? ''),
            'stock_alert'    => (string) ($row[10] ?? ''),
            'order_tax'      => (string) ($row[11] ?? ''),
            'tax_type'       => (string) ($row[12] ?? ''),
            'notes'          => (string) ($row[13] ?? ''),
            'warehouse'      => (string) ($row[14] ?? ''),
            'supplier'       => (string) ($row[15] ?? ''),
            'quantity'       => (string) ($row[16] ?? ''),
            'status'         => (string) ($row[17] ?? ''),
            'variation'      => (string) ($row[18] ?? ''),
            'variation_type' => (string) ($row[19] ?? ''),
            'showroom_price' => (string) ($row[20] ?? ''),
            'wholesale_price' => (string) ($row[21] ?? ''),
        ];
    }

    /**
     * Main background chunk processing loop executed by ProcessProductImportJob.
     */
    public function processImport(ProductImport $import, $lock, User $user, Store $store): void
    {
        $disk = $import->disk ?: $this->diskName();
        $fullPath = Storage::disk($disk)->path($import->file_path);

        if (! file_exists($fullPath)) {
            throw new \RuntimeException("Import file not found on protected storage: {$import->file_path}");
        }

        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION) ?: 'csv');
        $chunkSize = (int) config('inventory.chunk_size', 100);

        if (in_array($extension, ['csv', 'txt'], true)) {
            $this->processCsvImport($import, $fullPath, $chunkSize, $lock, $store);
        } else {
            $this->processSpreadsheetImport($import, $fullPath, $chunkSize, $lock, $store);
        }

        // Finalize import status if not cancelled
        $import->refresh();
        if ($import->status === ProductImport::STATUS_CANCELLED) {
            $this->cleanupImportFile($import);

            return;
        }

        $finalStatus = ($import->failed_rows > 0 && $import->successful_rows === 0)
            ? ProductImport::STATUS_FAILED
            : ProductImport::STATUS_COMPLETED;

        // Atomic conditional update ensures STATUS_CANCELLED is never overwritten
        ProductImport::where('id', $import->id)
            ->where('status', '!=', ProductImport::STATUS_CANCELLED)
            ->update([
                'status' => $finalStatus,
                'completed_at' => now(),
            ]);

        $import->refresh();
        $this->cleanupImportFile($import);
    }

    /**
     * Process CSV import file using chunk streaming.
     */
    protected function processCsvImport(ProductImport $import, string $fullPath, int $chunkSize, $lock, Store $store): void
    {
        $handle = fopen($fullPath, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open CSV import file at {$fullPath}");
        }

        // Skip header row
        fgetcsv($handle);

        // Resume support: skip already committed chunks
        $skipCount = $import->current_chunk * $chunkSize;
        for ($s = 0; $s < $skipCount && ! feof($handle); $s++) {
            fgetcsv($handle);
        }

        $currentRowIndex = $skipCount + 1;

        while (! feof($handle)) {
            // Check cancellation flag between chunks
            if ($import->fresh()->status === ProductImport::STATUS_CANCELLED) {
                break;
            }

            $chunkRows = [];
            while (count($chunkRows) < $chunkSize && ($row = fgetcsv($handle)) !== false) {
                // Ignore empty lines
                if (empty(array_filter($row, fn($val) => $val !== null && trim((string)$val) !== ''))) {
                    continue;
                }
                $chunkRows[] = [
                    'row' => $row,
                    'index' => $currentRowIndex++,
                ];
            }

            if (empty($chunkRows)) {
                break;
            }

            $this->processChunkTransaction($import, $chunkRows, $store);

            // Heartbeat: refresh atomic store lock TTL (300s) after each chunk commits
            $lockKey = "product_import_store_{$store->id}";
            $lock->forceRelease();
            $refreshed = Cache::lock($lockKey, 300);
            $refreshed->get();
            $lock = $refreshed;
        }

        fclose($handle);
    }

    /**
     * Process XLSX/XLS import file using spreadsheet sheet reading.
     */
    protected function processSpreadsheetImport(ProductImport $import, string $fullPath, int $chunkSize, $lock, Store $store): void
    {
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($fullPath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = (int) $sheet->getHighestDataRow();

        $startRow = 2 + ($import->current_chunk * $chunkSize);

        for ($rowIdx = $startRow; $rowIdx <= $highestRow; $rowIdx += $chunkSize) {
            if ($import->fresh()->status === ProductImport::STATUS_CANCELLED) {
                break;
            }

            $chunkRows = [];
            $endRow = min($rowIdx + $chunkSize - 1, $highestRow);

            for ($r = $rowIdx; $r <= $endRow; $r++) {
                $row = $sheet->rangeToArray("A{$r}:T{$r}", null, true, true, false)[0];
                if (empty(array_filter($row, fn($val) => $val !== null && trim((string)$val) !== ''))) {
                    continue;
                }
                $chunkRows[] = [
                    'row' => $row,
                    'index' => $r - 1,
                ];
            }

            if (! empty($chunkRows)) {
                $this->processChunkTransaction($import, $chunkRows, $store);

                $lockKey = "product_import_store_{$store->id}";
                $lock->forceRelease();
                $refreshed = Cache::lock($lockKey, 300);
                $refreshed->get();
                $lock = $refreshed;
            }
        }
    }

    /**
     * Execute a chunk of rows within an isolated database transaction.
     */
    protected function processChunkTransaction(ProductImport $import, array $chunkRows, Store $store): void
    {
        $generatedBarcodePaths = [];
        $chunkCache = [];

        try {
            DB::transaction(function () use ($import, $chunkRows, $store, &$generatedBarcodePaths, &$chunkCache) {
                $errorRecords = [];
                $validCount = 0;
                $failedCount = 0;

                foreach ($chunkRows as $item) {
                    $row = $item['row'];
                    $rowIndex = $item['index'];

                    try {
                        $barcodePath = $this->processSingleRow($row, $rowIndex, $store, $chunkCache);
                        if ($barcodePath) {
                            $generatedBarcodePaths[] = $barcodePath;
                        }
                        $validCount++;
                    } catch (\Throwable $rowException) {
                        $failedCount++;
                        $errorRecords[] = [
                            'product_import_id' => $import->id,
                            'tenant_id'         => $import->tenant_id,
                            'row_number'        => $rowIndex,
                            'sku'               => ! empty($row[1]) ? (string) $row[1] : null,
                            'product_name'      => ! empty($row[0]) ? (string) $row[0] : null,
                            'errors'            => json_encode(['row' => [$rowException->getMessage()]]),
                            'raw_data'          => json_encode($this->whitelistRowData($row)),
                            'created_at'        => now(),
                            'updated_at'        => now(),
                        ];
                    }
                }

                if (! empty($errorRecords)) {
                    ProductImportError::insert($errorRecords);
                }

                $import->increment('processed_rows', count($chunkRows));
                $import->increment('successful_rows', $validCount);
                $import->increment('failed_rows', $failedCount);
                $import->increment('current_chunk');
            });
        } catch (\Throwable $chunkException) {
            // Clean up any barcode PNGs generated during this uncommitted chunk rollback
            $barcodeService = app(BarcodeService::class);
            $disk = Storage::disk($barcodeService->storageDisk());
            foreach ($generatedBarcodePaths as $path) {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            }

            throw $chunkException;
        }
    }

    /**
     * Process an individual product row according to authoritative StockMate business logic.
     *
     * @throws \InvalidArgumentException
     */
    public function processSingleRow(array $row, int $rowIndex, Store $store, array &$chunkCache = []): ?string
    {
        // 1. Mandatory field validations
        if (empty($row[0])) {
            throw new \InvalidArgumentException('Product name field is required.');
        }
        if (empty($row[1])) {
            throw new \InvalidArgumentException('Product code/SKU field is required.');
        }
        if (empty($row[2])) {
            throw new \InvalidArgumentException('Product category field is required.');
        }
        if (empty($row[3])) {
            throw new \InvalidArgumentException('Product brand field is required.');
        }
        if (empty($row[4])) {
            throw new \InvalidArgumentException('Product barcode symbol field is required.');
        }
        if (! isset($row[5]) || ! is_numeric($row[5])) {
            throw new \InvalidArgumentException('Product cost field must be a valid number.');
        }
        if (! isset($row[6]) || ! is_numeric($row[6])) {
            throw new \InvalidArgumentException('Product price field must be a valid number.');
        }
        if (empty($row[7])) {
            throw new \InvalidArgumentException('Product unit field is required.');
        }
        if (empty($row[8])) {
            throw new \InvalidArgumentException('Sale unit field is required.');
        }
        if (empty($row[9])) {
            throw new \InvalidArgumentException('Purchase unit field is required.');
        }
        if (empty($row[12])) {
            throw new \InvalidArgumentException('Tax type field is required.');
        }

        $taxType = null;
        if (strtolower(trim($row[12])) === 'exclusive') {
            $taxType = 1;
        } elseif (strtolower(trim($row[12])) === 'inclusive') {
            $taxType = 2;
        } else {
            throw new \InvalidArgumentException('Tax type ' . $row[12] . ' is not found.');
        }

        // 2. Determine product type based on variation columns
        $isVariationProduct = ! empty($row[18]) || ! empty($row[19]);

        // 3. Duplicate checks (tenant-isolated via Multitenantable)
        if (! $isVariationProduct) {
            $productNameExists = Product::where('name', $row[0])->exists();
            if ($productNameExists) {
                throw new \InvalidArgumentException('Product Name ' . $row[0] . ' already exists.');
            }
        }

        $productCodeExists = Product::where('code', $row[1])->exists();
        if ($productCodeExists) {
            throw new \InvalidArgumentException('Product Code ' . $row[1] . ' already exists.');
        }

        // 4. Category resolution (per-chunk cached)
        $categoryKey = mb_strtolower(trim($row[2]));
        if (isset($chunkCache['categories'][$categoryKey])) {
            $productCategoryId = $chunkCache['categories'][$categoryKey];
        } else {
            $productCategory = ProductCategory::where('name', $row[2])->first();
            if ($productCategory) {
                $productCategoryId = $productCategory->id;
            } else {
                $productCategory = ProductCategory::create(['name' => $row[2]]);
                $productCategoryId = $productCategory->id;
            }
            $chunkCache['categories'][$categoryKey] = $productCategoryId;
        }

        // 5. Brand resolution (per-chunk cached)
        $brandKey = mb_strtolower(trim($row[3]));
        if (isset($chunkCache['brands'][$brandKey])) {
            $brandId = $chunkCache['brands'][$brandKey];
        } else {
            $brand = Brand::where('name', $row[3])->first();
            if ($brand) {
                $brandId = $brand->id;
            } else {
                $brand = Brand::create(['name' => $row[3]]);
                $brandId = $brand->id;
            }
            $chunkCache['brands'][$brandKey] = $brandId;
        }

        // 6. Base Unit resolution (per-chunk cached)
        $baseUnitKey = mb_strtolower(trim($row[7]));
        if (isset($chunkCache['base_units'][$baseUnitKey])) {
            $productUnitId = $chunkCache['base_units'][$baseUnitKey];
        } else {
            $baseUnit = BaseUnit::whereRaw('LOWER(name) = ?', [$baseUnitKey])->first();
            if (! $baseUnit) {
                throw new \InvalidArgumentException('Product unit ' . $row[7] . ' is not found.');
            }
            $productUnitId = $baseUnit->id;
            $chunkCache['base_units'][$baseUnitKey] = $productUnitId;
        }

        // 7. Sale and Purchase Unit resolution (per-chunk cached)
        $saleUnitKey = mb_strtolower(trim($row[8])) . ':' . $productUnitId;
        if (isset($chunkCache['units'][$saleUnitKey])) {
            $saleUnit = $chunkCache['units'][$saleUnitKey];
        } else {
            $saleUnit = Unit::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($row[8]))])
                ->where('base_unit', $productUnitId)
                ->first();
            if (! $saleUnit) {
                throw new \InvalidArgumentException('Sale unit ' . $row[8] . ' is not found.');
            }
            $chunkCache['units'][$saleUnitKey] = $saleUnit;
        }

        $purchaseUnitKey = mb_strtolower(trim($row[9])) . ':' . $productUnitId;
        if (isset($chunkCache['units'][$purchaseUnitKey])) {
            $purchaseUnit = $chunkCache['units'][$purchaseUnitKey];
        } else {
            $purchaseUnit = Unit::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($row[9]))])
                ->where('base_unit', $productUnitId)
                ->first();
            if (! $purchaseUnit) {
                throw new \InvalidArgumentException('Purchase unit ' . $row[9] . ' is not found.');
            }
            $chunkCache['units'][$purchaseUnitKey] = $purchaseUnit;
        }

        // 8. Barcode Symbol resolution
        $barcodeService = app(BarcodeService::class);
        $barcodeSymbol = $barcodeService->symbolFromName((string) ($row[4] ?? ''));
        if ($barcodeSymbol === null) {
            throw new \InvalidArgumentException('Product barcode symbol ' . $row[4] . ' is not found.');
        }

        $productType = $isVariationProduct ? MainProduct::VARIATION_PRODUCT : MainProduct::SINGLE_PRODUCT;

        // 9. MainProduct resolution
        $mainProduct = null;
        if ($isVariationProduct && ! empty($row[18])) {
            $mainProduct = MainProduct::where('name', $row[0])
                ->where('product_type', MainProduct::VARIATION_PRODUCT)
                ->first();
        }

        if (! $mainProduct) {
            $mainProduct = MainProduct::create([
                'name' => $row[0],
                'code' => (string) $row[1],
                'product_unit' => $productUnitId,
                'product_type' => $productType,
            ]);
        }

        // 10. Product creation
        $productData = [
            'name' => $row[0],
            'code' => (string) $row[1],
            'product_code' => (string) $row[1],
            'product_category_id' => $productCategoryId,
            'brand_id' => $brandId,
            'barcode_symbol' => $barcodeSymbol,
            'product_cost' => $row[5],
            'product_price' => $row[6],
            'showroom_price' => isset($row[20]) && $row[20] !== '' && is_numeric($row[20]) ? (float) $row[20] : null,
            'wholesale_price' => isset($row[21]) && $row[21] !== '' && is_numeric($row[21]) ? (float) $row[21] : null,
            'product_unit' => $productUnitId,
            'sale_unit' => $saleUnit->id,
            'purchase_unit' => $purchaseUnit->id,
            'stock_alert' => isset($row[10]) && is_numeric($row[10]) ? $row[10] : null,
            'order_tax' => isset($row[11]) && is_numeric($row[11]) ? $row[11] : null,
            'tax_type' => $taxType,
            'notes' => isset($row[13]) ? $row[13] : null,
            'main_product_id' => $mainProduct->id,
        ];

        $product = Product::create($productData);

        // 11. Product Variations (per-chunk cached)
        if ($isVariationProduct && ! empty($row[18]) && ! empty($row[19])) {
            $varKey = mb_strtolower(trim($row[18]));
            if (isset($chunkCache['variations'][$varKey])) {
                $variation = $chunkCache['variations'][$varKey];
            } else {
                $variation = Variation::firstOrCreate(['name' => trim($row[18])]);
                $chunkCache['variations'][$varKey] = $variation;
            }

            $varTypeKey = $variation->id . ':' . mb_strtolower(trim($row[19]));
            if (isset($chunkCache['variation_types'][$varTypeKey])) {
                $variationType = $chunkCache['variation_types'][$varTypeKey];
            } else {
                $variationType = VariationType::firstOrCreate([
                    'name' => trim($row[19]),
                    'variation_id' => $variation->id,
                ]);
                $chunkCache['variation_types'][$varTypeKey] = $variationType;
            }

            VariationProduct::create([
                'main_product_id' => $mainProduct->id,
                'product_id' => $product->id,
                'variation_id' => $variation->id,
                'variation_type_id' => $variationType->id,
            ]);
        }

        // 12. Initial Purchase & Stock Allocation
        if (! empty($row[14]) && ! empty($row[15]) && ! empty($row[16])) {
            $warehouseKey = mb_strtolower(trim($row[14]));
            if (isset($chunkCache['warehouses'][$warehouseKey])) {
                $warehouse = $chunkCache['warehouses'][$warehouseKey];
            } else {
                $warehouse = Warehouse::whereRaw('LOWER(name) = ?', [$warehouseKey])->first();
                if (! $warehouse) {
                    throw new \InvalidArgumentException("Warehouse '{$row[14]}' is not found.");
                }
                $chunkCache['warehouses'][$warehouseKey] = $warehouse;
            }

            $supplierKey = mb_strtolower(trim($row[15]));
            if (isset($chunkCache['suppliers'][$supplierKey])) {
                $supplier = $chunkCache['suppliers'][$supplierKey];
            } else {
                $supplier = Supplier::whereRaw('LOWER(name) = ?', [$supplierKey])->first();
                if (! $supplier) {
                    throw new \InvalidArgumentException("Supplier '{$row[15]}' is not found.");
                }
                $chunkCache['suppliers'][$supplierKey] = $supplier;
            }

            $statusRaw = strtolower(trim((string) ($row[17] ?? '')));
            if ($statusRaw === 'received') {
                $status = Purchase::RECEIVED;
            } elseif ($statusRaw === 'ordered') {
                $status = Purchase::ORDERED;
            } else {
                $status = Purchase::PENDING;
            }

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            $importQty = $stockService->assertPositiveQuantity($row[16], 'Import purchase quantity must be greater than zero.');

            $purchase = Purchase::create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'date' => Carbon::now()->format('Y-m-d'),
                'status' => $status,
            ]);

            $purchaseItem = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'product_id' => $product->id,
                'product_cost' => $product->product_cost,
                'net_unit_cost' => $product->product_cost,
                'tax_type' => $product->tax_type,
                'tax_value' => $product->order_tax,
                'tax_amount' => 0,
                'discount_type' => Purchase::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'purchase_unit' => $product->purchase_unit,
                'quantity' => $importQty,
                'sub_total' => $product->product_cost * $importQty,
            ]);

            $purchase->update([
                'reference_code' => getSettingValue('purchase_code') . '_111' . $purchase->id,
                'grand_total' => $purchaseItem->sub_total,
            ]);

            if ($status === Purchase::RECEIVED && ! $stockService->hasRecordedMovement('purchase', Purchase::class, (int) $purchase->id, (int) $warehouse->id, (int) $product->id)) {
                $stockService->increase(
                    (int) $warehouse->id,
                    (int) $product->id,
                    $importQty,
                    'purchase',
                    Purchase::class,
                    (int) $purchase->id,
                    (float) $product->product_cost,
                    'Product import purchase (' . $purchase->reference_code . ')'
                );
            }
        }

        // 13. Deterministic Barcode Generation
        $reference_code = 'PR_' . $product->id;
        $barcodePath = $barcodeService->storeBarcodePng(
            (string) $row[1],
            $barcodeSymbol,
            $reference_code
        );

        return $barcodePath;
    }

    /**
     * Validate and resolve a ProductImport instance with tenant and store isolation.
     *
     * @throws AuthorizationException
     */
    public function validateImportAccess(int $importId, User $user): ProductImport
    {
        $import = ProductImport::withoutGlobalScopes()->find($importId);
        if (! $import) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException("Product import [{$importId}] not found.");
        }

        // Cross-tenant boundary verification
        if ($user->tenant_id && $import->tenant_id && $user->tenant_id !== $import->tenant_id) {
            throw new AuthorizationException('User is not authorized to access this import record.');
        }

        // Store-level authorization
        $this->validateAndResolveStore($import->store_id, $user);

        return $import;
    }

    /**
     * Get currently active import (pending or processing) for a store.
     */
    public function getActiveImport(?int $storeId, User $user): ?ProductImport
    {
        $store = $this->validateAndResolveStore($storeId, $user);

        return ProductImport::where('store_id', $store->id)
            ->whereIn('status', [ProductImport::STATUS_PENDING, ProductImport::STATUS_PROCESSING])
            ->latest('id')
            ->first();
    }

    /**
     * Get formatted progress and status payload for an import.
     */
    public function getImportStatus(int $importId, User $user): array
    {
        $import = $this->validateImportAccess($importId, $user);

        return [
            'id'                  => $import->id,
            'store_id'            => $import->store_id,
            'file_name'           => $import->file_name,
            'original_filename'   => $import->file_name,
            'status'              => $import->status,
            'total_rows'          => (int) $import->total_rows,
            'processed_rows'      => (int) $import->processed_rows,
            'successful_rows'     => (int) $import->successful_rows,
            'imported_rows'       => (int) $import->successful_rows,
            'failed_rows'         => (int) $import->failed_rows,
            'current_chunk'       => (int) $import->current_chunk,
            'total_chunks'        => (int) $import->total_chunks,
            'progress_percentage' => (float) $import->progress_percentage,
            'error_summary'       => $import->error_summary,
            'created_at'          => $import->created_at?->toIso8601String(),
            'started_at'          => $import->started_at?->toIso8601String(),
            'completed_at'        => $import->completed_at?->toIso8601String(),
        ];
    }

    /**
     * Abort an in-flight import promptly, preserving already committed chunks.
     *
     * @throws ValidationException
     */
    public function cancelImport(int $importId, User $user): ProductImport
    {
        $import = $this->validateImportAccess($importId, $user);

        if (! in_array($import->status, [ProductImport::STATUS_PENDING, ProductImport::STATUS_PROCESSING], true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot cancel an import with status '{$import->status}'."],
            ]);
        }

        // Mark as cancelled atomically
        ProductImport::where('id', $import->id)
            ->whereIn('status', [ProductImport::STATUS_PENDING, ProductImport::STATUS_PROCESSING])
            ->update([
                'status' => ProductImport::STATUS_CANCELLED,
                'completed_at' => now(),
            ]);

        // Release store lock immediately so merchant is not locked out
        $lockKey = "product_import_store_{$import->store_id}";
        Cache::lock($lockKey)->forceRelease();

        // Clean up temporary upload file
        $this->cleanupImportFile($import);

        return $import->fresh();
    }

    /**
     * Get paginated error records for an import.
     */
    public function getImportErrors(int $importId, User $user, int $perPage = 25)
    {
        $import = $this->validateImportAccess($importId, $user);

        return ProductImportError::where('product_import_id', $import->id)
            ->orderBy('row_number', 'asc')
            ->paginate($perPage);
    }

    /**
     * Stream a downloadable CSV file containing all failed rows with error descriptions.
     */
    public function exportFailedRowsCsv(int $importId, User $user): StreamedResponse
    {
        $import = $this->validateImportAccess($importId, $user);

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"failed_products_import_{$import->id}.csv\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($import) {
            $handle = fopen('php://output', 'w');

            // Standard StockMate product import CSV headers + Error Reason
            fputcsv($handle, [
                'Name', 'Code', 'Category', 'Brand', 'Barcode Symbol',
                'Product Cost', 'Product Price', 'Product Unit', 'Sale Unit', 'Purchase Unit',
                'Stock Alert', 'Order Tax', 'Tax Type', 'Notes',
                'Warehouse', 'Supplier', 'Quantity', 'Status', 'Variation', 'Variation Type',
                'Row Number', 'Error Reason',
            ]);

            ProductImportError::where('product_import_id', $import->id)
                ->orderBy('row_number', 'asc')
                ->chunk(100, function ($errors) use ($handle) {
                    foreach ($errors as $err) {
                        $raw = $err->raw_data ?: [];
                        $reasons = [];
                        if (is_array($err->errors)) {
                            foreach ($err->errors as $fieldErrors) {
                                if (is_array($fieldErrors)) {
                                    $reasons = array_merge($reasons, $fieldErrors);
                                } elseif (is_string($fieldErrors)) {
                                    $reasons[] = $fieldErrors;
                                }
                            }
                        }
                        $reasonStr = ! empty($reasons) ? implode('; ', $reasons) : 'Validation failed.';

                        fputcsv($handle, [
                            $raw['name'] ?? $err->product_name ?? '',
                            $raw['code'] ?? $err->sku ?? '',
                            $raw['category'] ?? '',
                            $raw['brand'] ?? '',
                            $raw['barcode_symbol'] ?? '',
                            $raw['product_cost'] ?? '',
                            $raw['product_price'] ?? '',
                            $raw['product_unit'] ?? '',
                            $raw['sale_unit'] ?? '',
                            $raw['purchase_unit'] ?? '',
                            $raw['stock_alert'] ?? '',
                            $raw['order_tax'] ?? '',
                            $raw['tax_type'] ?? '',
                            $raw['notes'] ?? '',
                            $raw['warehouse'] ?? '',
                            $raw['supplier'] ?? '',
                            $raw['quantity'] ?? '',
                            $raw['status'] ?? '',
                            $raw['variation'] ?? '',
                            $raw['variation_type'] ?? '',
                            $err->row_number,
                            $reasonStr,
                        ]);
                    }
                });

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Get paginated import history for a store.
     */
    public function getImportHistory(?int $storeId, User $user, int $perPage = 10)
    {
        $store = $this->validateAndResolveStore($storeId, $user);

        return ProductImport::where('store_id', $store->id)
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }
}
