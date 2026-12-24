<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\ProductCategory;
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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PurchaseCatalogApiTest extends TestCase
{
    private string $tenantA = 'pc_tenant_a';
    private string $tenantB = 'pc_tenant_b';

    private Store $storeA;
    private Store $storeB;
    private User $buyerAdminA;
    private User $buyerNoCostA;
    private User $adminB;

    private Warehouse $whA1;
    private Warehouse $whA2;
    private Warehouse $whB1;

    private ProductCategory $catGrains;
    private ProductCategory $catOils;
    private ProductCategory $catB;

    private Brand $brandAlpha;
    private Brand $brandBeta;
    private Unit $unitPiece;
    private Supplier $supplierA;

    private MainProduct $mpSimpleStocked;
    private Product $prodSimpleStocked;

    private MainProduct $mpSimpleZeroStock;
    private Product $prodSimpleZeroStock;

    private MainProduct $mpSimpleUnstocked;
    private Product $prodSimpleUnstocked;

    private MainProduct $mpVariableChia;
    private Product $prodChia100g;
    private Product $prodChia250g;

    private MainProduct $mpTenantB;
    private Product $prodTenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        $this->createSchema();
        $this->seedFixtures();
    }

    private function createSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });

        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->boolean('status')->default(true);
            $t->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('store_id');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->string('tenant_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
            $t->primary(['permission_id', 'role_id']);
        });

        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->text('address')->nullable();
            $t->string('warehouse_type')->nullable();
            $t->boolean('status')->default(true);
            $t->boolean('pos_enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(true);
            $t->timestamps();
        });

        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->timestamps();
        });

        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('product_unit')->nullable();
            $t->tinyInteger('product_type')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code');
            $t->string('product_code')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->double('product_cost')->default(0);
            $t->double('product_price')->default(0);
            $t->double('showroom_price')->nullable();
            $t->double('wholesale_price')->nullable();
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->string('stock_alert')->nullable();
            $t->string('quantity_limit')->nullable();
            $t->double('order_tax')->nullable();
            $t->string('tax_type')->nullable();
            $t->text('notes')->nullable();
            $t->integer('barcode_symbol')->nullable();
            $t->string('pack_size')->nullable();
            $t->string('pack_size_unit')->nullable();
            $t->string('expiry_date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('variation_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->unsignedBigInteger('variation_type_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->timestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->double('quantity')->default(0);
            $t->float('alert')->default(0);
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->morphs('model');
            $t->uuid('uuid')->nullable()->unique();
            $t->string('collection_name');
            $t->string('name');
            $t->string('file_name');
            $t->string('mime_type')->nullable();
            $t->string('disk')->default('public');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->json('manipulations');
            $t->json('custom_properties');
            $t->json('generated_conversions');
            $t->json('responsive_images');
            $t->unsignedInteger('order_column')->nullable();
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        MultiTenant::create(['id' => $this->tenantA, 'store_id' => 'pc_sa']);
        MultiTenant::create(['id' => $this->tenantB, 'store_id' => 'pc_sb']);

        $perms = [
            'manage_purchase', 'create_purchase', 'edit_purchase', 'view_purchase',
            'view_products', 'manage_products', 'view_product_categories', 'view_brands',
        ];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $buyerAdminRole = Role::withoutGlobalScope('tenant')->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_active' => true,
        ]);
        $buyerAdminRole->syncPermissions(Permission::whereIn('name', $perms)->pluck('id')->all());

        $noCostRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'buyer_no_cost',
            'display_name' => 'Purchase Clerk',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'is_active' => true,
        ]);
        $noCostRole->syncPermissions(Permission::whereIn('name', [
            'create_purchase', 'edit_purchase', 'view_purchase', 'view_products', 'view_product_categories', 'view_brands',
        ])->pluck('id')->all());

        $this->buyerAdminA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Buyer',
            'last_name' => 'Admin',
            'email' => 'buyer_admin@a.test',
            'email_verified_at' => now(),
            'password' => Hash::make('secret'),
            'status' => true,
        ]);
        $this->buyerAdminA->syncRoles([$buyerAdminRole]);

        $this->buyerNoCostA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Clerk',
            'last_name' => 'NoCost',
            'email' => 'buyer_clerk@a.test',
            'email_verified_at' => now(),
            'password' => Hash::make('secret'),
            'status' => true,
        ]);
        $this->buyerNoCostA->syncRoles([$noCostRole]);

        $this->adminB = User::create([
            'tenant_id' => $this->tenantB,
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'admin@b.test',
            'email_verified_at' => now(),
            'password' => Hash::make('secret'),
            'status' => true,
        ]);
        $this->adminB->syncRoles([$buyerAdminRole]);

        $this->storeA = Store::create(['tenant_id' => $this->tenantA, 'user_id' => $this->buyerAdminA->id, 'name' => 'Store A', 'status' => true]);
        $this->storeB = Store::create(['tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'name' => 'Store B', 'status' => true]);
        UserStore::create(['user_id' => $this->buyerAdminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->buyerNoCostA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB->id]);

        $this->whA1 = Warehouse::create(['tenant_id' => $this->tenantA, 'store_id' => $this->storeA->id, 'name' => 'Main Warehouse', 'status' => 1]);
        $this->whA2 = Warehouse::create(['tenant_id' => $this->tenantA, 'store_id' => $this->storeA->id, 'name' => 'New Annex Warehouse', 'status' => 1]);
        $this->whB1 = Warehouse::create(['tenant_id' => $this->tenantB, 'store_id' => $this->storeB->id, 'name' => 'Tenant B Warehouse', 'status' => 1]);

        $this->catGrains = ProductCategory::create(['tenant_id' => $this->tenantA, 'name' => 'Grains']);
        $this->catOils = ProductCategory::create(['tenant_id' => $this->tenantA, 'name' => 'Oils']);
        $this->catB = ProductCategory::create(['tenant_id' => $this->tenantB, 'name' => 'Foreign Cat']);

        $this->brandAlpha = Brand::create(['tenant_id' => $this->tenantA, 'name' => 'Alpha Foods']);
        $this->brandBeta = Brand::create(['tenant_id' => $this->tenantA, 'name' => 'Beta Organics']);

        // Seed 12 total brands for >10 brand regression
        for ($i = 3; $i <= 12; $i++) {
            Brand::create(['tenant_id' => $this->tenantA, 'name' => "Brand {$i}"]);
        }

        $baseUnit = BaseUnit::create(['tenant_id' => $this->tenantA, 'name' => 'Piece', 'is_default' => true]);
        $this->unitPiece = Unit::create(['tenant_id' => $this->tenantA, 'name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseUnit->id]);

        $this->supplierA = Supplier::create(['tenant_id' => $this->tenantA, 'name' => 'Prime Wholesaler']);

        // 1. Simple product with positive stock in whA1
        $this->mpSimpleStocked = MainProduct::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Basmati Rice 5kg',
            'code' => 'BR-005',
            'product_unit' => (string) $this->unitPiece->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->prodSimpleStocked = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mpSimpleStocked->id,
            'name' => 'Basmati Rice 5kg',
            'code' => 'BR-005',
            'product_code' => '890111100005',
            'product_category_id' => $this->catGrains->id,
            'brand_id' => $this->brandAlpha->id,
            'product_cost' => 11.50,
            'product_price' => 18.00,
            'product_unit' => (string) $this->unitPiece->id,
            'purchase_unit' => (string) $this->unitPiece->id,
            'stock_alert' => 5,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->whA1->id, 'product_id' => $this->prodSimpleStocked->id, 'quantity' => 15]);

        // 2. Simple product with explicit 0 stock row in whA1
        $this->mpSimpleZeroStock = MainProduct::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Olive Oil 1L',
            'code' => 'OO-001',
            'product_unit' => (string) $this->unitPiece->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->prodSimpleZeroStock = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mpSimpleZeroStock->id,
            'name' => 'Olive Oil 1L',
            'code' => 'OO-001',
            'product_code' => '890222200001',
            'product_category_id' => $this->catOils->id,
            'brand_id' => $this->brandBeta->id,
            'product_cost' => 9.25,
            'product_price' => 14.99,
            'product_unit' => (string) $this->unitPiece->id,
            'purchase_unit' => (string) $this->unitPiece->id,
            'stock_alert' => 3,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->whA1->id, 'product_id' => $this->prodSimpleZeroStock->id, 'quantity' => 0]);

        // 3. Simple product with NO manage_stocks row in whA1 or whA2
        $this->mpSimpleUnstocked = MainProduct::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Never Stocked Millet',
            'code' => 'NSM-01',
            'product_unit' => (string) $this->unitPiece->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->prodSimpleUnstocked = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mpSimpleUnstocked->id,
            'name' => 'Never Stocked Millet',
            'code' => 'NSM-01',
            'product_code' => '890333300001',
            'product_category_id' => $this->catGrains->id,
            'brand_id' => $this->brandBeta->id,
            'product_cost' => 4.10,
            'product_price' => 8.00,
            'product_unit' => (string) $this->unitPiece->id,
            'purchase_unit' => (string) $this->unitPiece->id,
            'stock_alert' => 2,
            'is_active' => true,
        ]);

        // 4. Variable product: Chia Seeds -> 100g & 250g
        $varGroup = Variation::create(['tenant_id' => $this->tenantA, 'name' => 'Pack Size']);
        $vt100 = VariationType::create(['variation_id' => $varGroup->id, 'name' => '100g']);
        $vt250 = VariationType::create(['variation_id' => $varGroup->id, 'name' => '250g']);

        $this->mpVariableChia = MainProduct::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Chia Seeds',
            'code' => 'CHIA-PARENT',
            'product_unit' => (string) $this->unitPiece->id,
            'product_type' => MainProduct::VARIATION_PRODUCT,
        ]);
        $this->prodChia100g = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mpVariableChia->id,
            'name' => 'Chia Seeds',
            'code' => 'CHIA-100',
            'product_code' => '890444400100',
            'product_category_id' => $this->catGrains->id,
            'brand_id' => $this->brandAlpha->id,
            'product_cost' => 1.80,
            'product_price' => 3.50,
            'product_unit' => (string) $this->unitPiece->id,
            'purchase_unit' => (string) $this->unitPiece->id,
            'is_active' => true,
        ]);
        $this->prodChia250g = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mpVariableChia->id,
            'name' => 'Chia Seeds',
            'code' => 'CHIA-250',
            'product_code' => '890444400250',
            'product_category_id' => $this->catGrains->id,
            'brand_id' => $this->brandAlpha->id,
            'product_cost' => 3.90,
            'product_price' => 7.00,
            'product_unit' => (string) $this->unitPiece->id,
            'purchase_unit' => (string) $this->unitPiece->id,
            'is_active' => true,
        ]);
        VariationProduct::create([
            'main_product_id' => $this->mpVariableChia->id,
            'product_id' => $this->prodChia100g->id,
            'variation_id' => $varGroup->id,
            'variation_type_id' => $vt100->id,
        ]);
        VariationProduct::create([
            'main_product_id' => $this->mpVariableChia->id,
            'product_id' => $this->prodChia250g->id,
            'variation_id' => $varGroup->id,
            'variation_type_id' => $vt250->id,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->whA1->id, 'product_id' => $this->prodChia100g->id, 'quantity' => 8]);

        // 5. Foreign tenant item
        $brandB = Brand::create(['tenant_id' => $this->tenantB, 'name' => 'Foreign Brand']);
        $this->mpTenantB = MainProduct::create([
            'tenant_id' => $this->tenantB,
            'name' => 'Foreign Saffron',
            'code' => 'FOR-01',
            'product_unit' => (string) $this->unitPiece->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->prodTenantB = Product::create([
            'tenant_id' => $this->tenantB,
            'main_product_id' => $this->mpTenantB->id,
            'name' => 'Foreign Saffron',
            'code' => 'FOR-01',
            'product_code' => '999000111222',
            'product_category_id' => $this->catB->id,
            'brand_id' => $brandB->id,
            'product_cost' => 99.00,
            'product_price' => 150.00,
            'product_unit' => (string) $this->unitPiece->id,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantB, 'warehouse_id' => $this->whB1->id, 'product_id' => $this->prodTenantB->id, 'quantity' => 10]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedExtraCatalogItems(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $mp = MainProduct::create([
                'tenant_id' => $this->tenantA,
                'name' => "Catalog Grain {$i}",
                'code' => "CG-{$i}",
                'product_unit' => (string) $this->unitPiece->id,
                'product_type' => MainProduct::SINGLE_PRODUCT,
            ]);
            Product::create([
                'tenant_id' => $this->tenantA,
                'main_product_id' => $mp->id,
                'name' => "Catalog Grain {$i}",
                'code' => "CG-{$i}",
                'product_code' => "890999{$i}",
                'product_category_id' => $this->catGrains->id,
                'brand_id' => $this->brandAlpha->id,
                'product_cost' => 2.00 + $i,
                'product_price' => 5.00 + $i,
                'product_unit' => (string) $this->unitPiece->id,
                'purchase_unit' => (string) $this->unitPiece->id,
                'is_active' => true,
            ]);
        }
    }

    public function test_default_page_size_24_and_stable_pagination_without_duplicates(): void
    {
        $this->seedExtraCatalogItems(26); // 4 base + 26 = 30 items in Tenant A
        Sanctum::actingAs($this->buyerAdminA);

        $page1 = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id);
        $page1->assertOk()
            ->assertJsonPath('meta.per_page', 24)
            ->assertJsonPath('meta.total', 30);
        $this->assertCount(24, $page1->json('data'));

        $page2 = $this->getJson('/api/main-products?purchase_catalog=1&page[size]=24&page[number]=2&warehouse_id=' . $this->whA1->id);
        $page2->assertOk()
            ->assertJsonPath('meta.current_page', 2);
        $this->assertCount(6, $page2->json('data'));

        $ids1 = collect($page1->json('data'))->pluck('id')->all();
        $ids2 = collect($page2->json('data'))->pluck('id')->all();
        $this->assertEmpty(array_intersect($ids1, $ids2));
        $this->assertCount(30, array_unique(array_merge($ids1, $ids2)));
    }

    public function test_search_by_name_sku_barcode_and_variation_label(): void
    {
        Sanctum::actingAs($this->buyerAdminA);

        // Search by product name
        $byName = $this->getJson('/api/main-products?purchase_catalog=1&search=Basmati');
        $byName->assertOk();
        $this->assertEquals([$this->mpSimpleStocked->id], collect($byName->json('data'))->pluck('id')->all());

        // Search by child variation SKU
        $bySku = $this->getJson('/api/main-products?purchase_catalog=1&search=CHIA-250');
        $bySku->assertOk();
        $this->assertEquals([$this->mpVariableChia->id], collect($bySku->json('data'))->pluck('id')->all());

        // Search by child barcode (product_code)
        $byBarcode = $this->getJson('/api/main-products?purchase_catalog=1&search=890222200001');
        $byBarcode->assertOk();
        $this->assertEquals([$this->mpSimpleZeroStock->id], collect($byBarcode->json('data'))->pluck('id')->all());

        // Search by variation type label
        $byVarLabel = $this->getJson('/api/main-products?purchase_catalog=1&search=250g');
        $byVarLabel->assertOk();
        $this->assertEquals([$this->mpVariableChia->id], collect($byVarLabel->json('data'))->pluck('id')->all());

        // Exact barcode lookup endpoint returns child variation with warehouse stock & unit
        $exactBarcode = $this->getJson('/api/products/by-barcode?barcode=890444400250&warehouse_id=' . $this->whA1->id);
        $exactBarcode->assertOk()
            ->assertJsonPath('data.id', $this->prodChia250g->id)
            ->assertJsonPath('data.attributes.code', 'CHIA-250')
            ->assertJsonPath('data.attributes.in_stock', 0);
    }

    public function test_category_brand_and_combined_filters_plus_category_counts_and_over_10_brands(): void
    {
        Sanctum::actingAs($this->buyerAdminA);

        // Categories include eager-computed catalog_products_count (distinct main products per category)
        $catsRes = $this->getJson('/api/product-categories?purchase_catalog=1&pos_sort=1&page[size]=100');
        $catsRes->assertOk();
        $cats = collect($catsRes->json('data'))->keyBy('id');
        $this->assertEquals(3, $cats[$this->catGrains->id]['attributes']['catalog_products_count']); // Basmati, NeverStocked, Chia parent
        $this->assertEquals(1, $cats[$this->catOils->id]['attributes']['catalog_products_count']);

        // Category filter
        $grainsOnly = $this->getJson('/api/main-products?purchase_catalog=1&category_id=' . $this->catGrains->id);
        $grainsOnly->assertOk();
        $this->assertCount(3, $grainsOnly->json('data'));

        // Brand filter
        $betaOnly = $this->getJson('/api/main-products?purchase_catalog=1&brand_id=' . $this->brandBeta->id);
        $betaOnly->assertOk();
        $this->assertEqualsCanonicalizing(
            [$this->mpSimpleZeroStock->id, $this->mpSimpleUnstocked->id],
            collect($betaOnly->json('data'))->pluck('id')->all()
        );

        // Combined Category + Brand + Search
        $combined = $this->getJson(
            '/api/main-products?purchase_catalog=1&category_id=' . $this->catGrains->id
            . '&brand_id=' . $this->brandBeta->id
            . '&search=Millet'
        );
        $combined->assertOk();
        $this->assertEquals([$this->mpSimpleUnstocked->id], collect($combined->json('data'))->pluck('id')->all());

        // Brand endpoint exposes all 12 (>10) brands cleanly when fetched with bounded page[size]=100
        $brandsRes = $this->getJson('/api/brands?page[size]=100&page[number]=1');
        $brandsRes->assertOk();
        $this->assertCount(12, $brandsRes->json('data'));
    }

    public function test_warehouse_without_stock_row_zero_stock_positive_stock_and_explicit_in_stock_filter(): void
    {
        Sanctum::actingAs($this->buyerAdminA);

        $beforeCount = ManageStock::count();

        // New Annex Warehouse (whA2) has ZERO manage_stocks rows for any product -> ALL 4 active products still appear!
        $annexRes = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA2->id);
        $annexRes->assertOk();
        $annexItems = collect($annexRes->json('data'))->keyBy('id');
        $this->assertCount(4, $annexItems);
        $this->assertEquals(0, $annexItems[$this->mpSimpleUnstocked->id]['attributes']['warehouse_stock_total']);
        $this->assertEquals(0, $annexItems[$this->mpSimpleStocked->id]['attributes']['warehouse_stock_total']);

        // Browsing catalog must NEVER create manage_stocks rows
        $this->assertEquals($beforeCount, ManageStock::count());

        // whA1 has positive (15, 8), zero (0), and unstocked (null row -> 0) -> ALL 4 remain selectable
        $wh1Res = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id);
        $wh1Res->assertOk();
        $wh1Items = collect($wh1Res->json('data'))->keyBy('id');
        $this->assertCount(4, $wh1Items);
        $this->assertEquals(15, $wh1Items[$this->mpSimpleStocked->id]['attributes']['warehouse_stock_total']);
        $this->assertEquals(0, $wh1Items[$this->mpSimpleZeroStock->id]['attributes']['warehouse_stock_total']);
        $this->assertEquals(0, $wh1Items[$this->mpSimpleUnstocked->id]['attributes']['warehouse_stock_total']);
        $this->assertEquals(8, $wh1Items[$this->mpVariableChia->id]['attributes']['warehouse_stock_total']);

        // Also test /api/products?purchase_catalog=1&warehouse_id=... retains unstocked & zero-stock items
        $prodCatalogRes = $this->getJson('/api/products?purchase_catalog=1&warehouse_id=' . $this->whA2->id);
        $prodCatalogRes->assertOk();
        $this->assertCount(5, $prodCatalogRes->json('data'));

        // Explicit in_stock_only=1 / stock_status=in_stock returns ONLY positive stock items for whA1 (Basmati=15, Chia=8)
        $inStockRes = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id . '&stock_status=in_stock');
        $inStockRes->assertOk();
        $this->assertEqualsCanonicalizing(
            [$this->mpSimpleStocked->id, $this->mpVariableChia->id],
            collect($inStockRes->json('data'))->pluck('id')->all()
        );

        // stock_status=out_of_stock for whA1 returns zero-stock (Olive Oil=0) + missing-row (Never Stocked Millet=0)
        $outStockWh1 = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id . '&stock_status=out_of_stock');
        $outStockWh1->assertOk();
        $this->assertEqualsCanonicalizing(
            [$this->mpSimpleZeroStock->id, $this->mpSimpleUnstocked->id],
            collect($outStockWh1->json('data'))->pluck('id')->all()
        );

        // Switch to whA2 (no rows at all): stock_status=in_stock returns 0 (never global stock!), stock_status=out_of_stock returns all 4
        $inStockWh2 = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA2->id . '&stock_status=in_stock');
        $inStockWh2->assertOk();
        $this->assertCount(0, $inStockWh2->json('data'));

        $outStockWh2 = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA2->id . '&stock_status=out_of_stock');
        $outStockWh2->assertOk();
        $this->assertCount(4, $outStockWh2->json('data'));

        // No warehouse selected: warehouse_stock_total MUST be null (never global stock) and stock filtering without warehouse returns 422
        $noWhAll = $this->getJson('/api/main-products?purchase_catalog=1');
        $noWhAll->assertOk();
        $this->assertNull($noWhAll->json('data.0.attributes.warehouse_stock_total'));

        $this->getJson('/api/main-products?purchase_catalog=1&stock_status=in_stock')->assertStatus(422);
        $this->getJson('/api/main-products?purchase_catalog=1&stock_status=out_of_stock')->assertStatus(422);

        // Combined category + brand + stock_status filter
        $combinedOut = $this->getJson(
            '/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id
            . '&category_id=' . $this->catGrains->id
            . '&brand_id=' . $this->brandBeta->id
            . '&stock_status=out_of_stock'
        );
        $combinedOut->assertOk();
        $this->assertEquals([$this->mpSimpleUnstocked->id], collect($combinedOut->json('data'))->pluck('id')->all());
    }

    public function test_variable_product_show_preserves_child_ids_skus_costs_and_warehouse_stock(): void
    {
        Sanctum::actingAs($this->buyerAdminA);

        $showRes = $this->getJson('/api/main-products/' . $this->mpVariableChia->id . '?purchase_catalog=1&warehouse_id=' . $this->whA1->id);
        $showRes->assertOk()
            ->assertJsonPath('data.id', $this->mpVariableChia->id)
            ->assertJsonPath('data.attributes.product_type', MainProduct::VARIATION_PRODUCT)
            ->assertJsonPath('data.attributes.min_cost', 1.8)
            ->assertJsonPath('data.attributes.max_cost', 3.9);

        $children = collect($showRes->json('data.attributes.products'))->keyBy('id');
        $this->assertCount(2, $children);
        $this->assertNotEquals($this->mpVariableChia->id, $this->prodChia250g->id);
        $this->assertNotEquals($this->prodChia100g->id, $this->prodChia250g->id);
        $this->assertEquals($this->mpVariableChia->id, $children[$this->prodChia100g->id]['variation_product']['main_product_id']);
        $this->assertEquals($this->mpVariableChia->id, $children[$this->prodChia250g->id]['variation_product']['main_product_id']);
        $this->assertEquals('CHIA-100', $children[$this->prodChia100g->id]['code']);
        $this->assertEquals('100g', $children[$this->prodChia100g->id]['variation_product']['variation_type_name']);
        $this->assertEquals(8, $children[$this->prodChia100g->id]['in_stock']);
        $this->assertEquals(1.80, $children[$this->prodChia100g->id]['product_cost']);

        $this->assertEquals('CHIA-250', $children[$this->prodChia250g->id]['code']);
        $this->assertEquals('250g', $children[$this->prodChia250g->id]['variation_product']['variation_type_name']);
        $this->assertEquals(0, $children[$this->prodChia250g->id]['in_stock']);
        $this->assertEquals(3.90, $children[$this->prodChia250g->id]['product_cost']);
    }

    public function test_product_cost_rbac_tenant_isolation_and_unauthorized_warehouse_rejection(): void
    {
        // Clerk with create_purchase + edit_purchase + view_purchase (no manage_purchase/manage_products) MUST NOT see product_cost, min_cost, or max_cost
        Sanctum::actingAs($this->buyerNoCostA);
        $clerkRes = $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whA1->id);
        $clerkRes->assertOk();
        $first = $clerkRes->json('data.0.attributes');
        $this->assertArrayNotHasKey('min_cost', $first);
        $this->assertArrayNotHasKey('max_cost', $first);
        $this->assertArrayNotHasKey('product_cost', $first['products'][0]);
        $this->assertArrayHasKey('product_price', $first['products'][0]);

        $clerkShow = $this->getJson('/api/main-products/' . $this->mpVariableChia->id . '?purchase_catalog=1&warehouse_id=' . $this->whA1->id);
        $clerkShow->assertOk();
        $this->assertArrayNotHasKey('min_cost', $clerkShow->json('data.attributes'));
        $this->assertArrayNotHasKey('product_cost', $clerkShow->json('data.attributes.products.0'));

        // Unauthorized / cross-tenant warehouse_id MUST be rejected (403)
        Sanctum::actingAs($this->buyerAdminA);
        $this->getJson('/api/main-products?purchase_catalog=1&warehouse_id=' . $this->whB1->id)
            ->assertStatus(403);
        $this->getJson('/api/main-products/' . $this->mpVariableChia->id . '?purchase_catalog=1&warehouse_id=' . $this->whB1->id)
            ->assertStatus(403);
        $this->getJson('/api/products?purchase_catalog=1&warehouse_id=' . $this->whB1->id)
            ->assertStatus(403);
        $this->getJson('/api/products/by-barcode?barcode=BR-005&warehouse_id=' . $this->whB1->id)
            ->assertStatus(404);

        // Tenant isolation: Tenant A never sees Tenant B products/categories/brands/show
        $listA = $this->getJson('/api/main-products?purchase_catalog=1');
        $listA->assertOk();
        $idsA = collect($listA->json('data'))->pluck('id')->all();
        $this->assertNotContains($this->mpTenantB->id, $idsA);
        $this->getJson('/api/main-products/' . $this->mpTenantB->id)->assertStatus(404);

        // Supplier selection never hides catalog items (catalog ignores arbitrary supplier context)
        $withSupplier = $this->getJson('/api/main-products?purchase_catalog=1&supplier_id=' . $this->supplierA->id . '&warehouse_id=' . $this->whA1->id);
        $withSupplier->assertOk();
        $this->assertCount(4, $withSupplier->json('data'));
    }

    public function test_product_type_filter_and_authorized_sorting_controls(): void
    {
        Sanctum::actingAs($this->buyerAdminA);

        // product_type=2 returns only variable products (Chia Seeds)
        $varsOnly = $this->getJson('/api/main-products?purchase_catalog=1&product_type=2&warehouse_id=' . $this->whA1->id);
        $varsOnly->assertOk();
        $this->assertEquals([$this->mpVariableChia->id], collect($varsOnly->json('data'))->pluck('id')->all());

        // product_type=1 returns only simple products
        $simplesOnly = $this->getJson('/api/main-products?purchase_catalog=1&product_type=1&warehouse_id=' . $this->whA1->id);
        $simplesOnly->assertOk();
        $this->assertCount(3, $simplesOnly->json('data'));

        // Sort A-Z by name
        $ascNames = $this->getJson('/api/main-products?purchase_catalog=1&sort=name&warehouse_id=' . $this->whA1->id);
        $ascNames->assertOk();
        $this->assertEquals(
            ['Basmati Rice 5kg', 'Chia Seeds', 'Never Stocked Millet', 'Olive Oil 1L'],
            collect($ascNames->json('data'))->pluck('attributes.name')->all()
        );

        // Authorized user can sort by cost_asc cleanly (Chia min cost 1.80 first, Basmati 11.50 last)
        $costAsc = $this->getJson('/api/main-products?purchase_catalog=1&sort=cost_asc&warehouse_id=' . $this->whA1->id);
        $costAsc->assertOk();
        $costIds = collect($costAsc->json('data'))->pluck('id')->all();
        $this->assertEquals($this->mpVariableChia->id, $costIds[0]);
        $this->assertEquals($this->mpSimpleStocked->id, end($costIds));

        // Restricted user without cost permission falls back to id DESC instead of revealing cost sort order
        Sanctum::actingAs($this->buyerNoCostA);
        $restrictedCostSort = $this->getJson('/api/main-products?purchase_catalog=1&sort=cost_asc&warehouse_id=' . $this->whA1->id);
        $restrictedCostSort->assertOk();
        $restrictedIds = collect($restrictedCostSort->json('data'))->pluck('id')->all();
        $this->assertEquals($this->mpVariableChia->id, $restrictedIds[0]); // latest id desc
        $this->assertArrayNotHasKey('min_cost', $restrictedCostSort->json('data.0.attributes'));
    }
}
