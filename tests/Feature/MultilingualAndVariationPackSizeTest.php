<?php

namespace Tests\Feature;

use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MultilingualAndVariationPackSizeTest extends TestCase
{
    private User $admin;
    private string $tenantId;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'ml-test-' . Str::lower(Str::random(6));
        Store::create(['name' => 'ML Store', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost'] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $role->syncPermissions(['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost']);

        $this->admin = User::create([
            'first_name' => 'ML',
            'last_name' => 'Admin',
            'email' => 'ml@stockmate.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'language' => 'en',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $planId = \DB::table('plans')->insertGetId([
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'features' => json_encode(['inventory_management' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \DB::table('plan_features')->insert([
            'plan_id' => $planId,
            'inventory_management' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Subscription::create([
            'user_id' => $this->admin->id,
            'plan_id' => $planId,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);

        $this->warehouse = Warehouse::create(['name' => 'Home Warehouse', 'tenant_id' => $this->tenantId]);
    }

    public function test_language_preference_persists_without_altering_product_or_variation_names(): void
    {
        $main = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Pure Honey / খাঁটি মধু',
            'code' => 'HAF-2001',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $prod = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'Pure Honey / খাঁটি মধু',
            'code' => 'HAF-2001',
            'product_code' => 'HAF-2001',
            'product_cost' => 200,
            'product_price' => 300,
            'pack_size' => 500,
            'pack_size_unit' => 'g',
            'is_active' => true,
        ]);
        ManageStock::create([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $prod->id,
            'quantity' => 12,
        ]);

        // Switch to Bangla and back to English
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/change-language', ['language' => 'bn'])
            ->assertOk()
            ->assertJsonPath('data', 'bn');
        $this->assertEquals('bn', $this->admin->fresh()->language);

        // Product name & pack size untouched
        $this->assertEquals('Pure Honey / খাঁটি মধু', $main->fresh()->name);
        $this->assertEquals(500.0, (float) $prod->fresh()->pack_size);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/change-language', ['language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data', 'en');
        $this->assertEquals('en', $this->admin->fresh()->language);
    }

    public function test_variation_pack_size_validation_conversion_preservation_and_independent_editing(): void
    {
        $main = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-3001',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $orig = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-3001',
            'product_code' => 'HAF-3001',
            'product_cost' => 50,
            'product_price' => 70,
            'pack_size' => 100,
            'pack_size_unit' => 'g',
            'is_active' => true,
        ]);
        ManageStock::create([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $orig->id,
            'quantity' => 25,
        ]);

        // 1. Preview exposes existing Single Product pack_size
        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/main-products/{$main->id}/conversion-preview")
            ->assertOk()
            ->assertJsonPath('data.original_product.pack_size', 100)
            ->assertJsonPath('data.original_product.pack_size_unit', 'g');

        // 2. Convert with new variation having independent pack_size & Unicode name
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '১০০ গ্রাম',
                'new_variations' => [
                    [
                        'variation_name' => 'Family Pack',
                        'code' => 'HAF-3002',
                        'product_price' => 350,
                        'pack_size' => 1,
                        'pack_size_unit' => 'kg',
                    ],
                ],
            ])
            ->assertOk();

        // Original variation retains pack_size=100g & stock=25
        $origFresh = Product::withoutGlobalScopes()->findOrFail($orig->id);
        $this->assertEquals(100.0, (float) $origFresh->pack_size);
        $this->assertEquals('g', $origFresh->pack_size_unit);
        $this->assertEquals(25.0, (float) ManageStock::where('product_id', $orig->id)->value('quantity'));

        $familyPack = Product::withoutGlobalScopes()->where('code', 'HAF-3002')->firstOrFail();
        $this->assertEquals(1.0, (float) $familyPack->pack_size);
        $this->assertEquals('kg', $familyPack->pack_size_unit);

        // 3. Reject pack_size without unit or non-positive pack_size
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/variations", [
                'variation_name' => 'Bad Pack',
                'code' => 'HAF-3003',
                'product_price' => 100,
                'pack_size' => 0,
                'pack_size_unit' => 'g',
            ])
            ->assertStatus(422);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/variations", [
                'variation_name' => 'No Unit Pack',
                'code' => 'HAF-3004',
                'product_price' => 100,
                'pack_size' => 250,
            ])
            ->assertStatus(422);

        // 4. Edit variation measurement without altering SKU, price, or stock
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/products/{$familyPack->id}/variation", [
                'pack_size' => 500,
                'pack_size_unit' => 'g',
            ])
            ->assertOk();

        $familyFresh = $familyPack->fresh();
        $this->assertEquals(500.0, (float) $familyFresh->pack_size);
        $this->assertEquals('g', $familyFresh->pack_size_unit);
        $this->assertEquals('HAF-3002', $familyFresh->code);
        $this->assertEquals(350.0, (float) $familyFresh->product_price);
        $this->assertEquals(0.0, (float) ManageStock::where('product_id', $familyPack->id)->sum('quantity'));
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'hold_items', 'quotation_items', 'transfer_items', 'adjustment_items',
            'sale_return_items', 'purchases_return_items', 'sale_items', 'purchase_items',
            'stock_movements', 'media', 'manage_stocks', 'variation_products',
            'variation_types', 'variations', 'products', 'main_products',
            'product_categories', 'brands', 'units', 'base_units', 'settings',
            'sadmin_settings', 'warehouses', 'subscriptions', 'plan_features', 'plans',
            'stores', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'permissions', 'roles', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('tenant_id')->nullable();
            $table->string('language')->default('en');
            $table->integer('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->string('display_name')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->string('display_name')->nullable();
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->json('features')->nullable();
            $table->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('inventory_management')->default(true);
            $table->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('status')->default(1);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_default')->default(false);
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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->integer('product_type')->default(1);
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
            $table->string('barcode_image_url')->nullable();
            $table->integer('barcode_symbol')->default(1);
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
            $table->string('tenant_id')->nullable();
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
            $table->integer('alert')->default(0);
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
