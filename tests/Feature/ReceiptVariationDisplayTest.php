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

class ReceiptVariationDisplayTest extends TestCase
{
    private User $admin;
    private string $tenantId;
    private Warehouse $warehouse;
    private Customer $customer;
    private PaymentMethod $paymentMethod;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'rcpt-' . Str::lower(Str::random(6));
        Store::create(['name' => 'Lounge By Hishna', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = Role::findOrCreate(Role::ADMIN, 'web');
        $perms = ['manage_products', 'manage_pos_screen', 'manage_sale', 'view_sale', 'create_sales'];
        foreach ($perms as $p) {
            \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        }
        $role->syncPermissions($perms);

        $this->admin = User::create([
            'first_name' => 'Hishna', 'last_name' => 'Admin', 'email' => 'rcpt@hishna.test',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $plan = Plan::create(['name' => 'Pro', 'price' => 0, 'no_of_stores' => 5, 'status' => 1]);
        PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1]);
        Subscription::create(['user_id' => $this->admin->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);

        $this->warehouse = new Warehouse(['name' => 'warehouse', 'pos_enabled' => 1]);
        $this->warehouse->tenant_id = $this->tenantId;
        $this->warehouse->save();
        $this->customer = Customer::create(['name' => 'Walk-In Customer', 'tenant_id' => $this->tenantId]);
        $this->paymentMethod = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        ProductCategory::create(['name' => 'Biryani', 'tenant_id' => $this->tenantId]);
        Brand::create(['name' => 'Lounge By Hishna', 'tenant_id' => $this->tenantId]);
        $base = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $this->unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);

        DB::table('currencies')->insert(['name' => 'BDT', 'code' => 'BDT', 'symbol' => '৳', 'created_at' => now(), 'updated_at' => now()]);
        Setting::create(['key' => 'currency', 'value' => '1', 'tenant_id' => $this->tenantId]);
        Setting::create(['key' => 'store_name', 'value' => 'Lounge By Hishna', 'tenant_id' => $this->tenantId]);
        Taxes::create(['name' => 'VAT 0%', 'number' => '0', 'status' => 1, 'tenant_id' => $this->tenantId]);
    }

    public function test_sales_api_and_pdf_include_exact_variation_names_for_1_1_1_2_1_pcs_and_single_products(): void
    {
        $var = Variation::create(['name' => 'Variant', 'tenant_id' => $this->tenantId]);
        $vt11 = VariationType::create(['variation_id' => $var->id, 'name' => '1:1', 'tenant_id' => $this->tenantId]);
        $vt12 = VariationType::create(['variation_id' => $var->id, 'name' => '1:2', 'tenant_id' => $this->tenantId]);
        $vt1pcs = VariationType::create(['variation_id' => $var->id, 'name' => '1 pcs', 'tenant_id' => $this->tenantId]);

        $mpVar = MainProduct::create(['name' => 'Chicken Biryani', 'code' => 'LBH-020', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::VARIATION_PRODUCT, 'tenant_id' => $this->tenantId]);
        $p11 = Product::create(['main_product_id' => $mpVar->id, 'name' => 'Chicken Biryani', 'code' => 'LBH-020-A', 'product_price' => 160, 'pack_size' => 500, 'pack_size_unit' => 'ml', 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);
        $p12 = Product::create(['main_product_id' => $mpVar->id, 'name' => 'Chicken Biryani', 'code' => 'LBH-020-B', 'product_price' => 280, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);
        VariationProduct::create(['product_id' => $p11->id, 'variation_id' => $var->id, 'variation_type_id' => $vt11->id, 'main_product_id' => $mpVar->id, 'tenant_id' => $this->tenantId]);
        VariationProduct::create(['product_id' => $p12->id, 'variation_id' => $var->id, 'variation_type_id' => $vt12->id, 'main_product_id' => $mpVar->id, 'tenant_id' => $this->tenantId]);

        $mpBev = MainProduct::create(['name' => 'Mojo', 'code' => 'LBH-077', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::VARIATION_PRODUCT, 'tenant_id' => $this->tenantId]);
        $pBev = Product::create(['main_product_id' => $mpBev->id, 'name' => 'Mojo', 'code' => 'LBH-077', 'product_price' => 20, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);
        VariationProduct::create(['product_id' => $pBev->id, 'variation_id' => $var->id, 'variation_type_id' => $vt1pcs->id, 'main_product_id' => $mpBev->id, 'tenant_id' => $this->tenantId]);

        $mpSingle = MainProduct::create(['name' => 'Plain Bread', 'code' => 'SP-001', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $pSingle = Product::create(['main_product_id' => $mpSingle->id, 'name' => 'Plain Bread', 'code' => 'SP-001', 'product_price' => 30, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);

        $sale = Sale::create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'date' => now()->toDateString(),
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id,
            'grand_total' => 490, 'paid_amount' => 490, 'payment_type' => $this->paymentMethod->id,
            'payment_status' => Sale::PAID, 'status' => Sale::COMPLETED, 'reference_code' => 'SA_RCPT_1',
        ]);
        foreach ([[$p11, 160], [$p12, 280], [$pBev, 20], [$pSingle, 30]] as [$prod, $price]) {
            $sale->saleItems()->create([
                'tenant_id' => $this->tenantId, 'product_id' => $prod->id,
                'product_price' => $price, 'net_unit_price' => $price, 'tax_type' => 1, 'discount_type' => 1,
                'sale_unit' => $this->unit->id, 'quantity' => 1, 'sub_total' => $price,
            ]);
        }

        // 1. /api/sales (used by SalePaymentSlipModal & PrintDataSales) includes variation_type.name
        $indexRes = $this->actingAs($this->admin, 'sanctum')->getJson('/api/sales');
        $indexRes->assertOk();
        $items = $indexRes->json('data.0.attributes.sale_items');
        $this->assertEquals('1:1', $items[0]['product']['variation_product']['variation_type']['name']);
        $this->assertEquals('1:2', $items[1]['product']['variation_product']['variation_type']['name']);
        $this->assertEquals('1 pcs', $items[2]['product']['variation_product']['variation_type']['name']);
        $this->assertNull($items[3]['product']['variation_product']);

        // 2. /api/sale-info/{id} (used by SaleDetails) includes variation_type.name
        $infoRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/sale-info/{$sale->id}");
        $infoRes->assertOk();
        $this->assertEquals('1:1', $infoRes->json('data.sale_items.0.product.variation_product.variation_type.name'));

        // 3. PDF blade view renders Variation: 1:1, 1:2, 1 pcs in EN & BN without replacing with Pack Size
        $sale->load('customer', 'saleItems.product.variationProduct.variationType', 'payments');
        app()->setLocale('en');
        $htmlEn = view('pdf.sale-pdf', ['sale' => $sale, 'companyLogo' => null, 'taxes' => collect()])->render();
        $this->assertStringContainsString('Variation: 1:1', $htmlEn);
        $this->assertStringContainsString('Variation: 1:2', $htmlEn);
        $this->assertStringContainsString('Variation: 1 pcs', $htmlEn);

        app()->setLocale('bn');
        $htmlBn = view('pdf.sale-pdf', ['sale' => $sale, 'companyLogo' => null, 'taxes' => collect()])->render();
        $this->assertStringContainsString('ভ্যারিয়েশন: 1:1', $htmlBn);
        $this->assertStringContainsString('ভ্যারিয়েশন: 1:2', $htmlBn);
        $this->assertStringContainsString('ভ্যারিয়েশন: 1 pcs', $htmlBn);
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'media', 'currencies', 'taxes', 'sales_payments', 'pos_register', 'sale_items', 'sales', 'payment_methods',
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
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('uuid')->nullable(); $t->string('collection_name'); $t->string('name'); $t->string('file_name'); $t->string('mime_type')->nullable(); $t->string('disk'); $t->string('conversions_disk')->nullable(); $t->unsignedBigInteger('size'); $t->text('manipulations'); $t->text('custom_properties'); $t->text('generated_conversions'); $t->text('responsive_images'); $t->unsignedInteger('order_column')->nullable(); $t->timestamps(); });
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
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->integer('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->date('date')->nullable(); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->decimal('tax_rate', 12, 2)->default(0); $t->decimal('tax_amount', 12, 2)->default(0); $t->decimal('discount', 12, 2)->default(0); $t->integer('discount_type')->default(1); $t->decimal('discount_value', 12, 2)->default(0); $t->decimal('shipping', 12, 2)->default(0); $t->decimal('grand_total', 12, 2)->default(0); $t->decimal('received_amount', 12, 2)->default(0); $t->decimal('paid_amount', 12, 2)->default(0); $t->integer('payment_type')->nullable(); $t->integer('payment_status')->default(1); $t->integer('status')->default(1); $t->boolean('is_return')->default(false); $t->string('reference_code')->nullable(); $t->integer('barcode_symbol')->default(1); $t->text('note')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->decimal('product_price', 12, 2)->default(0); $t->decimal('net_unit_price', 12, 2)->default(0); $t->integer('tax_type')->default(1); $t->decimal('tax_value', 12, 2)->default(0); $t->decimal('tax_amount', 12, 2)->default(0); $t->integer('discount_type')->default(1); $t->decimal('discount_value', 12, 2)->default(0); $t->decimal('discount_amount', 12, 2)->default(0); $t->unsignedBigInteger('sale_unit')->nullable(); $t->decimal('quantity', 12, 2)->default(0); $t->decimal('sub_total', 12, 2)->default(0); $t->string('price_type')->default('mrp'); $t->decimal('product_cost', 12, 2)->default(0); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('sale_id'); $t->timestamp('payment_date')->nullable(); $t->integer('payment_type')->nullable(); $t->decimal('amount', 12, 2)->default(0); $t->decimal('received_amount', 12, 2)->default(0); $t->string('reference')->nullable(); $t->timestamps(); });
    }
}
