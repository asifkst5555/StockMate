<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\Customer;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class CheckoutTransactionBarcodeIoTest extends TestCase
{
    private string $tenantId;
    private User $admin;
    private Customer $customer;
    private Warehouse $warehouse;
    private Product $product;
    private int $paymentMethodId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        Storage::fake(config('app.media_disc', 'public'));

        $this->createMinimalSchema();
        $this->seedFixtures();
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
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

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->integer('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code');
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->double('product_cost')->default(10);
            $table->double('product_price')->default(25);
            $table->integer('product_unit')->nullable();
            $table->integer('sale_unit')->nullable();
            $table->integer('purchase_unit')->nullable();
            $table->integer('quantity_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variation_id');
            $table->unsignedBigInteger('variation_type_id');
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->bigIncrements('id');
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
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->nullableTimestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('alert')->default(0);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type');
            $table->double('quantity_change');
            $table->double('quantity_before')->default(0);
            $table->double('quantity_after')->default(0);
            $table->double('unit_cost')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('discount')->default(0);
            $table->double('discount_value')->default(0);
            $table->integer('discount_type')->default(1);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->default(0);
            $table->double('paid_amount')->default(0);
            $table->integer('payment_type')->nullable();
            $table->text('note')->nullable();
            $table->integer('status')->default(1);
            $table->integer('payment_status')->default(1);
            $table->string('reference_code')->nullable();
            $table->boolean('is_return')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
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
            $table->integer('sale_unit')->nullable();
            $table->double('quantity')->default(1);
            $table->double('sub_total')->default(0);
            $table->string('price_type')->nullable();
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('reference')->nullable();
            $table->date('payment_date')->nullable();
            $table->double('amount')->default(0);
            $table->double('received_amount')->default(0);
            $table->unsignedBigInteger('payment_type')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->integer('type')->nullable();
            $table->boolean('status')->default(0);
            $table->text('content')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->integer('type')->nullable();
            $table->boolean('status')->default(0);
            $table->text('content')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $suffix = Str::lower(Str::random(6));
        $this->tenantId = 'tenant_io_' . $suffix;
        MultiTenant::create(['id' => $this->tenantId, 'store_id' => 'io_' . $suffix]);

        $perm = SpatiePermission::findOrCreate('manage_sale', 'web');
        $role = SpatieRole::findOrCreate(Role::ADMIN, 'web');
        $role->givePermissionTo($perm);

        $this->admin = User::create([
            'tenant_id' => $this->tenantId,
            'first_name' => 'Checkout',
            'last_name' => 'Admin',
            'email' => "io-admin-{$suffix}@test.local",
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'status' => 1,
        ]);
        $this->admin->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'name' => 'Walk-in Customer',
        ]);

        $this->warehouse = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'name' => 'POS Warehouse',
            'pos_enabled' => true,
        ]);

        $cat = ProductCategory::withoutGlobalScopes()->create(['tenant_id' => $this->tenantId, 'name' => 'General']);
        $unitId = DB::table('units')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'Piece', 'short_name' => 'pc']);

        $this->product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'name' => 'Coffee Beans',
            'code' => 'CB-' . $suffix,
            'product_category_id' => $cat->id,
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $unitId,
            'sale_unit' => $unitId,
            'purchase_unit' => $unitId,
        ]);

        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
        ]);

        $this->paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => 'Cash',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('settings')->insert([
            ['tenant_id' => $this->tenantId, 'key' => 'sale_code', 'value' => 'SA', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($this->admin);
        Sanctum::actingAs($this->admin, ['*']);
    }

    private function buildSalePayload(int $qty = 2): array
    {
        return [
            'is_pos' => true,
            'date' => now()->toDateString(),
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 25 * $qty,
            'received_amount' => 25 * $qty,
            'paid_amount' => 25 * $qty,
            'payment_type' => $this->paymentMethodId,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'payment_details' => [['payment_type' => ['value' => $this->paymentMethodId], 'amount' => 25 * $qty]],
            'sale_items' => [[
                'product_id' => $this->product->id,
                'product_price' => 25,
                'net_unit_price' => 25,
                'tax_type' => 1,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => 1,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->product->sale_unit,
                'quantity' => $qty,
                'sub_total' => 25 * $qty,
            ]],
        ];
    }

    public function test_store_and_update_sale_generate_barcode_outside_transaction_and_preserve_inventory(): void
    {
        $repo = $this->getMockBuilder(SaleRepository::class)
            ->setConstructorArgs([app()])
            ->onlyMethods(['generateBarcode'])
            ->getMock();

        $txLevels = [];
        $repo->expects($this->exactly(2))
            ->method('generateBarcode')
            ->willReturnCallback(function ($code) use (&$txLevels) {
                $txLevels[] = DB::transactionLevel();
                Storage::disk(config('app.media_disc', 'public'))->put('sales/barcode-' . $code . '.png', 'png-bytes');
                return true;
            });

        $sale = $repo->storeSale($this->buildSalePayload(2));

        $this->assertSame([0], $txLevels);
        $this->assertNotEmpty($sale->barcode_image_url);
        Storage::disk(config('app.media_disc', 'public'))->assertExists('sales/barcode-' . $sale->reference_code . '.png');
        $this->assertSame(8.0, (float) ManageStock::where('warehouse_id', $this->warehouse->id)->value('quantity'));
        $this->assertSame(1, StockMovement::where('reference_id', $sale->id)->count());

        $updatePayload = $this->buildSalePayload(3);
        $updatePayload['sale_items'][0]['sale_item_id'] = $sale->saleItems()->first()->id;
        $updated = $repo->updateSale($updatePayload, $sale->id);

        $this->assertSame([0, 0], $txLevels);
        $this->assertNotEmpty($updated->barcode_image_url);
        $this->assertSame(7.0, (float) ManageStock::where('warehouse_id', $this->warehouse->id)->value('quantity'));
    }

    public function test_transaction_rollback_does_not_create_orphaned_barcode_file(): void
    {
        $repo = app(SaleRepository::class);

        $thrown = false;
        try {
            // Request qty=50 when only 10 in stock -> triggers rollback after storeSaleItems()
            $repo->storeSale($this->buildSalePayload(50));
        } catch (UnprocessableEntityHttpException $e) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertSame(0, Sale::count());
        $this->assertSame(10.0, (float) ManageStock::where('warehouse_id', $this->warehouse->id)->value('quantity'));
        $this->assertSame([], Storage::disk(config('app.media_disc', 'public'))->allFiles('sales'));
    }

    public function test_barcode_storage_failure_after_commit_logs_warning_and_keeps_committed_sale(): void
    {
        Log::spy();

        $repo = $this->getMockBuilder(SaleRepository::class)
            ->setConstructorArgs([app()])
            ->onlyMethods(['generateBarcode'])
            ->getMock();

        $repo->expects($this->once())
            ->method('generateBarcode')
            ->willThrowException(new \RuntimeException('Disk full during barcode write'));

        $sale = $repo->storeSale($this->buildSalePayload(2));

        $this->assertSame(1, Sale::count());
        $this->assertSame(8.0, (float) ManageStock::where('warehouse_id', $this->warehouse->id)->value('quantity'));
        $this->assertNotEmpty($sale->barcode_image_url);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_api_sales_endpoint_preserves_response_compatibility(): void
    {
        $response = $this->postJson('/api/sales', $this->buildSalePayload(1));

        $response->assertStatus(201);
        $this->assertStringContainsString('sales/barcode-', $response->json('data.attributes.barcode_url'));
        $this->assertSame(9.0, (float) ManageStock::where('warehouse_id', $this->warehouse->id)->value('quantity'));
    }
}
