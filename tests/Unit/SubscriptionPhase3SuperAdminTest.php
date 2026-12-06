<?php

namespace Tests\Unit;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\PlanLimit;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use App\Repositories\PlanRepository;
use App\Services\Subscription\PrivatePlanOfferService;
use App\Services\Subscription\SubscriptionAuditService;
use App\Services\Subscription\SubscriptionGracePeriodService;
use App\Services\Subscription\SubscriptionOwnershipResolver;
use App\Services\Subscription\SubscriptionPricingService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class SubscriptionPhase3SuperAdminTest extends TestCase
{
    protected SubscriptionAuditService $auditService;
    protected SubscriptionOwnershipResolver $ownershipResolver;
    protected SubscriptionTrialService $trialService;
    protected SubscriptionGracePeriodService $graceService;
    protected PrivatePlanOfferService $offerService;
    protected SubscriptionPricingService $pricingService;
    protected PlanRepository $planRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaTables();

        $this->auditService = new SubscriptionAuditService();
        $this->ownershipResolver = new SubscriptionOwnershipResolver();
        $this->trialService = new SubscriptionTrialService($this->auditService, $this->ownershipResolver);
        $this->graceService = new SubscriptionGracePeriodService($this->auditService);
        $this->offerService = new PrivatePlanOfferService($this->auditService, $this->ownershipResolver);
        $this->pricingService = new SubscriptionPricingService();
        $this->planRepository = app(PlanRepository::class);
    }

    protected function createSchemaTables(): void
    {
        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->string('display_name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function ($table) {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type']);
            });
        }

        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->string('password')->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->unsignedBigInteger('tenant_id')->nullable();
                $table->unsignedBigInteger('owner_id')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('code');
                $table->string('symbol');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function ($table) {
                $table->id();
                $table->string('name');
                $table->double('price')->default(0);
                $table->integer('frequency')->default(2);
                $table->unsignedBigInteger('currency_id')->nullable();
                $table->integer('trial_days')->default(7);
                $table->integer('no_of_stores')->default(1);
                $table->boolean('assign_while_register')->default(false);
                $table->string('tier', 50)->default('standard');
                $table->boolean('is_active')->default(true);
                $table->boolean('is_public')->default(true);
                $table->unsignedInteger('custom_duration_days')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('plan_features')) {
            Schema::create('plan_features', function ($table) {
                $table->id();
                $table->unsignedBigInteger('plan_id');
                $table->boolean('pos_management')->default(false);
                $table->boolean('reports')->default(false);
                $table->boolean('emails_support')->default(false);
                $table->boolean('sms_support')->default(false);
                $table->boolean('inventory_management')->default(false);
                $table->boolean('adjustments')->default(false);
                $table->boolean('roles_permission')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('plan_limits')) {
            Schema::create('plan_limits', function ($table) {
                $table->id();
                $table->unsignedBigInteger('plan_id')->unique();
                $table->integer('max_stores')->default(1);
                $table->integer('max_products')->default(-1);
                $table->integer('max_customers')->default(-1);
                $table->integer('max_suppliers')->default(-1);
                $table->integer('max_monthly_sales')->default(-1);
                $table->integer('max_users')->default(-1);
                $table->integer('max_warehouses')->default(-1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('plan_id');
                $table->string('plan_name')->nullable();
                $table->dateTime('start_date')->nullable();
                $table->dateTime('end_date')->nullable();
                $table->dateTime('trial_ends_at')->nullable();
                $table->dateTime('grace_period_ends_at')->nullable();
                $table->integer('status')->default(1);
                $table->double('plan_amount')->default(0);
                $table->double('payable_amount')->default(0);
                $table->integer('payment_type')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('private_plan_offers')) {
            Schema::create('private_plan_offers', function ($table) {
                $table->id();
                $table->unsignedBigInteger('plan_id');
                $table->string('name', 255);
                $table->string('offer_code', 64)->nullable()->index();
                $table->double('custom_price')->nullable();
                $table->double('discount_percentage')->nullable();
                $table->unsignedInteger('custom_duration_days')->nullable();
                $table->unsignedInteger('trial_days')->nullable();
                $table->unsignedInteger('max_redemptions')->nullable();
                $table->unsignedInteger('redemptions_count')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('private_plan_targets')) {
            Schema::create('private_plan_targets', function ($table) {
                $table->id();
                $table->unsignedBigInteger('offer_id');
                $table->unsignedBigInteger('user_id');
                $table->string('tenant_id', 255)->nullable();
                $table->timestamp('redeemed_at')->nullable();
                $table->string('status', 32)->default('available');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->unique(['offer_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('subscription_audit_logs')) {
            Schema::create('subscription_audit_logs', function ($table) {
                $table->id();
                $table->unsignedBigInteger('subscription_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('performed_by')->nullable();
                $table->string('action_type');
                $table->json('previous_state')->nullable();
                $table->json('new_state')->nullable();
                $table->text('reason')->nullable();
                $table->string('ip_address')->nullable();
                $table->text('user_agent')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function createRole(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name], ['guard_name' => 'web']);
    }

    protected function createUserWithRole(string $roleName, string $email): User
    {
        $role = $this->createRole($roleName);

        $user = User::create([
            'email' => $email,
            'first_name' => 'Test',
            'last_name' => 'User',
            'role_id' => $role->id,
            'status' => true,
        ]);

        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * Test 1: Plan Tier Constants & Model Casts
     */
    public function test_plan_tier_constants_and_casts()
    {
        $this->assertEquals('free', Plan::TIER_FREE);
        $this->assertEquals('starter', Plan::TIER_STARTER);
        $this->assertEquals('professional', Plan::TIER_PROFESSIONAL);
        $this->assertEquals('business', Plan::TIER_BUSINESS);
        $this->assertEquals('enterprise', Plan::TIER_ENTERPRISE);
        $this->assertEquals('custom', Plan::TIER_CUSTOM);

        $plan = Plan::create([
            'name' => 'Starter Monthly',
            'price' => 29.99,
            'frequency' => Plan::MONTHLY,
            'tier' => Plan::TIER_STARTER,
            'is_active' => true,
            'is_public' => true,
            'trial_days' => 7,
            'no_of_stores' => 2,
        ]);

        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
        ]);

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'tier' => 'starter',
            'is_active' => 1,
            'is_public' => 1,
        ]);

        $attributes = $plan->prepareAttributes();
        $this->assertEquals('starter', $attributes['tier']);
        $this->assertTrue($attributes['is_active']);
        $this->assertTrue($attributes['is_public']);
    }

    /**
     * Test 2: Custom Duration in Days for Custom Frequency Plans
     */
    public function test_custom_duration_days_on_plan()
    {
        $plan = Plan::create([
            'name' => 'Bi-Weekly Pilot',
            'price' => 15.00,
            'frequency' => Plan::UNLIMITED,
            'tier' => Plan::TIER_CUSTOM,
            'custom_duration_days' => 14,
            'is_active' => true,
            'is_public' => false,
        ]);

        $this->assertEquals(14, $plan->custom_duration_days);
        $this->assertFalse($plan->is_public);
        $this->assertEquals(Plan::UNLIMITED, $plan->frequency);
    }

    /**
     * Test 3: Plan Limits Quota Creation and Handling of Unlimited (-1)
     */
    public function test_plan_limits_creation_with_unlimited_quotas()
    {
        $plan = Plan::create([
            'name' => 'Enterprise Unlimited',
            'price' => 299.00,
            'frequency' => Plan::YEARLY,
            'tier' => Plan::TIER_ENTERPRISE,
            'no_of_stores' => -1,
        ]);

        $limits = PlanLimit::create([
            'plan_id' => $plan->id,
            'max_stores' => -1,
            'max_products' => -1,
            'max_customers' => -1,
            'max_suppliers' => -1,
            'max_monthly_sales' => -1,
            'max_users' => -1,
            'max_warehouses' => -1,
        ]);

        $this->assertDatabaseHas('plan_limits', [
            'plan_id' => $plan->id,
            'max_stores' => -1,
            'max_products' => -1,
            'max_customers' => -1,
            'max_suppliers' => -1,
            'max_monthly_sales' => -1,
            'max_users' => -1,
            'max_warehouses' => -1,
        ]);

        $loadedLimits = $plan->limits;
        $this->assertNotNull($loadedLimits);
        $this->assertEquals(-1, $loadedLimits->max_stores);
        $this->assertEquals(-1, $loadedLimits->max_products);
        $this->assertEquals(-1, $loadedLimits->max_customers);
        $this->assertEquals(-1, $loadedLimits->max_suppliers);
    }

    /**
     * Test 4: PlanRepository Syncs Max Stores with Plan No_of_stores (Backward Compatibility)
     */
    public function test_plan_repository_stores_and_syncs_quota_limits()
    {
        $currency = Currency::create([
            'name' => 'USD',
            'symbol' => '$',
            'code' => 'USD',
        ]);

        $input = [
            'name' => 'Business Pro Tier',
            'price' => 99.00,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'trial_days' => 14,
            'tier' => 'business',
            'is_active' => true,
            'is_public' => true,
            'max_stores' => 5,
            'max_products' => 2000,
            'max_customers' => 1000,
            'max_suppliers' => 100,
            'max_monthly_sales' => 5000,
            'max_users' => 10,
            'max_warehouses' => 3,
            'features' => ['pos_management', 'reports'],
        ];

        $plan = $this->planRepository->storePlan($input);

        // Check plans table sync
        $this->assertEquals(5, $plan->no_of_stores);
        $this->assertEquals('business', $plan->tier);

        // Check plan_limits table
        $limits = PlanLimit::where('plan_id', $plan->id)->first();
        $this->assertNotNull($limits);
        $this->assertEquals(5, $limits->max_stores);
        $this->assertEquals(2000, $limits->max_products);
        $this->assertEquals(1000, $limits->max_customers);
        $this->assertEquals(100, $limits->max_suppliers);
        $this->assertEquals(5000, $limits->max_monthly_sales);
        $this->assertEquals(10, $limits->max_users);
        $this->assertEquals(3, $limits->max_warehouses);

        // Update plan limits via updatePlan
        $updateInput = array_merge($input, [
            'name' => 'Business Pro Tier v2',
            'max_stores' => -1, // Make unlimited
            'max_products' => 5000,
        ]);

        $updatedPlan = $this->planRepository->updatePlan($updateInput, $plan->id);
        $this->assertEquals(-1, $updatedPlan->no_of_stores);

        $limits->refresh();
        $this->assertEquals(-1, $limits->max_stores);
        $this->assertEquals(5000, $limits->max_products);
    }

    /**
     * Test 5: Private Plan Offers - Discount Pricing Calculation
     */
    public function test_private_plan_offer_fixed_price_and_discount_calculation()
    {
        $plan = Plan::create([
            'name' => 'Standard Plan',
            'price' => 100.00,
            'frequency' => Plan::MONTHLY,
            'tier' => Plan::TIER_STARTER,
        ]);

        // Case A: Fixed custom price ($45.00)
        $offerA = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => 'Fixed VIP Offer',
            'offer_code' => 'VIP45',
            'custom_price' => 45.00,
            'is_active' => true,
        ]);

        $calculatedA = $this->pricingService->calculateOfferPrice($plan, $offerA);
        $this->assertEquals(45.00, $calculatedA['final_price']);

        // Case B: Discount percentage (30% off $100 = $70.00)
        $offerB = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => '30 Percent Discount',
            'offer_code' => 'SAVE30',
            'discount_percentage' => 30.00,
            'is_active' => true,
        ]);

        $calculatedB = $this->pricingService->calculateOfferPrice($plan, $offerB);
        $this->assertEquals(70.00, $calculatedB['final_price']);

        // Case C: Precedence - Fixed price takes precedence if both set
        $offerC = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => 'Dual Override Offer',
            'offer_code' => 'DUAL_OFFER',
            'custom_price' => 55.00,
            'discount_percentage' => 80.00,
            'is_active' => true,
        ]);

        $calculatedC = $this->pricingService->calculateOfferPrice($plan, $offerC);
        $this->assertEquals(55.00, $calculatedC['final_price']);
    }

    /**
     * Test 6: Private Plan Offer Target User Assignment & Sub-user Rejection
     */
    public function test_private_plan_offer_targets_store_admin_and_rejects_sub_users()
    {
        $storeAdmin = $this->createUserWithRole(Role::ADMIN, 'owner@store.com');
        $cashier = $this->createUserWithRole('cashier', 'cashier@store.com');
        $superAdmin = $this->createUserWithRole(Role::SUPER_ADMIN, 'sadmin_assigner@store.com');

        $cashier->update(['owner_id' => $storeAdmin->id]);

        $plan = Plan::create([
            'name' => 'Targeted Plan',
            'price' => 80.00,
            'tier' => Plan::TIER_STARTER,
        ]);

        $offer = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => 'Exclusive Target Offer',
            'offer_code' => 'EXCLUSIVE80',
            'custom_price' => 40.00,
            'is_active' => true,
        ]);

        // Assign Store Admin: should succeed
        $targets = $this->offerService->assignOfferToTargets($offer, [$storeAdmin->id], $superAdmin, 'Authorized VIP partner');
        $this->assertCount(1, $targets);

        $this->assertDatabaseHas('private_plan_targets', [
            'offer_id' => $offer->id,
            'user_id' => $storeAdmin->id,
        ]);

        // Assign Cashier (sub-user): should be rejected with DomainException
        $this->expectException(DomainException::class);
        $this->offerService->assignOfferToTargets($offer, [$cashier->id], $superAdmin, 'Should fail on sub-user');
    }

    /**
     * Test 7: Administrative Extend Trial with Mandatory Reason & Audit Trail
     */
    public function test_admin_extend_trial_records_audit_trail_with_reason()
    {
        $tenant = $this->createUserWithRole(Role::ADMIN, 'trial@test.com');
        $superAdmin = $this->createUserWithRole(Role::SUPER_ADMIN, 'sadmin@test.com');

        $plan = Plan::create([
            'name' => 'Trial Plan',
            'price' => 0.00,
            'tier' => Plan::TIER_FREE,
            'trial_days' => 7,
        ]);

        $initialEnd = Carbon::now()->addDays(7);
        $subscription = Subscription::create([
            'user_id' => $tenant->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'status' => Subscription::ACTIVE,
            'trial_ends_at' => $initialEnd,
            'start_date' => Carbon::now(),
            'end_date' => $initialEnd,
        ]);

        // Perform extension of 10 days
        $this->trialService->grantTrialDays(
            $subscription,
            10,
            $superAdmin,
            'Customer requested extra evaluation time for multi-warehouse feature'
        );

        $subscription->refresh();
        $this->assertTrue(Carbon::parse($subscription->trial_ends_at)->isAfter($initialEnd));

        // Verify audit log
        $this->assertDatabaseHas('subscription_audit_logs', [
            'subscription_id' => $subscription->id,
            'user_id' => $tenant->id,
            'performed_by' => $superAdmin->id,
            'action_type' => SubscriptionAuditService::ACTION_TRIAL_EXTENDED,
            'reason' => 'Customer requested extra evaluation time for multi-warehouse feature',
        ]);
    }

    /**
     * Test 8: Administrative Extend Grace Period with Mandatory Reason
     */
    public function test_admin_extend_grace_period_records_audit_trail()
    {
        $tenant = $this->createUserWithRole(Role::ADMIN, 'grace@test.com');
        $superAdmin = $this->createUserWithRole(Role::SUPER_ADMIN, 'sadmin_grace@test.com');

        $plan = Plan::create([
            'name' => 'Pro Plan',
            'price' => 49.00,
            'tier' => Plan::TIER_STARTER,
        ]);

        $subscription = Subscription::create([
            'user_id' => $tenant->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'status' => Subscription::ACTIVE,
            'end_date' => Carbon::now()->subDay(), // Expired
            'grace_period_ends_at' => Carbon::now()->addDays(2),
        ]);

        // Extend grace by 5 days
        $this->graceService->extendGracePeriod(
            $subscription,
            5,
            $superAdmin,
            'Bank wire transfer in progress, granted 5 additional grace days'
        );

        $subscription->refresh();
        $this->assertNotNull($subscription->grace_period_ends_at);

        // Verify audit log
        $this->assertDatabaseHas('subscription_audit_logs', [
            'subscription_id' => $subscription->id,
            'user_id' => $tenant->id,
            'performed_by' => $superAdmin->id,
            'action_type' => SubscriptionAuditService::ACTION_GRACE_PERIOD_EXTENDED,
            'reason' => 'Bank wire transfer in progress, granted 5 additional grace days',
        ]);
    }

    /**
     * Test 9: Subscription Audit Log Immutability Protection
     */
    public function test_subscription_audit_log_immutability()
    {
        $log = SubscriptionAuditLog::create([
            'subscription_id' => 1,
            'user_id' => 10,
            'performed_by' => 1,
            'action_type' => SubscriptionAuditLog::ACTION_PLAN_ASSIGNED,
            'reason' => 'Initial plan creation',
            'new_state' => ['name' => 'Starter'],
        ]);

        $this->assertNotNull($log->id);

        // Attempt direct Eloquent update - should throw LogicException
        $this->expectException(LogicException::class);
        $log->update(['reason' => 'Attempted tamper']);
    }

    /**
     * Test 10: Subscription Audit Log Direct Delete Protection
     */
    public function test_subscription_audit_log_delete_protection()
    {
        $log = SubscriptionAuditLog::create([
            'subscription_id' => 2,
            'user_id' => 11,
            'performed_by' => 1,
            'action_type' => SubscriptionAuditLog::ACTION_STATUS_UPDATED,
            'reason' => 'Update test',
        ]);

        // Attempt direct Eloquent delete - should throw LogicException
        $this->expectException(LogicException::class);
        $log->delete();
    }
}
