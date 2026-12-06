<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Taxes;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SingleVariationOptionBValidationTest extends TestCase
{
    private User $admin;
    private string $tenantId;
    private Warehouse $warehouse;
    private Customer $customer;
    private PaymentMethod $paymentMethod;
    private ProductCategory $category;
    private Brand $brand;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'optb-' . Str::lower(Str::random(6));
        Store::create(['name' => 'Lounge By Hishna QA', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        $perms = [
            'manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'view_product_cost',
            'manage_pos_screen', 'manage_sale', 'view_sale', 'create_sales', 'manage_reports',
        ];
        foreach ($perms as $p) {
            \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        }
        $role->syncPermissions($perms);

        $this->admin = User::create([
            'first_name' => 'Hishna',
            'last_name' => 'Admin',
            'email' => 'admin@hishna.test',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $plan = Plan::create(['name' => 'Pro', 'price' => 0, 'no_of_stores' => 5, 'status' => 1]);
        PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1]);
        Subscription::create(['user_id' => $this->admin->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);

        $this->warehouse = Warehouse::create(['name' => 'warehouse', 'tenant_id' => $this->tenantId, 'pos_enabled' => 1]);
        $this->customer = Customer::create(['name' => 'Walk-In Customer', 'email' => 'walkin@hishna.test', 'phone' => '01700000000', 'country' => 'BD', 'city' => 'Dhaka', 'address' => 'Dhaka', 'tenant_id' => $this->tenantId]);
        $this->paymentMethod = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        $this->category = ProductCategory::create(['name' => 'BreakFast', 'tenant_id' => $this->tenantId]);
        $this->brand = Brand::create(['name' => 'Lounge By Hishna', 'tenant_id' => $this->tenantId]);
        $base = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $this->unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);

        DB::table('currencies')->insert(['name' => 'BDT', 'code' => 'BDT', 'symbol' => '৳', 'created_at' => now(), 'updated_at' => now()]);
        Setting::create(['key' => 'currency', 'value' => '1', 'tenant_id' => $this->tenantId]);
        Setting::create(['key' => 'store_name', 'value' => 'Lounge By Hishna', 'tenant_id' => $this->tenantId]);
        Taxes::create(['name' => 'VAT 0%', 'number' => '0', 'status' => 1, 'tenant_id' => $this->tenantId]);
        DB::table('pos_register')->insert(['cash_in_hand' => 1000, 'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_single_variation_variable_product_works_across_conversion_pos_checkout_invoice_pdf_and_reporting(): void
    {
        // Seed Single Product #1 (1:1) with existing historical sale & stock 1000
        $mp1 = MainProduct::create(['name' => 'Classic Beef Bhuna', 'code' => 'LBH-002', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $p1 = Product::create([
            'main_product_id' => $mp1->id, 'name' => 'Classic Beef Bhuna', 'code' => 'LBH-002', 'product_code' => '894200002',
            'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'product_cost' => 120, 'product_price' => 180,
            'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id,
            'tax_type' => 1, 'order_tax' => 0, 'barcode_symbol' => 1, 'is_active' => true, 'tenant_id' => $this->tenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $p1->id, 'quantity' => 1000, 'tenant_id' => $this->tenantId]);

        $histSale = Sale::create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'date' => now()->toDateString(),
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id,
            'grand_total' => 180, 'paid_amount' => 180, 'payment_type' => $this->paymentMethod->id,
            'payment_status' => Sale::PAID, 'status' => Sale::COMPLETED, 'reference_code' => 'SA_111432',
        ]);
        $histItem = $histSale->saleItems()->create([
            'tenant_id' => $this->tenantId, 'product_id' => $p1->id,
            'product_price' => 180, 'net_unit_price' => 180, 'tax_type' => 1, 'discount_type' => 1,
            'sale_unit' => $this->unit->id, 'quantity' => 1, 'sub_total' => 180,
        ]);

        // Seed Single Product #2 (1:2) and Unrelated Product #3
        $mp2 = MainProduct::create(['name' => 'Thai Fried Rice', 'code' => 'LBH-028', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $p2 = Product::create([
            'main_product_id' => $mp2->id, 'name' => 'Thai Fried Rice', 'code' => 'LBH-028', 'product_code' => '894200028',
            'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'product_cost' => 130, 'product_price' => 200,
            'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id,
            'tax_type' => 1, 'order_tax' => 0, 'barcode_symbol' => 1, 'is_active' => true, 'tenant_id' => $this->tenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $p2->id, 'quantity' => 1000, 'tenant_id' => $this->tenantId]);

        $mpUnrelated = MainProduct::create(['name' => 'MUM Water 500 ml', 'code' => 'LBH-082', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $pUnrelated = Product::create([
            'main_product_id' => $mpUnrelated->id, 'name' => 'MUM Water 500 ml', 'code' => 'LBH-082', 'product_code' => '894200082',
            'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'product_cost' => 12, 'product_price' => 20,
            'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id,
            'tax_type' => 1, 'order_tax' => 0, 'barcode_symbol' => 1, 'is_active' => true, 'tenant_id' => $this->tenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $pUnrelated->id, 'quantity' => 1000, 'tenant_id' => $this->tenantId]);

        $variantAttr = Variation::create(['name' => 'Variant', 'tenant_id' => $this->tenantId]);

        // 1. Convert both Single Products to 1-Variation Variable Products (new_variations = [])
        $conv1 = $this->actingAs($this->admin, 'sanctum')->postJson("/api/main-products/{$mp1->id}/convert-to-variable", [
            'existing_variation_name' => '1:1',
            'variation_id' => $variantAttr->id,
            'new_variations' => [],
        ]);
        $conv1->assertOk();

        $conv2 = $this->actingAs($this->admin, 'sanctum')->postJson("/api/main-products/{$mp2->id}/convert-to-variable", [
            'existing_variation_name' => '1:2',
            'variation_id' => $variantAttr->id,
            'new_variations' => [],
        ]);
        $conv2->assertOk();

        // Verify original IDs, SKUs, barcodes, prices, stock, and history preserved
        $this->assertEquals(MainProduct::VARIATION_PRODUCT, (int) $mp1->fresh()->product_type);
        $this->assertEquals(1, Product::where('main_product_id', $mp1->id)->count());
        $this->assertEquals(1, VariationProduct::where('main_product_id', $mp1->id)->count());
        $this->assertEquals('LBH-002', $p1->fresh()->code);
        $this->assertEquals('894200002', $p1->fresh()->product_code);
        $this->assertEquals(180.0, (float) $p1->fresh()->product_price);
        $this->assertEquals(1000.0, (float) ManageStock::where('product_id', $p1->id)->value('quantity'));
        $this->assertEquals($p1->id, $histItem->fresh()->product_id);

        // 2. Verify POS product search returns both 1-variation products with their exact portion labels
        $posRes1 = $this->actingAs($this->admin, 'sanctum')->getJson("/api/products?warehouse_id={$this->warehouse->id}&filter[search]=Classic+Beef+Bhuna");
        $posRes1->assertOk();
        $this->assertEquals($p1->id, (int) $posRes1->json('data.0.id'));
        $this->assertEquals('1:1', $posRes1->json('data.0.attributes.variation_product.variation_type_name'));

        $posRes2 = $this->actingAs($this->admin, 'sanctum')->getJson("/api/products?warehouse_id={$this->warehouse->id}&filter[search]=LBH-028");
        $posRes2->assertOk();
        $this->assertEquals($p2->id, (int) $posRes2->json('data.0.id'));
        $this->assertEquals('1:2', $posRes2->json('data.0.attributes.variation_product.variation_type_name'));

        // 3. Complete POS checkout for both 1-variation products
        $saleRes = $this->actingAs($this->admin, 'sanctum')->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'tax_rate' => 0, 'tax_amount' => 0, 'discount' => 0, 'discount_type' => 1, 'discount_value' => 0, 'shipping' => 0,
            'grand_total' => 560, 'received_amount' => 560, 'paid_amount' => 560,
            'payment_type' => $this->paymentMethod->id, 'payment_status' => Sale::PAID,
            'payment_details' => [['payment_type' => ['value' => $this->paymentMethod->id, 'label' => 'Cash'], 'amount' => 560]],
            'status' => Sale::COMPLETED, 'is_sale_created' => true,
            'sale_items' => [
                ['product_id' => $p1->id, 'product_price' => 180, 'net_unit_price' => 180, 'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0, 'discount_type' => 1, 'discount_value' => 0, 'discount_amount' => 0, 'sale_unit' => $this->unit->id, 'quantity' => 2, 'sub_total' => 360],
                ['product_id' => $p2->id, 'product_price' => 200, 'net_unit_price' => 200, 'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0, 'discount_type' => 1, 'discount_value' => 0, 'discount_amount' => 0, 'sale_unit' => $this->unit->id, 'quantity' => 1, 'sub_total' => 200],
            ],
        ]);
        $saleRes->assertSuccessful();
        $saleId = $saleRes->json('data.id');

        // 4. Verify stock deduction and unrelated stock unchanged
        $this->assertEquals(998.0, (float) ManageStock::where('product_id', $p1->id)->value('quantity'));
        $this->assertEquals(999.0, (float) ManageStock::where('product_id', $p2->id)->value('quantity'));
        $this->assertEquals(1000.0, (float) ManageStock::where('product_id', $pUnrelated->id)->value('quantity'));

        // 5. Verify Invoice Detail (/api/sale-info/{id}), Sales reporting (/api/sales), and PDF download (/api/sale-pdf-download/{id})
        $infoRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/sale-info/{$saleId}");
        $infoRes->assertOk();
        $this->assertEquals('1:1', $infoRes->json('data.sale_items.0.product.variation_product.variation_type.name'));
        $this->assertEquals('1:2', $infoRes->json('data.sale_items.1.product.variation_product.variation_type.name'));

        $salesListRes = $this->actingAs($this->admin, 'sanctum')->getJson('/api/sales');
        $salesListRes->assertOk();
        $this->assertGreaterThanOrEqual(2, count($salesListRes->json('data')));

        $pdfRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/sale-pdf-download/{$saleId}");
        $pdfRes->assertOk();
        $this->assertStringContainsString('/api/private-files/', (string) $pdfRes->json('data.sale_pdf_url'));
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'currencies', 'taxes', 'sales_payments', 'pos_register', 'sale_items', 'sales', 'payment_methods',
            'customers', 'stock_movements', 'media', 'manage_stocks', 'variation_products',
            'variation_types', 'variations', 'products', 'main_products', 'product_categories',
            'brands', 'units', 'base_units', 'settings', 'sadmin_settings', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'stores', 'model_has_roles',
            'model_has_permissions', 'role_has_permissions', 'permissions', 'roles', 'users',
        ] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->string('language')->default('en'); $t->integer('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->unique(); $t->unsignedBigInteger('user_id')->nullable(); $t->integer('status')->default(1); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->decimal('price', 12, 2)->default(0); $t->integer('no_of_stores')->default(5); $t->integer('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->boolean('inventory_management')->default(true); $t->boolean('pos_management')->default(true); $t->boolean('reports')->default(true); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->integer('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->boolean('pos_enabled')->default(true); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('currencies', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('symbol'); $t->timestamps(); });
        Schema::create('taxes', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('number')->nullable(); $t->integer('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->boolean('is_default')->default(false); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->nullable(); $t->unsignedBigInteger('base_unit')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code')->nullable(); $t->unsignedBigInteger('product_unit')->nullable(); $t->integer('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->string('product_code')->nullable(); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->decimal('product_cost', 12, 2)->default(0); $t->decimal('product_price', 12, 2)->default(0); $t->decimal('showroom_price', 12, 2)->nullable(); $t->decimal('wholesale_price', 12, 2)->nullable(); $t->decimal('pack_size', 12, 3)->nullable(); $t->string('pack_size_unit', 32)->nullable(); $t->unsignedBigInteger('product_unit')->nullable(); $t->unsignedBigInteger('sale_unit')->nullable(); $t->unsignedBigInteger('purchase_unit')->nullable(); $t->decimal('stock_alert', 12, 2)->nullable(); $t->decimal('quantity_limit', 12, 2)->nullable(); $t->decimal('order_tax', 12, 2)->default(0); $t->integer('tax_type')->default(1); $t->integer('barcode_symbol')->default(1); $t->text('notes')->nullable(); $t->integer('status')->default(1); $t->boolean('is_active')->default(true); $t->timestamp('archived_at')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variations', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variation_types', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('variation_id'); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variation_products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('variation_id'); $t->unsignedBigInteger('variation_type_id'); $t->unsignedBigInteger('main_product_id'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->decimal('quantity', 12, 2)->default(0); $t->integer('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('uuid')->nullable(); $t->string('collection_name'); $t->string('name'); $t->string('file_name'); $t->string('mime_type')->nullable(); $t->string('disk'); $t->string('conversions_disk')->nullable(); $t->unsignedBigInteger('size'); $t->text('manipulations'); $t->text('custom_properties'); $t->text('generated_conversions'); $t->text('responsive_images'); $t->unsignedInteger('order_column')->nullable(); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type')->nullable(); $t->decimal('quantity', 12, 2)->default(0); $t->decimal('quantity_change', 12, 2)->default(0); $t->decimal('quantity_before', 12, 2)->default(0); $t->decimal('quantity_after', 12, 2)->default(0); $t->decimal('unit_cost', 12, 2)->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->text('note')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('country')->nullable(); $t->string('city')->nullable(); $t->string('address')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->integer('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->date('date')->nullable(); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->decimal('tax_rate', 12, 2)->default(0); $t->decimal('tax_amount', 12, 2)->default(0); $t->decimal('discount', 12, 2)->default(0); $t->integer('discount_type')->default(1); $t->decimal('discount_value', 12, 2)->default(0); $t->decimal('shipping', 12, 2)->default(0); $t->decimal('grand_total', 12, 2)->default(0); $t->decimal('received_amount', 12, 2)->default(0); $t->decimal('paid_amount', 12, 2)->default(0); $t->integer('payment_type')->nullable(); $t->integer('payment_status')->default(1); $t->integer('status')->default(1); $t->boolean('is_return')->default(false); $t->string('reference_code')->nullable(); $t->integer('barcode_symbol')->default(1); $t->text('note')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->decimal('product_price', 12, 2)->default(0); $t->decimal('net_unit_price', 12, 2)->default(0); $t->integer('tax_type')->default(1); $t->decimal('tax_value', 12, 2)->default(0); $t->decimal('tax_amount', 12, 2)->default(0); $t->integer('discount_type')->default(1); $t->decimal('discount_value', 12, 2)->default(0); $t->decimal('discount_amount', 12, 2)->default(0); $t->unsignedBigInteger('sale_unit')->nullable(); $t->decimal('quantity', 12, 2)->default(0); $t->decimal('sub_total', 12, 2)->default(0); $t->string('price_type')->default('mrp'); $t->decimal('product_cost', 12, 2)->default(0); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('sale_id'); $t->timestamp('payment_date')->nullable(); $t->integer('payment_type')->nullable(); $t->decimal('amount', 12, 2)->default(0); $t->decimal('received_amount', 12, 2)->default(0); $t->string('reference')->nullable(); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->decimal('cash_in_hand', 12, 2)->default(0); $t->timestamp('closed_at')->nullable(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
    }
}
