<?php

namespace Tests\Feature;

use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\StockMovement;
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

class SingleToVariableConversionTest extends TestCase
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

        $this->tenantId = 'conv-test-' . Str::lower(Str::random(6));
        $this->otherTenantId = 'conv-other-' . Str::lower(Str::random(6));

        Store::create(['name' => 'Hishna Conv Store', 'tenant_id' => $this->tenantId, 'status' => 1]);
        Store::create(['name' => 'Other Conv Store', 'tenant_id' => $this->otherTenantId, 'status' => 1]);

        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost'] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $role->syncPermissions(['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost']);

        $this->admin = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Admin',
            'email' => 'owner@conv.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $this->otherAdmin = User::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other@conv.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->otherTenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->otherAdmin->assignRole($role);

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
        Subscription::create([
            'user_id' => $this->otherAdmin->id,
            'plan_id' => $planId,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);

        $this->warehouse = Warehouse::create([
            'name' => 'Home Warehouse',
            'phone' => '01700000000',
            'country' => 'BD',
            'city' => 'Dhaka',
            'email' => 'wh@conv.test',
            'tenant_id' => $this->tenantId,
        ]);
    }

    public function test_single_product_conversion_preserves_identity_stock_history_and_supports_bulk_bangla_variations(): void
    {
        $mainProduct = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);

        $originalProduct = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_code' => 'HAF-0069',
            'product_cost' => 50,
            'product_price' => 70,
            'showroom_price' => 68,
            'wholesale_price' => 62,
            'is_active' => true,
        ]);

        ManageStock::create([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $originalProduct->id,
            'quantity' => 25,
        ]);

        SaleItem::create([
            'tenant_id' => $this->tenantId,
            'sale_id' => 1,
            'product_id' => $originalProduct->id,
            'quantity' => 3,
            'product_price' => 70,
            'sub_total' => 210,
        ]);

        PurchaseItem::create([
            'tenant_id' => $this->tenantId,
            'sale_id' => 1,
            'product_id' => $originalProduct->id,
            'quantity' => 28,
            'product_price' => 50,
            'sub_total' => 1400,
        ]);

        StockMovement::create([
            'tenant_id' => $this->tenantId,
            'product_id' => $originalProduct->id,
            'quantity' => 28,
            'product_price' => 50,
            'sub_total' => 1400,
        ]);

        // 1. Conversion preview shows exact stock & history counts
        $preview = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/main-products/{$mainProduct->id}/conversion-preview");
        $preview->assertOk();
        $preview->assertJsonPath('data.original_product.id', $originalProduct->id);
        $preview->assertJsonPath('data.original_product.code', 'HAF-0069');
        $preview->assertJsonPath('data.original_product.total_stock', 25);
        $preview->assertJsonPath('data.history_counts.sales', 1);
        $preview->assertJsonPath('data.history_counts.purchases', 1);
        $preview->assertJsonPath('data.history_counts.stock_movements', 1);

        // 2. Convert Single -> Variable with Bangla variations
        $convRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$mainProduct->id}/convert-to-variable", [
                'existing_variation_name' => '১০০ গ্রাম',
                'new_variations' => [
                    [
                        'variation_name' => '২৫০ গ্রাম',
                        'code' => 'HAF-0090',
                        'product_code' => 'BC-0090',
                        'product_cost' => 120,
                        'product_price' => 170,
                        'showroom_price' => 165,
                        'wholesale_price' => 150,
                    ],
                    [
                        'variation_name' => '৫০০ গ্রাম',
                        'code' => 'HAF-0091',
                        'product_code' => 'BC-0091',
                        'product_cost' => 230,
                        'product_price' => 320,
                    ],
                ],
            ]);

        $convRes->assertOk();
        $this->assertEquals(MainProduct::VARIATION_PRODUCT, $mainProduct->fresh()->product_type);

        $children = Product::withoutGlobalScopes()
            ->with('variationProduct.variationType')
            ->where('main_product_id', $mainProduct->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $children);
        // Original product ID, SKU, stock, and history preserved intact
        $this->assertEquals($originalProduct->id, $children[0]->id);
        $this->assertEquals('HAF-0069', $children[0]->code);
        $this->assertEquals('১০০ গ্রাম', $children[0]->variationProduct?->variationType?->name);
        $this->assertEquals(25.0, (float) ManageStock::where('product_id', $originalProduct->id)->value('quantity'));
        $this->assertEquals(1, SaleItem::where('product_id', $originalProduct->id)->count());
        $this->assertEquals(1, PurchaseItem::where('product_id', $originalProduct->id)->count());

        // New variations have 0 stock and independent prices
        $this->assertEquals('২৫০ গ্রাম', $children[1]->variationProduct?->variationType?->name);
        $this->assertEquals(0.0, (float) ManageStock::where('product_id', $children[1]->id)->sum('quantity'));
        $this->assertEquals(170.0, (float) $children[1]->product_price);

        // 3. Duplicate conversion attempt is blocked
        $dupConv = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$mainProduct->id}/convert-to-variable", [
                'existing_variation_name' => '১০০ গ্রাম',
                'new_variations' => [],
            ]);
        $dupConv->assertStatus(422);

        // 4. Bulk add additional variations & reject duplicate SKU
        $badBulk = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$mainProduct->id}/variations/bulk", [
                'variations' => [
                    [
                        'variation_name' => '১ কেজি',
                        'code' => 'HAF-0090', // duplicate
                        'product_price' => 600,
                    ],
                ],
            ]);
        $badBulk->assertStatus(422);

        $goodBulk = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$mainProduct->id}/variations/bulk", [
                'variations' => [
                    [
                        'variation_name' => '১ কেজি',
                        'code' => 'HAF-0092',
                        'product_code' => 'BC-0092',
                        'product_price' => 600,
                    ],
                ],
            ]);
        $goodBulk->assertOk();
        $goodBulk->assertJsonPath('data.created_count', 1);

        // 5. POS search works by parent name, variation name, SKU, and barcode
        foreach (['গুঁড়ের চিনি', '২৫০ গ্রাম', 'HAF-0092', 'BC-0090'] as $term) {
            $searchRes = $this->actingAs($this->admin, 'sanctum')
                ->getJson('/api/products?filter[search]=' . urlencode($term));
            $searchRes->assertOk();
            $this->assertGreaterThanOrEqual(1, count($searchRes->json('data')), "POS search failed for term: {$term}");
        }

        // 6. Tenant isolation: other tenant cannot access preview, convert, or bulk-add
        $this->actingAs($this->otherAdmin, 'sanctum')
            ->getJson("/api/main-products/{$mainProduct->id}/conversion-preview")
            ->assertNotFound();

        $this->actingAs($this->otherAdmin, 'sanctum')
            ->postJson("/api/main-products/{$mainProduct->id}/variations/bulk", [
                'variations' => [['variation_name' => 'Hack', 'code' => 'HACK-1', 'product_price' => 10]],
            ])
            ->assertNotFound();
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
            'warehouses', 'subscriptions', 'plan_features', 'plans', 'stores', 'sadmin_settings', 'settings', 'units', 'base_units', 'product_categories', 'brands',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions',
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
            $table->timestamp('email_verified_at')->nullable();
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
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('email')->nullable();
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
