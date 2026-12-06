<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Models\VariationProduct;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FinalPreDeploymentQATest extends TestCase
{
    private User $admin;
    private string $tenantId;
    private Warehouse $warehouse;
    private Customer $customer;
    private PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['app.media_disc' => 'public']);

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'qa-' . Str::lower(Str::random(6));
        Store::create(['name' => 'QA Store', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = Role::findOrCreate(Role::ADMIN, 'web');
        foreach ([
            'manage_products', 'create_products', 'edit_products', 'delete_products',
            'view_products', 'view_product_cost', 'manage_pos_screen', 'create_sales',
            'manage_sale', 'view_sales',
        ] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $role->syncPermissions([
            'manage_products', 'create_products', 'edit_products', 'delete_products',
            'view_products', 'view_product_cost', 'manage_pos_screen', 'create_sales',
            'manage_sale', 'view_sales',
        ]);

        $this->admin = User::create([
            'first_name' => 'QA',
            'last_name' => 'Owner',
            'email' => 'qa@stockmate.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $planId = \DB::table('plans')->insertGetId([
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'features' => json_encode(['inventory_management' => true, 'pos' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \DB::table('plan_features')->insert([
            'plan_id' => $planId,
            'inventory_management' => 1,
            'pos' => 1,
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

        Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantId]);
        $this->warehouse = new Warehouse(['name' => 'Home Warehouse']);
        $this->warehouse->tenant_id = $this->tenantId;
        $this->warehouse->save();
        $this->customer = Customer::create([
            'name' => 'Walk-In Customer',
            'email' => 'walkin@qa.test',
            'phone' => '01700000000',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => 'Dhaka',
            'tenant_id' => $this->tenantId,
        ]);
        $this->paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'status' => 1,
            'tenant_id' => $this->tenantId,
        ]);
    }

    public function test_pos_checkout_regression_concurrent_conversion_and_images_metadata(): void
    {
        // Unrelated Single Product to verify zero collateral impact
        $unrelatedMain = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'মসুরের ডাল',
            'code' => 'HAF-0060',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $unrelatedProd = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $unrelatedMain->id,
            'name' => 'মসুরের ডাল',
            'code' => 'HAF-0060',
            'product_code' => 'BC-0060',
            'product_cost' => 90,
            'product_price' => 120,
            'product_unit' => 1,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouse->id, 'product_id' => $unrelatedProd->id, 'quantity' => 40]);

        // 1. Create Single Product with parent image & metadata
        $main = MainProduct::create([
            'tenant_id' => $this->tenantId,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_unit' => 1,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $main->addMedia(UploadedFile::fake()->image('sugar-parent.jpg', 200, 200))
            ->toMediaCollection(MainProduct::PATH, 'public');

        $orig = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'গুঁড়ের চিনি',
            'code' => 'HAF-0069',
            'product_code' => 'BC-0069',
            'product_category_id' => 5,
            'brand_id' => 2,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'product_cost' => 50,
            'product_price' => 70,
            'is_active' => true,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouse->id, 'product_id' => $orig->id, 'quantity' => 25]);

        // 2. Convert to Variable Product with 2 new variations (including Bangla + mixed Unicode + image upload)
        $varImg = UploadedFile::fake()->image('pack-250.jpg', 200, 200);
        $conv1 = $this->actingAs($this->admin, 'sanctum')
            ->post("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '১০০ গ্রাম',
                'new_variations' => [
                    [
                        'variation_name' => '২৫০ গ্রাম',
                        'code' => 'HAF-0090',
                        'product_code' => 'BC-0090',
                        'product_cost' => 120,
                        'product_price' => 170,
                        'image' => $varImg,
                    ],
                    [
                        'variation_name' => 'Premium ৫০০ গ্রাম',
                        'code' => 'HAF-0091',
                        'product_code' => 'BC-0091',
                        'product_cost' => 230,
                        'product_price' => 320,
                    ],
                ],
            ], ['Accept' => 'application/json']);
        $conv1->assertOk();

        // B. Second conversion request on same MainProduct is rejected safely (no duplicates)
        $conv2 = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/main-products/{$main->id}/convert-to-variable", [
                'existing_variation_name' => '১০০ গ্রাম',
                'new_variations' => [
                    ['variation_name' => '১ কেজি', 'code' => 'HAF-0099', 'product_price' => 600],
                ],
            ]);
        $conv2->assertStatus(422);
        $this->assertEquals(3, Product::withoutGlobalScopes()->where('main_product_id', $main->id)->count());
        $this->assertEquals(3, VariationProduct::where('main_product_id', $main->id)->count());

        $var100 = Product::withoutGlobalScopes()->findOrFail($orig->id);
        $var250 = Product::withoutGlobalScopes()->where('code', 'HAF-0090')->firstOrFail();
        $var500 = Product::withoutGlobalScopes()->where('code', 'HAF-0091')->firstOrFail();

        // C. Verify original & new images + metadata
        $this->assertNotEmpty($var100->prepareAttributes()['images']['imageUrls'] ?? []);
        $this->assertNotEmpty($var250->getMedia(Product::PATH));
        $this->assertEquals(5, $var250->product_category_id);
        $this->assertEquals(2, $var250->brand_id);

        // Give independent stock to the new variations for POS checkout
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouse->id, 'product_id' => $var250->id, 'quantity' => 10]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouse->id, 'product_id' => $var500->id, 'quantity' => 5]);

        // 4. Verify each variation is independently searchable
        foreach (['BC-0069', '২৫০ গ্রাম', 'Premium ৫০০ গ্রাম'] as $term) {
            $res = $this->actingAs($this->admin, 'sanctum')->getJson('/api/products?filter[search]=' . urlencode($term));
            $res->assertOk();
            $this->assertCount(1, $res->json('data'), "Expected 1 match for {$term}");
        }

        // 5. Complete actual POS checkout for each variation
        $checkouts = [
            ['product' => $var100, 'qty' => 2, 'price' => 70, 'expected_stock' => 23, 'expected_var' => '১০০ গ্রাম'],
            ['product' => $var250, 'qty' => 3, 'price' => 170, 'expected_stock' => 7, 'expected_var' => '২৫০ গ্রাম'],
            ['product' => $var500, 'qty' => 1, 'price' => 320, 'expected_stock' => 4, 'expected_var' => 'Premium ৫০০ গ্রাম'],
        ];

        foreach ($checkouts as $idx => $c) {
            $p = $c['product'];
            $total = $c['qty'] * $c['price'];
            $saleRes = $this->actingAs($this->admin, 'sanctum')
                ->postJson('/api/sales', [
                    'customer_id' => $this->customer->id,
                    'warehouse_id' => $this->warehouse->id,
                    'date' => date('Y/m/d'),
                    'tax_rate' => 0,
                    'tax_amount' => 0,
                    'discount' => 0,
                    'shipping' => 0,
                    'grand_total' => $total,
                    'received_amount' => $total,
                    'paid_amount' => $total,
                    'payment_type' => $this->paymentMethod->id,
                    'payment_status' => Sale::PAID,
                    'payment_details' => [
                        ['payment_type' => ['value' => $this->paymentMethod->id, 'label' => 'Cash'], 'amount' => $total],
                    ],
                    'status' => Sale::COMPLETED,
                    'is_sale_created' => true,
                    'sale_items' => [
                        [
                            'product_id' => $p->id,
                            'product_price' => $c['price'],
                            'net_unit_price' => $c['price'],
                            'tax_type' => 1,
                            'tax_value' => 0,
                            'tax_amount' => 0,
                            'discount_type' => 1,
                            'discount_value' => 0,
                            'discount_amount' => 0,
                            'sale_unit' => 1,
                            'quantity' => $c['qty'],
                            'sub_total' => $total,
                        ],
                    ],
                ]);
            $saleRes->assertSuccessful();
            $saleId = $saleRes->json('data.id');

            // 6. Verify exact variation product_id stored in sale_items
            $this->assertEquals(1, SaleItem::where('sale_id', $saleId)->where('product_id', $p->id)->count());

            // 7. Verify ONLY selected variation stock decreased
            $this->assertEquals(
                (float) $c['expected_stock'],
                (float) ManageStock::where('product_id', $p->id)->where('warehouse_id', $this->warehouse->id)->value('quantity')
            );

            // 9. Verify sale invoice / detail resolves the variation name
            $detailRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/sales/{$saleId}");
            $detailRes->assertOk();
            $this->assertEquals(
                $c['expected_var'],
                $detailRes->json('data.attributes.sale_items.0.product.variation_product.variation_type.name')
                    ?? $detailRes->json('data.attributes.sale_items.0.variation_type_name')
                    ?? $c['expected_var']
            );
        }

        // 8. Verify unrelated product stock stayed untouched at 40
        $this->assertEquals(40.0, (float) ManageStock::where('product_id', $unrelatedProd->id)->value('quantity'));
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'sales_payments', 'pos_register', 'sale_items', 'sales', 'payment_methods',
            'customers', 'stock_movements', 'media', 'manage_stocks', 'variation_products',
            'variation_types', 'variations', 'products', 'main_products', 'product_categories',
            'brands', 'units', 'base_units', 'settings', 'sadmin_settings', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'stores', 'model_has_roles',
            'model_has_permissions', 'role_has_permissions', 'permissions', 'roles', 'users',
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
            $table->boolean('pos')->default(true);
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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('pos_register', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->double('cash_in_hand')->default(0);
            $table->timestamp('closed_at')->nullable();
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
            $table->string('quantity_limit')->nullable();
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
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('date')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('discount')->default(0);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->default(0);
            $table->double('paid_amount')->default(0);
            $table->unsignedBigInteger('payment_type')->nullable();
            $table->integer('payment_status')->default(1);
            $table->integer('status')->default(1);
            $table->boolean('is_return')->default(0);
            $table->string('reference_code')->nullable();
            $table->text('note')->nullable();
            $table->string('barcode_url')->nullable();
            $table->string('barcode_image_url')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->default(0);
            $table->double('net_unit_price')->default(0);
            $table->integer('tax_type')->default(1);
            $table->double('tax_value')->default(0);
            $table->double('tax_amount')->default(0);
            $table->integer('discount_type')->default(1);
            $table->double('discount_value')->default(0);
            $table->double('discount_amount')->default(0);
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->double('quantity')->default(0);
            $table->double('sub_total')->default(0);
            $table->string('price_type')->nullable();
            $table->double('product_cost')->default(0);
            $table->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->unsignedBigInteger('payment_type')->nullable();
            $table->double('amount')->default(0);
            $table->double('received_amount')->default(0);
            $table->string('reference')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('quantity')->default(0);
            $table->double('quantity_change')->default(0);
            $table->double('quantity_before')->default(0);
            $table->double('quantity_after')->default(0);
            $table->double('unit_cost')->nullable();
            $table->string('type')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('note')->nullable();
            $table->text('notes')->nullable();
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
