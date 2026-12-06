<?php

namespace Tests\Feature;

use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class VariableProductLifecycleTest extends TestCase
{
    private User $admin;
    private User $otherAdmin;
    private string $tenantId;
    private string $otherTenantId;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'var-test-' . Str::lower(Str::random(6));
        $this->otherTenantId = 'var-other-' . Str::lower(Str::random(6));

        Store::create(['name' => 'Hishna Var Store', 'tenant_id' => $this->tenantId, 'status' => 1]);
        Store::create(['name' => 'Other Store', 'tenant_id' => $this->otherTenantId, 'status' => 1]);

        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'manage_pos_screen'] as $permName) {
            $perm = \Spatie\Permission\Models\Permission::findOrCreate($permName, 'web');
            $role->givePermissionTo($perm);
        }

        $this->admin = User::create([
            'first_name' => 'Var',
            'last_name' => 'Admin',
            'email' => 'var.admin@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantId,
        ]);
        $this->admin->assignRole($role);

        $this->otherAdmin = User::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other.var@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->otherTenantId,
        ]);
        $this->otherAdmin->assignRole($role);

        \DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \DB::table('plan_features')->insert([
            'plan_id' => 1,
            'inventory_management' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->admin, $this->otherAdmin] as $u) {
            Subscription::create([
                'user_id' => $u->id,
                'plan_id' => 1,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => 1,
                'start_date' => now()->subDay(),
                'end_date' => now()->addMonth(),
                'status' => Subscription::ACTIVE,
                'tenant_id' => $u->tenant_id,
            ]);
        }

        \DB::table('product_categories')->insert(['id' => 1, 'name' => 'Spices', 'tenant_id' => $this->tenantId]);
        \DB::table('brands')->insert(['id' => 1, 'name' => 'Hishna', 'tenant_id' => $this->tenantId]);
        \DB::table('base_units')->insert(['id' => 1, 'name' => 'Piece', 'tenant_id' => $this->tenantId]);
        \DB::table('units')->insert(['id' => 1, 'name' => 'Piece', 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantId]);
        $this->warehouse = Warehouse::create(['name' => 'Home', 'tenant_id' => $this->tenantId, 'pos_enabled' => 1]);
    }

    public function test_variable_product_add_edit_archive_pos_exclusion_delete_safety_and_tenant_isolation(): void
    {
        $variation = Variation::create(['name' => 'Weight', 'tenant_id' => $this->tenantId]);
        $vt100 = VariationType::create(['name' => '১০০ গ্রাম', 'variation_id' => $variation->id]);

        $main = MainProduct::create([
            'name' => 'হলুদের গুঁড়া (কৌটা)',
            'code' => 'HAF-TP',
            'product_unit' => 1,
            'product_type' => MainProduct::VARIATION_PRODUCT,
            'tenant_id' => $this->tenantId,
        ]);

        $p1 = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'হলুদের গুঁড়া (কৌটা)',
            'code' => 'HAF-0004',
            'product_code' => 'HAF-0004',
            'product_category_id' => 1,
            'brand_id' => 1,
            'product_unit' => 1,
            'product_cost' => 45,
            'product_price' => 70,
            'showroom_price' => 70,
            'wholesale_price' => 65,
            'barcode_symbol' => 1,
        ]);
        VariationProduct::create([
            'main_product_id' => $main->id,
            'product_id' => $p1->id,
            'variation_id' => $variation->id,
            'variation_type_id' => $vt100->id,
        ]);

        // 1. Add a new variation (200g) to existing MainProduct
        $addRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/variations", [
                'variation_name' => '২০০ গ্রাম',
                'code' => 'HAF-0005',
                'product_code' => '880005',
                'product_cost' => 80,
                'product_price' => 120,
                'showroom_price' => 120,
                'wholesale_price' => 110,
            ]);
        $addRes->assertOk();
        $p2Id = $addRes->json('data.id');
        $this->assertNotEmpty($p2Id);

        // 2. Duplicate SKU validation
        $dupRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/variations", [
                'variation_name' => '৫০০ গ্রাম',
                'code' => 'HAF-0005',
                'product_price' => 250,
            ]);
        $dupRes->assertStatus(422);

        // 3. Edit p1 independently without changing ID or p2
        $editRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/products/{$p1->id}/variation", [
                'variation_name' => '১০০ গ্রাম (নতুন)',
                'code' => 'HAF-0004-R',
                'product_cost' => 48,
                'product_price' => 75,
            ]);
        $editRes->assertOk();
        $this->assertSame($p1->id, $editRes->json('data.id'));
        $this->assertSame('HAF-0004-R', $p1->fresh()->code);
        $this->assertSame('১০০ গ্রাম (নতুন)', $p1->fresh()->variationProduct->variationType->name);
        $this->assertSame('HAF-0005', Product::find($p2Id)->code);

        // 4. Create historical sale on p1 -> deletion must be blocked (422)
        \DB::table('sale_items')->insert([
            'sale_id' => 1,
            'product_id' => $p1->id,
            'quantity' => 2,
            'product_price' => 75,
            'sub_total' => 150,
        ]);
        $delBlocked = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/products/{$p1->id}");
        $delBlocked->assertStatus(422);

        // 5. Archive p1 -> excluded from normal POS GET /api/products, preserved in DB
        $archRes = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/products/{$p1->id}/archive", ['is_active' => false]);
        $archRes->assertOk();
        $this->assertFalse($p1->fresh()->is_active);

        $posList = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/products?page[size]=0');
        $posList->assertOk();
        $posIds = collect($posList->json('data'))->pluck('id')->all();
        $this->assertNotContains($p1->id, $posIds);
        $this->assertContains($p2Id, $posIds);

        // 6. Unused variation p2 (0 stock, no sales) CAN be permanently deleted
        $delOk = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/products/{$p2Id}");
        $delOk->assertOk();
        $this->assertNull(Product::withoutGlobalScopes()->find($p2Id));

        // 7. Tenant isolation: other tenant cannot modify p1
        $crossTenant = $this->actingAs($this->otherAdmin, 'sanctum')
            ->patchJson("/api/products/{$p1->id}/archive", ['is_active' => true]);
        $crossTenant->assertStatus(404);
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->tinyInteger('is_default')->default(0);
            $table->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->tinyInteger('inventory_management')->default(1);
            $table->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id')->default(1);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->unsignedBigInteger('base_unit')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->tinyInteger('pos_enabled')->default(1);
            $table->timestamps();
        });
        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->tinyInteger('product_type')->default(1);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('product_code')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->double('showroom_price')->nullable();
            $table->double('wholesale_price')->nullable();
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->unsignedBigInteger('purchase_unit')->nullable();
            $table->decimal('pack_size', 12, 3)->nullable();
            $table->string('pack_size_unit', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->string('stock_alert')->nullable();
            $table->string('quantity_limit')->nullable();
            $table->double('order_tax')->nullable();
            $table->string('tax_type')->nullable();
            $table->text('notes')->nullable();
            $table->integer('barcode_symbol')->default(1);
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });
        Schema::create('variations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('variation_id');
            $table->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->unsignedBigInteger('variation_type_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->timestamps();
        });
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });
        foreach (['purchase_items', 'sale_items', 'purchases_return_items', 'sale_return_items', 'adjustment_items', 'transfer_items', 'quotation_items', 'hold_items', 'stock_movements'] as $tbl) {
            Schema::create($tbl, function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('sale_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->double('quantity')->default(0);
                $table->double('product_price')->default(0);
                $table->double('sub_total')->default(0);
                $table->timestamps();
            });
        }
    }
}
