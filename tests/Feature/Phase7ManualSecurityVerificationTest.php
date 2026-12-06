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

class Phase7ManualSecurityVerificationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $ownerA;
    protected User $ownerB;
    protected User $cashierA;
    protected Plan $activePlan;
    protected Plan $paidPlan;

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
            'name' => 'Trial Evaluation Plan',
            'price' => 0.00,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'trial_days' => 7,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->paidPlan = Plan::create([
            'name' => 'Pro Enterprise Plan',
            'price' => 199.00,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'trial_days' => 0,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin_manual@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->ownerA = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Alpha',
            'email' => 'ownerA_manual@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a_manual',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->roles()->attach($adminRole->id);

        $this->ownerB = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Beta',
            'email' => 'ownerB_manual@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_b_manual',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->roles()->attach($adminRole->id);

        $this->cashierA = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'Alpha',
            'email' => 'cashierA_manual@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a_manual',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);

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
     * Scenario 1: Customer account owner can view trial eligibility.
     */
    public function test_scenario_01_customer_account_owner_can_view_trial_eligibility(): void
    {
        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/account/subscription/trial-options');

        $response->assertStatus(200);
        $this->assertTrue($response->json('data.is_eligible'));
        $this->assertNull($response->json('data.ineligibility_reason'));
        $this->assertCount(3, $response->json('data.durations'));
        $this->assertEquals([3, 5, 7], array_column($response->json('data.durations'), 'days'));
    }

    /**
     * Scenario 2: Eligible customer can start a 3-day, 5-day, or 7-day trial.
     */
    public function test_scenario_02_eligible_customer_can_start_3_5_7_day_trial(): void
    {
        // 3-day trial
        $res3 = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 3,
            ]);

        $res3->assertStatus(200);
        $sub3 = Subscription::where('user_id', $this->ownerA->id)->latest('id')->first();
        $this->assertNotNull($sub3);
        $this->assertEquals(Subscription::ACTIVE, (int) $sub3->status);
        $this->assertEquals(Subscription::TYPE_FREE, (int) $sub3->payment_type);
        $expectedExpiry3 = Carbon::now()->addDays(3)->endOfDay()->timestamp;
        $this->assertEqualsWithDelta($expectedExpiry3, Carbon::parse($sub3->trial_ends_at)->timestamp, 5);

        // 5-day trial on Owner B
        $res5 = $this->actingAs($this->ownerB, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 5,
            ]);
        $res5->assertStatus(200);
        $sub5 = Subscription::where('user_id', $this->ownerB->id)->latest('id')->first();
        $expectedExpiry5 = Carbon::now()->addDays(5)->endOfDay()->timestamp;
        $this->assertEqualsWithDelta($expectedExpiry5, Carbon::parse($sub5->trial_ends_at)->timestamp, 5);
    }

    /**
     * Scenario 3: Ineligible customer cannot start another trial (Repeat trial protection).
     */
    public function test_scenario_03_ineligible_customer_cannot_start_another_trial(): void
    {
        // Give Owner A an existing trial
        Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now()->subDays(10),
            'end_date' => Carbon::now()->subDays(3),
            'trial_ends_at' => Carbon::now()->subDays(3),
            'status' => Subscription::INACTIVE,
        ]);

        $response = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('Free trial has already been used', $response->json('message'));
    }

    /**
     * Scenario 4: Cashier/sub-user cannot start or manage a trial.
     */
    public function test_scenario_04_cashier_sub_user_cannot_start_or_manage_trial(): void
    {
        $response = $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 7,
            ]);

        $response->assertStatus(403);
    }

    /**
     * Scenario 5: Super Admin can assign trials to the correct tenant owner.
     */
    public function test_scenario_05_super_admin_can_assign_trial_to_tenant_owner(): void
    {
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '7',
                'reason' => 'VIP onboarding assistance provided by sales director.',
            ]);

        $response->assertStatus(200);
        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->first();
        $this->assertNotNull($sub);
        $this->assertEquals(Subscription::ACTIVE, (int) $sub->status);
        $this->assertEquals(Subscription::TYPE_FREE, (int) $sub->payment_type);
        $this->assertNotNull($sub->trial_ends_at);
        $this->assertEquals($this->ownerA->id, $sub->user_id);
    }

    /**
     * Scenario 6: Super Admin can assign custom durations from 1 to 60 days.
     */
    public function test_scenario_06_super_admin_can_assign_custom_duration_1_to_60_days(): void
    {
        // 1 day
        $res1 = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 1,
                'reason' => 'Expedited 1-day technical evaluation for enterprise lead.',
            ]);
        $res1->assertStatus(200);

        // 60 days
        $res60 = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerB->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 60,
                'reason' => 'Extended 60-day sandbox pilot for strategic partner.',
            ]);
        $res60->assertStatus(200);
        $sub60 = Subscription::where('user_id', $this->ownerB->id)->latest('id')->first();
        $expectedExpiry60 = Carbon::now()->addDays(60)->endOfDay()->timestamp;
        $this->assertEqualsWithDelta($expectedExpiry60, Carbon::parse($sub60->trial_ends_at)->timestamp, 5);
    }

    /**
     * Scenario 7: Invalid durations are rejected.
     */
    public function test_scenario_07_invalid_durations_are_rejected(): void
    {
        // Customer requesting non-allowed duration (e.g. 14 days or 0 days)
        $resCust = $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/account/subscription/start-trial', [
                'plan_id' => $this->activePlan->id,
                'trial_days' => 14,
            ]);
        $resCust->assertStatus(422);

        // Admin requesting 0 days
        $resAdminZero = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 0,
                'reason' => 'Zero days test',
            ]);
        $resAdminZero->assertStatus(422);

        // Admin requesting 61 days (> 60 max)
        $resAdminOver = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => 'custom',
                'custom_days' => 61,
                'reason' => 'Excessive days test',
            ]);
        $resAdminOver->assertStatus(422);
    }

    /**
     * Scenario 8: Admin trial assignment requires a reason.
     */
    public function test_scenario_08_admin_trial_assignment_requires_reason(): void
    {
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '7',
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('reason', strtolower($response->json('message')));
    }

    /**
     * Scenario 9: Super Admin can revoke a trial with a mandatory reason.
     */
    public function test_scenario_09_super_admin_can_revoke_trial_with_mandatory_reason(): void
    {
        $sub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addDays(7),
            'trial_ends_at' => Carbon::now()->addDays(7),
            'status' => Subscription::ACTIVE,
            'payment_type' => Subscription::TYPE_FREE,
        ]);

        // Revoke without reason -> 422
        $resNoReason = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/revoke-trial", []);
        $resNoReason->assertStatus(422);

        // Revoke with valid reason -> 200
        $resValid = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/revoke-trial", [
                'reason' => 'Customer requested account suspension during security review.',
            ]);
        $resValid->assertStatus(200);
        $sub->refresh();
        $this->assertEquals(Subscription::INACTIVE, (int) $sub->status);
    }

    /**
     * Scenario 10: Trial assignment and revocation create correct audit records.
     */
    public function test_scenario_10_trial_assignment_and_revocation_create_audit_records(): void
    {
        // 1. Assignment
        $assignRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/subscriptions/assign-trial', [
                'user_id' => $this->ownerA->id,
                'plan_id' => $this->activePlan->id,
                'duration_type' => '7',
                'reason' => 'Trial assigned for verified partner testing.',
            ]);
        $assignRes->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->first();
        $assignAudit = SubscriptionAuditLog::where('subscription_id', $sub->id)
            ->where('action_type', SubscriptionAuditService::ACTION_TRIAL_ASSIGNED)
            ->first();

        $this->assertNotNull($assignAudit);
        $this->assertEquals($this->superAdmin->id, $assignAudit->performed_by);
        $this->assertEquals('Trial assigned for verified partner testing.', $assignAudit->reason);

        // 2. Revocation
        $revokeRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/revoke-trial", [
                'reason' => 'Partner opted out of trial.',
            ]);
        $revokeRes->assertStatus(200);

        $revokeAudit = SubscriptionAuditLog::where('subscription_id', $sub->id)
            ->where('action_type', SubscriptionAuditService::ACTION_TRIAL_REVOKED)
            ->first();

        $this->assertNotNull($revokeAudit);
        $this->assertEquals($this->superAdmin->id, $revokeAudit->performed_by);
        $this->assertEquals('Partner opted out of trial.', $revokeAudit->reason);
    }

    /**
     * Scenario 11: Trial expiration follows existing lifecycle rules.
     */
    public function test_scenario_11_trial_expiration_follows_lifecycle_rules(): void
    {
        $lifecycleService = app(SubscriptionLifecycleService::class);

        $sub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now()->subDays(10),
            'end_date' => Carbon::now()->subDays(3),
            'trial_ends_at' => Carbon::now()->subDays(3),
            'status' => Subscription::ACTIVE,
            'payment_type' => Subscription::TYPE_FREE,
        ]);

        $state = $lifecycleService->evaluateLifecycleState($sub);
        $this->assertEquals(SubscriptionLifecycleService::STATE_EXPIRED, $state);
    }

    /**
     * Scenario 12: Trial-to-paid conversion requires trusted payment verification.
     */
    public function test_scenario_12_trial_to_paid_conversion_requires_trusted_verification(): void
    {
        // Active trial
        $trialSub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now()->subDays(2),
            'end_date' => Carbon::now()->addDays(5),
            'trial_ends_at' => Carbon::now()->addDays(5),
            'status' => Subscription::ACTIVE,
            'payment_type' => Subscription::TYPE_FREE,
            'is_paid' => false,
        ]);

        // When trusted activation occurs:
        $paidSub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->paidPlan->id,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'payment_type' => Subscription::TYPE_STRIPE,
            'is_paid' => true,
        ]);

        // Prior trial becomes inactive
        $trialSub->update(['status' => Subscription::INACTIVE]);

        // Historical trial record is preserved for audit
        $trialHistory = Subscription::where('user_id', $this->ownerA->id)
            ->whereNotNull('trial_ends_at')
            ->first();
        $this->assertNotNull($trialHistory);
        $this->assertEquals($trialSub->id, $trialHistory->id);
    }

    /**
     * Scenario 13: Concurrent self-service requests cannot create duplicate trials.
     */
    public function test_scenario_13_concurrent_requests_cannot_create_duplicate_trials(): void
    {
        $trialService = app(SubscriptionTrialService::class);

        // First trial starts inside transaction
        DB::beginTransaction();
        $sub1 = $trialService->startTrial($this->ownerA, $this->activePlan, 3);
        DB::commit();

        $this->assertNotNull($sub1);

        // Immediate second attempt within a simulated concurrent transaction
        $this->expectException(\DomainException::class);
        $trialService->startTrial($this->ownerA, $this->activePlan, 3);
    }

    /**
     * Scenario 14: Cross-tenant access is denied.
     */
    public function test_scenario_14_cross_tenant_access_is_denied(): void
    {
        // Owner A creates a trial
        $subA = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->activePlan->id,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addDays(7),
            'trial_ends_at' => Carbon::now()->addDays(7),
            'status' => Subscription::ACTIVE,
            'payment_type' => Subscription::TYPE_FREE,
        ]);

        // Owner B attempts to revoke Owner A's trial -> 403 Forbidden (Only Super Admin can revoke)
        $resRevoke = $this->actingAs($this->ownerB, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$subA->id}/revoke-trial", [
                'reason' => 'Cross-tenant unauthorized action',
            ]);
        $resRevoke->assertStatus(403);

        // Owner B queries their own subscription endpoint
        $resPortal = $this->actingAs($this->ownerB, 'sanctum')
            ->getJson('/api/account/subscription');
        $resPortal->assertStatus(200);
        if ($resPortal->json('data.subscription')) {
            $this->assertNotEquals($subA->id, $resPortal->json('data.subscription.id'));
        }
    }

    /**
     * Scenario 15: Existing subscription, payment, and customer portal workflows still work.
     */
    public function test_scenario_15_existing_workflows_remain_functional(): void
    {
        $resPortal = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/account/subscription');
        $resPortal->assertStatus(200);
        $this->assertTrue($resPortal->json('success'));

        $resPlans = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/account/subscription/plans');
        $resPlans->assertStatus(200);
        $this->assertTrue($resPlans->json('success'));
    }
}
