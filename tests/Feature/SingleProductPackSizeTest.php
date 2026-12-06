<?php

namespace Tests\Feature;

use App\Models\MainProduct;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SingleProductPackSizeTest extends TestCase
{
    private User $admin;
    private string $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'pack-test-' . Str::lower(Str::random(6));
        Store::create(['name' => 'Hishna Pack Store', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        $perm = \Spatie\Permission\Models\Permission::findOrCreate('manage_products', 'web');
        $role->givePermissionTo($perm);

        $this->admin = User::create([
            'first_name' => 'Pack',
            'last_name' => 'Tester',
            'email' => 'pack.tester@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantId,
        ]);
        $this->admin->assignRole($role);

        \DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Subscription::create([
            'user_id' => $this->admin->id,
            'plan_id' => 1,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'tenant_id' => $this->tenantId,
        ]);

        \DB::table('product_categories')->insert(['id' => 1, 'name' => 'Spices', 'tenant_id' => $this->tenantId]);
        \DB::table('brands')->insert(['id' => 1, 'name' => 'Hishna', 'tenant_id' => $this->tenantId]);
        \DB::table('base_units')->insert(['id' => 1, 'name' => 'Piece', 'tenant_id' => $this->tenantId]);
        \DB::table('units')->insert(['id' => 1, 'name' => 'Piece', 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantId]);
    }

    public function test_single_product_stores_and_exposes_pack_size_without_affecting_variable_products(): void
    {
        $singleMain = MainProduct::create([
            'name' => 'চিয়া সিড',
            'code' => 'HAF-0079',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantId,
        ]);

        $singleProduct = Product::create([
            'name' => 'চিয়া সিড',
            'code' => 'HAF-0079',
            'product_code' => 'HAF-0079',
            'main_product_id' => $singleMain->id,
            'product_category_id' => 1,
            'brand_id' => 1,
            'product_cost' => 45,
            'product_price' => 70,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'barcode_symbol' => 1,
            'pack_size' => 100,
            'pack_size_unit' => 'g',
            'tenant_id' => $this->tenantId,
        ]);

        $attrs = $singleProduct->fresh()->prepareAttributes();
        $this->assertEquals(100.0, $attrs['pack_size']);
        $this->assertSame('g', $attrs['pack_size_unit']);

        // Update to 1000g via Product::update
        $singleProduct->update(['pack_size' => 1000, 'pack_size_unit' => 'g']);
        $updatedAttrs = $singleProduct->fresh()->prepareAttributes();
        $this->assertEquals(1000.0, $updatedAttrs['pack_size']);

        // Single product without pack size remains null
        $plainProduct = Product::create([
            'name' => 'Plain Item',
            'code' => 'PLN-1',
            'product_code' => 'PLN-1',
            'main_product_id' => $singleMain->id,
            'product_category_id' => 1,
            'brand_id' => 1,
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'barcode_symbol' => 1,
            'tenant_id' => $this->tenantId,
        ]);
        $plainAttrs = $plainProduct->prepareAttributes();
        $this->assertNull($plainAttrs['pack_size']);
        $this->assertNull($plainAttrs['pack_size_unit']);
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
            $table->string('stock_alert')->nullable();
            $table->string('quantity_limit')->nullable();
            $table->double('order_tax')->nullable();
            $table->string('tax_type')->nullable();
            $table->text('notes')->nullable();
            $table->integer('barcode_symbol')->default(1);
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->unsignedBigInteger('variation_type_id')->nullable();
            $table->string('tenant_id')->nullable();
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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->tinyInteger('pos_enabled')->default(1);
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
    }
}
