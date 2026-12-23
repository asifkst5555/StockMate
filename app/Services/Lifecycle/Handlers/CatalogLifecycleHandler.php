<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CouponCode;
use App\Models\ExpenseCategory;
use App\Models\MainProduct;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Taxes;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Services\BarcodeService;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CatalogLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private BarcodeService $barcodeService,
        private SubscriptionQuotaService $quotaService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return [
            'main_product',
            'product',
            'product_category',
            'brand',
            'unit',
            'base_unit',
            'variation',
            'expense_category',
            'payment_method',
            'tax',
            'coupon_code',
        ];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        $modelClass = $this->modelClassFor($entityType);

        return $this->resolveTenantScopedQuery($modelClass, $id, $actor, $lockForUpdate)->first();
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        match ($entityType) {
            'main_product', 'product' => $this->authorizeProduct($action, $actor),
            'product_category' => $this->authorizeSimpleMaster('product_categories', 'inventory_management', $action, $actor),
            'brand' => $this->authorizeSimpleMaster('brands', 'inventory_management', $action, $actor),
            'unit', 'base_unit' => $this->authorizeSimpleMaster('units', 'inventory_management', $action, $actor),
            'variation' => $this->authorizeSimpleMaster('variations', 'inventory_management', $action, $actor),
            'expense_category' => $this->authorizeSimpleMaster('expense_categories', null, $action, $actor),
            'payment_method', 'tax' => $this->authorizeSettingsMaster($action, $actor),
            'coupon_code' => $this->authorizeCoupon($action, $actor),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        return match ($entityType) {
            'main_product' => $this->executeMainProduct($record, $action, $actor, $payload),
            'product' => $this->executeProduct($record, $action, $actor, $payload),
            'payment_method', 'tax' => $this->handleGenericMasterLifecycle($entityType, $record, $action, $actor, $payload, 'status'),
            default => $this->handleGenericMasterLifecycle($entityType, $record, $action, $actor, $payload, 'is_active'),
        };
    }

    private function executeMainProduct(MainProduct $mainProduct, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('main_product', $mainProduct, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            $products = Product::withoutGlobalScope('tenant')->where('main_product_id', $mainProduct->id)->get();
            foreach ($products as $product) {
                $this->cleanupProductFiles($product);
                $product->delete();
            }
            if (Schema::hasTable('variation_products')) {
                VariationProduct::where('main_product_id', $mainProduct->id)->delete();
            }
            $mainProduct->delete();

            return LifecycleResult::ok($action, 'Product deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Product is already archived.');
            }

            $reason = isset($payload['reason']) ? mb_substr(trim((string) $payload['reason']), 0, 500) : null;
            $this->applyArchiveAttributes($mainProduct, $actor, true, $reason, 'is_active');

            $childUpdates = ['is_active' => false, 'archived_at' => now()];
            if (Schema::hasColumn('products', 'archived_by')) {
                $childUpdates['archived_by'] = $actor->id;
            }
            if (Schema::hasColumn('products', 'archive_reason')) {
                $childUpdates['archive_reason'] = $reason;
            }
            Product::withoutGlobalScope('tenant')->where('main_product_id', $mainProduct->id)->update($childUpdates);

            return LifecycleResult::ok($action, 'Product archived successfully.', [
                'record' => $mainProduct->fresh('products'),
            ]);
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Product is already active.');
            }

            $this->quotaService->assertCanCreate($actor, SubscriptionQuotaService::RESOURCE_PRODUCTS);
            $this->applyArchiveAttributes($mainProduct, $actor, false, null, 'is_active');

            $childUpdates = ['is_active' => true, 'archived_at' => null];
            if (Schema::hasColumn('products', 'archived_by')) {
                $childUpdates['archived_by'] = null;
            }
            if (Schema::hasColumn('products', 'archive_reason')) {
                $childUpdates['archive_reason'] = null;
            }
            Product::withoutGlobalScope('tenant')->where('main_product_id', $mainProduct->id)->update($childUpdates);

            return LifecycleResult::ok($action, 'Product restored successfully.', [
                'record' => $mainProduct->fresh('products'),
            ]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for main_product.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function executeProduct(Product $product, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('product', $product, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            $mainProduct = $product->main_product_id
                ? MainProduct::withoutGlobalScope('tenant')->withCount('products')->find($product->main_product_id)
                : null;

            $this->cleanupProductFiles($product);
            if (Schema::hasTable('variation_products')) {
                VariationProduct::where('product_id', $product->id)->delete();
            }
            $product->delete();

            // Prevent orphan MainProduct when deleting a SINGLE_PRODUCT via /products/{id}
            if ($mainProduct && (int) $mainProduct->product_type === MainProduct::SINGLE_PRODUCT && (int) $mainProduct->products_count <= 1) {
                $mainProduct->delete();
            }

            return LifecycleResult::ok($action, 'Product deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Product SKU is already archived.');
            }

            $this->applyArchiveAttributes($product, $actor, true, $payload['reason'] ?? null, 'is_active');
            $this->syncParentMainProductArchiveState((int) $product->main_product_id, $actor, $payload['reason'] ?? null);

            return LifecycleResult::ok($action, 'Product SKU archived successfully.', [
                'record' => $product->fresh(),
            ]);
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Product SKU is already active.');
            }

            $this->quotaService->assertCanCreate($actor, SubscriptionQuotaService::RESOURCE_PRODUCTS);
            $this->applyArchiveAttributes($product, $actor, false, null, 'is_active');
            $this->syncParentMainProductArchiveState((int) $product->main_product_id, $actor, null);

            return LifecycleResult::ok($action, 'Product SKU restored successfully.', [
                'record' => $product->fresh(),
            ]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for product.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function syncParentMainProductArchiveState(int $mainProductId, User $actor, ?string $reason): void
    {
        if ($mainProductId <= 0 || ! Schema::hasColumn('main_products', 'is_active')) {
            return;
        }

        $mainProduct = MainProduct::withoutGlobalScope('tenant')->find($mainProductId);
        if (! $mainProduct) {
            return;
        }

        $activeChildren = Product::withoutGlobalScope('tenant')
            ->where('main_product_id', $mainProductId)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
            ->count();

        if ($activeChildren === 0) {
            $this->applyArchiveAttributes($mainProduct, $actor, true, $reason, 'is_active');
        } else {
            $this->applyArchiveAttributes($mainProduct, $actor, false, null, 'is_active');
        }
    }

    private function cleanupProductFiles(Product $product): void
    {
        try {
            $this->barcodeService->deleteProductBarcodePng($product);
        } catch (\Throwable) {
        }

        $legacyBarcode = Storage::path('product_barcode/barcode-PR_' . $product->id . '.png');
        if (File::exists($legacyBarcode)) {
            File::delete($legacyBarcode);
        }
    }

    private function authorizeProduct(string $action, User $actor): void
    {
        $this->assertPlanFeature($actor, 'inventory_management');

        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['view_products', 'manage_products']),
            LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['delete_products']),
            LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_products', 'edit_products', 'manage_products']),
            LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_products', 'edit_products', 'manage_products']),
            default => $this->assertAnyPermission($actor, ['edit_products', 'manage_products']),
        };
    }

    private function authorizeSimpleMaster(string $module, ?string $planFeature, string $action, User $actor): void
    {
        if ($planFeature !== null) {
            $this->assertPlanFeature($actor, $planFeature);
        }

        match ($action) {
            'view' => $this->assertAnyPermission($actor, ["view_{$module}", "manage_{$module}"]),
            LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ["delete_{$module}", "manage_{$module}"]),
            LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_master_data', "edit_{$module}", "manage_{$module}"]),
            LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_master_data', "edit_{$module}", "manage_{$module}"]),
            default => $this->assertAnyPermission($actor, ["edit_{$module}", "manage_{$module}"]),
        };
    }

    private function authorizeSettingsMaster(string $action, User $actor): void
    {
        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['manage_setting', 'view_sale', 'view_purchase', 'view_pos_screen']),
            LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_master_data', 'manage_setting']),
            LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_master_data', 'manage_setting']),
            default => $this->assertAnyPermission($actor, ['manage_setting']),
        };
    }

    private function authorizeCoupon(string $action, User $actor): void
    {
        match ($action) {
            LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_master_data', 'manage_sale', 'manage_pos_screen']),
            LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_master_data', 'manage_sale', 'manage_pos_screen']),
            default => $this->assertAnyPermission($actor, ['manage_sale', 'manage_pos_screen']),
        };
    }

    private function modelClassFor(string $entityType): string
    {
        return match ($entityType) {
            'main_product' => MainProduct::class,
            'product' => Product::class,
            'product_category' => ProductCategory::class,
            'brand' => Brand::class,
            'unit' => Unit::class,
            'base_unit' => BaseUnit::class,
            'variation' => Variation::class,
            'expense_category' => ExpenseCategory::class,
            'payment_method' => PaymentMethod::class,
            'tax' => Taxes::class,
            'coupon_code' => CouponCode::class,
        };
    }
}
