<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Repositories\SettingRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SettingsStoreProfileSeparationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSchema(): void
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

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_05_180000_add_profile_fields_to_stores_table.php');
        $migration->up();

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_general_settings_update_preserves_store_profile_and_isolates_tenants(): void
    {
        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $user1062 = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 's1062@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1062->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        $store1062 = new Store([
            'name' => 'Store 1062',
            'display_name' => 'Hishna Kushtia',
            'phone' => '01749-560393',
            'email' => 'hishna1062@test.local',
            'tenant_id' => 'tenant-1062',
            'user_id' => $user1062->id,
            'status' => true,
        ]);
        $store1062->id = 1062;
        $store1062->save();

        $store1063 = new Store([
            'name' => 'Store 1063',
            'display_name' => 'Dhaka Branch',
            'phone' => '01800-001063',
            'tenant_id' => 'tenant-1063',
            'user_id' => $user1062->id,
            'status' => true,
        ]);
        $store1063->id = 1063;
        $store1063->save();

        Setting::create(['tenant_id' => 'tenant-1062', 'key' => 'store_phone', 'value' => '01749-560393']);
        Setting::create(['tenant_id' => 'tenant-1062', 'key' => 'store_email', 'value' => 'hishna1062@test.local']);
        Setting::create(['tenant_id' => 'tenant-1063', 'key' => 'default_customer', 'value' => '99']);

        Auth::login($user1062);

        $repo = app(SettingRepository::class);
        $repo->updateSettings([
            'default_customer' => '15',
            'default_warehouse' => '7',
            'date_format' => 'd-m-y',
            'is_currency_right' => '1',
            // Attempt to send blank Store Profile fields should NOT erase existing values
            'store_phone' => '',
            'store_email' => '',
        ]);

        $this->assertSame('15', Setting::withoutGlobalScopes()->where('tenant_id', 'tenant-1062')->where('key', 'default_customer')->value('value'));
        $this->assertSame('7', Setting::withoutGlobalScopes()->where('tenant_id', 'tenant-1062')->where('key', 'default_warehouse')->value('value'));
        $this->assertSame('01749-560393', Setting::withoutGlobalScopes()->where('tenant_id', 'tenant-1062')->where('key', 'store_phone')->value('value'));
        $this->assertSame('hishna1062@test.local', Setting::withoutGlobalScopes()->where('tenant_id', 'tenant-1062')->where('key', 'store_email')->value('value'));

        // Store 1063 remains completely untouched
        $this->assertSame('99', Setting::withoutGlobalScopes()->where('tenant_id', 'tenant-1063')->where('key', 'default_customer')->value('value'));
        $this->assertSame('Dhaka Branch', Store::find(1063)->display_name);
    }

    public function test_formatted_address_does_not_append_unrelated_legacy_city_country_or_duplicate_segments(): void
    {
        $legacyStore = new Store(['name' => 'Legacy Store']);
        $formattedLegacy = $legacyStore->formattedAddress([
            'store_address' => '245 W 23rd St, Manhattan, New York, NY 10011, USA',
            'city' => 'Kushtia',
            'country' => 'Bangladesh',
        ]);
        $this->assertSame('245 W 23rd St, Manhattan, New York, NY 10011, USA', $formattedLegacy);

        $structuredStore = new Store([
            'name' => 'Structured Store',
            'address_line' => 'Mirpur, Kushtia',
            'city' => 'Kushtia',
            'country' => 'Bangladesh',
        ]);
        $this->assertSame('Mirpur, Kushtia, Bangladesh', $structuredStore->formattedAddress([
            'city' => 'Dhaka',
            'country' => 'India',
        ]));
    }
}
