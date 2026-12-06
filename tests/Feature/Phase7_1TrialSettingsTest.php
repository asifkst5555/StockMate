<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use App\Services\Subscription\SubscriptionAuditService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase7_1TrialSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $ownerA;
    protected User $ownerB;
    protected User $cashierA;
    protected Plan $activePlan;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->createSchemaTables();
        }

        $this->seedTestData();
    }

    protected function createSchemaTables(): void
    {
        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function ($t) {
                $t->unsignedBigInteger('role_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
            });
        }
        if (! Schema::hasTable('users')) {
            Schema::create('users', function ($t) {
                $t->id();
                $t->string('first_name')->nullable();
                $t->string('last_name')->nullable();
                $t->string('email')->unique();
                $t->string('password')->nullable();
                $t->unsignedBigInteger('role_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamp('email_verified_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('stores')) {
            Schema::create('stores', function ($t) {
                $t->id();
                $t->string('name');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('user_stores')) {
            Schema::create('user_stores', function ($t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('store_id');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('media')) {
            Schema::create('media', function ($t) {
                $t->id();
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->uuid('uuid')->nullable();
                $t->string('collection_name');
                $t->string('name');
                $t->string('file_name');
                $t->string('mime_type')->nullable();
                $t->string('disk');
                $t->string('conversions_disk')->nullable();
                $t->unsignedBigInteger('size')->default(0);
                $t->text('manipulations')->nullable();
                $t->text('custom_properties')->nullable();
                $t->text('generated_conversions')->nullable();
                $t->text('responsive_images')->nullable();
                $t->unsignedInteger('order_column')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('code');
                $t->string('symbol');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('plans')) {
            Schema::create('plans', function ($t) {
                $t->id();
                $t->string('name');
                $t->double('price')->default(0);
                $t->integer('frequency')->default(2);
                $t->unsignedBigInteger('currency_id')->nullable();
                $t->integer('trial_days')->default(0);
                $t->integer('no_of_stores')->default(1);
                $t->boolean('assign_while_register')->default(false);
                $t->boolean('is_active')->default(true);
                $t->boolean('is_public')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('plan_limits')) {
            Schema::create('plan_limits', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id')->unique();
                $t->integer('max_stores')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('plan_features')) {
            Schema::create('plan_features', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id');
                $t->boolean('pos_management')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('sadmin_settings')) {
            Schema::create('sadmin_settings', function ($t) {
                $t->id();
                $t->string('key')->unique();
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('plan_id');
                $t->unsignedBigInteger('offer_id')->nullable();
                $t->unsignedBigInteger('transaction_id')->nullable();
                $t->string('plan_name')->nullable();
                $t->integer('plan_frequency')->default(2);
                $t->double('plan_amount')->default(0);
                $t->double('payable_amount')->default(0);
                $t->dateTime('start_date')->nullable();
                $t->dateTime('end_date')->nullable();
                $t->dateTime('trial_ends_at')->nullable();
                $t->dateTime('grace_period_ends_at')->nullable();
                $t->integer('payment_type')->default(1);
                $t->integer('status')->default(1);
                $t->boolean('is_paid')->default(false);
                $t->text('notes')->nullable();
                $t->text('data')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('subscription_audit_logs')) {
            Schema::create('subscription_audit_logs', function ($t) {
                $t->id();
                $t->unsignedBigInteger('subscription_id')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('performed_by')->nullable();
                $t->string('action_type', 64);
                $t->text('previous_state')->nullable();
                $t->text('new_state')->nullable();
                $t->text('reason')->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->text('user_agent')->nullable();
                $t->text('meta')->nullable();
                $t->timestamps();
            });
        }
    }

    protected function seedTestData(): void
    {
        $saRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['display_name' => 'Admin', 'guard_name' => 'web']);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier'], ['display_name' => 'Cashier', 'guard_name' => 'web']);
        $currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->activePlan = Plan::create([
            'name' => 'Growth Evaluation Plan',
            'price' => 59.00,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'trial_days' => 7,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin_7_1@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->ownerA = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Alpha',
            'email' => 'owner_7_1_a@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_7_1_a',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->roles()->attach($adminRole->id);

        $this->ownerB = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Beta',
            'email' => 'owner_7_1_b@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_7_1_b',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->roles()->attach($adminRole->id);

        $this->cashierA = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'User',
            'email' => 'cashier_7_1_a@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_7_1_a',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);

        // Seed initial default trial settings
        SadminSetting::updateOrCreate(['key' => 'trial_self_service_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_admin_assign_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_duration_3_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_duration_5_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_duration_7_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_custom_enabled'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'trial_max_custom_days'], ['value' => '60']);
        SadminSetting::updateOrCreate(['key' => 'trial_allow_repeat'], ['value' => '0']);
    }

    /**
     * Test 1: Super Admin can retrieve all trial settings.
     */
    public function test_superadmin_can_retrieve_trial_settings(): void
    {
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/sadmin/trial-settings');

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $data = $response->json('data');

        $this->assertTrue($data['trial_self_service_enabled']);
        $this->assertTrue($data['trial_admin_assign_enabled']);
        $this->assertTrue($data['trial_duration_3_enabled']);
        $this->assertTrue($data['trial_duration_5_enabled']);
        $this->assertTrue($data['trial_duration_7_enabled']);
        $this->assertTrue($data['trial_custom_enabled']);
        $this->assertEquals(60, $data['trial_max_custom_days']);
        $this->assertFalse($data['trial_allow_repeat']);
    }

    /**
     * Test 2: Non-SuperAdmin users are blocked from trial settings API.
     */
    public function test_non_superadmin_cannot_access_trial_settings(): void
    {
        // Tenant Owner
        $resOwner = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/sadmin/trial-settings');
        $resOwner->assertStatus(403);

        // Cashier
        $resCashier = $this->actingAs($this->cashierA, 'sanctum')
            ->getJson('/api/sadmin/trial-settings');
        $resCashier->assertStatus(403);

        // Guest
        $resGuest = $this->getJson('/api/sadmin/trial-settings');
        $this->assertTrue(in_array($resGuest->status(), [401, 403], true));
    }

    /**
     * Test 3: Super Admin can update trial settings and changes persist.
     */
    public function test_superadmin_can_update_trial_settings(): void
    {
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/trial-settings', [
                'trial_self_service_enabled' => true,
                'trial_admin_assign_enabled' => false,
                'trial_duration_3_enabled'   => false,
                'trial_duration_5_enabled'   => true,
                'trial_duration_7_enabled'   => true,
                'trial_custom_enabled'       => true,
                'trial_max_custom_days'      => 45,
                'trial_allow_repeat'         => true,
            ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $data = $response->json('data');

        $this->assertFalse($data['trial_admin_assign_enabled']);
        $this->assertFalse($data['trial_duration_3_enabled']);
        $this->assertTrue($data['trial_duration_5_enabled']);
        $this->assertEquals(45, $data['trial_max_custom_days']);
        $this->assertTrue($data['trial_allow_repeat']);

        // Verify in DB directly
        $this->assertEquals('0', SadminSetting::where('key', 'trial_admin_assign_enabled')->value('value'));
        $this->assertEquals('45', SadminSetting::where('key', 'trial_max_custom_days')->value('value'));
    }

    /**
     * Test 4: When customer self-service is disabled, trial creation is rejected.
     */
    public function test_when_self_service_disabled_trial_creation_is_rejected(): void
    {
        // Disable self-service
        SadminSetting::updateOrCreate(['key' => 'trial_self_service_enabled'], ['value' => '0']);

        // Customer attempts to start trial
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('disabled', strtolower($response->json('message')));
    }

    /**
     * Test 5: When admin assignment is disabled, admin assignment is rejected on backend.
     */
    public function test_when_admin_assignment_disabled_assignment_is_rejected(): void
    {
        // Disable admin assignment
        SadminSetting::updateOrCreate(['key' => 'trial_admin_assign_enabled'], ['value' => '0']);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '7',
                'reason' => 'Admin test when feature disabled',
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('disabled', strtolower($response->json('message')));
    }

    /**
     * Test 6: Validation rejects disabling all trial durations when self-service is active.
     */
    public function test_validation_prevents_disabling_all_durations(): void
    {
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/trial-settings', [
                'trial_self_service_enabled' => true,
                'trial_duration_3_enabled'   => false,
                'trial_duration_5_enabled'   => false,
                'trial_duration_7_enabled'   => false,
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('at least one trial duration', strtolower($response->json('message')));
    }

    /**
     * Test 7: Disabling a specific preset duration prevents customers from choosing it.
     */
    public function test_disabled_preset_duration_is_rejected_on_self_service(): void
    {
        // Disable 3-day duration only
        SadminSetting::updateOrCreate(['key' => 'trial_duration_3_enabled'], ['value' => '0']);
        SadminSetting::updateOrCreate(['key' => 'trial_duration_7_enabled'], ['value' => '1']);

        // Check options endpoint does not include 3-day option
        $optRes = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/account/subscription/trial-options');
        $optRes->assertStatus(200);
        $durations = array_column($optRes->json('data.durations'), 'days');
        $this->assertNotContains(3, $durations);
        $this->assertContains(7, $durations);

        // Attempting to POST 3 days is rejected
        $postRes = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ]);
        $postRes->assertStatus(422);
        $this->assertFalse($postRes->json('success'));
        $this->assertStringContainsString('disabled', strtolower($postRes->json('message')));
    }

    /**
     * Test 8: Repeat trial policy toggle behavior.
     */
    public function test_repeat_trial_policy_toggle_behavior(): void
    {
        // 1. Give Owner A a prior expired trial
        Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now()->subDays(14),
            'end_date' => Carbon::now()->subDays(7),
            'trial_ends_at' => Carbon::now()->subDays(7),
            'status' => Subscription::INACTIVE,
        ]);

        // Default: trial_allow_repeat = false -> Rejected
        SadminSetting::updateOrCreate(['key' => 'trial_allow_repeat'], ['value' => '0']);
        $resDeny = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);
        $resDeny->assertStatus(422);
        $this->assertStringContainsString('already been used', $resDeny->json('message'));

        // Policy toggled: trial_allow_repeat = true -> Allowed
        SadminSetting::updateOrCreate(['key' => 'trial_allow_repeat'], ['value' => '1']);
        $resAllow = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);
        $resAllow->assertStatus(200);
        $this->assertTrue($resAllow->json('success'));
    }

    /**
     * Test 9: Existing active trials remain unaffected by future setting changes.
     */
    public function test_existing_active_trials_unaffected_by_setting_changes(): void
    {
        // Customer A starts 7-day trial
        $resStart = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);
        $resStart->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->first();
        $originalExpiry = Carbon::parse($sub->trial_ends_at)->timestamp;

        // Super Admin disables 7-day trials and disables self-service entirely
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/trial-settings', [
                'trial_self_service_enabled' => false,
                'trial_duration_7_enabled'   => false,
                'trial_duration_5_enabled'   => true,
            ]);

        // Existing customer's trial subscription is completely untouched
        $sub->refresh();
        $this->assertEquals(Subscription::ACTIVE, (int) $sub->status);
        $this->assertEquals($originalExpiry, Carbon::parse($sub->trial_ends_at)->timestamp);
    }
}
