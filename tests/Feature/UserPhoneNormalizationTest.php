<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Store;
use App\Models\Role;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Subscription;
use App\Models\UserStore;
use App\Models\SadminSetting;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserPhoneNormalizationTest extends TestCase
{
    private string $tenantId;
    private User $owner;
    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SadminSetting::create(['key' => 'email_verification', 'value' => '0']);
        isEmailVerificationEnabled(true);

        foreach (['view_users', 'create_users', 'edit_users', 'manage_users', 'view_roles', 'manage_roles'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web'], ['display_name' => $perm]);
        }

        $suffix = Str::lower(Str::random(6));
        $this->tenantId = 'phone-' . $suffix;

        DB::table('tenants')->insert([
            'id' => $this->tenantId, 'store_id' => '1', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}',
        ]);

        $adminRole = Role::create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_system' => true,
            'is_system_preset' => false,
            'is_active' => true,
        ]);
        $adminRole->syncPermissions(Permission::pluck('id')->all());

        $this->owner = User::create([
            'first_name' => 'Owner',
            'last_name' => 'User',
            'email' => "owner-{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'status' => 1,
            'tenant_id' => $this->tenantId,
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole($adminRole);

        $this->store = Store::create([
            'name' => 'BD Store',
            'tenant_id' => $this->tenantId,
            'user_id' => $this->owner->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->owner->id, 'store_id' => $this->store->id]);

        $plan = Plan::create([
            'name' => 'Pro', 'price' => 50, 'frequency' => 2,
            'is_default' => 0, 'assign_default' => 0,
            'no_of_stores' => 5, 'trial_days' => 0,
        ]);
        PlanFeature::create(['plan_id' => $plan->id, 'roles_permission' => 1]);
        Subscription::create([
            'user_id' => $this->owner->id, 'plan_id' => $plan->id,
            'plan_amount' => 50, 'payable_amount' => 50,
            'plan_frequency' => 2, 'start_date' => now()->subDay(),
            'end_date' => now()->addYear(), 'status' => Subscription::ACTIVE, 'payment_type' => 3,
        ]);

        app(RoleResolutionService::class)->ensureAssignableSystemPresets();
    }

    public function test_bangladesh_and_international_phone_normalization_on_create_and_edit(): void
    {
        $this->assertSame('8801712345678', User::normalizePhoneForStorage('01712345678'));
        $this->assertSame('8801712345678', User::normalizePhoneForStorage('+8801712345678'));
        $this->assertSame('8801712345678', User::normalizePhoneForStorage('88001712345678'));
        $this->assertSame('14155552671', User::normalizePhoneForStorage('+14155552671'));

        $cashierPreset = Role::where('name', 'system_preset_pos_operator')->firstOrFail();

        // Create user with local Bangladeshi 017 format -> normalized cleanly to 8801712345678
        $res = $this->actingAs($this->owner, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Tariq',
            'last_name' => 'Islam',
            'email' => 'tariq@stockmate.test',
            'phone' => '01712345678',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $cashierPreset->id,
            'stores' => [$this->store->id],
        ]);
        $this->assertSame(201, $res->status(), $res->getContent());
        $created = User::withoutGlobalScope('tenant')->where('email', 'tariq@stockmate.test')->firstOrFail();
        $this->assertSame('8801712345678', $created->phone);

        // Update to an international US E.164 phone -> stored without forcing 880
        $editRes = $this->actingAs($this->owner, 'sanctum')->postJson('/api/users/' . $created->id, [
            'first_name' => 'Tariq',
            'last_name' => 'Updated',
            'email' => 'tariq@stockmate.test',
            'phone' => '+14155552671',
            'role_id' => $cashierPreset->id,
            'stores' => [$this->store->id],
        ]);
        $this->assertSame(200, $editRes->status(), $editRes->getContent());
        $created->refresh();
        $this->assertSame('14155552671', $created->phone);
        $this->assertSame('Updated', $created->last_name);
    }

    public function test_invalid_non_numeric_phone_is_rejected(): void
    {
        $cashierPreset = Role::where('name', 'system_preset_pos_operator')->firstOrFail();

        $res = $this->actingAs($this->owner)->postJson('/api/users', [
            'first_name' => 'Bad',
            'last_name' => 'Phone',
            'email' => 'badphone@stockmate.test',
            'phone' => 'abc-phone',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $cashierPreset->id,
            'stores' => [$this->store->id],
        ]);
        $res->assertStatus(422);
    }

    private function createSchema(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('store_id')->nullable();
            $table->timestamps();
            $table->json('data')->nullable();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('region')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('status')->default(1);
            $table->string('language')->default('en');
            $table->string('tenant_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('template_key', 50)->nullable();
            $table->boolean('is_customized')->default(false);
            $table->string('guard_name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_preset')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->unsignedBigInteger('deactivated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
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
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('frequency')->default(2);
            $table->boolean('is_default')->default(0);
            $table->boolean('assign_default')->default(0);
            $table->integer('no_of_stores')->default(1);
            $table->integer('trial_days')->default(0);
            $table->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->decimal('plan_amount', 10, 2)->default(0);
            $table->decimal('payable_amount', 10, 2)->default(0);
            $table->integer('plan_frequency')->default(2);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->integer('status')->default(1);
            $table->integer('payment_type')->default(3);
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
        Schema::create('rbac_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_type', 64);
            $table->unsignedBigInteger('target_role_id')->nullable();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable();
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
