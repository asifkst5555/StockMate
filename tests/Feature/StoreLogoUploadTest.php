<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StoreLogoUploadTest extends TestCase
{
    private ?User $tenantAdmin = null;
    private ?Store $store = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local_protected');
        config()->set('app.media_disc', 'public');
        config()->set('filesystems.disks.public.url', 'http://localhost/uploads');

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $unique = Str::lower(Str::random(10));
        $this->store = Store::create([
            'name' => "Logo Test Store {$unique}",
            'tenant_id' => "logo-test-{$unique}",
            'status' => 1,
        ]);

        $this->tenantAdmin = User::create([
            'first_name' => 'Logo',
            'last_name' => 'Admin',
            'email' => "logo.admin.{$unique}@stockmate.test",
            'phone' => '017' . random_int(10000000, 99999999),
            'password' => Hash::make('TestPass123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'language' => 'en',
            'tenant_id' => $this->store->tenant_id,
        ]);
        \Illuminate\Support\Facades\DB::table('stores')
            ->where('id', $this->store->id)
            ->update(['user_id' => $this->tenantAdmin->id]);

        \Spatie\Permission\Models\Permission::findOrCreate('manage_setting', 'web');
        $role = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        $role->givePermissionTo('manage_setting');
        $this->tenantAdmin->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->tenantAdmin->unsetRelation('roles')->unsetRelation('permissions');

        Setting::create([
            'key' => 'currency',
            'value' => '1',
            'tenant_id' => $this->store->tenant_id,
        ]);
        Setting::create([
            'key' => 'default_customer',
            'value' => '1',
            'tenant_id' => $this->store->tenant_id,
        ]);
        Setting::create([
            'key' => 'default_warehouse',
            'value' => '1',
            'tenant_id' => $this->store->tenant_id,
        ]);

        \Illuminate\Support\Facades\DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Test Plan',
            'price' => 0,
            'frequency' => 1,
            'no_of_stores' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \App\Models\Subscription::create([
            'user_id' => $this->tenantAdmin->id,
            'plan_id' => 1,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => \App\Models\Subscription::ACTIVE,
            'tenant_id' => $this->store->tenant_id,
        ]);
    }

    public function test_store_logo_upload_supports_png_jpg_jpeg_webp_and_persists_settings(): void
    {
        $formats = [
            'logo.png',
            'logo.jpg',
            'logo.jpeg',
            'logo.webp',
        ];

        $previousUrl = null;

        foreach ($formats as $index => $filename) {
            $file = UploadedFile::fake()->image($filename, 240, 120)->size(100);
            $email = "updated{$index}@stockmate.test";

            $response = $this->actingAs($this->tenantAdmin, 'sanctum')
                ->post('/api/settings', [
                    'store_email' => $email,
                    'store_phone' => '01811223344',
                    'store_logo' => $file,
                ], ['Accept' => 'application/json']);

            $response->assertOk();
            $uploadedUrl = $response->json('data.attributes.store_logo');
            $this->assertNotEmpty($uploadedUrl, "Expected store_logo URL for {$filename}");
            $this->assertNotEquals($previousUrl, $uploadedUrl, "Expected replaced logo URL for {$filename}");
            $previousUrl = $uploadedUrl;

            $this->assertSame(
                $uploadedUrl,
                Setting::where('key', 'store_logo')
                    ->where('tenant_id', $this->store->tenant_id)
                    ->value('value')
            );

            $indexResponse = $this->actingAs($this->tenantAdmin, 'sanctum')
                ->getJson('/api/settings');

            $indexResponse->assertOk();
            if ($index === 0) {
                $this->assertSame($uploadedUrl, $indexResponse->json('data.attributes.store_logo'));
            }
            $this->assertSame($email, $indexResponse->json('data.attributes.store_email'));
            $this->assertSame('01811223344', $indexResponse->json('data.attributes.store_phone'));
        }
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
            $table->unsignedBigInteger('user_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Test Plan');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->integer('no_of_stores')->default(1);
            $table->tinyInteger('is_active')->default(1);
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('language')->default('en');
            $table->string('tenant_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->tinyInteger('pos_enabled')->default(1);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('symbol')->nullable();
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_code')->nullable();
            $table->string('phone_code')->nullable();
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
