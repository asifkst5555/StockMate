<?php

namespace Tests\Unit;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use App\Services\Subscription\PrivatePlanOfferService;
use App\Services\Subscription\SubscriptionAccessService;
use App\Services\Subscription\SubscriptionAuditService;
use App\Services\Subscription\SubscriptionGracePeriodService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionOwnershipResolver;
use App\Services\Subscription\SubscriptionPricingService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class SubscriptionPhase2DomainServicesTest extends TestCase
{
    protected SubscriptionAuditService $auditService;
    protected SubscriptionOwnershipResolver $ownershipResolver;
    protected SubscriptionLifecycleService $lifecycleService;
    protected SubscriptionAccessService $accessService;
    protected SubscriptionTrialService $trialService;
    protected SubscriptionGracePeriodService $graceService;
    protected PrivatePlanOfferService $offerService;
    protected SubscriptionPricingService $pricingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaTables();

        $this->auditService = new SubscriptionAuditService();
        $this->ownershipResolver = new SubscriptionOwnershipResolver();
        $this->lifecycleService = new SubscriptionLifecycleService($this->ownershipResolver);
        $this->accessService = new SubscriptionAccessService($this->lifecycleService);
        $this->trialService = new SubscriptionTrialService($this->auditService, $this->ownershipResolver);
        $this->graceService = new SubscriptionGracePeriodService($this->auditService);
        $this->offerService = new PrivatePlanOfferService($this->auditService, $this->ownershipResolver);
        $this->pricingService = new SubscriptionPricingService();
    }

    protected function createSchemaTables(): void
    {
        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->string('display_name')->nullable();
                $table->string('tenant_id')->nullable();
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
                $table->string('tenant_id')->nullable();
                $table->boolean('status')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->integer('status')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('code', 10);
                $table->string('symbol', 10);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function ($table) {
                $table->id();
                $table->string('name');
                $table->double('price')->default(0);
                $table->integer('frequency')->default(1);
                $table->string('tier')->default('standard');
                $table->boolean('is_active')->default(true);
                $table->boolean('is_public')->default(true);
                $table->unsignedBigInteger('currency_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('plan_id');
                $table->unsignedBigInteger('offer_id')->nullable();
                $table->string('transaction_id')->nullable();
                $table->integer('payment_type')->default(0);
                $table->double('plan_amount')->default(0);
                $table->double('payable_amount')->default(0);
                $table->integer('plan_frequency')->default(1);
                $table->dateTime('start_date');
                $table->dateTime('end_date');
                $table->dateTime('trial_ends_at')->nullable();
                $table->dateTime('grace_period_ends_at')->nullable();
                $table->integer('status')->default(1);
                $table->boolean('is_paid')->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('private_plan_offers')) {
            Schema::create('private_plan_offers', function ($table) {
                $table->id();
                $table->unsignedBigInteger('plan_id');
                $table->string('name');
                $table->string('offer_code')->unique();
                $table->double('custom_price')->nullable();
                $table->double('discount_percentage')->nullable();
                $table->integer('custom_duration_days')->nullable();
                $table->integer('trial_days')->nullable();
                $table->integer('max_redemptions')->nullable();
                $table->integer('redemptions_count')->default(0);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('expires_at')->nullable();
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
                $table->string('tenant_id')->nullable();
                $table->dateTime('redeemed_at')->nullable();
                $table->string('status')->default('available');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sadmin_settings')) {
            Schema::create('sadmin_settings', function ($table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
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
        return Role::create(['name' => $name, 'guard_name' => 'web']);
    }

    protected function createUserWithRole(string $roleName, string $email, ?string $tenantId = null): User
    {
        $user = User::create([
            'email' => $email,
            'first_name' => 'Test',
            'last_name' => ucfirst($roleName),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);

        $role = Role::where('name', $roleName)->first() ?? $this->createRole($roleName);
        $user->assignRole($role);

        return $user;
    }

    /** @test */
    public function audit_service_records_valid_audit_log_and_captures_fields()
    {
        $adminRole = $this->createRole(Role::ADMIN);
        $user = $this->createUserWithRole(Role::ADMIN, 'admin_audit@example.com');

        $log = $this->auditService->record(
            SubscriptionAuditService::ACTION_TRIAL_STARTED,
            null,
            $user,
            $user,
            [],
            ['trial_days' => 7],
            'Initial registration trial'
        );

        $this->assertDatabaseHas('subscription_audit_logs', [
            'id' => $log->id,
            'user_id' => $user->id,
            'action_type' => SubscriptionAuditService::ACTION_TRIAL_STARTED,
            'reason' => 'Initial registration trial',
        ]);
        $this->assertSame(['trial_days' => 7], $log->new_state);
    }

    /** @test */
    public function audit_service_throws_exception_when_mandatory_reason_is_missing()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("mandatory for administrative action: 'trial_extended'");

        $user = $this->createUserWithRole(Role::ADMIN, 'admin_err@example.com');

        $this->auditService->record(
            SubscriptionAuditService::ACTION_TRIAL_EXTENDED,
            null,
            $user,
            $user,
            [],
            [],
            '' // Empty reason must be rejected
        );
    }

    /** @test */
    public function audit_log_model_enforces_immutability_on_update_and_delete()
    {
        $user = $this->createUserWithRole(Role::ADMIN, 'immutable@example.com');

        $log = $this->auditService->record(
            SubscriptionAuditService::ACTION_PLAN_ASSIGNED,
            null,
            $user,
            $user,
            [],
            ['plan_id' => 1],
            'Assigned initial plan'
        );

        // 1. Updating must throw LogicException
        try {
            $log->update(['reason' => 'Tampered reason']);
            $this->fail('Expected LogicException on update was not thrown.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable and cannot be modified', $e->getMessage());
        }

        // 2. Deleting must throw LogicException
        try {
            $log->delete();
            $this->fail('Expected LogicException on delete was not thrown.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable and cannot be deleted', $e->getMessage());
        }
    }

    /** @test */
    public function ownership_resolver_identifies_store_admin_and_super_admin()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'owner_test@example.com', 'tenant_001');
        $superAdmin = $this->createUserWithRole(Role::SUPER_ADMIN, 'super_test@example.com');

        $this->assertSame($admin->id, $this->ownershipResolver->resolveAccountOwner($admin)->id);
        $this->assertTrue($this->ownershipResolver->isAccountOwner($admin));
        $this->assertFalse($this->ownershipResolver->isSuperAdmin($admin));

        $this->assertSame($superAdmin->id, $this->ownershipResolver->resolveAccountOwner($superAdmin)->id);
        $this->assertTrue($this->ownershipResolver->isSuperAdmin($superAdmin));
    }

    /** @test */
    public function ownership_resolver_resolves_subuser_to_store_admin_via_tenant()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'store_owner@example.com', 'tenant_retail_01');
        Store::create([
            'name' => 'Main Retail Store',
            'tenant_id' => 'tenant_retail_01',
            'user_id' => $admin->id,
            'status' => 1,
        ]);

        $cashier = $this->createUserWithRole('cashier', 'cashier1@example.com', 'tenant_retail_01');

        $resolvedOwner = $this->ownershipResolver->resolveAccountOwner($cashier);
        $this->assertNotNull($resolvedOwner);
        $this->assertSame($admin->id, $resolvedOwner->id);
        $this->assertFalse($this->ownershipResolver->isAccountOwner($cashier));
    }

    /** @test */
    public function ownership_resolver_blocks_cross_tenant_subscription_access()
    {
        $adminA = $this->createUserWithRole(Role::ADMIN, 'admin_a@example.com', 'tenant_A');
        $adminB = $this->createUserWithRole(Role::ADMIN, 'admin_b@example.com', 'tenant_B');

        $subscriptionA = Subscription::create([
            'user_id' => $adminA->id,
            'plan_id' => 1,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addDays(30),
            'status' => Subscription::ACTIVE,
        ]);

        // adminA accessing own subscription: OK
        $this->ownershipResolver->assertCanAccessSubscription($adminA, $subscriptionA);

        // adminB accessing adminA's subscription: AuthorizationException
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage("Cross-tenant access denied.");
        $this->ownershipResolver->assertCanAccessSubscription($adminB, $subscriptionA);
    }

    /** @test */
    public function lifecycle_service_evaluates_all_domain_lifecycle_states()
    {
        $now = Carbon::now();

        // 1. Null subscription => EXPIRED
        $this->assertSame(SubscriptionLifecycleService::STATE_EXPIRED, $this->lifecycleService->evaluateLifecycleState(null));

        // 2. Status = REJECTED => CANCELLED
        $subCancelled = new Subscription(['status' => Subscription::REJECTED]);
        $this->assertSame(SubscriptionLifecycleService::STATE_CANCELLED, $this->lifecycleService->evaluateLifecycleState($subCancelled));

        // 3. Status = PENDING => PENDING_PAYMENT
        $subPending = new Subscription(['status' => Subscription::PENDING]);
        $this->assertSame(SubscriptionLifecycleService::STATE_PENDING_PAYMENT, $this->lifecycleService->evaluateLifecycleState($subPending));

        // 4. Status = ACTIVE within trial_ends_at & is_paid=0 => TRIAL
        $subTrial = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 0,
            'start_date' => $now->copy()->subDays(2),
            'end_date' => $now->copy()->addDays(5),
            'trial_ends_at' => $now->copy()->addDays(5),
            'grace_period_ends_at' => $now->copy()->addDays(10),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_TRIAL, $this->lifecycleService->evaluateLifecycleState($subTrial));

        // 5. Status = ACTIVE unexpired => ACTIVE
        $subActive = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(10),
            'end_date' => $now->copy()->addDays(20),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $this->lifecycleService->evaluateLifecycleState($subActive));

        // 6. Status = ACTIVE past end_date but within grace_period_ends_at => GRACE_PERIOD
        $subGrace = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(35),
            'end_date' => $now->copy()->subDays(2),
            'grace_period_ends_at' => $now->copy()->addDays(3),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_GRACE_PERIOD, $this->lifecycleService->evaluateLifecycleState($subGrace));

        // 7. Status = ACTIVE past grace_period_ends_at => EXPIRED
        $subExpired = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(40),
            'end_date' => $now->copy()->subDays(7),
            'grace_period_ends_at' => $now->copy()->subDays(2),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_EXPIRED, $this->lifecycleService->evaluateLifecycleState($subExpired));

        // 8. Status = INACTIVE future end_date => SUSPENDED
        $subSuspended = new Subscription([
            'status' => Subscription::INACTIVE,
            'end_date' => $now->copy()->addDays(10),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_SUSPENDED, $this->lifecycleService->evaluateLifecycleState($subSuspended));
    }

    /** @test */
    public function lifecycle_evaluation_is_pure_and_does_not_mutate_records()
    {
        $now = Carbon::now();
        $admin = $this->createUserWithRole(Role::ADMIN, 'pure_eval@example.com');

        $subscription = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => 1,
            'start_date' => $now->copy()->subDays(20),
            'end_date' => $now->copy()->subDays(2),
            'grace_period_ends_at' => $now->copy()->addDays(3),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $evalResult = $this->lifecycleService->evaluateUserLifecycle($admin);

        $this->assertSame(SubscriptionLifecycleService::STATE_GRACE_PERIOD, $evalResult['lifecycle_state']);
        $this->assertTrue($evalResult['is_in_grace']);

        // Assert DB record was not mutated
        $fresh = Subscription::find($subscription->id);
        $this->assertSame(Subscription::ACTIVE, $fresh->status);
        $this->assertSame($subscription->updated_at->timestamp, $fresh->updated_at->timestamp);
    }

    /** @test */
    public function access_service_resolves_correct_modes_and_read_write_flags()
    {
        $superAdmin = $this->createUserWithRole(Role::SUPER_ADMIN, 'super_access@example.com');
        $this->assertSame(SubscriptionAccessService::MODE_FULL_ACCESS, $this->accessService->resolveAccessMode($superAdmin));
        $this->assertTrue($this->accessService->canRead($superAdmin));
        $this->assertTrue($this->accessService->canWrite($superAdmin));

        // Active admin
        $activeAdmin = $this->createUserWithRole(Role::ADMIN, 'active_access@example.com');
        Subscription::create([
            'user_id' => $activeAdmin->id,
            'plan_id' => 1,
            'start_date' => Carbon::now()->subDays(5),
            'end_date' => Carbon::now()->addDays(25),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);
        $this->assertSame(SubscriptionAccessService::MODE_FULL_ACCESS, $this->accessService->resolveAccessMode($activeAdmin));
        $this->assertTrue($this->accessService->canWrite($activeAdmin));
        $this->assertTrue($this->accessService->canRead($activeAdmin));

        // Grace period admin
        $graceAdmin = $this->createUserWithRole(Role::ADMIN, 'grace_access@example.com');
        Subscription::create([
            'user_id' => $graceAdmin->id,
            'plan_id' => 1,
            'start_date' => Carbon::now()->subDays(32),
            'end_date' => Carbon::now()->subDays(2),
            'grace_period_ends_at' => Carbon::now()->addDays(3),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);
        $this->assertSame(SubscriptionAccessService::MODE_GRACE_ACCESS, $this->accessService->resolveAccessMode($graceAdmin));
        $this->assertTrue($this->accessService->canWrite($graceAdmin));
        $this->assertTrue($this->accessService->canRead($graceAdmin));
        $this->assertTrue($this->accessService->isGracePeriod($graceAdmin));

        // Expired admin (read-only access)
        $expiredAdmin = $this->createUserWithRole(Role::ADMIN, 'expired_access@example.com');
        Subscription::create([
            'user_id' => $expiredAdmin->id,
            'plan_id' => 1,
            'start_date' => Carbon::now()->subDays(40),
            'end_date' => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);
        $this->assertSame(SubscriptionAccessService::MODE_READ_ONLY, $this->accessService->resolveAccessMode($expiredAdmin));
        $this->assertTrue($this->accessService->canRead($expiredAdmin));
        $this->assertFalse($this->accessService->canWrite($expiredAdmin));
        $this->assertTrue($this->accessService->isReadOnly($expiredAdmin));

        // Suspended admin (restricted access)
        $suspendedAdmin = $this->createUserWithRole(Role::ADMIN, 'suspended_access@example.com');
        Subscription::create([
            'user_id' => $suspendedAdmin->id,
            'plan_id' => 1,
            'start_date' => Carbon::now()->subDays(10),
            'end_date' => Carbon::now()->addDays(10),
            'status' => Subscription::INACTIVE,
        ]);
        $this->assertSame(SubscriptionAccessService::MODE_RESTRICTED, $this->accessService->resolveAccessMode($suspendedAdmin));
        $this->assertFalse($this->accessService->canRead($suspendedAdmin));
        $this->assertFalse($this->accessService->canWrite($suspendedAdmin));
    }

    /** @test */
    public function trial_service_checks_eligibility_and_prevents_duplicate_trials()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'trial_elig@example.com');
        $cashier = $this->createUserWithRole('cashier', 'cashier_elig@example.com');

        // Cashier is not eligible
        $this->assertFalse($this->trialService->isEligibleForTrial($cashier));

        // Fresh admin is eligible
        $this->assertTrue($this->trialService->isEligibleForTrial($admin));

        // After trial created, admin is no longer eligible
        $plan = Plan::create(['name' => 'Trial Plan', 'price' => 20]);
        $this->trialService->startTrial($admin, $plan, 7);

        $this->assertFalse($this->trialService->isEligibleForTrial($admin));

        // Attempting to start another trial throws DomainException
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("not eligible for a trial");
        $this->trialService->startTrial($admin, $plan, 7);
    }

    /** @test */
    public function trial_service_starts_trial_with_configured_defaults()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'trial_start@example.com');
        $plan = Plan::create(['name' => 'Starter 7-Day', 'price' => 15]);

        $subscription = $this->trialService->startTrial($admin, $plan);

        $this->assertInstanceOf(Subscription::class, $subscription);
        $this->assertSame($admin->id, $subscription->user_id);
        $this->assertSame(Subscription::ACTIVE, $subscription->status);
        $this->assertSame(0, (int) $subscription->is_paid);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertNotNull($subscription->grace_period_ends_at);

        // Verification of audit log
        $this->assertDatabaseHas('subscription_audit_logs', [
            'subscription_id' => $subscription->id,
            'action_type' => SubscriptionAuditService::ACTION_TRIAL_STARTED,
        ]);
    }

    /** @test */
    public function trial_service_grants_trial_days_within_limits_and_rejects_excess()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'grant_trial@example.com');
        $plan = Plan::create(['name' => 'Trial Plan', 'price' => 10]);
        $sub = $this->trialService->startTrial($admin, $plan, 7);

        $originalTrialEnd = Carbon::parse($sub->trial_ends_at);

        // Extend 10 days
        $extended = $this->trialService->grantTrialDays($sub, 10, $admin, 'Special business onboarding extension');
        $newTrialEnd = Carbon::parse($extended->trial_ends_at);

        $this->assertSame(10, (int) round($originalTrialEnd->floatDiffInDays($newTrialEnd)));

        // Reject > 60 days
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("exceeds maximum allowable limit");
        $this->trialService->grantTrialDays($sub, 65, $admin, 'Illegal large extension');
    }

    /** @test */
    public function grace_period_service_calculates_dates_and_detects_state()
    {
        $now = Carbon::now();
        $calculatedGraceEnd = $this->graceService->calculateGracePeriodEnd($now, 5);
        $this->assertSame($now->copy()->addDays(5)->endOfDay()->toDateTimeString(), $calculatedGraceEnd->toDateTimeString());

        $inGraceSub = new Subscription([
            'end_date' => $now->copy()->subDays(2),
            'grace_period_ends_at' => $now->copy()->addDays(3),
        ]);
        $this->assertTrue($this->graceService->isInGracePeriod($inGraceSub));
        $this->assertFalse($this->graceService->hasGracePeriodEnded($inGraceSub));

        $endedGraceSub = new Subscription([
            'end_date' => $now->copy()->subDays(10),
            'grace_period_ends_at' => $now->copy()->subDays(5),
        ]);
        $this->assertFalse($this->graceService->isInGracePeriod($endedGraceSub));
        $this->assertTrue($this->graceService->hasGracePeriodEnded($endedGraceSub));
    }

    /** @test */
    public function grace_period_service_extends_grace_within_limits_and_rejects_excess()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'grace_extend@example.com');
        $sub = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => 1,
            'start_date' => Carbon::now()->subDays(30),
            'end_date' => Carbon::now()->subDays(2),
            'grace_period_ends_at' => Carbon::now()->addDays(3),
            'status' => Subscription::ACTIVE,
        ]);

        $extended = $this->graceService->extendGracePeriod($sub, 7, $admin, 'Payment gateway maintenance window');
        $this->assertTrue(Carbon::parse($extended->grace_period_ends_at)->isFuture());

        // Reject > 30 days
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("exceeds maximum allowable limit");
        $this->graceService->extendGracePeriod($sub, 35, $admin, 'Excessive extension');
    }

    /** @test */
    public function private_offer_service_retrieves_eligible_offers_for_account_owner()
    {
        $owner = $this->createUserWithRole(Role::ADMIN, 'private_owner@example.com');
        $plan = Plan::create(['name' => 'Enterprise Plan', 'price' => 100]);

        $offer = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => 'VIP Partner Discount',
            'offer_code' => 'VIP100',
            'custom_price' => 50,
            'is_active' => true,
            'starts_at' => Carbon::now()->subDays(1),
            'expires_at' => Carbon::now()->addDays(10),
            'max_redemptions' => 10,
            'redemptions_count' => 0,
        ]);

        // Target assigned to owner
        PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id' => $owner->id,
            'status' => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        $offers = $this->offerService->getAvailableOffersForUser($owner);
        $this->assertCount(1, $offers);
        $this->assertSame($offer->id, $offers->first()->id);
        $this->assertTrue($this->offerService->isOfferAvailableForUser($offer, $owner));

        // Other admin without target cannot see it
        $otherAdmin = $this->createUserWithRole(Role::ADMIN, 'other_owner@example.com');
        $this->assertCount(0, $this->offerService->getAvailableOffersForUser($otherAdmin));
        $this->assertFalse($this->offerService->isOfferAvailableForUser($offer, $otherAdmin));
    }

    /** @test */
    public function private_offer_service_assigns_and_revokes_targets_strictly_for_account_owners()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'assign_owner@example.com');
        $cashier = $this->createUserWithRole('cashier', 'assign_cashier@example.com');
        $plan = Plan::create(['name' => 'Offer Plan', 'price' => 50]);

        $offer = PrivatePlanOffer::create([
            'plan_id' => $plan->id,
            'name' => 'Special 20% Off',
            'offer_code' => 'SAVE20',
            'discount_percentage' => 20,
            'is_active' => true,
        ]);

        // Reject assigning to cashier
        try {
            $this->offerService->assignOfferToTargets($offer, [$cashier->id], $admin, 'Invalid target attempt');
            $this->fail('Expected DomainException on cashier assignment was not thrown.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Private offers can only be assigned to Store Admins', $e->getMessage());
        }

        // Assign to Store Admin: OK
        $targets = $this->offerService->assignOfferToTargets($offer, [$admin->id], $admin, 'Approved partner perk');
        $this->assertCount(1, $targets);
        $this->assertSame(PrivatePlanTarget::STATUS_AVAILABLE, $targets[0]->status);

        // Revoke target
        $revoked = $this->offerService->revokeTarget($offer, $admin->id, $admin, 'Partner agreement cancelled');
        $this->assertTrue($revoked);

        $this->assertDatabaseHas('private_plan_targets', [
            'offer_id' => $offer->id,
            'user_id' => $admin->id,
            'status' => PrivatePlanTarget::STATUS_REVOKED,
        ]);
    }

    /** @test */
    public function pricing_service_enforces_fixed_price_precedence_over_percentage_discount()
    {
        $currency = Currency::create(['name' => 'USD', 'code' => 'USD', 'symbol' => '$']);
        $plan = Plan::create(['name' => 'Pro Plan', 'price' => 100, 'currency_id' => $currency->id]);

        // Offer defines BOTH custom_price=40 and discount_percentage=10
        // Expected: custom_price takes precedence ($40, not $90)
        $offer = new PrivatePlanOffer([
            'plan_id' => $plan->id,
            'offer_code' => 'PRECEDENCE_TEST',
            'custom_price' => 40.0,
            'discount_percentage' => 10.0,
            'is_active' => true,
        ]);

        $pricing = $this->pricingService->calculateOfferPrice($plan, $offer);

        $this->assertSame(100.0, $pricing['base_price']);
        $this->assertSame(40.0, $pricing['final_price']);
        $this->assertSame(60.0, $pricing['discount_amount']);
        $this->assertSame('fixed_custom_price', $pricing['applied_rule']);
    }

    /** @test */
    public function pricing_service_calculates_percentage_discount_and_base_price_correctly()
    {
        $currency = Currency::create(['name' => 'USD', 'code' => 'USD', 'symbol' => '$']);
        $plan = Plan::create(['name' => 'Basic Plan', 'price' => 50, 'currency_id' => $currency->id]);

        // 1. Without offer => standard base price
        $standard = $this->pricingService->calculateOfferPrice($plan, null);
        $this->assertSame(50.0, $standard['base_price']);
        $this->assertSame(50.0, $standard['final_price']);
        $this->assertSame(0.0, $standard['discount_amount']);
        $this->assertSame('standard_plan_price', $standard['applied_rule']);

        // 2. With 25% discount => $37.50 final, $12.50 discount
        $offer = new PrivatePlanOffer([
            'plan_id' => $plan->id,
            'offer_code' => 'SAVE25',
            'custom_price' => null,
            'discount_percentage' => 25.0,
            'is_active' => true,
        ]);

        $discounted = $this->pricingService->calculateOfferPrice($plan, $offer);
        $this->assertSame(50.0, $discounted['base_price']);
        $this->assertSame(37.5, $discounted['final_price']);
        $this->assertSame(12.5, $discounted['discount_amount']);
        $this->assertSame('percentage_discount', $discounted['applied_rule']);
    }

    /** @test */
    public function pricing_service_rejects_invalid_inputs()
    {
        $plan = Plan::create(['name' => 'Test Plan', 'price' => 100]);

        // 1. Negative custom price
        $badPriceOffer = new PrivatePlanOffer(['plan_id' => $plan->id, 'custom_price' => -10, 'is_active' => true]);
        try {
            $this->pricingService->calculateOfferPrice($plan, $badPriceOffer);
            $this->fail('Expected negative price rejection.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('cannot be negative', $e->getMessage());
        }

        // 2. Discount percentage > 100
        $badPctOffer = new PrivatePlanOffer(['plan_id' => $plan->id, 'discount_percentage' => 150, 'is_active' => true]);
        try {
            $this->pricingService->calculateOfferPrice($plan, $badPctOffer);
            $this->fail('Expected >100% discount rejection.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('between 0 and 100', $e->getMessage());
        }

        // 3. Expired offer
        $expiredOffer = new PrivatePlanOffer([
            'plan_id' => $plan->id,
            'custom_price' => 20,
            'is_active' => true,
            'expires_at' => Carbon::now()->subDay(),
        ]);
        try {
            $this->pricingService->calculateOfferPrice($plan, $expiredOffer);
            $this->fail('Expected expired offer rejection.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('has expired', $e->getMessage());
        }
    }

    /** @test */
    public function active_subscription_with_pending_renewal_maintains_full_access()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'active_with_pending@example.com');
        $plan = Plan::create(['name' => 'Monthly Standard', 'price' => 50]);

        // 1. Current active subscription (valid for 20 more days)
        $activeSub = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(10),
            'end_date' => Carbon::now()->addDays(20),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'plan_amount' => 50,
            'payable_amount' => 50,
        ]);

        // 2. User submits an offline renewal early (creates newer PENDING record)
        $pendingRenewal = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->addDays(20),
            'end_date' => Carbon::now()->addDays(50),
            'status' => Subscription::PENDING,
            'is_paid' => 0,
            'plan_amount' => 50,
            'payable_amount' => 50,
            'notes' => 'Bank transfer slip attached for next month renewal',
        ]);

        // Governing subscription must be the active one, NOT the pending one
        $governing = $this->lifecycleService->resolveGoverningSubscription($admin->id);
        $this->assertNotNull($governing);
        $this->assertSame($activeSub->id, $governing->id);

        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($admin);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $lifecycle['lifecycle_state']);
        $this->assertSame($activeSub->id, $lifecycle['subscription_id']);
        $this->assertTrue($lifecycle['has_pending_renewal']);
        $this->assertSame($pendingRenewal->id, $lifecycle['pending_renewal_id']);

        // Access mode must remain FULL_ACCESS
        $accessMode = $this->accessService->resolveAccessMode($admin);
        $this->assertSame(SubscriptionAccessService::MODE_FULL_ACCESS, $accessMode);
        $this->assertTrue($this->accessService->canRead($admin));
        $this->assertTrue($this->accessService->canWrite($admin));
    }

    /** @test */
    public function expired_subscription_with_pending_renewal_evaluates_to_pending_payment()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'expired_with_pending@example.com');
        $plan = Plan::create(['name' => 'Monthly Standard', 'price' => 50]);

        // 1. Past expired subscription (grace period ended 5 days ago)
        $expiredSub = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(45),
            'end_date' => Carbon::now()->subDays(15),
            'grace_period_ends_at' => Carbon::now()->subDays(10),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        // 2. User submits renewal after full expiration
        $pendingRenewal = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addDays(30),
            'status' => Subscription::PENDING,
            'is_paid' => 0,
            'notes' => 'Late payment bank transfer slip',
        ]);

        $governing = $this->lifecycleService->resolveGoverningSubscription($admin->id);
        $this->assertNotNull($governing);
        $this->assertSame($pendingRenewal->id, $governing->id);

        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($admin);
        $this->assertSame(SubscriptionLifecycleService::STATE_PENDING_PAYMENT, $lifecycle['lifecycle_state']);
        $this->assertSame($pendingRenewal->id, $lifecycle['subscription_id']);
        $this->assertTrue($lifecycle['has_pending_renewal']);

        // Access mode for pending payment without active subscription is RESTRICTED
        $accessMode = $this->accessService->resolveAccessMode($admin);
        $this->assertSame(SubscriptionAccessService::MODE_RESTRICTED, $accessMode);
        $this->assertFalse($this->accessService->canWrite($admin));
    }

    /** @test */
    public function pending_renewal_without_existing_active_subscription()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'new_pending_only@example.com');
        $plan = Plan::create(['name' => 'Monthly Standard', 'price' => 50]);

        // Initial signup subscription created with status PENDING (e.g. offline bank payment awaiting review)
        $pendingSub = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addDays(30),
            'status' => Subscription::PENDING,
            'is_paid' => 0,
        ]);

        $governing = $this->lifecycleService->resolveGoverningSubscription($admin->id);
        $this->assertSame($pendingSub->id, $governing->id);

        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($admin);
        $this->assertSame(SubscriptionLifecycleService::STATE_PENDING_PAYMENT, $lifecycle['lifecycle_state']);
        $this->assertTrue($lifecycle['has_pending_renewal']);

        $this->assertSame(SubscriptionAccessService::MODE_RESTRICTED, $this->accessService->resolveAccessMode($admin));
    }

    /** @test */
    public function multiple_historical_subscriptions_with_different_statuses_prioritizes_active()
    {
        $admin = $this->createUserWithRole(Role::ADMIN, 'multi_history@example.com');
        $plan = Plan::create(['name' => 'Standard Plan', 'price' => 50]);

        // Sub 1: Older expired subscription
        Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(100),
            'end_date' => Carbon::now()->subDays(70),
            'status' => Subscription::INACTIVE,
            'is_paid' => 1,
        ]);

        // Sub 2: Cancelled / rejected subscription attempt
        Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(70),
            'end_date' => Carbon::now()->subDays(40),
            'status' => Subscription::REJECTED,
            'is_paid' => 0,
        ]);

        // Sub 3: Currently active unexpired subscription
        $activeSub = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(15),
            'end_date' => Carbon::now()->addDays(15),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        // Sub 4: Newer pending renewal
        $pendingRenewal = Subscription::create([
            'user_id' => $admin->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->addDays(15),
            'end_date' => Carbon::now()->addDays(45),
            'status' => Subscription::PENDING,
            'is_paid' => 0,
        ]);

        // Sub 3 must govern!
        $governing = $this->lifecycleService->resolveGoverningSubscription($admin->id);
        $this->assertSame($activeSub->id, $governing->id);

        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($admin);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $lifecycle['lifecycle_state']);
        $this->assertSame($activeSub->id, $lifecycle['subscription_id']);
        $this->assertTrue($lifecycle['has_pending_renewal']);
        $this->assertSame($pendingRenewal->id, $lifecycle['pending_renewal_id']);

        $this->assertSame(SubscriptionAccessService::MODE_FULL_ACCESS, $this->accessService->resolveAccessMode($admin));
        $this->assertTrue($this->accessService->canWrite($admin));
    }
}
