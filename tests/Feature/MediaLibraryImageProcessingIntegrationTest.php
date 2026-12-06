<?php

namespace Tests\Feature;

use App\Exceptions\ImageProcessingException;
use App\MediaLibrary\CustomPathGenerator;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreDashboardCategory;
use App\Models\StoreDashboardSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Media\ImageProcessingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaLibraryImageProcessingIntegrationTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local_protected');
        config()->set('app.media_disc', 'public');
        config()->set('filesystems.disks.public.url', 'http://localhost/uploads');

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    public function test_custom_path_generator_handles_all_collections_including_dashboard_and_default(): void
    {
        $gen = new CustomPathGenerator();

        $mProduct = new Media(['collection_name' => Product::PATH]);
        $mProduct->id = 101;
        $this->assertSame('product' . DIRECTORY_SEPARATOR . '101' . DIRECTORY_SEPARATOR, $gen->getPath($mProduct));

        $mBanner = new Media(['collection_name' => StoreDashboardSetting::BANNER_IMAGE_COLLECTION]);
        $mBanner->id = 202;
        $this->assertSame('store_dashboard_banner' . DIRECTORY_SEPARATOR . '202' . DIRECTORY_SEPARATOR, $gen->getPath($mBanner));

        $mDashCat = new Media(['collection_name' => StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION]);
        $mDashCat->id = 303;
        $this->assertSame('dashboard_category_image' . DIRECTORY_SEPARATOR . '303' . DIRECTORY_SEPARATOR, $gen->getPath($mDashCat));

        $mSub = new Media(['collection_name' => Subscription::ATTACHMENT]);
        $mSub->id = 404;
        $this->assertSame(Subscription::ATTACHMENT . DIRECTORY_SEPARATOR . '404' . DIRECTORY_SEPARATOR, $gen->getPath($mSub));

        $mCustom = new Media(['collection_name' => 'unknown-collection']);
        $mCustom->id = 505;
        $this->assertSame('unknown_collection' . DIRECTORY_SEPARATOR . '505' . DIRECTORY_SEPARATOR, $gen->getPath($mCustom));
    }

    public function test_attaches_webp_to_medialibrary_and_preserves_old_media_if_replacement_fails(): void
    {
        $service = app(ImageProcessingService::class);

        $category = ProductCategory::withoutEvents(fn () => ProductCategory::create([
            'tenant_id' => 'tenant-a',
            'name' => 'Spices',
            'is_default' => 0,
        ]));

        $src1 = $this->createPng(800, 600);
        $media1 = $service->attachToMediaCollection($category, $src1, ProductCategory::PATH, 'public', null, true);

        $this->assertSame('image/webp', $media1->mime_type);
        $this->assertStringEndsWith('.webp', $media1->file_name);
        $this->assertSame('square', $media1->getCustomProperty('processed_profile'));
        $this->assertSame(500, $media1->getCustomProperty('width'));
        $this->assertSame(500, $media1->getCustomProperty('height'));
        $this->assertNotEmpty($media1->getCustomProperty('original_filename'));
        Storage::disk('public')->assertExists('product_category/' . $media1->id . '/' . $media1->file_name);

        // Attempt invalid replacement -> old media must remain intact!
        $badFile = sys_get_temp_dir() . '/stk_bad_rep_' . uniqid('', true) . '.svg';
        file_put_contents($badFile, '<svg></svg>');
        $this->tempFiles[] = $badFile;

        try {
            $service->attachToMediaCollection($category, $badFile, ProductCategory::PATH, 'public', null, true);
            $this->fail('Expected invalid replacement to throw.');
        } catch (ImageProcessingException) {
            // Expected
        }

        $category->refresh();
        $this->assertCount(1, $category->getMedia(ProductCategory::PATH));
        $this->assertSame($media1->id, $category->getFirstMedia(ProductCategory::PATH)->id);

        // Valid replacement removes old media only after new media succeeds
        $src2 = $this->createPng(700, 700);
        $media2 = $service->attachToMediaCollection($category, $src2, ProductCategory::PATH, 'public', null, true);

        $category->refresh();
        $this->assertCount(1, $category->getMedia(ProductCategory::PATH));
        $this->assertSame($media2->id, $category->getFirstMedia(ProductCategory::PATH)->id);
        Storage::disk('public')->assertMissing('product_category/' . $media1->id . '/' . $media1->file_name);
        Storage::disk('public')->assertExists('product_category/' . $media2->id . '/' . $media2->file_name);
    }

    public function test_aspect_preserving_collection_and_tenant_delete_isolation(): void
    {
        $service = app(ImageProcessingService::class);

        $banner = StoreDashboardSetting::create([
            'store_id' => 1,
            'tenant_id' => 'tenant-a',
            'banner_title' => 'Banner',
        ]);

        $widePng = $this->createPng(1000, 400);
        $bannerMedia = $service->attachToMediaCollection(
            $banner,
            $widePng,
            StoreDashboardSetting::BANNER_IMAGE_COLLECTION,
            'public',
            null,
            true
        );

        $this->assertSame('aspect_preserving', $bannerMedia->getCustomProperty('processed_profile'));
        $this->assertSame(500, $bannerMedia->getCustomProperty('width'));
        $this->assertSame(200, $bannerMedia->getCustomProperty('height'));
        Storage::disk('public')->assertExists('store_dashboard_banner/' . $bannerMedia->id . '/' . $bannerMedia->file_name);

        // Tenant-scoped product image delete regression
        $userA = User::create([
            'first_name' => 'A',
            'last_name' => 'Owner',
            'email' => 'owner-a@test.local',
            'phone' => '111111',
            'password' => bcrypt('secret'),
            'tenant_id' => 'tenant-a',
        ]);
        $userB = User::create([
            'first_name' => 'B',
            'last_name' => 'Other',
            'email' => 'owner-b@test.local',
            'phone' => '222222',
            'password' => bcrypt('secret'),
            'tenant_id' => 'tenant-b',
        ]);

        $mainA = MainProduct::withoutEvents(fn () => MainProduct::create([
            'tenant_id' => 'tenant-a',
            'name' => 'Turmeric',
            'code' => 'TUR-1',
            'product_unit' => '1',
            'product_type' => 1,
        ]));
        $mediaA = $service->attachToMediaCollection($mainA, $this->createPng(600, 600), MainProduct::PATH, 'public');

        // Tenant B cannot delete Tenant A's image (SEC-A2)
        \Illuminate\Support\Facades\Auth::login($userB);
        $respB = app(\App\Http\Controllers\API\ProductAPIController::class)->productImageDelete($mediaA->id);
        $this->assertSame(404, $respB->getStatusCode());
        $this->assertDatabaseHas('media', ['id' => $mediaA->id]);

        // Tenant A can delete its own image
        \Illuminate\Support\Facades\Auth::login($userA);
        $respA = app(\App\Http\Controllers\API\ProductAPIController::class)->productImageDelete($mediaA->id);
        $this->assertSame(200, $respA->getStatusCode());
        $this->assertDatabaseMissing('media', ['id' => $mediaA->id]);
    }

    public function test_tenant_unit_or_base_unit_rule_accepts_tenant_unit_or_base_unit_and_rejects_invalid(): void
    {
        $userA = User::create([
            'first_name' => 'U',
            'last_name' => 'A',
            'email' => 'unit-a@test.local',
            'phone' => '333',
            'password' => bcrypt('secret'),
            'tenant_id' => 'tenant-a',
        ]);
        \Illuminate\Support\Facades\Auth::login($userA);

        \Illuminate\Support\Facades\DB::table('base_units')->insert([
            ['id' => 602, 'tenant_id' => 'tenant-a', 'name' => 'kilogram'],
            ['id' => 999, 'tenant_id' => 'tenant-b', 'name' => 'kilogram'],
        ]);
        \Illuminate\Support\Facades\DB::table('units')->insert([
            ['id' => 361, 'tenant_id' => 'tenant-a', 'name' => 'Gram', 'base_unit' => 602],
            ['id' => 888, 'tenant_id' => 'tenant-b', 'name' => 'Gram', 'base_unit' => 999],
        ]);

        $rule = new \App\Rules\TenantUnitOrBaseUnit();

        // Valid unit & base_unit for tenant-a pass
        $vUnit = \Illuminate\Support\Facades\Validator::make(['product_unit' => 361], ['product_unit' => ['required', 'integer', $rule]]);
        $this->assertFalse($vUnit->fails());

        $vBase = \Illuminate\Support\Facades\Validator::make(['product_unit' => 602], ['product_unit' => ['required', 'integer', $rule]]);
        $this->assertFalse($vBase->fails());

        // "undefined" / blank / cross-tenant IDs fail
        $vUndef = \Illuminate\Support\Facades\Validator::make(['product_unit' => 'undefined'], ['product_unit' => ['required', 'integer', $rule]]);
        $this->assertTrue($vUndef->fails());

        $vCross = \Illuminate\Support\Facades\Validator::make(['product_unit' => 888], ['product_unit' => ['required', 'integer', $rule]]);
        $this->assertTrue($vCross->fails());

        $vCrossBase = \Illuminate\Support\Facades\Validator::make(['product_unit' => 999], ['product_unit' => ['required', 'integer', $rule]]);
        $this->assertTrue($vCrossBase->fails());
    }

    private function createPng(int $w, int $h): string
    {
        $path = sys_get_temp_dir() . '/stk_feat_' . uniqid('', true) . '.png';
        $this->tempFiles[] = $path;
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 40, 140, 90));
        imagepng($im, $path);
        imagedestroy($im);
        return $path;
    }

    private function createMinimalSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('tenant_id')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->tinyInteger('is_default')->default(0);
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('product_unit')->nullable();
            $table->tinyInteger('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('store_dashboard_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tenant_id')->nullable();
            $table->string('banner_title')->nullable();
            $table->timestamps();
        });

        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('base_unit')->nullable();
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
