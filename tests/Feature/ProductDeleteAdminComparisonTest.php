<?php

namespace Tests\Feature;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductDeleteAdminComparisonTest extends TestCase
{
    private string $tenantAId;
    private string $tenantB1Id;
    private string $tenantB2Id;

    private User $adminA;
    private User $adminB;
    private User $subUserWithoutDelete;
    private User $cashierUser;

    private Store $storeA;
    private Store $storeB1;
    private Store $storeB2;

    private Warehouse $warehouseA;
    private Warehouse $warehouseB1;
    private Warehouse $warehouseB2;

    private Unit $unitA;
    private Unit $unitB1;
    private Unit $unitB2;

    private ProductCategory $catA;
    private ProductCategory $catB1;
    private ProductCategory $catB2;

    private Brand $brandA;
    private Brand $brandB1;
    private Brand $brandB2;

    private Supplier $supplierA;
    private Supplier $supplierB1;

    private Variation $variationB;
    private VariationType $variationTypeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => '0']);
        isEmailVerificationEnabled(true);

        $suffix = Str::lower(Str::random(6));
        $this->tenantAId = 'stockmate-' . $suffix;
        $this->tenantB1Id = 'hishna-lounge-' . $suffix;
        $this->tenantB2Id = 'hishna-agro-' . $suffix;

        DB::table('tenants')->insert([
            ['id' => $this->tenantAId, 'store_id' => 'pda_s1_' . $suffix, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB1Id, 'store_id' => 'pda_s2_' . $suffix, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB2Id, 'store_id' => 'pda_s3_' . $suffix, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $adminPerms = [
            'view_products', 'create_products', 'edit_products', 'delete_products', 'manage_products',
            'view_warehouses', 'view_units', 'view_product_categories', 'view_brands',
            'manage_pos_screen', 'view_pos_screen', 'manage_email_templates', 'manage_sms_templates',
        ];
        foreach ($adminPerms as $permName) {
            Permission::findOrCreate($permName, 'web');
        }

        $adminRole = Role::findOrCreate(Role::ADMIN, 'web');
        $adminRole->syncPermissions($adminPerms);

        // Mirror production: Account A (admin@stockmate.com) vs Account B (admin@hishna.com, email_verified_at null)
        $this->adminA = User::create([
            'first_name' => 'Admin', 'last_name' => 'StockMate',
            'email' => "adminA-{$suffix}@stockmate.test",
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantAId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::create([
            'first_name' => 'Admin', 'last_name' => 'Hishna',
            'email' => "adminB-{$suffix}@hishna.test",
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantB1Id,
            'status' => 1,
            'email_verified_at' => null,
        ]);
        $this->adminB->assignRole($adminRole);

        $this->storeA = Store::create(['name' => 'StockMate Queens', 'tenant_id' => $this->tenantAId, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB1 = Store::create(['name' => 'Lounge By Hishna', 'tenant_id' => $this->tenantB1Id, 'user_id' => $this->adminB->id, 'status' => 1]);
        $this->storeB2 = Store::create(['name' => 'Hishna Agro Food', 'tenant_id' => $this->tenantB2Id, 'user_id' => $this->adminB->id, 'status' => 1]);

        // Mirror Manager/Staff role missing delete_products (and without legacy manage_products) plus Cashier role
        $customRoleB = Role::create([
            'name' => 'Manager ' . $suffix,
            'display_name' => 'Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantB1Id,
            'owner_user_id' => $this->adminB->id,
            'store_id' => $this->storeB1->id,
            'is_active' => 1,
        ]);
        $customRoleB->syncPermissions(['view_products', 'create_products', 'edit_products']);

        $this->subUserWithoutDelete = User::create([
            'first_name' => 'Staff', 'last_name' => 'Hishna',
            'email' => "staff-{$suffix}@hishna.test",
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantB1Id,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->subUserWithoutDelete->assignRole($customRoleB);
        UserStore::create(['user_id' => $this->subUserWithoutDelete->id, 'store_id' => $this->storeB1->id]);

        $cashierRole = Role::create([
            'name' => 'cashier_' . $suffix,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantB1Id,
            'owner_user_id' => $this->adminB->id,
            'store_id' => $this->storeB1->id,
            'is_active' => 1,
        ]);
        $cashierRole->syncPermissions(['view_pos_screen', 'manage_pos_screen', 'view_products']);

        $this->cashierUser = User::create([
            'first_name' => 'Cashier', 'last_name' => 'Hishna',
            'email' => "cashier-{$suffix}@hishna.test",
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantB1Id,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashierUser->assignRole($cashierRole);
        UserStore::create(['user_id' => $this->cashierUser->id, 'store_id' => $this->storeB1->id]);

        // Subscriptions: Plan A enables everything; Plan B (mirroring Hishna Plan id=85) disables email/sms, enables inventory_management
        $currencyId = (Schema::hasColumn('plans', 'currency_id') && Schema::hasTable('currencies'))
            ? (\App\Models\Currency::first()?->id ?? 1)
            : 1;
        $planAAttrs = ['name' => 'Default Plan ' . $suffix, 'price' => 100, 'no_of_stores' => 10];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAAttrs['currency_id'] = $currencyId;
        }
        if (Schema::hasColumn('plans', 'status')) {
            $planAAttrs['status'] = 1;
        }
        $planA = Plan::create($planAAttrs);
        PlanFeature::create([
            'plan_id' => $planA->id, 'inventory_management' => 1, 'pos_management' => 1,
            'reports' => 1, 'emails_support' => 1, 'sms_support' => 1, 'adjustments' => 1, 'roles_permission' => 1,
        ]);
        Subscription::create([
            'user_id' => $this->adminA->id, 'plan_id' => $planA->id,
            'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);

        $planBAttrs = ['name' => 'Hishna Plan ' . $suffix, 'price' => 1000, 'no_of_stores' => 2];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planBAttrs['currency_id'] = $currencyId;
        }
        if (Schema::hasColumn('plans', 'status')) {
            $planBAttrs['status'] = 1;
        }
        $planB = Plan::create($planBAttrs);
        PlanFeature::create([
            'plan_id' => $planB->id, 'inventory_management' => 1, 'pos_management' => 1,
            'reports' => 1, 'emails_support' => 0, 'sms_support' => 0, 'adjustments' => 1, 'roles_permission' => 1,
        ]);
        Subscription::create([
            'user_id' => $this->adminB->id, 'plan_id' => $planB->id,
            'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);

        foreach ([$this->tenantAId, $this->tenantB1Id, $this->tenantB2Id] as $tid) {
            Setting::create(['key' => 'purchase_code', 'value' => 'PU', 'tenant_id' => $tid]);
        }

        $this->warehouseA = Warehouse::create(['name' => 'WH A', 'tenant_id' => $this->tenantAId, 'pos_enabled' => 1]);
        $this->warehouseB1 = Warehouse::create(['name' => 'WH B1', 'tenant_id' => $this->tenantB1Id, 'pos_enabled' => 1]);
        $this->warehouseB2 = Warehouse::create(['name' => 'WH B2', 'tenant_id' => $this->tenantB2Id, 'pos_enabled' => 1]);

        $baseA = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantAId]);
        $this->unitA = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseA->id, 'tenant_id' => $this->tenantAId]);
        $baseB1 = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantB1Id]);
        $this->unitB1 = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseB1->id, 'tenant_id' => $this->tenantB1Id]);
        $baseB2 = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantB2Id]);
        $this->unitB2 = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseB2->id, 'tenant_id' => $this->tenantB2Id]);

        $this->catA = ProductCategory::create(['name' => 'Cat A', 'tenant_id' => $this->tenantAId]);
        $this->catB1 = ProductCategory::create(['name' => 'Cat B1', 'tenant_id' => $this->tenantB1Id]);
        $this->catB2 = ProductCategory::create(['name' => 'Cat B2', 'tenant_id' => $this->tenantB2Id]);

        $this->brandA = Brand::create(['name' => 'Brand A', 'tenant_id' => $this->tenantAId]);
        $this->brandB1 = Brand::create(['name' => 'Brand B1', 'tenant_id' => $this->tenantB1Id]);
        $this->brandB2 = Brand::create(['name' => 'Brand B2', 'tenant_id' => $this->tenantB2Id]);

        $this->supplierA = Supplier::create(['name' => 'Sup A', 'tenant_id' => $this->tenantAId]);
        $this->supplierB1 = Supplier::create(['name' => 'Sup B1', 'tenant_id' => $this->tenantB1Id]);

        $this->variationB = Variation::create(['name' => 'Size', 'tenant_id' => $this->tenantB1Id]);
        $this->variationTypeB = VariationType::create(['name' => 'Regular', 'variation_id' => $this->variationB->id]);
    }

    private function createEligibleMainProduct(
        string $tenantId,
        Unit $unit,
        ProductCategory $cat,
        Brand $brand,
        Warehouse $wh,
        int $type = MainProduct::SINGLE_PRODUCT
    ): array {
        $code = 'P-' . Str::upper(Str::random(6));
        $mp = MainProduct::create([
            'name' => 'Eligible ' . $code,
            'code' => $code,
            'product_unit' => (string) $unit->id,
            'product_type' => $type,
            'tenant_id' => $tenantId,
        ]);
        $prod = Product::create([
            'main_product_id' => $mp->id,
            'name' => 'Eligible ' . $code,
            'code' => $code,
            'product_code' => $code,
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_price' => 120,
            'product_cost' => 100,
            'product_unit' => (string) $unit->id,
            'sale_unit' => (string) $unit->id,
            'purchase_unit' => (string) $unit->id,
            'barcode_symbol' => Product::CODE128,
            'tax_type' => 1,
            'order_tax' => 0,
            'tenant_id' => $tenantId,
        ]);
        ManageStock::create([
            'warehouse_id' => $wh->id,
            'product_id' => $prod->id,
            'quantity' => 0,
            'tenant_id' => $tenantId,
        ]);

        if ($type === MainProduct::VARIATION_PRODUCT) {
            VariationProduct::create([
                'main_product_id' => $mp->id,
                'product_id' => $prod->id,
                'variation_id' => $this->variationB->id,
                'variation_type_id' => $this->variationTypeB->id,
            ]);
        }

        return [$mp, $prod];
    }

    public function test_account_a_and_account_b_can_both_delete_eligible_products(): void
    {
        [$mpA, $prodA] = $this->createEligibleMainProduct($this->tenantAId, $this->unitA, $this->catA, $this->brandA, $this->warehouseA);
        $resA = $this->actingAs($this->adminA)->deleteJson('/api/main-products/' . $mpA->id);
        $resA->assertStatus(200)->assertJsonPath('success', true);
        $this->assertDatabaseMissing('main_products', ['id' => $mpA->id]);
        $this->assertDatabaseMissing('products', ['id' => $prodA->id]);

        // Account B (Admin with Hishna-style Plan & unverified email_verified_at=null while verification disabled)
        [$mpB, $prodB] = $this->createEligibleMainProduct(
            $this->tenantB1Id,
            $this->unitB1,
            $this->catB1,
            $this->brandB1,
            $this->warehouseB1,
            MainProduct::VARIATION_PRODUCT
        );
        $resB = $this->actingAs($this->adminB)->deleteJson('/api/main-products/' . $mpB->id);
        $resB->assertStatus(200)->assertJsonPath('success', true);
        $this->assertDatabaseMissing('main_products', ['id' => $mpB->id]);
        $this->assertDatabaseMissing('products', ['id' => $prodB->id]);
        $this->assertDatabaseMissing('variation_products', ['main_product_id' => $mpB->id]);
    }

    public function test_unauthorized_sub_user_and_cashier_are_denied_403(): void
    {
        [$mpB] = $this->createEligibleMainProduct($this->tenantB1Id, $this->unitB1, $this->catB1, $this->brandB1, $this->warehouseB1);

        $this->actingAs($this->subUserWithoutDelete)
            ->deleteJson('/api/main-products/' . $mpB->id)
            ->assertStatus(403);
        $this->assertDatabaseHas('main_products', ['id' => $mpB->id]);

        $this->actingAs($this->cashierUser)
            ->deleteJson('/api/main-products/' . $mpB->id)
            ->assertStatus(403);
        $this->assertDatabaseHas('main_products', ['id' => $mpB->id]);
    }

    public function test_cross_tenant_and_inactive_store_product_delete_is_denied_until_store_switch(): void
    {
        [$mpB1] = $this->createEligibleMainProduct($this->tenantB1Id, $this->unitB1, $this->catB1, $this->brandB1, $this->warehouseB1);
        [$mpB2] = $this->createEligibleMainProduct($this->tenantB2Id, $this->unitB2, $this->catB2, $this->brandB2, $this->warehouseB2);

        // Cross-tenant Admin A cannot delete Admin B's product
        $this->actingAs($this->adminA)
            ->deleteJson('/api/main-products/' . $mpB1->id)
            ->assertStatus(404);
        $this->assertDatabaseHas('main_products', ['id' => $mpB1->id]);

        // Multi-store Admin B on store B1 cannot delete product in store B2 before switching active store
        $this->actingAs($this->adminB)
            ->deleteJson('/api/main-products/' . $mpB2->id)
            ->assertStatus(404);
        $this->assertDatabaseHas('main_products', ['id' => $mpB2->id]);

        // Switch active store to store B2 -> now deleting eligible product in B2 succeeds
        $this->actingAs($this->adminB)
            ->postJson('/api/change-store/' . $this->storeB2->id)
            ->assertStatus(200);
        $this->adminB->refresh();

        $this->actingAs($this->adminB)
            ->deleteJson('/api/main-products/' . $mpB2->id)
            ->assertStatus(200);
        $this->assertDatabaseMissing('main_products', ['id' => $mpB2->id]);
    }

    public function test_product_with_opening_stock_or_historical_records_is_safely_blocked_422(): void
    {
        [$mpStocked, $prodStocked] = $this->createEligibleMainProduct($this->tenantB1Id, $this->unitB1, $this->catB1, $this->brandB1, $this->warehouseB1);
        ManageStock::where('product_id', $prodStocked->id)->update(['quantity' => 100]);

        $purchase = Purchase::create([
            'date' => now()->toDateString(),
            'supplier_id' => $this->supplierB1->id,
            'warehouse_id' => $this->warehouseB1->id,
            'reference_code' => 'PU_111212',
            'grand_total' => 10000,
            'status' => 1,
            'tenant_id' => $this->tenantB1Id,
        ]);
        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $prodStocked->id,
            'product_cost' => 100,
            'net_unit_cost' => 100,
            'quantity' => 100,
            'sub_total' => 10000,
            'purchase_unit' => $this->unitB1->id,
        ]);
        StockMovement::create([
            'tenant_id' => $this->tenantB1Id,
            'warehouse_id' => $this->warehouseB1->id,
            'product_id' => $prodStocked->id,
            'type' => 'purchase',
            'quantity_change' => 100,
            'quantity_before' => 0,
            'quantity_after' => 100,
            'user_id' => $this->adminB->id,
        ]);

        // Blocked with 422 and historical records preserved
        $this->actingAs($this->adminB)
            ->deleteJson('/api/main-products/' . $mpStocked->id)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __("messages.error.product_cant_deleted"));

        $this->assertDatabaseHas('main_products', ['id' => $mpStocked->id]);
        $this->assertDatabaseHas('purchase_items', ['product_id' => $prodStocked->id]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $prodStocked->id]);
    }

    public function test_account_b_can_create_and_edit_product(): void
    {
        $createRes = $this->actingAs($this->adminB)->postJson('/api/main-products', [
            'name' => 'Created Test Product',
            'product_code' => 'CREATESKU01',
            'product_category_id' => $this->catB1->id,
            'brand_id' => $this->brandB1->id,
            'product_unit' => (string) $this->unitB1->id,
            'sale_unit' => (string) $this->unitB1->id,
            'purchase_unit' => (string) $this->unitB1->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'product_cost' => 50,
            'product_price' => 80,
            'stock_alert' => 5,
            'quantity_limit' => 5,
            'order_tax' => 0,
            'tax_type' => 1,
            'barcode_symbol' => Product::CODE128,
            'code' => 'CREATESKU01',
        ]);
        $createRes->assertSuccessful();
        $createdProduct = Product::withoutGlobalScopes()->where('code', 'CREATESKU01')->first();
        $this->assertNotNull($createdProduct);

        $updateRes = $this->actingAs($this->adminB)->postJson('/api/main-products/' . $createdProduct->main_product_id, [
            'name' => 'Edited Test Product',
            'product_code' => 'CREATESKU01',
            'product_category_id' => $this->catB1->id,
            'brand_id' => $this->brandB1->id,
            'product_unit' => (string) $this->unitB1->id,
            'sale_unit' => (string) $this->unitB1->id,
            'purchase_unit' => (string) $this->unitB1->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'product_cost' => 55,
            'product_price' => 90,
            'tax_type' => 1,
            'barcode_symbol' => Product::CODE128,
            'code' => 'CREATESKU01',
        ]);
        $updateRes->assertSuccessful();
        $this->assertDatabaseHas('main_products', [
            'id' => $createdProduct->main_product_id,
            'name' => 'Edited Test Product',
        ]);

        // Created without initial purchase_quantity => eligible for deletion by Account B
        $this->actingAs($this->adminB)
            ->deleteJson('/api/main-products/' . $createdProduct->main_product_id)
            ->assertStatus(200);
        $this->assertDatabaseMissing('main_products', ['id' => $createdProduct->main_product_id]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'store_pos_product_orders', 'variation_products', 'variation_types', 'variations',
            'stock_movements', 'media', 'hold_items', 'quotation_items', 'transfer_items',
            'adjustment_items', 'adjustments', 'sale_return_items', 'purchases_return_items',
            'sale_items', 'sales', 'purchase_items', 'purchases', 'manage_stocks',
            'products', 'main_products', 'suppliers', 'brands', 'product_categories',
            'units', 'base_units', 'warehouses', 'settings', 'sadmin_settings',
            'subscriptions', 'plan_features', 'plans', 'plan_entitlements',
            'tenant_entitlement_overrides', 'saas_features', 'saas_modules',
            'user_stores', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->string('store_id')->nullable(); $t->text('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->string('language')->default('en'); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('user_stores', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->tinyInteger('is_system')->default(0); $t->tinyInteger('is_system_preset')->default(0); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->tinyInteger('emails_support')->default(1); $t->tinyInteger('sms_support')->default(1); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('adjustments')->default(1); $t->tinyInteger('roles_permission')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('pos_enabled')->default(1); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('suppliers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('product_unit')->default('1'); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->string('product_code')->nullable(); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->float('showroom_price')->nullable(); $t->float('wholesale_price')->nullable(); $t->string('product_unit')->default('1'); $t->string('sale_unit')->nullable(); $t->string('purchase_unit')->nullable(); $t->float('pack_size')->nullable(); $t->string('pack_size_unit')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->string('stock_alert')->nullable(); $t->string('quantity_limit')->nullable(); $t->float('order_tax')->nullable(); $t->string('tax_type')->nullable(); $t->text('notes')->nullable(); $t->integer('barcode_symbol')->nullable(); $t->string('expiry_date')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variations', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variation_types', function (Blueprint $t) { $t->id(); $t->string('name'); $t->unsignedBigInteger('variation_id'); $t->timestamps(); });
        Schema::create('variation_products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('variation_id'); $t->unsignedBigInteger('variation_type_id'); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchases', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchase_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_id'); $t->unsignedBigInteger('product_id'); $t->float('product_cost')->default(0); $t->float('net_unit_cost')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('purchase_unit')->default(1); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('purchases_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('adjustments', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('adjustment_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('adjustment_id')->nullable(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('transfer_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('quotation_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('hold_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
    }
}
