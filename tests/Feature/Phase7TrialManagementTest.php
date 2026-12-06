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
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase7TrialManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $ownerA;
    protected User $ownerB;
    protected User $cashierA;
    protected Plan $activePlan;
    protected Plan $inactivePlan;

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
            'name' => 'Standard Plan',
            'price' => 49,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->inactivePlan = Plan::create([
            'name' => 'Old Inactive Plan',
            'price' => 99,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'is_active' => false,
            'is_public' => true,
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin7@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->ownerA = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Alpha',
            'email' => 'ownerA7@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a7',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->roles()->attach($adminRole->id);

        $this->ownerB = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Beta',
            'email' => 'ownerB7@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_b7',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->roles()->attach($adminRole->id);

        $this->cashierA = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'Alpha',
            'email' => 'cashierA7@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a7',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);
    }

    // =========================================================================
    // 1. Customer Self-Service Trials
    // =========================================================================

    public function test_customer_can_retrieve_trial_options_and_eligibility(): void
    {
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/account/subscription/trial-options')
            ->assertStatus(200);

        $data = $response->json('data');
        $this->assertTrue($data['is_eligible']);
        $this->assertNull($data['ineligibility_reason']);
        $this->assertNotEmpty($data['durations']);
        $this->assertCount(3, $data['durations']); // 3, 5, 7 days
    }

    public function test_eligible_customer_can_start_3_day_self_service_trial(): void
    {
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ])
            ->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->firstOrFail();
        $this->assertSame(Subscription::ACTIVE, (int) $sub->status);
        $this->assertSame(Subscription::TYPE_FREE, (int) $sub->payment_type);
        $this->assertNotNull($sub->trial_ends_at);
        $this->assertEqualsWithDelta(Carbon::now()->addDays(3)->endOfDay()->timestamp, Carbon::parse($sub->trial_ends_at)->timestamp, 5);

        // Audit log created
        $audit = SubscriptionAuditLog::where('subscription_id', $sub->id)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(SubscriptionAuditService::ACTION_TRIAL_STARTED, $audit->action_type);
        $this->assertSame($this->ownerA->id, (int) $audit->performed_by);
    }

    public function test_eligible_customer_can_start_5_day_self_service_trial(): void
    {
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 5,
            ])
            ->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->firstOrFail();
        $this->assertEqualsWithDelta(Carbon::now()->addDays(5)->endOfDay()->timestamp, Carbon::parse($sub->trial_ends_at)->timestamp, 5);
    }

    public function test_eligible_customer_can_start_7_day_self_service_trial(): void
    {
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ])
            ->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->firstOrFail();
        $this->assertEqualsWithDelta(Carbon::now()->addDays(7)->endOfDay()->timestamp, Carbon::parse($sub->trial_ends_at)->timestamp, 5);
    }

    public function test_customer_cannot_start_custom_trial_duration(): void
    {
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 14,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Invalid trial duration selected. Allowed durations: 3, 5, or 7 days.');
    }

    public function test_self_service_trial_rejected_when_disabled_in_settings(): void
    {
        SadminSetting::updateOrCreate(['key' => 'trial_self_service_enabled'], ['value' => '0']);

        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Self-service trials are currently disabled.');
    }

    public function test_customer_cannot_start_trial_with_inactive_plan(): void
    {
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->inactivePlan->id,
                'trial_days' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Selected plan is not active.');
    }

    public function test_repeat_trial_protection_prevents_multiple_free_trials(): void
    {
        // 1st trial succeeds
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ])
            ->assertStatus(200);

        // 2nd trial attempt rejected
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Your account already has an active subscription.');

        // After trial expires, repeat trial protection still blocks new self-service trials
        Subscription::where('user_id', $this->ownerA->id)->update([
            'status' => Subscription::INACTIVE,
            'end_date' => Carbon::now()->subDay(),
            'trial_ends_at' => Carbon::now()->subDay(),
        ]);

        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Free trial has already been used on this account.');
    }

    public function test_non_owner_role_cannot_start_trial(): void
    {
        $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ])
            ->assertStatus(403);
    }

    // =========================================================================
    // 2. Super Admin Manual Trial Assignment
    // =========================================================================

    public function test_super_admin_can_assign_trial_with_custom_duration_and_audit_trail(): void
    {
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerB->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 21,
                'reason' => 'VIP Customer onboarding promotion approved by Super Admin.',
            ])
            ->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerB->id)->latest('id')->firstOrFail();
        $this->assertSame(Subscription::ACTIVE, (int) $sub->status);
        $this->assertEqualsWithDelta(Carbon::now()->addDays(21)->endOfDay()->timestamp, Carbon::parse($sub->trial_ends_at)->timestamp, 5);

        // Audit Trail check
        $audit = SubscriptionAuditLog::where('subscription_id', $sub->id)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(SubscriptionAuditService::ACTION_TRIAL_ASSIGNED, $audit->action_type);
        $this->assertSame($this->superAdmin->id, (int) $audit->performed_by);
        $this->assertSame($this->ownerB->id, (int) $audit->user_id);
        $this->assertStringContainsString('VIP Customer onboarding', $audit->reason);
    }

    public function test_admin_trial_assignment_requires_mandatory_reason(): void
    {
        $res = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerB->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '7',
                'reason' => '',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString('reason', strtolower($res->json('message')));
    }

    public function test_admin_trial_assignment_validates_duration_bounds(): void
    {
        $res = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerB->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 0,
                'reason' => 'Testing zero days duration.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString('custom days', strtolower($res->json('message')));
    }

    public function test_unauthorized_user_cannot_assign_trial(): void
    {
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerB->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '5',
                'reason' => 'Unauthorized attempt.',
            ])
            ->assertStatus(403);
    }

    // =========================================================================
    // 3. Trial Extension & Revocation
    // =========================================================================

    public function test_super_admin_can_extend_active_trial(): void
    {
        // First start a 3-day trial
        $trialService = app(SubscriptionTrialService::class);
        $sub = $trialService->startTrial($this->ownerA, $this->activePlan, 3);

        $initialEnd = Carbon::parse($sub->trial_ends_at);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/extend-trial", [
                'days' => 10,
                'reason' => 'Customer requested trial extension to evaluate inventory module.',
            ])
            ->assertStatus(200);

        $sub->refresh();
        $newEnd = Carbon::parse($sub->trial_ends_at);
        $this->assertEqualsWithDelta($initialEnd->addDays(10)->timestamp, $newEnd->timestamp, 5);

        // Audit Trail check
        $audit = SubscriptionAuditLog::where('subscription_id', $sub->id)->latest('id')->first();
        $this->assertSame(SubscriptionAuditService::ACTION_TRIAL_EXTENDED, $audit->action_type);
        $this->assertSame($this->superAdmin->id, (int) $audit->performed_by);
    }

    public function test_super_admin_can_revoke_active_trial(): void
    {
        $trialService = app(SubscriptionTrialService::class);
        $sub = $trialService->startTrial($this->ownerA, $this->activePlan, 7);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/revoke-trial", [
                'reason' => 'Terms of service violation detected.',
            ])
            ->assertStatus(200);

        $sub->refresh();
        $this->assertSame(Subscription::INACTIVE, (int) $sub->status);
        $this->assertTrue(Carbon::parse($sub->end_date)->isPast() || Carbon::parse($sub->end_date)->isToday());

        // Audit Trail check
        $audit = SubscriptionAuditLog::where('subscription_id', $sub->id)->latest('id')->first();
        $this->assertSame(SubscriptionAuditService::ACTION_TRIAL_REVOKED, $audit->action_type);
        $this->assertSame('Terms of service violation detected.', $audit->reason);
    }

    public function test_trial_revocation_requires_mandatory_reason(): void
    {
        $trialService = app(SubscriptionTrialService::class);
        $sub = $trialService->startTrial($this->ownerA, $this->activePlan, 7);

        $res = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/revoke-trial", [
                'reason' => '',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString('reason', strtolower($res->json('message')));
    }

    // =========================================================================
    // 4. Lifecycle & Paid Conversion Integration
    // =========================================================================

    public function test_trial_expiration_and_lifecycle_evaluation(): void
    {
        $lifecycleService = app(SubscriptionLifecycleService::class);

        // Active trial
        $trialService = app(SubscriptionTrialService::class);
        $sub = $trialService->startTrial($this->ownerA, $this->activePlan, 5);

        $this->assertSame(
            SubscriptionLifecycleService::STATE_TRIAL,
            $lifecycleService->evaluateLifecycleState($sub)
        );

        // Expired trial outside grace
        $sub->update([
            'status' => Subscription::INACTIVE,
            'end_date' => Carbon::now()->subDays(10),
            'trial_ends_at' => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5),
        ]);

        $this->assertSame(
            SubscriptionLifecycleService::STATE_EXPIRED,
            $lifecycleService->evaluateLifecycleState($sub)
        );
    }

    public function test_trial_to_paid_conversion_preserves_trial_history(): void
    {
        $trialService = app(SubscriptionTrialService::class);
        $trialSub = $trialService->startTrial($this->ownerA, $this->activePlan, 5);

        // Simulate customer upgrading to paid plan
        $paidSub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => $this->activePlan->price,
            'payable_amount' => $this->activePlan->price,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addMonth(),
            'trial_ends_at' => null,
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'notes' => 'Converted to paid plan.',
        ]);

        // Prior trial marked inactive
        $trialSub->update(['status' => Subscription::INACTIVE]);

        // Historical query returns both
        $history = Subscription::where('user_id', $this->ownerA->id)->get();
        $this->assertCount(2, $history);
        $this->assertTrue($history->contains('id', $trialSub->id));
        $this->assertTrue($history->contains('id', $paidSub->id));
    }

    // =========================================================================
    // 5. Super Admin Trial Settings Configuration
    // =========================================================================

    public function test_sadmin_trial_settings_api_get_and_update(): void
    {
        // 1. GET settings
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/sadmin/trial-settings')
            ->assertStatus(200);

        $this->assertTrue($response->json('data.trial_self_service_enabled'));
        $this->assertTrue($response->json('data.trial_admin_assign_enabled'));

        // 2. POST update settings
        $updateRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/trial-settings', [
                'trial_self_service_enabled' => false,
                'trial_duration_3_enabled' => false,
                'trial_max_custom_days' => 45,
                'trial_allow_repeat' => true,
            ])
            ->assertStatus(200);

        $this->assertFalse($updateRes->json('data.trial_self_service_enabled'));
        $this->assertFalse($updateRes->json('data.trial_duration_3_enabled'));
        $this->assertSame(45, $updateRes->json('data.trial_max_custom_days'));
        $this->assertTrue($updateRes->json('data.trial_allow_repeat'));

        // Verify DB values persisted
        $this->assertSame('0', SadminSetting::where('key', 'trial_self_service_enabled')->value('value'));
        $this->assertSame('45', SadminSetting::where('key', 'trial_max_custom_days')->value('value'));
    }
}
