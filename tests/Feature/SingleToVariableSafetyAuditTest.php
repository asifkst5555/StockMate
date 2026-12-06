<?php

namespace Tests\Feature;

use App\Models\AdjustmentItem;
use App\Models\HoldItem;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturnItem;
use App\Models\QuotationItem;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\TransferItem;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\Warehouse;
use App\Services\Media\ImageProcessingService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SingleToVariableSafetyAuditTest extends TestCase
{
    private User $admin;
    private User $cashier;
    private User $otherAdmin;
    private string $tenantId;
    private string $otherTenantId;
    private Warehouse $wh1;
    private Warehouse $wh2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'audit-' . Str::lower(Str::random(6));
        $this->otherTenantId = 'audit-other-' . Str::lower(Str::random(6));

        Store::create(['name' => 'Audit Store', 'tenant_id' => $this->tenantId, 'status' => 1]);
        Store::create(['name' => 'Other Store', 'tenant_id' => $this->otherTenantId, 'status' => 1]);

        $adminRole = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost', 'manage_pos_screen'] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $adminRole->syncPermissions(['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost', 'manage_pos_screen']);

        $cashierRole = \Spatie\Permission\Models\Role::findOrCreate('cashier', 'web');
        $cashierRole->syncPermissions(['view_products', 'manage_pos_screen']);

        $this->admin = User::create([
            'first_name' => 'Audit',
            'last_name' => 'Admin',
            'email' => 'admin@audit.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($adminRole);

        $this->cashier = User::create([
            'first_name' => 'Audit',
            'last_name' => 'Cashier',
            'email' => 'cashier@audit.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashier->assignRole($cashierRole);

        $this->otherAdmin = User::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other@audit.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->otherTenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->otherAdmin->assignRole($adminRole);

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

        foreach ([$this->admin, $this->cashier, $this->otherAdmin] as $u) {
            Subscription::create([
                'user_id' => $u->id,
                'plan_id' => $planId,
                'status' => Subscription::ACTIVE,
                'start_date' => now()->subDay(),
                'end_date' => now()->addYear(),
            ]);
        }

        $this->wh1 = Warehouse::create(['name' => 'Home Warehouse', 'tenant_id' => $this->tenantId]);
        $this->wh2 = Warehouse::create(['name' => 'Branch Warehouse', 'tenant_id' => $this->tenantId]);
    }

    public function test_identity_multi_warehouse_stock_all_history_tables_and_pos_regression(): void
    {
        // Create an untouched single product for POS regression comparison
        $untouchedMain = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'মসুরের ডাল',
            'code' => 'HAF-0060',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $untouchedProduct = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $untouchedMain->id,
            'name' => 'মসুরের ডাল',
            'code' => 'HAF-0060',
            'product_code' => 'BC-0060',
            'product_cost' => 95,
            'product_price' => 120,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->wh1->id, 'product_id' => $untouchedProduct->id, 'quantity' => 40]);

        // Create target Single Product with metadata, multi-warehouse stock, and ALL historical transaction tables
        $main = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_unit' => 2,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $orig = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_code' => 'BC-0069',
            'product_category_id' => 7,
            'brand_id' => 3,
            'product_unit' => 2,
            'sale_unit' => 2,
            'purchase_unit' => 2,
            'product_cost' => 50,
            'product_price' => 70,
            'showroom_price' => 68,
            'wholesale_price' => 62,
            'is_active' => true,
        ]);

        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->wh1->id, 'product_id' => $orig->id, 'quantity' => 25]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->wh2->id, 'product_id' => $orig->id, 'quantity' => 10]);

        SaleItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 2, 'product_price' => 70, 'sub_total' => 140]);
        PurchaseItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 37, 'product_price' => 50, 'sub_total' => 1850]);
        SaleReturnItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 1, 'product_price' => 70, 'sub_total' => 70]);
        PurchaseReturnItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 1, 'product_price' => 50, 'sub_total' => 50]);
        AdjustmentItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 1, 'product_price' => 50, 'sub_total' => 50]);
        TransferItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 10, 'product_price' => 50, 'sub_total' => 500]);
        QuotationItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 5, 'product_price' => 70, 'sub_total' => 350]);
        HoldItem::create(['tenant_id' => $this->tenantId, 'sale_id' => 1, 'product_id' => $orig->id, 'quantity' => 1, 'product_price' => 70, 'sub_total' => 70]);
        StockMovement::create(['tenant_id' => $this->tenantId, 'product_id' => $orig->id, 'quantity' => 37, 'product_price' => 50, 'sub_total' => 1850]);

        $res = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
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
                ],
            ]);
        $res->assertOk();

        // 1. Original identity & metadata intact
        $origFresh = Product::withoutGlobalScopes()->with('variationProduct.variationType')->findOrFail($orig->id);
        $this->assertEquals($main->id, $origFresh->main_product_id);
        $this->assertEquals('HAF-0069', $origFresh->code);
        $this->assertEquals('BC-0069', $origFresh->product_code);
        $this->assertEquals(7, $origFresh->product_category_id);
        $this->assertEquals(3, $origFresh->brand_id);
        $this->assertEquals(2, $origFresh->product_unit);
        $this->assertEquals(2, $origFresh->sale_unit);
        $this->assertEquals(2, $origFresh->purchase_unit);
        $this->assertEquals(50.0, (float) $origFresh->product_cost);
        $this->assertEquals(70.0, (float) $origFresh->product_price);
        $this->assertEquals(68.0, (float) $origFresh->showroom_price);
        $this->assertEquals(62.0, (float) $origFresh->wholesale_price);
        $this->assertEquals('১০০ গ্রাম', $origFresh->variationProduct->variationType->name);

        // 2. Multi-warehouse stock untouched, no silent stock movements, new variation at 0 stock
        $this->assertEquals(25.0, (float) ManageStock::where('product_id', $orig->id)->where('warehouse_id', $this->wh1->id)->value('quantity'));
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $orig->id)->where('warehouse_id', $this->wh2->id)->value('quantity'));
        $this->assertEquals(1, StockMovement::where('product_id', $orig->id)->count());

        $newVar = Product::withoutGlobalScopes()->where('code', 'HAF-0090')->firstOrFail();
        $this->assertEquals(0, ManageStock::where('product_id', $newVar->id)->count());

        // 3. All 9 historical transaction tables still resolve to original product ID
        foreach ([
            SaleItem::class, PurchaseItem::class, SaleReturnItem::class,
            PurchaseReturnItem::class, AdjustmentItem::class, TransferItem::class,
            QuotationItem::class, HoldItem::class, StockMovement::class,
        ] as $model) {
            $this->assertEquals(1, $model::where('product_id', $orig->id)->count(), "{$model} lost product reference");
        }

        // 4. POS regression: untouched single product + converted variations both work
        $posSingle = $this->actingAs($this->admin, 'sanctum')->getJson('/api/products?filter[search]=' . urlencode('BC-0060'));
        $posSingle->assertOk();
        $this->assertEquals($untouchedProduct->id, $posSingle->json('data.0.id'));

        $posVar = $this->actingAs($this->admin, 'sanctum')->getJson('/api/products?filter[search]=' . urlencode('২৫০ গ্রাম'));
        $posVar->assertOk();
        $this->assertEquals($newVar->id, $posVar->json('data.0.id'));

        // 5. Archive & Delete safety: original product with stock/history cannot be deleted (422), new 0-stock unused variation can
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/products/{$orig->id}")->assertStatus(422);
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/products/{$orig->id}/archive", ['is_active' => false])->assertOk();
        $this->assertFalse((bool) Product::withoutGlobalScopes()->find($orig->id)->is_active);
        // Archived variation is excluded from POS
        $posArchived = $this->actingAs($this->admin, 'sanctum')->getJson('/api/products?filter[search]=' . urlencode('BC-0069'));
        $posArchived->assertOk();
        $this->assertCount(0, $posArchived->json('data'));

        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/products/{$newVar->id}")->assertOk();
    }

    public function test_rollback_on_mid_conversion_failure_quota_permission_and_cross_tenant_variation_id(): void
    {
        $main = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'সরিষার তেল',
            'code' => 'HAF-0100',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $orig = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'সরিষার তেল',
            'code' => 'HAF-0100',
            'product_code' => 'BC-0100',
            'product_cost' => 150,
            'product_price' => 200,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->wh1->id, 'product_id' => $orig->id, 'quantity' => 15]);

        $otherVar = Variation::create(['name' => 'OtherTenantVar', 'tenant_id' => $this->otherTenantId]);

        // 1. Permission failure (cashier without edit_products)
        $this->actingAs($this->cashier, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '৫০০ মিলি',
                'new_variations' => [['variation_name' => '১ লিটার', 'code' => 'HAF-0101', 'product_price' => 380]],
            ])
            ->assertStatus(403);

        // 2. Cross-tenant / invalid variation_id rejected (422) with zero state change
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '৫০০ মিলি',
                'variation_id' => $otherVar->id,
                'new_variations' => [['variation_name' => '১ লিটার', 'code' => 'HAF-0101', 'product_price' => 380]],
            ])
            ->assertStatus(422);
        $this->assertEquals(MainProduct::SINGLE_PRODUCT, $main->fresh()->product_type);
        $this->assertEquals(1, Product::withoutGlobalScopes()->where('main_product_id', $main->id)->count());

        // 3. Forced mid-conversion image upload failure rolls back entire transaction
        $this->mock(ImageProcessingService::class, function ($mock) {
            $mock->shouldReceive('attachToMediaCollection')->andThrow(new \RuntimeException('Disk full simulated'));
        });

        $fakeImg = UploadedFile::fake()->image('var.jpg');
        $this->actingAs($this->admin, 'sanctum')
            ->post("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '৫০০ মিলি',
                'new_variations' => [
                    ['variation_name' => '১ লিটার', 'code' => 'HAF-0101', 'product_price' => 380, 'image' => $fakeImg],
                ],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertEquals(MainProduct::SINGLE_PRODUCT, $main->fresh()->product_type);
        $this->assertEquals(1, Product::withoutGlobalScopes()->where('main_product_id', $main->id)->count());
        $this->assertEquals(0, VariationProduct::where('main_product_id', $main->id)->count());
        $this->assertEquals(15.0, (float) ManageStock::where('product_id', $orig->id)->value('quantity'));

        // 4. Mid-batch subscription quota failure on 2nd variation rolls back entire conversion
        $callCount = 0;
        $this->mock(SubscriptionQuotaService::class, function ($mock) use (&$callCount) {
            $mock->shouldReceive('assertCanCreate')->andReturnUsing(function () use (&$callCount) {
                $callCount++;
                if ($callCount >= 2) {
                    throw new HttpResponseException(response()->json(['code' => 'QUOTA_EXCEEDED', 'message' => 'Limit reached'], 403));
                }
            });
        });

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '৫০০ মিলি',
                'new_variations' => [
                    ['variation_name' => '১ লিটার', 'code' => 'HAF-0101', 'product_price' => 380],
                    ['variation_name' => '২ লিটার', 'code' => 'HAF-0102', 'product_price' => 740],
                ],
            ])
            ->assertStatus(403);

        $this->assertEquals(MainProduct::SINGLE_PRODUCT, $main->fresh()->product_type);
        $this->assertEquals(1, Product::withoutGlobalScopes()->where('main_product_id', $main->id)->count());
        $this->assertEquals(0, VariationProduct::where('main_product_id', $main->id)->count());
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
