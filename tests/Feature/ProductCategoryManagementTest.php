<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\MultiTenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCategoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite' && ! Schema::hasTable('tenants')) {
            $this->createSqliteSchema();
        }
    }

    private function createSqliteSchema(): void
    {
        foreach (['tenants', 'stores', 'subscriptions', 'plans', 'plan_features', 'sadmin_settings', 'users', 'roles', 'permissions', 'model_has_permissions', 'model_has_roles', 'role_has_permissions', 'product_categories', 'brands', 'base_units', 'units', 'main_products', 'products', 'variation_products', 'variation_types', 'variations', 'manage_stocks', 'media'] as $tbl) {
            Schema::dropIfExists($tbl);
        }

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Test Plan');
            $t->double('price')->default(0);
            $t->integer('frequency')->default(1);
            $t->integer('no_of_stores')->default(1);
            $t->tinyInteger('is_active')->default(1);
            $t->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id');
            $t->boolean('pos_management')->default(true);
            $t->boolean('reports')->default(true);
            $t->boolean('emails_support')->default(false);
            $t->boolean('sms_support')->default(false);
            $t->boolean('inventory_management')->default(true);
            $t->boolean('adjustments')->default(true);
            $t->boolean('roles_permission')->default(true);
            $t->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('plan_id')->default(1);
            $t->double('plan_amount')->default(0);
            $t->double('payable_amount')->default(0);
            $t->integer('plan_frequency')->default(1);
            $t->timestamp('start_date')->nullable();
            $t->timestamp('end_date')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->timestamp('email_verified_at')->nullable();
            $t->string('language')->default('en');
            $t->string('tenant_id')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
            $t->primary(['permission_id', 'role_id']);
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->unsignedBigInteger('product_unit')->nullable();
            $t->tinyInteger('product_type')->default(1);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('product_code')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->double('product_cost')->default(0);
            $t->double('product_price')->default(0);
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->string('quantity_limit')->nullable();
            $t->string('stock_alert')->nullable();
            $t->double('order_tax')->nullable();
            $t->string('tax_type')->nullable();
            $t->string('barcode_symbol')->nullable();
            $t->tinyInteger('status')->default(1);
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
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->double('quantity')->default(0);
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

    private function createTenantUser(array $permissionNames): array
    {
        $tenantId = 'cat_test_' . Str::lower(Str::random(8));
        MultiTenant::create(['id' => $tenantId, 'store_id' => 'ct_' . Str::lower(Str::random(6))]);

        $role = \Spatie\Permission\Models\Role::findOrCreate('cat_role_' . Str::random(6), 'web');

        foreach ($permissionNames as $permName) {
            $perm = \Spatie\Permission\Models\Permission::findOrCreate($permName, 'web');
            $role->givePermissionTo($perm);
        }

        $user = User::factory()->create([
            'tenant_id' => $tenantId,
            'email' => 'cat.' . Str::random(6) . '@stockmate.test',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $user->unsetRelation('roles')->unsetRelation('permissions');
        Store::firstOrCreate(['tenant_id' => $tenantId], ['name' => 'Cat Store', 'user_id' => $user->id, 'status' => 1]);
        DB::table('plans')->insertOrIgnore(['id' => 1, 'name' => 'Test Plan', 'price' => 0, 'frequency' => 1, 'no_of_stores' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('plan_features')->insertOrIgnore(['id' => 1, 'plan_id' => 1, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1, 'adjustments' => 1, 'roles_permission' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Subscription::create([
            'user_id' => $user->id,
            'plan_id' => 1,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => \App\Models\Subscription::ACTIVE,
        ]);

        return [$tenantId, $user];
    }

    private function createProductInCategory(string $tenantId, ProductCategory $category, string $name, string $code): Product
    {
        $brand = Brand::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Test Brand'],
            ['description' => 'Test']
        );
        $baseUnit = BaseUnit::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Piece'],
            ['is_default' => true]
        );
        $unit = Unit::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Piece'],
            ['short_name' => 'pc', 'base_unit' => $baseUnit->id]
        );

        $mainProduct = MainProduct::create([
            'tenant_id' => $tenantId,
            'name' => $name,
            'code' => $code,
            'product_unit' => $unit->id,
            'product_type' => 1,
        ]);

        return Product::create([
            'tenant_id' => $tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => $name,
            'code' => $code,
            'product_code' => $code,
            'barcode_symbol' => 1,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'stock_alert' => 5,
            'order_tax' => 0,
            'tax_type' => 1,
        ]);
    }

    public function test_category_list_search_product_count_and_category_scoped_products(): void
    {
        [$tenantId, $user] = $this->createTenantUser([
            'manage_product_categories',
            'view_products',
        ]);
        Sanctum::actingAs($user);

        $dairy = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Dairy & Eggs']);
        $bakery = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Fresh Bakery']);

        $this->createProductInCategory($tenantId, $dairy, 'Organic Milk 1L', 'SKU-MILK-1');
        $this->createProductInCategory($tenantId, $dairy, 'Cheddar Cheese', 'SKU-CHEESE-1');
        $this->createProductInCategory($tenantId, $bakery, 'Sourdough Bread', 'SKU-BREAD-1');

        // 1. Category list & search
        $listRes = $this->getJson('/api/product-categories?filter[search]=Dairy');
        $listRes->assertOk();
        $listData = $listRes->json('data');
        $this->assertCount(1, $listData);
        $this->assertEquals('Dairy & Eggs', $listData[0]['attributes']['name']);
        $this->assertEquals(2, $listData[0]['attributes']['products_count']);

        // 2. Category show by ID
        $showRes = $this->getJson('/api/product-categories/' . $dairy->id);
        $showRes->assertOk()
            ->assertJsonPath('data.id', $dairy->id)
            ->assertJsonPath('data.attributes.name', 'Dairy & Eggs')
            ->assertJsonPath('data.attributes.products_count', 2);

        // 3. Products filtered strictly by product_category_id
        $prodRes = $this->getJson('/api/main-products?product_category_id=' . $dairy->id);
        $prodRes->assertOk();
        $names = collect($prodRes->json('data'))->pluck('attributes.name')->all();
        $this->assertCount(2, $names);
        $this->assertContains('Organic Milk 1L', $names);
        $this->assertContains('Cheddar Cheese', $names);
        $this->assertNotContains('Sourdough Bread', $names);

        // 4. Search inside category preserves category scope
        $searchInCat = $this->getJson('/api/main-products?product_category_id=' . $dairy->id . '&filter[search]=Bread');
        $searchInCat->assertOk();
        $this->assertCount(0, $searchInCat->json('data'));
    }

    public function test_category_delete_blocks_when_products_exist_and_allows_when_empty(): void
    {
        [$tenantId, $user] = $this->createTenantUser(['manage_product_categories']);
        Sanctum::actingAs($user);

        $populated = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Populated Cat']);
        $empty = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Empty Cat']);
        $this->createProductInCategory($tenantId, $populated, 'Cat Product', 'SKU-CAT-1');

        // Block deleting category with products
        $blocked = $this->deleteJson('/api/product-categories/' . $populated->id);
        $blocked->assertStatus(422);
        $this->assertDatabaseHas('product_categories', ['id' => $populated->id]);
        $this->assertDatabaseHas('products', ['product_category_id' => $populated->id]);

        // Allow deleting empty category
        $deleted = $this->deleteJson('/api/product-categories/' . $empty->id);
        $deleted->assertOk();
        $this->assertDatabaseMissing('product_categories', ['id' => $empty->id]);
    }

    public function test_category_tenant_isolation_and_authorization(): void
    {
        [$tenantA, $userA] = $this->createTenantUser(['manage_product_categories', 'view_products']);
        [$tenantB, $userB] = $this->createTenantUser(['manage_product_categories', 'view_products']);

        $catA = ProductCategory::create(['tenant_id' => $tenantA, 'name' => 'Tenant A Only']);
        $this->createProductInCategory($tenantA, $catA, 'Tenant A Milk', 'SKU-TA-1');

        // Tenant B cannot see Tenant A's category or products
        Sanctum::actingAs($userB);
        $this->getJson('/api/product-categories/' . $catA->id)->assertStatus(404);
        $prodRes = $this->getJson('/api/main-products?product_category_id=' . $catA->id);
        $prodRes->assertOk();
        $this->assertCount(0, $prodRes->json('data'));

        // User without manage_product_categories is forbidden from mutating categories
        [$tenantC, $userNoPerm] = $this->createTenantUser(['view_products']);
        Sanctum::actingAs($userNoPerm);
        $this->postJson('/api/product-categories', ['name' => 'Blocked'])->assertStatus(403);
    }
}
