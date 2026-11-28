<?php

namespace App\Services;

use App\Models\Adjustment;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CouponCode;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Hold;
use App\Models\MailTemplate;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\Supplier;
use App\Models\Taxes;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variation;
use App\Models\Warehouse;
use App\Exceptions\FilesystemDurabilityException;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class StoreBackupService
{
    public const SCHEMA_VERSION = '2026-11-26';
    public const APP_VERSION = '1.0.0';

    protected RestoreWriterLock $lock;
    protected ?RestoreOperationalGuard $operationalGuard;
    protected FilesystemCapacityService $capacityService;

    public function __construct(
        ?RestoreWriterLock $lock = null,
        ?RestoreOperationalGuard $operationalGuard = null,
        ?FilesystemCapacityService $capacityService = null
    ) {
        $this->lock = $lock ?? app(RestoreWriterLock::class);
        $this->operationalGuard = $operationalGuard ?? (app()->bound(RestoreOperationalGuard::class) ? app(RestoreOperationalGuard::class) : null);
        $this->capacityService = $capacityService ?? new FilesystemCapacityService();
    }

    public function getCapacityService(): FilesystemCapacityService
    {
        return $this->capacityService;
    }

    public function setCapacityService(FilesystemCapacityService $capacityService): self
    {
        $this->capacityService = $capacityService;
        return $this;
    }

    public function getLock(): RestoreWriterLock
    {
        return $this->lock;
    }

    public function setLock(RestoreWriterLock $lock): self
    {
        $this->lock = $lock;
        return $this;
    }

    public function getOperationalGuard(): ?RestoreOperationalGuard
    {
        return $this->operationalGuard;
    }

    public function setOperationalGuard(?RestoreOperationalGuard $operationalGuard): self
    {
        $this->operationalGuard = $operationalGuard;
        return $this;
    }

    protected const SENSITIVE_SETTING_KEYS = [
        'stripe_key',
        'stripe_secret',
        'twillo_sid',
        'twillo_token',
        'smtp_password',
        'smtp_username',
    ];

    protected const SENSITIVE_SMS_KEYS = [
        'mobile_key',
        'message_key',
        'payload',
    ];

    /**
     * Validate filesystem capacity for store backup creation.
     */
    public function validateStoreBackupCapacityPreflight(Store $store): array
    {
        $backupStorageDir = storage_path("app/private/store_backups/{$store->id}");
        $tempStagingDir = storage_path("app/private/temp_backups");

        $destinations = [
            [
                'id' => 'store_backup_storage',
                'label' => 'Store Backup Final Storage',
                'path' => $backupStorageDir,
                'required_bytes' => 10485760, // 10 MB
                'required_inodes' => 50,
            ],
            [
                'id' => 'store_backup_staging',
                'label' => 'Store Backup Temporary Staging',
                'path' => $tempStagingDir,
                'required_bytes' => 10485760, // 10 MB
                'required_inodes' => 50,
            ],
        ];

        return $this->capacityService->assertCapacity($destinations, 26214400, 50); // 25 MB reserve, 50 inodes reserve
    }

    /**
     * Create a complete, tenant-isolated backup of the given store.
     */
    public function createBackup(Store $store, User $user, ?string $note = null): StoreBackup
    {
        // 0. Preflight filesystem capacity and inode verification (Gate 3.3.4)
        $this->validateStoreBackupCapacityPreflight($store);

        // 1. Quiescence Guard Check: Reject if system is quiescing, quiesced, resuming, or in recovery_required
        if ($this->operationalGuard !== null && (
            $this->operationalGuard->isQuiescingOrQuiesced() ||
            $this->operationalGuard->isResuming()
        )) {
            throw new RuntimeException("Operational quiescence active: Store backup cannot be created while system is in quiescence or recovery mode.");
        }

        $tenantId = $store->tenant_id;
        if (empty($tenantId)) {
            throw new Exception("Store #{$store->id} has no associated tenant_id.");
        }

        $backupUid = 'bkp_' . Str::lower(Str::random(16)) . '_' . time();

        // 2. Mutual Exclusion: Acquire unified exclusive lock across backup and restore
        $acquiredLock = false;
        if ($this->lock->isAcquired()) {
            // Already held by this process/instance (e.g., pre-restore snapshot inside executeRestore)
            // If held by TYPE_RESTORE or TYPE_BACKUP within same process, we allow nested execution
        } else {
            if (!$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)) {
                throw new RuntimeException("Store backup conflict: Another backup or restore operation is currently holding the system lock.");
            }
            $acquiredLock = true;
        }

        $dateStr = now()->format('Ymd_His');
        $safeStoreName = Str::slug($store->name) ?: 'store_' . $store->id;
        $filename = "backup_{$safeStoreName}_{$dateStr}_{$backupUid}.zip";

        $tempDir = storage_path("app/private/temp_backups/{$backupUid}");

        $recordCounts = [];
        $mediaCounts = [];
        $fileChecksums = [];

        try {
            // Post-lock authoritative capacity validation (Gate 3.3.4 Remediation B)
            // Re-validate capacity while the exclusive writer lock is actively held!
            $this->validateStoreBackupCapacityPreflight($store);

            if (! File::exists($tempDir)) {
                File::makeDirectory($tempDir, 0755, true);
            }

            $zipPath = "{$tempDir}/{$filename}";
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception("Unable to create zip archive at {$zipPath}");
            }
            // 1. Extract and serialize database tables
            $tablesData = $this->extractStoreDatabaseRecords($store, $recordCounts);
            foreach ($tablesData as $tableName => $rows) {
                $jsonContent = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $entryPath = "data/{$tableName}.json";
                $zip->addFromString($entryPath, $jsonContent);
                $fileChecksums[$entryPath] = hash('sha256', $jsonContent);
            }

            // 2. Extract and package associated media files
            $this->packageStoreMedia($store, $zip, $mediaCounts, $fileChecksums);

            // 3. Generate manifest.json
            $manifest = [
                'backup_uid' => $backupUid,
                'app_name' => 'StockMate',
                'app_version' => self::APP_VERSION,
                'schema_version' => self::SCHEMA_VERSION,
                'backup_type' => 'store_backup',
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'tenant_id' => $tenantId,
                ],
                'created_at' => now()->toIso8601String(),
                'created_by' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'name' => $user->first_name . ' ' . $user->last_name,
                ],
                'note' => $note,
                'table_record_counts' => $recordCounts,
                'media_counts' => $mediaCounts,
                'total_records' => array_sum($recordCounts),
                'total_media_files' => array_sum($mediaCounts),
                'sanitized_fields' => [
                    'settings' => self::SENSITIVE_SETTING_KEYS,
                    'sms_settings' => self::SENSITIVE_SMS_KEYS,
                    'users' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
                ],
                'files' => $fileChecksums,
            ];

            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $zip->addFromString('manifest.json', $manifestJson);

            $zip->close();

            // 4. Compute overall ZIP SHA-256 and store in private disk
            $zipChecksum = hash_file('sha256', $zipPath);
            $fileSize = filesize($zipPath);

            $relativeStoragePath = "{$tenantId}/backups/{$filename}";
            $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
            $disk->put($relativeStoragePath, file_get_contents($zipPath));

            // Verify integrity of stored file
            $storedFullPath = $disk->path($relativeStoragePath);
            $verifiedChecksum = hash_file('sha256', $storedFullPath);
            if ($verifiedChecksum !== $zipChecksum) {
                throw new Exception("Checksum mismatch after copying backup to protected storage.");
            }

            // Clean up temporary local directory
            File::deleteDirectory($tempDir);

            // 5. Create database record
            return StoreBackup::create([
                'backup_uid' => $backupUid,
                'tenant_id' => $tenantId,
                'store_id' => $store->id,
                'user_id' => $user->id,
                'filename' => $filename,
                'disk' => config('filesystems.protected', 'local_protected'),
                'file_path' => $relativeStoragePath,
                'file_size' => $fileSize,
                'record_counts' => $recordCounts,
                'media_counts' => $mediaCounts,
                'checksum' => $zipChecksum,
                'manifest' => $manifest,
                'status' => StoreBackup::STATUS_VERIFIED,
            ]);

        } catch (Exception $e) {
            if (File::exists($tempDir)) {
                File::deleteDirectory($tempDir);
            }
            throw $e;
        } finally {
            if ($acquiredLock) {
                try {
                    $this->lock->release();
                } catch (\Throwable $lockEx) {
                    // Ignore release errors in finally block
                }
            }
        }
    }

    /**
     * Extract all tenant-owned and relational child records.
     */
    protected function extractStoreDatabaseRecords(Store $store, array &$recordCounts): array
    {
        $tenantId = $store->tenant_id;
        $data = [];

        // Store definition
        $data['stores'] = Store::withoutGlobalScopes()->where('id', $store->id)->get()->toArray();
        $recordCounts['stores'] = count($data['stores']);

        // Foundations
        $data['base_units'] = BaseUnit::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['base_units'] = count($data['base_units']);

        $data['units'] = Unit::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['units'] = count($data['units']);

        $data['brands'] = Brand::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['brands'] = count($data['brands']);

        $data['product_categories'] = ProductCategory::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['product_categories'] = count($data['product_categories']);

        $data['expense_categories'] = ExpenseCategory::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['expense_categories'] = count($data['expense_categories']);

        $data['warehouses'] = Warehouse::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['warehouses'] = count($data['warehouses']);

        $data['taxes'] = Taxes::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['taxes'] = count($data['taxes']);

        $data['payment_methods'] = PaymentMethod::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['payment_methods'] = count($data['payment_methods']);

        $data['customers'] = Customer::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['customers'] = count($data['customers']);

        $data['suppliers'] = Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['suppliers'] = count($data['suppliers']);

        $data['roles'] = Role::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['roles'] = count($data['roles']);
        $roleIds = array_column($data['roles'], 'id');
        $data['role_has_permissions'] = empty($roleIds) ? [] : DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['role_has_permissions'] = count($data['role_has_permissions']);

        // Users / Staff
        $rawUsers = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        $sanitizedUsers = $rawUsers->map(function ($u) {
            $arr = $u->toArray();
            unset($arr['password'], $arr['remember_token'], $arr['two_factor_secret'], $arr['two_factor_recovery_codes']);
            return $arr;
        })->toArray();
        $data['users'] = $sanitizedUsers;
        $recordCounts['users'] = count($sanitizedUsers);

        $data['user_stores'] = DB::table('user_stores')->where('store_id', $store->id)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['user_stores'] = count($data['user_stores']);

        // SEC-02: Staff User Role and Direct Permission Mappings (Spatie)
        $userIds = $rawUsers->pluck('id')->toArray();
        $userMorphClass = (new User())->getMorphClass();
        $userTypes = array_unique([User::class, $userMorphClass, 'App\Models\User']);

        $data['model_has_roles'] = empty($userIds) ? [] : DB::table('model_has_roles')
            ->whereIn('model_type', $userTypes)
            ->whereIn('model_id', $userIds)
            ->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['model_has_roles'] = count($data['model_has_roles']);

        $data['model_has_permissions'] = empty($userIds) ? [] : DB::table('model_has_permissions')
            ->whereIn('model_type', $userTypes)
            ->whereIn('model_id', $userIds)
            ->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['model_has_permissions'] = count($data['model_has_permissions']);

        // Catalog & Variations
        $data['main_products'] = MainProduct::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['main_products'] = count($data['main_products']);

        $data['variations'] = Variation::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['variations'] = count($data['variations']);
        $variationIds = array_column($data['variations'], 'id');

        $data['variation_types'] = empty($variationIds) ? [] : DB::table('variation_types')->whereIn('variation_id', $variationIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['variation_types'] = count($data['variation_types']);

        $data['products'] = Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['products'] = count($data['products']);
        $productIds = array_column($data['products'], 'id');

        $data['variation_products'] = empty($productIds) ? [] : DB::table('variation_products')->whereIn('product_id', $productIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['variation_products'] = count($data['variation_products']);

        $data['coupon_codes'] = CouponCode::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['coupon_codes'] = count($data['coupon_codes']);
        $couponIds = array_column($data['coupon_codes'], 'id');

        $data['coupon_product'] = empty($couponIds) ? [] : DB::table('coupon_product')->whereIn('coupon_code_id', $couponIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['coupon_product'] = count($data['coupon_product']);

        // Settings (Sanitized)
        $rawSettings = Setting::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        $data['settings'] = $rawSettings->map(function ($s) {
            $arr = $s->toArray();
            if (in_array(strtolower($arr['key']), self::SENSITIVE_SETTING_KEYS, true)) {
                $arr['value'] = '';
            }
            return $arr;
        })->toArray();
        $recordCounts['settings'] = count($data['settings']);

        $rawSms = SmsSetting::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        $data['sms_settings'] = $rawSms->map(function ($s) {
            $arr = $s->toArray();
            if (in_array(strtolower($arr['key']), self::SENSITIVE_SMS_KEYS, true)) {
                $arr['value'] = '';
            }
            return $arr;
        })->toArray();
        $recordCounts['sms_settings'] = count($data['sms_settings']);

        $data['sms_templates'] = SmsTemplate::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['sms_templates'] = count($data['sms_templates']);

        $data['mail_templates'] = MailTemplate::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['mail_templates'] = count($data['mail_templates']);

        // Inventory & Transactions
        $data['manage_stocks'] = ManageStock::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['manage_stocks'] = count($data['manage_stocks']);

        $data['stock_movements'] = StockMovement::withoutGlobalScopes()->where('tenant_id', $tenantId)->orderBy('id')->get()->toArray();
        $recordCounts['stock_movements'] = count($data['stock_movements']);

        // Sales & Returns
        $data['sales'] = Sale::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['sales'] = count($data['sales']);
        $saleIds = array_column($data['sales'], 'id');

        $data['sale_items'] = empty($saleIds) ? [] : DB::table('sale_items')->whereIn('sale_id', $saleIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['sale_items'] = count($data['sale_items']);

        $data['sales_payments'] = empty($saleIds) ? [] : DB::table('sales_payments')->whereIn('sale_id', $saleIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['sales_payments'] = count($data['sales_payments']);

        $data['sales_return'] = SaleReturn::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['sales_return'] = count($data['sales_return']);
        $saleReturnIds = array_column($data['sales_return'], 'id');

        $data['sale_return_items'] = empty($saleReturnIds) ? [] : DB::table('sale_return_items')->whereIn('sale_return_id', $saleReturnIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['sale_return_items'] = count($data['sale_return_items']);

        // Purchases & Returns
        $data['purchases'] = Purchase::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['purchases'] = count($data['purchases']);
        $purchaseIds = array_column($data['purchases'], 'id');

        $data['purchase_items'] = empty($purchaseIds) ? [] : DB::table('purchase_items')->whereIn('purchase_id', $purchaseIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['purchase_items'] = count($data['purchase_items']);

        $data['purchases_return'] = PurchaseReturn::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['purchases_return'] = count($data['purchases_return']);
        $purchaseReturnIds = array_column($data['purchases_return'], 'id');

        $data['purchases_return_items'] = empty($purchaseReturnIds) ? [] : DB::table('purchases_return_items')->whereIn('purchase_return_id', $purchaseReturnIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['purchases_return_items'] = count($data['purchases_return_items']);

        // Adjustments & Transfers
        $data['adjustments'] = Adjustment::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['adjustments'] = count($data['adjustments']);
        $adjustmentIds = array_column($data['adjustments'], 'id');

        $data['adjustment_items'] = empty($adjustmentIds) ? [] : DB::table('adjustment_items')->whereIn('adjustment_id', $adjustmentIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['adjustment_items'] = count($data['adjustment_items']);

        $data['transfers'] = Transfer::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['transfers'] = count($data['transfers']);
        $transferIds = array_column($data['transfers'], 'id');

        $data['transfer_items'] = empty($transferIds) ? [] : DB::table('transfer_items')->whereIn('transfer_id', $transferIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['transfer_items'] = count($data['transfer_items']);

        // Holds, Quotations, Expenses, POS Registers
        $data['holds'] = Hold::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['holds'] = count($data['holds']);
        $holdIds = array_column($data['holds'], 'id');

        $data['hold_items'] = empty($holdIds) ? [] : DB::table('hold_items')->whereIn('hold_id', $holdIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['hold_items'] = count($data['hold_items']);

        $data['quotations'] = Quotation::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['quotations'] = count($data['quotations']);
        $quotationIds = array_column($data['quotations'], 'id');

        $data['quotation_items'] = empty($quotationIds) ? [] : DB::table('quotation_items')->whereIn('quotation_id', $quotationIds)->get()->map(fn($r) => (array)$r)->toArray();
        $recordCounts['quotation_items'] = count($data['quotation_items']);

        $data['expenses'] = Expense::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['expenses'] = count($data['expenses']);

        $data['pos_register'] = POSRegister::withoutGlobalScopes()->where('tenant_id', $tenantId)->get()->toArray();
        $recordCounts['pos_register'] = count($data['pos_register']);

        return $data;
    }

    /**
     * Package media files belonging to the store's models into the ZIP archive.
     */
    protected function packageStoreMedia(Store $store, ZipArchive $zip, array &$mediaCounts, array &$fileChecksums): void
    {
        $tenantId = $store->tenant_id;

        $productIds = Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();
        $brandIds = Brand::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();
        $categoryIds = ProductCategory::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();
        $mainProductIds = MainProduct::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();
        $settingIds = Setting::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();
        $userIds = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->toArray();

        $mediaQuery = DB::table('media')
            ->where(function ($q) use ($productIds, $brandIds, $categoryIds, $mainProductIds, $settingIds, $userIds) {
                if (! empty($productIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', Product::class)->whereIn('model_id', $productIds));
                }
                if (! empty($brandIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', Brand::class)->whereIn('model_id', $brandIds));
                }
                if (! empty($categoryIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', ProductCategory::class)->whereIn('model_id', $categoryIds));
                }
                if (! empty($mainProductIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', MainProduct::class)->whereIn('model_id', $mainProductIds));
                }
                if (! empty($settingIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', Setting::class)->whereIn('model_id', $settingIds));
                }
                if (! empty($userIds)) {
                    $q->orWhere(fn($w) => $w->where('model_type', User::class)->whereIn('model_id', $userIds));
                }
            });

        $mediaRows = $mediaQuery->get();
        $mediaRecordsList = [];

        foreach ($mediaRows as $m) {
            $mediaRecordsList[] = (array) $m;
            $collection = $m->collection_name;
            $fileName = $m->file_name;
            $mediaId = $m->id;

            // Physical path in public/uploads/{collection}/{id}/{file_name}
            $diskPath = public_path("uploads/{$collection}/{$mediaId}/{$fileName}");
            if (File::exists($diskPath)) {
                $zipEntry = "media/{$collection}/{$mediaId}/{$fileName}";
                $fileContent = File::get($diskPath);
                $zip->addFromString($zipEntry, $fileContent);
                $fileChecksums[$zipEntry] = hash('sha256', $fileContent);

                $mediaCounts[$collection] = ($mediaCounts[$collection] ?? 0) + 1;
            }
        }

        // Add media metadata table
        $mediaJson = json_encode($mediaRecordsList, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $zip->addFromString('data/media.json', $mediaJson);
        $fileChecksums['data/media.json'] = hash('sha256', $mediaJson);
        $mediaCounts['metadata_records'] = count($mediaRecordsList);

        // Package generated barcodes for this store's products
        $barcodeCount = 0;
        $products = Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->select('code')->get();
        foreach ($products as $p) {
            if (empty($p->code)) {
                continue;
            }
            $pattern = public_path("uploads/product_barcode/*{$p->code}*");
            $matchingFiles = glob($pattern);
            if (! empty($matchingFiles)) {
                foreach ($matchingFiles as $file) {
                    if (is_file($file)) {
                        $basename = basename($file);
                        $zipEntry = "media/product_barcode/{$basename}";
                        $fileContent = File::get($file);
                        $zip->addFromString($zipEntry, $fileContent);
                        $fileChecksums[$zipEntry] = hash('sha256', $fileContent);
                        $barcodeCount++;
                    }
                }
            }
        }
        $mediaCounts['product_barcodes'] = $barcodeCount;
    }
}
