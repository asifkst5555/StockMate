<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAPIController;
use App\Http\Requests\CreateStoreRequest;
use App\Http\Requests\UpdateStoreRequest;
use App\Models\Currency;
use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Repositories\StoreRepository;
use App\Services\Documents\DocumentDataService;
use App\Services\StoreLimitService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StoreProfileManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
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
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // Execute the exact additive Store Profile migration under test
        $migration = require database_path('migrations/2026_12_05_180000_add_profile_fields_to_stores_table.php');
        $migration->up();

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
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
            $table->json('manipulations')->nullable();
            $table->json('custom_properties')->nullable();
            $table->json('generated_conversions')->nullable();
            $table->json('responsive_images')->nullable();
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });

        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('is_default')->default(0);
            $table->timestamps();
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('template_name');
            $table->text('content');
            $table->integer('type');
            $table->timestamps();
        });

        Schema::create('sms_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('template_name');
            $table->text('content');
            $table->integer('type');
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

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Currency::create(['name' => 'Bangladeshi Taka', 'code' => 'BDT', 'symbol' => '৳']);
    }

    private function createAdminUser(string $email, string $tenantId): User
    {
        $role = Role::firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web'],
            ['display_name' => 'Admin']
        );

        $user = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Store',
            'last_name' => 'Owner',
            'email' => $email,
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_store_creation_with_complete_profile_and_minimum_fields(): void
    {
        Storage::fake('public');
        config(['app.media_disc' => 'public']);

        $currency = Currency::first();
        $user = $this->createAdminUser('owner@example.com', 'tenant-initial');
        Auth::login($user);

        // Bind StoreLimitService & SubscriptionQuotaService to allow creation
        $this->app->instance(StoreLimitService::class, new class extends StoreLimitService {
            public function getStoreLimitSummary(User $user): array
            {
                return ['can_create_store' => true, 'limit' => 5, 'used' => 0];
            }
        });
        $this->app->instance(SubscriptionQuotaService::class, new class extends SubscriptionQuotaService {
            public function assertCanCreate(User $user, string $resource): void
            {
            }
        });

        $controller = app(StoreAPIController::class);

        // 1. Complete profile creation
        $logo = UploadedFile::fake()->image('store-logo.png', 120, 80);
        $request = CreateStoreRequest::create('/api/stores', 'POST', [
            'name' => 'Hishna Flagship',
            'display_name' => 'Hishna Fashion House',
            'description' => 'Premium apparel and footwear',
            'phone' => '+8801711000001',
            'alt_phone' => '+8801811000002',
            'email' => 'flagship@hishna.test',
            'website' => 'https://hishna.test',
            'address_line' => 'House 42, Road 11',
            'holding_number' => '42/A',
            'area' => 'Banani',
            'city' => 'Dhaka',
            'postal_code' => '1213',
            'country' => 'Bangladesh',
            'business_registration_number' => 'REG-9988',
            'bin_vat_number' => 'BIN-112233',
            'tin_number' => 'TIN-445566',
            'currency_id' => $currency->id,
            'invoice_header_text' => 'Eid Collection Now Live',
            'invoice_footer_text' => 'Thank you for shopping at Hishna!',
            'show_logo' => '1',
            'show_address' => '1',
            'show_contact' => '1',
            'default_print_format' => '80mm',
        ], [], ['logo' => $logo]);

        $resource = $controller->store($request);
        $attrs = $resource->resource->prepareAttributes();

        $this->assertSame('Hishna Flagship', $attrs['name']);
        $this->assertSame('Hishna Fashion House', $attrs['display_name']);
        $this->assertSame('+8801711000001', $attrs['phone']);
        $this->assertSame('flagship@hishna.test', $attrs['email']);
        $this->assertSame('BIN-112233', $attrs['bin_vat_number']);
        $this->assertSame('80mm', $attrs['default_print_format']);
        $this->assertNotEmpty($attrs['logo_url']);

        // 2. Minimum required fields creation
        $minReq = CreateStoreRequest::create('/api/stores', 'POST', [
            'name' => 'Minimal Branch',
        ]);
        $minRes = $controller->store($minReq);
        $minAttrs = $minRes->resource->prepareAttributes();

        $this->assertSame('Minimal Branch', $minAttrs['name']);
        $this->assertSame('a4', $minAttrs['default_print_format']);
        $this->assertTrue($minAttrs['show_logo']);
    }

    public function test_edit_store_preserves_unchanged_fields_replaces_and_removes_logo_and_updates_document_branding(): void
    {
        Storage::fake('public');
        config(['app.media_disc' => 'public']);

        $user = $this->createAdminUser('editor@example.com', 'tenant-1062');
        Auth::login($user);

        $tenant1062 = MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        $store1062 = Store::create([
            'id' => 1062,
            'name' => 'Store 1062',
            'display_name' => 'Hishna 1062',
            'phone' => '01700001062',
            'email' => 's1062@hishna.test',
            'address_line' => 'Mirpur Road',
            'city' => 'Kushtia',
            'country' => 'Bangladesh',
            'tenant_id' => $tenant1062->id,
            'user_id' => $user->id,
            'status' => true,
        ]);

        // Separate Store 1063 to verify strict isolation
        $otherUser = $this->createAdminUser('other@example.com', 'tenant-1063');
        $tenant1063 = MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);
        $store1063 = Store::create([
            'id' => 1063,
            'name' => 'Store 1063',
            'display_name' => 'Store 1063 Brand',
            'phone' => '01700001063',
            'tenant_id' => $tenant1063->id,
            'user_id' => $otherUser->id,
            'status' => true,
        ]);

        $controller = app(StoreAPIController::class);

        // Update Store 1062 address & logo without sending email (should preserve email!)
        $newLogo = UploadedFile::fake()->image('new-logo.png', 100, 100);
        $updateReq = UpdateStoreRequest::create('/api/stores/1062', 'PATCH', [
            'name' => 'Store 1062 Updated',
            'address_line' => 'New Market Plaza',
            'invoice_header_text' => 'Authorized Outlet',
            'invoice_footer_text' => 'Visit Again!',
            'show_logo' => '1',
            'show_address' => '1',
            'show_contact' => '1',
        ], [], ['logo' => $newLogo]);

        $controller->update($updateReq, $store1062->fresh());
        $updated = $store1062->fresh()->prepareAttributes();

        $this->assertSame('Store 1062 Updated', $updated['name']);
        $this->assertSame('s1062@hishna.test', $updated['email']); // preserved!
        $this->assertSame('New Market Plaza', $updated['address_line']);
        $this->assertNotEmpty($updated['logo_url']);

        // Verify DocumentDataService reflects updated branding & never falls back to StockMate
        $docService = app(DocumentDataService::class);
        $meta1062 = $docService->resolveStoreMeta('tenant-1062', $store1062->id);
        $this->assertSame('Hishna 1062', $meta1062['name']);
        $this->assertStringContainsString('New Market Plaza', $meta1062['address']);
        $this->assertSame('Authorized Outlet', $meta1062['header_text']);
        $this->assertSame('Visit Again!', $meta1062['footer_text']);

        // Verify Store 1063 remained completely untouched
        $meta1063 = $docService->resolveStoreMeta('tenant-1063', $store1063->id);
        $this->assertSame('Store 1063 Brand', $meta1063['name']);
        $this->assertSame('01700001063', $meta1063['phone']);
        $this->assertSame('', $meta1063['logo']);

        // Remove logo on Store 1062
        $removeReq = UpdateStoreRequest::create('/api/stores/1062', 'PATCH', [
            'name' => 'Store 1062 Updated',
            'remove_logo' => '1',
        ]);
        $controller->update($removeReq, $store1062->fresh());
        $afterRemove = $store1062->fresh()->prepareAttributes();
        $this->assertSame('', $afterRemove['logo_url']);

        // Unauthorized Store Admin cannot update Store 1063 (403)
        $forbiddenReq = UpdateStoreRequest::create('/api/stores/1063', 'PATCH', [
            'name' => 'Hacked Store',
        ]);
        $forbiddenResp = $controller->update($forbiddenReq, $store1063->fresh());
        $this->assertSame(403, $forbiddenResp->getStatusCode());
        $this->assertSame('Store 1063', $store1063->fresh()->name);
    }

    public function test_store_limit_blocks_creation_when_reached(): void
    {
        $user = $this->createAdminUser('limited@example.com', 'tenant-limit');
        Auth::login($user);

        $this->app->instance(StoreLimitService::class, new class extends StoreLimitService {
            public function getStoreLimitSummary(User $user): array
            {
                return ['can_create_store' => false, 'limit' => 1, 'used' => 1];
            }
        });

        $controller = app(StoreAPIController::class);
        $request = CreateStoreRequest::create('/api/stores', 'POST', [
            'name' => 'Blocked Store',
        ]);

        $response = $controller->store($request);
        $this->assertSame(403, $response->getStatusCode());
    }
}
