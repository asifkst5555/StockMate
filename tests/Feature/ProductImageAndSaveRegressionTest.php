<?php

namespace Tests\Feature;

use App\Exceptions\ImageProcessingException;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use App\Services\Media\ImageProcessingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductImageAndSaveRegressionTest extends TestCase
{
    private User $adminA;
    private User $adminB;
    private string $tenantA;
    private string $tenantB;
    private ProductCategory $categoryA;
    private Brand $brandA;
    private BaseUnit $baseUnitA;
    private Unit $unitA;
    private Warehouse $warehouseA;
    private Supplier $supplierA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config()->set('app.media_disc', 'public');
        config()->set('filesystems.disks.public.url', 'http://localhost/uploads');

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = 'prod-img-a-' . Str::lower(Str::random(6));
        $this->tenantB = 'prod-img-b-' . Str::lower(Str::random(6));

        Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'status' => 1]);
        Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'status' => 1]);

        $adminRole = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_products', 'create_products', 'edit_products', 'delete_products', 'view_products', 'manage_pos_screen'] as $permName) {
            $perm = \Spatie\Permission\Models\Permission::findOrCreate($permName, 'web');
            $adminRole->givePermissionTo($perm);
        }

        $this->adminA = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Alpha',
            'email' => 'admin.a@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Beta',
            'email' => 'admin.b@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantB,
        ]);
        $this->adminB->assignRole($adminRole);

        DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plan_features')->insert([
            'plan_id' => 1,
            'inventory_management' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->adminA, $this->adminB] as $u) {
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

        $this->categoryA = ProductCategory::withoutEvents(fn () => ProductCategory::create([
            'name' => 'Spices',
            'tenant_id' => $this->tenantA,
            'is_default' => 0,
        ]));
        $this->brandA = Brand::withoutEvents(fn () => Brand::create([
            'name' => 'Hishna',
            'tenant_id' => $this->tenantA,
        ]));
        $this->baseUnitA = BaseUnit::withoutEvents(fn () => BaseUnit::create([
            'name' => 'piece',
            'tenant_id' => $this->tenantA,
        ]));
        $this->unitA = Unit::withoutEvents(fn () => Unit::create([
            'name' => 'Piece',
            'short_name' => 'pc',
            'base_unit' => $this->baseUnitA->id,
            'tenant_id' => $this->tenantA,
        ]));
        $this->warehouseA = Warehouse::create([
            'name' => 'Main Warehouse',
            'tenant_id' => $this->tenantA,
            'pos_enabled' => 1,
        ]);
        $this->supplierA = Supplier::withoutEvents(fn () => Supplier::create([
            'name' => 'Supplier Alpha',
            'email' => 'sup@alpha.test',
            'phone' => '01700000000',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => 'Dhaka',
            'tenant_id' => $this->tenantA,
        ]));
    }

    public function test_creates_simple_product_with_png_and_bmp_images_and_without_image(): void
    {
        // 1. Create without image
        $resNoImg = $this->actingAs($this->adminA, 'sanctum')->postJson('/api/main-products', $this->baseProductPayload('SM-NOIMG-1'));
        $this->assertSame(201, $resNoImg->status(), $resNoImg->getContent());
        $this->assertDatabaseHas('main_products', ['code' => 'SM-NOIMG-1', 'tenant_id' => $this->tenantA]);

        // 2. Create with cropped PNG & BMP images
        $pngFile = UploadedFile::fake()->image('cropped-square.png', 600, 600);
        $bmpPath = $this->createBmpFile(400, 400);
        $bmpFile = new UploadedFile($bmpPath, 'sample.bmp', 'image/bmp', null, true);

        $resImg = $this->actingAs($this->adminA, 'sanctum')->post('/api/main-products', array_merge(
            $this->baseProductPayload('SM-IMG-2'),
            ['images' => [$pngFile, $bmpFile]]
        ), ['Accept' => 'application/json']);

        $resImg->assertStatus(201);
        $mainId = $resImg->json('data.attributes.main_product_id');
        $mainProduct = MainProduct::with('media')->findOrFail($mainId);

        $medias = $mainProduct->getMedia(MainProduct::PATH);
        $this->assertCount(2, $medias);
        foreach ($medias as $media) {
            $this->assertSame('image/webp', $media->mime_type);
            Storage::disk('public')->assertExists('main_product/' . $media->id . '/' . $media->file_name);
        }

        // Reload via show endpoint returns persisted URLs
        $showRes = $this->actingAs($this->adminA, 'sanctum')->getJson("/api/main-products/{$mainId}");
        $showRes->assertOk();
        $this->assertCount(2, $showRes->json('data.attributes.images.imageUrls'));
    }

    public function test_rejects_invalid_mime_and_oversized_upload_without_orphaning_product(): void
    {
        $svgFile = UploadedFile::fake()->createWithContent('bad.svg', '<svg><script>alert(1)</script></svg>');
        $resSvg = $this->actingAs($this->adminA, 'sanctum')->post('/api/main-products', array_merge(
            $this->baseProductPayload('SM-BAD-SVG'),
            ['images' => [$svgFile]]
        ), ['Accept' => 'application/json']);
        $resSvg->assertStatus(422);
        $this->assertDatabaseMissing('main_products', ['code' => 'SM-BAD-SVG']);

        // > 5120 KB limit
        $hugeFile = UploadedFile::fake()->create('huge.png', 6000, 'image/png');
        $resHuge = $this->actingAs($this->adminA, 'sanctum')->post('/api/main-products', array_merge(
            $this->baseProductPayload('SM-BAD-HUGE'),
            ['images' => [$hugeFile]]
        ), ['Accept' => 'application/json']);
        $resHuge->assertStatus(422);
        $this->assertDatabaseMissing('main_products', ['code' => 'SM-BAD-HUGE']);
    }

    public function test_edit_preserves_images_reorders_primary_and_stages_removal_safely(): void
    {
        $img1 = UploadedFile::fake()->image('one.png', 500, 500);
        $img2 = UploadedFile::fake()->image('two.png', 500, 500);
        $createRes = $this->actingAs($this->adminA, 'sanctum')->post('/api/main-products', array_merge(
            $this->baseProductPayload('SM-EDIT-1'),
            ['images' => [$img1, $img2]]
        ), ['Accept' => 'application/json']);
        $this->assertSame(201, $createRes->status(), $createRes->getContent());

        $mainId = $createRes->json('data.attributes.main_product_id');
        $mediasBefore = MainProduct::findOrFail($mainId)->getMedia(MainProduct::PATH);
        $firstId = $mediasBefore[0]->id;
        $secondId = $mediasBefore[1]->id;

        // 1. Update text without sending images -> existing images stay intact
        $editTextOnly = $this->actingAs($this->adminA, 'sanctum')->post("/api/main-products/{$mainId}", [
            'name' => 'Edited Product Name',
            'product_code' => 'SM-EDIT-1',
            'product_type' => 1,
            'product_category_id' => $this->categoryA->id,
            'brand_id' => $this->brandA->id,
            'barcode_symbol' => 1,
            'product_unit' => $this->baseUnitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'notes' => 'null',
        ], ['Accept' => 'application/json']);
        $editTextOnly->assertOk();
        $this->assertCount(2, MainProduct::findOrFail($mainId)->getMedia(MainProduct::PATH));
        $this->assertNull(Product::where('main_product_id', $mainId)->first()->notes);

        // 2. Upload 3rd image, make it Primary (new:0), keep secondId, remove firstId
        $img3 = UploadedFile::fake()->image('three.jpg', 500, 500);
        $editGallery = $this->actingAs($this->adminA, 'sanctum')->post("/api/main-products/{$mainId}", [
            'name' => 'Edited Gallery Product',
            'product_code' => 'SM-EDIT-1',
            'product_type' => 1,
            'product_category_id' => $this->categoryA->id,
            'brand_id' => $this->brandA->id,
            'barcode_symbol' => 1,
            'product_unit' => $this->baseUnitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'images' => [$img3],
            'removed_image_ids' => [$firstId],
            'image_order' => ['new:0', "existing:{$secondId}"],
        ], ['Accept' => 'application/json']);
        $editGallery->assertOk();

        $showRes = $this->actingAs($this->adminA, 'sanctum')->getJson("/api/main-products/{$mainId}");
        $showRes->assertOk();
        $idsAfter = $showRes->json('data.attributes.images.id');
        $this->assertCount(2, $idsAfter);
        $this->assertNotContains($firstId, $idsAfter);
        $this->assertSame($secondId, $idsAfter[1], 'Previous 2nd image must follow newly promoted primary image');
        Storage::disk('public')->assertMissing('main_product/' . $firstId . '/' . $mediasBefore[0]->file_name);
    }

    public function test_variation_image_persists_across_reload_replaces_atomically_and_blocks_cross_tenant(): void
    {
        $variation = Variation::create(['name' => 'Size', 'tenant_id' => $this->tenantA]);
        $vt = VariationType::create(['name' => '100g', 'variation_id' => $variation->id]);

        $main = MainProduct::create([
            'name' => 'Spiced Tea',
            'code' => 'TEA-01',
            'product_unit' => $this->baseUnitA->id,
            'product_type' => MainProduct::VARIATION_PRODUCT,
            'tenant_id' => $this->tenantA,
        ]);

        $parentImg = UploadedFile::fake()->image('parent.png', 500, 500);
        app(ImageProcessingService::class)->attachToMediaCollection($main, $parentImg, MainProduct::PATH, 'public');

        $child = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $main->id,
            'name' => 'Spiced Tea',
            'code' => 'TEA-100',
            'product_code' => 'TEA-100',
            'product_category_id' => $this->categoryA->id,
            'brand_id' => $this->brandA->id,
            'product_unit' => $this->baseUnitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'product_cost' => 100,
            'product_price' => 150,
            'barcode_symbol' => 1,
        ]);
        VariationProduct::create([
            'product_id' => $child->id,
            'variation_id' => $variation->id,
            'variation_type_id' => $vt->id,
            'main_product_id' => $main->id,
        ]);

        // 1. Upload variation-specific cropped image
        $varImg1 = UploadedFile::fake()->image('tea-100.png', 500, 500);
        $updateVarRes = $this->actingAs($this->adminA, 'sanctum')->post("/api/products/{$child->id}/variation", [
            'variation_name' => '100g Pack',
            'code' => 'TEA-100',
            'product_price' => 160,
            'image' => $varImg1,
        ], ['Accept' => 'application/json']);
        $updateVarRes->assertOk();
        $this->assertTrue($updateVarRes->json('data.attributes.has_own_image'));
        $varMedia1 = $child->fresh()->getFirstMedia(Product::PATH);
        $this->assertNotNull($varMedia1);

        // 2. Reload MainProduct -> variation must expose its OWN image, not parent image
        $reloaded = $this->actingAs($this->adminA, 'sanctum')->getJson("/api/main-products/{$main->id}");
        $reloaded->assertOk();
        $reloadedVar = $reloaded->json('data.attributes.products.0');
        $this->assertTrue($reloadedVar['has_own_image']);
        $this->assertSame($varMedia1->id, $reloadedVar['images']['id'][0]);

        // 3. Cross-tenant admin cannot modify variation or delete Store A media
        $this->actingAs($this->adminB, 'sanctum')
            ->postJson("/api/products/{$child->id}/variation", ['variation_name' => 'Hack', 'code' => 'TEA-100', 'product_price' => 1])
            ->assertStatus(404);
        $this->actingAs($this->adminB, 'sanctum')
            ->deleteJson("/api/products-image-delete/{$varMedia1->id}")
            ->assertStatus(404);

        // 4. Failed replacement preserves existing variation image on disk & DB
        $badImage = UploadedFile::fake()->createWithContent('corrupt.jpg', 'not-a-real-image');
        $failReplace = $this->actingAs($this->adminA, 'sanctum')->post("/api/products/{$child->id}/variation", [
            'variation_name' => '100g Pack',
            'code' => 'TEA-100',
            'product_price' => 160,
            'image' => $badImage,
        ], ['Accept' => 'application/json']);
        $failReplace->assertStatus(422);
        $this->assertNotNull($child->fresh()->getFirstMedia(Product::PATH));
        Storage::disk('public')->assertExists('product/' . $varMedia1->id . '/' . $varMedia1->file_name);

        // 5. Explicit remove_image removes variation image without touching parent MainProduct image
        $removeVar = $this->actingAs($this->adminA, 'sanctum')->post("/api/products/{$child->id}/variation", [
            'variation_name' => '100g Pack',
            'code' => 'TEA-100',
            'product_price' => 160,
            'remove_image' => 1,
        ], ['Accept' => 'application/json']);
        $removeVar->assertOk();
        $this->assertFalse($removeVar->json('data.attributes.has_own_image'));
        $this->assertCount(0, $child->fresh()->getMedia(Product::PATH));
        $this->assertCount(1, $main->fresh()->getMedia(MainProduct::PATH));
    }

    public function test_base_units_and_units_endpoints_are_strictly_tenant_scoped(): void
    {
        $foreignBaseUnit = BaseUnit::withoutEvents(fn () => BaseUnit::create([
            'name' => 'foreign_bu',
            'tenant_id' => $this->tenantB,
        ]));
        $foreignUnit = Unit::withoutEvents(fn () => Unit::create([
            'name' => 'Foreign Unit',
            'short_name' => 'fu',
            'base_unit' => $foreignBaseUnit->id,
            'tenant_id' => $this->tenantB,
        ]));

        $buRes = $this->actingAs($this->adminA, 'sanctum')->getJson('/api/base-units?page[size]=0');
        $buRes->assertOk();
        $buIds = collect($buRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->baseUnitA->id, $buIds);
        $this->assertNotContains($foreignBaseUnit->id, $buIds);

        $uRes = $this->actingAs($this->adminA, 'sanctum')->getJson('/api/units?page[size]=0');
        $uRes->assertOk();
        $uIds = collect($uRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->unitA->id, $uIds);
        $this->assertNotContains($foreignUnit->id, $uIds);
    }

    private function baseProductPayload(string $code): array
    {
        return [
            'name' => 'Test Item ' . $code,
            'product_code' => $code,
            'code' => $code,
            'product_type' => 1,
            'product_category_id' => $this->categoryA->id,
            'brand_id' => $this->brandA->id,
            'barcode_symbol' => 1,
            'product_unit' => $this->baseUnitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'purchase_supplier_id' => $this->supplierA->id,
            'purchase_warehouse_id' => $this->warehouseA->id,
            'purchase_date' => now()->toDateString(),
            'purchase_status' => 1,
            'product_cost' => 100,
            'product_price' => 140,
            'tax_type' => 1,
            'purchase_quantity' => 5,
        ];
    }

    private function createBmpFile(int $w, int $h): string
    {
        $path = sys_get_temp_dir() . '/stk_bmp_' . uniqid('', true) . '.bmp';
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 249, 115, 22));
        imagebmp($im, $path);
        imagedestroy($im);
        return $path;
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->text('data')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->index();
            $t->tinyInteger('status')->default(1);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('first_name');
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('tenant_id')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->timestamp('email_verified_at')->nullable();
            $t->unsignedBigInteger('active_store_id')->nullable();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->double('price')->default(0);
            $t->integer('frequency')->default(1);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id');
            $t->boolean('inventory_management')->default(true);
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('plan_id');
            $t->double('plan_amount')->default(0);
            $t->double('payable_amount')->default(0);
            $t->integer('plan_frequency')->default(1);
            $t->date('start_date');
            $t->date('end_date');
            $t->integer('status')->default(1);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('plan_limits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id')->nullable();
            $t->integer('products_limit')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->nullable();
            $t->tinyInteger('is_default')->default(0);
            $t->timestamps();
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->string('base_unit')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('email')->nullable();
            $t->string('zip_code')->nullable();
            $t->boolean('pos_enabled')->default(true);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('product_unit')->nullable();
            $t->integer('product_type')->default(1);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code');
            $t->string('product_code')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->double('product_cost')->default(0);
            $t->double('product_price')->default(0);
            $t->double('showroom_price')->nullable();
            $t->double('wholesale_price')->nullable();
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->double('pack_size')->nullable();
            $t->string('pack_size_unit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->string('stock_alert')->nullable();
            $t->string('quantity_limit')->nullable();
            $t->double('order_tax')->nullable();
            $t->string('tax_type')->nullable();
            $t->text('notes')->nullable();
            $t->integer('barcode_symbol')->nullable();
            $t->date('expiry_date')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('variation_id');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('variation_id');
            $t->unsignedBigInteger('variation_type_id');
            $t->unsignedBigInteger('main_product_id');
            $t->timestamps();
        });
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('reference_code')->nullable();
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->date('date')->nullable();
            $t->integer('status')->default(1);
            $t->double('discount')->default(0);
            $t->double('tax_rate')->default(0);
            $t->double('tax_amount')->default(0);
            $t->double('shipping')->default(0);
            $t->integer('payment_type')->nullable();
            $t->double('grand_total')->default(0);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('purchase_id');
            $t->unsignedBigInteger('product_id');
            $t->double('product_cost')->default(0);
            $t->double('net_unit_cost')->default(0);
            $t->integer('tax_type')->nullable();
            $t->double('tax_value')->nullable();
            $t->double('tax_amount')->default(0);
            $t->integer('discount_type')->default(1);
            $t->double('discount_value')->default(0);
            $t->double('discount_amount')->default(0);
            $t->string('purchase_unit')->nullable();
            $t->double('quantity')->default(0);
            $t->double('sub_total')->default(0);
            $t->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->double('quantity')->default(0);
            $t->double('alert')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->double('quantity_change')->default(0);
            $t->double('quantity_before')->default(0);
            $t->double('quantity_after')->default(0);
            $t->string('type');
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->double('unit_cost')->nullable();
            $t->text('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('inventory_cost_layers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->unsignedBigInteger('source_item_id')->nullable();
            $t->double('quantity_initial')->default(0);
            $t->double('quantity_remaining')->default(0);
            $t->double('unit_cost')->default(0);
            $t->timestamp('received_at')->nullable();
            $t->string('tenant_id')->nullable();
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
            $t->string('disk');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size');
            $t->json('manipulations');
            $t->json('custom_properties');
            $t->json('generated_conversions');
            $t->json('responsive_images');
            $t->unsignedInteger('order_column')->nullable()->index();
            $t->nullableTimestamps();
        });
        Schema::create('store_form_field_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->string('form_key');
            $t->string('field_key');
            $t->boolean('is_visible')->default(true);
            $t->boolean('is_required')->default(false);
            $t->timestamps();
        });
        Schema::create('stock_alerts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id')->nullable();
            $t->unsignedBigInteger('product_id');
            $t->timestamps();
        });
    }
}
