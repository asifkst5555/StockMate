<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PlanLimit;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 4 — Customer Subscription Portal HTTP Feature Tests
 *
 * Tests the 7 new endpoints under /api/account/subscription/
 * Uses SQLite in-memory database (never touches MySQL dev database).
 *
 * Coverage:
 *   P4-01  GET /api/account/subscription — returns lifecycle-enriched data for Account Owner
 *   H6-01  Tenant subusers are denied all customer account subscription endpoints (403)
 *   P4-03  GET /api/account/subscription — requires authentication (401)
 *   P4-04  GET /api/account/subscription/usage — returns tenant-safe quota counts
 *   P4-05  GET /api/account/subscription/plans — only returns is_active=true + is_public=true plans
 *   P4-06  GET /api/account/subscription/plans — private/inactive plans excluded
 *   P4-07  POST /api/account/subscription/validate-offer — valid offer returns pricing
 *   P4-08  POST /api/account/subscription/validate-offer — cashier blocked (403)
 *   P4-09  POST /api/account/subscription/validate-offer — unassigned offer rejected (422)
 *   P4-10  GET /api/account/subscription/history — tenant-isolated history
 *   P4-11  GET /api/account/subscription/history — cross-tenant isolation enforced
 *   P4-12  GET /api/account/subscription/payments — returns payment records
 *   P4-13  POST /api/account/subscription/redeem-offer — cashier blocked (403)
 *   P4-14  GET /api/account/subscription — active + pending renewal = FULL_ACCESS
 */
class SubscriptionCustomerPortalTest extends TestCase
{
    protected User $superAdmin;
    protected User $storeAdminA;
    protected User $storeAdminB;
    protected User $cashierA;
    protected Plan $publicPlan;
    protected Plan $privatePlan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedInitialData();
    }

    // ─── Schema Setup (SQLite in-memory) ─────────────────────────────────────

    protected function createSchemaTables(): void
    {
        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->unsignedBigInteger('role_id');
            });
        }
        if (!Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function ($t) {
                $t->unsignedBigInteger('role_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->index(['model_id', 'model_type']);
            });
        }
        if (!Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
                $t->foreign('permission_id')
                    ->references('id')
                    ->on('permissions')
                    ->onDelete('cascade');
                $t->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_permission_model_type_primary');
            });
        }
        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($t) {
                $t->id();
                $t->string('first_name')->nullable();
                $t->string('last_name')->nullable();
                $t->string('email')->unique();
                $t->string('password')->nullable();
                $t->unsignedBigInteger('role_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->unsignedBigInteger('owner_id')->nullable();
                $t->integer('store_limit_override')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamp('email_verified_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function ($t) {
                $t->id();
                $t->string('name');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('code');
                $t->string('symbol');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function ($t) {
                $t->id();
                $t->string('name');
                $t->double('price')->default(0);
                $t->integer('frequency')->default(2);
                $t->unsignedBigInteger('currency_id')->nullable();
                $t->integer('trial_days')->default(0);
                $t->integer('no_of_stores')->default(1);
                $t->boolean('assign_while_register')->default(false);
                $t->string('tier', 50)->default('standard');
                $t->boolean('is_active')->default(true);
                $t->boolean('is_public')->default(true);
                $t->text('description')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('plan_limits')) {
            Schema::create('plan_limits', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id')->unique();
                $t->integer('max_stores')->default(1);
                $t->integer('max_products')->default(-1);
                $t->integer('max_customers')->default(-1);
                $t->integer('max_suppliers')->default(-1);
                $t->integer('max_monthly_sales')->default(-1);
                $t->integer('max_users')->default(-1);
                $t->integer('max_warehouses')->default(-1);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('plan_features')) {
            Schema::create('plan_features', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id')->unique();
                $t->boolean('inventory_management')->default(true);
                $t->boolean('hrm')->default(false);
                $t->boolean('barcode')->default(true);
                $t->boolean('pos')->default(true);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('plan_id');
                $t->string('plan_name')->nullable();
                $t->dateTime('start_date')->nullable();
                $t->dateTime('end_date')->nullable();
                $t->dateTime('trial_ends_at')->nullable();
                $t->dateTime('grace_period_ends_at')->nullable();
                $t->integer('status')->default(1);
                $t->double('plan_amount')->default(0);
                $t->double('payable_amount')->default(0);
                $t->integer('plan_frequency')->nullable();
                $t->boolean('is_paid')->default(false);
                $t->integer('payment_type')->default(3);
                $t->unsignedBigInteger('transaction_id')->nullable();
                $t->unsignedBigInteger('offer_id')->nullable();
                $t->text('notes')->nullable();
                $t->text('data')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('private_plan_offers')) {
            Schema::create('private_plan_offers', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id');
                $t->string('name', 255);
                $t->string('offer_code', 64)->nullable()->index();
                $t->double('custom_price')->nullable();
                $t->double('discount_percentage')->nullable();
                $t->unsignedInteger('max_redemptions')->nullable();
                $t->unsignedInteger('redemptions_count')->default(0);
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('private_plan_targets')) {
            Schema::create('private_plan_targets', function ($t) {
                $t->id();
                $t->unsignedBigInteger('offer_id');
                $t->unsignedBigInteger('user_id');
                $t->string('tenant_id', 255)->nullable();
                $t->timestamp('redeemed_at')->nullable();
                $t->string('status', 32)->default('available');
                $t->timestamps();
                $t->unique(['offer_id', 'user_id']);
            });
        }
        if (!Schema::hasTable('transactions')) {
            Schema::create('transactions', function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->string('transaction_id')->nullable();
                $t->string('provider_payment_intent_id')->nullable();
                $t->double('amount')->default(0);
                $t->string('type')->nullable();
                $t->integer('status')->default(0);
                $t->json('meta')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('products')) {
            Schema::create('products', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('customers')) {
            Schema::create('customers', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('warehouses')) {
            Schema::create('warehouses', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('sales')) {
            Schema::create('sales', function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('subscription_audit_logs')) {
            Schema::create('subscription_audit_logs', function ($t) {
                $t->id();
                $t->unsignedBigInteger('subscription_id')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('performed_by')->nullable();
                $t->string('action_type');
                $t->json('previous_state')->nullable();
                $t->json('new_state')->nullable();
                $t->text('reason')->nullable();
                $t->string('ip_address')->nullable();
                $t->text('user_agent')->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('sadmin_settings')) {
            Schema::create('sadmin_settings', function ($t) {
                $t->id();
                $t->string('key');
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }
    }

    // ─── Seed ────────────────────────────────────────────────────────────────

    protected function seedInitialData(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['guard_name' => 'web']);
        $adminRole      = Role::firstOrCreate(['name' => Role::ADMIN],       ['guard_name' => 'web']);
        $cashierRole    = Role::firstOrCreate(['name' => 'cashier'],         ['guard_name' => 'web']);

        $currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->publicPlan = Plan::create([
            'name'        => 'Professional Plan',
            'price'       => 49.99,
            'frequency'   => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'tier'        => Plan::TIER_PROFESSIONAL,
            'is_active'   => true,
            'is_public'   => true,
        ]);

        $this->privatePlan = Plan::create([
            'name'        => 'Enterprise Plan (Private)',
            'price'       => 199.99,
            'frequency'   => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'tier'        => 'enterprise',
            'is_active'   => true,
            'is_public'   => false,  // NOT public
        ]);

        $this->superAdmin = User::create([
            'first_name'        => 'Super',
            'last_name'         => 'Admin',
            'email'             => 'superadmin@test.local',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $superAdminRole->id,
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->storeAdminA = User::create([
            'first_name'        => 'Owner',
            'last_name'         => 'Alpha',
            'email'             => 'owner_alpha@test.local',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_alpha',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminA->roles()->attach($adminRole->id);

        $this->storeAdminB = User::create([
            'first_name'        => 'Owner',
            'last_name'         => 'Beta',
            'email'             => 'owner_beta@test.local',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_beta',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminB->roles()->attach($adminRole->id);

        // Cashier belongs to tenant_alpha (sub-user of storeAdminA)
        $this->cashierA = User::create([
            'first_name'        => 'Cashier',
            'last_name'         => 'Alpha',
            'email'             => 'cashier_alpha@test.local',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $cashierRole->id,
            'tenant_id'         => 'tenant_alpha',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);

        // Store for tenant_alpha owned by storeAdminA
        Store::create([
            'name'      => 'Alpha Store',
            'user_id'   => $this->storeAdminA->id,
            'tenant_id' => 'tenant_alpha',
        ]);
    }

    // ─── Tests ───────────────────────────────────────────────────────────────

    /**
     * P4-01: Account Owner gets lifecycle-enriched subscription data
     */
    public function test_account_owner_gets_lifecycle_enriched_subscription(): void
    {
        // Create an active subscription for storeAdminA
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'plan_name'  => $this->publicPlan->name,
            'start_date' => Carbon::now()->subDays(5),
            'end_date'   => Carbon::now()->addDays(25),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $data = $response->json('data');
        $this->assertArrayHasKey('lifecycle_state', $data);
        $this->assertArrayHasKey('access_mode', $data);
        $this->assertArrayHasKey('days_remaining', $data);
        $this->assertEquals('ACTIVE', $data['lifecycle_state']);
        $this->assertEquals('FULL_ACCESS', $data['access_mode']);
        $this->assertTrue($data['is_owner']);
    }

    /**
     * H6: Tenant subusers cannot read account-owner subscription data.
     */
    public function test_cashier_is_forbidden_from_all_customer_subscription_read_endpoints(): void
    {
        Subscription::create([
            'user_id'     => $this->storeAdminA->id,
            'plan_id'     => $this->publicPlan->id,
            'plan_name'   => $this->publicPlan->name,
            'start_date'  => Carbon::now()->subDays(3),
            'end_date'    => Carbon::now()->addDays(27),
            'status'      => Subscription::ACTIVE,
            'plan_amount' => 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        foreach ([
            '/api/account/subscription',
            '/api/account/subscription/usage',
            '/api/account/subscription/plans',
            '/api/account/subscription/history',
            '/api/account/subscription/payments',
            '/api/subscriptions',
            '/api/plans',
            '/api/current-plan',
            '/api/compare/' . $this->publicPlan->id,
            '/api/subscription/payment-methods',
        ] as $uri) {
            $this->actingAs($this->cashierA, 'sanctum')->getJson($uri)->assertForbidden();
        }

        $this->actingAs($this->cashierA, 'sanctum')
            ->getJson('/api/account/subscription/history?user_id=' . $this->storeAdminA->id . '&store_id=1')
            ->assertForbidden();

        $this->actingAs($this->cashierA, 'sanctum')
            ->getJson('/api/account/subscription/payments?user_id=' . $this->storeAdminA->id . '&store_id=1')
            ->assertForbidden();
    }

    public function test_cashier_is_forbidden_from_private_offer_validation_and_redemption(): void
    {
        $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/validate-offer', ['offer_code' => 'ANY'])
            ->assertForbidden();

        $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code' => 'ANY',
                'payment_type' => Subscription::TYPE_MANUAL,
                'user_id' => $this->storeAdminA->id,
                'store_id' => 1,
            ])
            ->assertForbidden();
    }

    public function test_cashier_is_forbidden_from_legacy_subscription_management_and_payment_sessions(): void
    {
        foreach ([
            ['POST', '/api/subscription', ['plan_id' => $this->publicPlan->id, 'payment_type' => Subscription::TYPE_MANUAL]],
            ['POST', '/api/stripe/generate-session', ['plan_id' => $this->publicPlan->id]],
            ['POST', '/api/paypal/generate-session', ['plan_id' => $this->publicPlan->id]],
            ['POST', '/api/razorpay/generate-session', ['plan_id' => $this->publicPlan->id]],
            ['POST', '/api/paystack/generate-session', ['plan_id' => $this->publicPlan->id]],
        ] as [$method, $uri, $payload]) {
            $this->actingAs($this->cashierA, 'sanctum')->json($method, $uri, $payload)->assertForbidden();
        }
    }

    /**
     * P4-03: Unauthenticated request returns 401
     */
    public function test_unauthenticated_request_returns_401(): void
    {
        foreach ([
            '/api/account/subscription',
            '/api/account/subscription/usage',
            '/api/account/subscription/plans',
            '/api/account/subscription/history',
            '/api/account/subscription/payments',
            '/api/subscriptions',
            '/api/plans',
            '/api/current-plan',
            '/api/compare/' . $this->publicPlan->id,
        ] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }

        $this->postJson('/api/account/subscription/validate-offer', ['offer_code' => 'ANY'])->assertUnauthorized();
        $this->postJson('/api/account/subscription/redeem-offer', [])->assertUnauthorized();
    }

    public function test_super_admin_retains_account_subscription_read_access(): void
    {
        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/account/subscription')
            ->assertOk();

        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/account/subscription/plans')
            ->assertOk();
    }

    /**
     * P4-04: Usage metrics returns tenant-safe quota counts
     */
    public function test_usage_metrics_returns_tenant_safe_counts(): void
    {
        // Seed some products for tenant_alpha
        \DB::table('products')->insert([
            ['name' => 'Product A', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Product B', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
        ]);
        // Seed product for different tenant (should NOT be counted)
        \DB::table('products')->insert([
            ['name' => 'Other Tenant Product', 'tenant_id' => 'tenant_beta', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Create subscription for storeAdminA
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(1),
            'end_date'   => Carbon::now()->addDays(29),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/usage');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertArrayHasKey('quotas', $data);
        // Only tenant_alpha products should count (2, not 3)
        $this->assertEquals(2, $data['quotas']['products']['used']);
        // tenant_beta's product excluded
        $this->assertNotEquals(3, $data['quotas']['products']['used']);
    }

    /**
     * P4-05: Public plan catalog only returns is_active=true AND is_public=true plans
     */
    public function test_public_plan_catalog_filters_active_and_public_only(): void
    {
        // Create an inactive plan (should be excluded)
        Plan::create([
            'name'      => 'Inactive Plan',
            'price'     => 9.99,
            'frequency' => Plan::MONTHLY,
            'is_active' => false,
            'is_public' => true,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/plans');

        $response->assertStatus(200);
        $plans = $response->json('data');

        // Only the original publicPlan should appear (private + inactive excluded)
        foreach ($plans as $plan) {
            $this->assertTrue($plan['is_active'], "Plan {$plan['name']} should be active");
            $this->assertTrue($plan['is_public'], "Plan {$plan['name']} should be public");
        }

        // privatePlan should NOT be in the catalog
        $planNames = array_column($plans, 'name');
        $this->assertNotContains('Enterprise Plan (Private)', $planNames);
        $this->assertNotContains('Inactive Plan', $planNames);
    }

    /**
     * P4-06: Private plan is excluded from public catalog
     */
    public function test_private_plan_excluded_from_public_catalog(): void
    {
        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/plans');

        $response->assertStatus(200);
        $plans = $response->json('data');
        $planNames = array_column($plans, 'name');

        $this->assertNotContains($this->privatePlan->name, $planNames);
    }

    /**
     * P4-07: Valid assigned offer validates correctly with pricing breakdown
     */
    public function test_valid_assigned_offer_validates_with_pricing(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id'      => $this->publicPlan->id,
            'name'         => 'VIP Discount 2026',
            'offer_code'   => 'VIP2026',
            'custom_price' => 25.00,
            'is_active'    => true,
        ]);

        PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id'  => $this->storeAdminA->id,
            'status'   => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/validate-offer', [
                'offer_code' => 'VIP2026',
            ]);

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertEquals('VIP2026', $data['offer_code']);
        $this->assertArrayHasKey('pricing', $data);
        $this->assertEquals(25.00, $data['pricing']['final_price']);
        $this->assertEquals('fixed_custom_price', $data['pricing']['applied_rule']);
    }

    /**
     * P4-08: Cashier (sub-user) cannot validate private offers — blocked with 403
     */
    public function test_cashier_blocked_from_validate_offer(): void
    {
        $response = $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/validate-offer', [
                'offer_code' => 'SOMEOFFERCODE',
            ]);

        $response->assertStatus(403);
    }

    /**
     * P4-09: Unassigned offer code returns 422 (not available for this user)
     */
    public function test_unassigned_offer_rejected_for_non_target_user(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id'    => $this->publicPlan->id,
            'name'       => 'Beta Owner Only Offer',
            'offer_code' => 'BETA_ONLY',
            'custom_price'=> 15.00,
            'is_active'  => true,
        ]);

        // Assigned to storeAdminB, NOT storeAdminA
        PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id'  => $this->storeAdminB->id,
            'status'   => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        // storeAdminA tries to use it — should be rejected
        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/validate-offer', [
                'offer_code' => 'BETA_ONLY',
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
    }

    /**
     * P4-10: Subscription history is tenant-isolated (Account Owner only sees own records)
     */
    public function test_subscription_history_is_tenant_isolated(): void
    {
        // Alpha subscriptions
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(60),
            'end_date'   => Carbon::now()->subDays(30),
            'status'     => Subscription::INACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(29),
            'end_date'   => Carbon::now()->addDays(1),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        // Beta subscription (different tenant — must NOT appear)
        Subscription::create([
            'user_id'    => $this->storeAdminB->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(10),
            'end_date'   => Carbon::now()->addDays(20),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/history');

        $response->assertStatus(200);
        $data = $response->json('data.data');

        // Only alpha's 2 subscriptions should appear
        $this->assertCount(2, $data);
        // All returned subscriptions belong to storeAdminA's context
        foreach ($data as $sub) {
            $this->assertEquals($this->publicPlan->name, $sub['plan_name']);
        }
    }

    /**
     * P4-11: Cross-tenant isolation — storeAdminB cannot see storeAdminA's history
     */
    public function test_cross_tenant_history_isolation(): void
    {
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(10),
            'end_date'   => Carbon::now()->addDays(20),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        // Beta admin requesting history — must only see their own (0 records)
        $response = $this->actingAs($this->storeAdminB, 'sanctum')
            ->getJson('/api/account/subscription/history');

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertCount(0, $data);
    }

    /**
     * P4-12: Payment history returns read-only transaction records for owner
     */
    public function test_payment_history_returns_owner_transactions(): void
    {
        Transaction::create([
            'user_id'        => $this->storeAdminA->id,
            'tenant_id'      => 'tenant_alpha',
            'transaction_id' => 'TXN_ALPHA_001',
            'amount'         => 49.99,
            'type'           => 'manual',
            'status'         => Transaction::PAID,
        ]);
        // Beta transaction — should not appear
        Transaction::create([
            'user_id'        => $this->storeAdminB->id,
            'tenant_id'      => 'tenant_beta',
            'transaction_id' => 'TXN_BETA_001',
            'amount'         => 99.99,
            'type'           => 'manual',
            'status'         => Transaction::PAID,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/payments');

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertCount(1, $data);
        $this->assertEquals('TXN_ALPHA_001', $data[0]['transaction_id']);
    }

    /**
     * P4-13: Cashier cannot redeem private offers — blocked with 403
     */
    public function test_cashier_blocked_from_redeem_offer(): void
    {
        $response = $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code'   => 'SOMEOFFERCODE',
                'payment_type' => Subscription::TYPE_MANUAL,
            ]);

        $response->assertStatus(403);
    }

    /**
     * P4-14: Active subscription + pending renewal = lifecycle ACTIVE + access FULL_ACCESS
     * (Verifies the Phase 2 pending-renewal precedence fix is in place)
     */
    public function test_active_subscription_with_pending_renewal_gives_full_access(): void
    {
        // Active subscription (not yet expired)
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->subDays(5),
            'end_date'   => Carbon::now()->addDays(25),
            'status'     => Subscription::ACTIVE,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        // Pending renewal (must NOT downgrade to PENDING_PAYMENT while active sub exists)
        Subscription::create([
            'user_id'    => $this->storeAdminA->id,
            'plan_id'    => $this->publicPlan->id,
            'start_date' => Carbon::now()->addDays(25),
            'end_date'   => Carbon::now()->addDays(55),
            'status'     => Subscription::PENDING,
            'plan_amount'=> 49.99,
            'payment_type'=> Subscription::TYPE_MANUAL,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertEquals('ACTIVE', $data['lifecycle_state']);
        $this->assertEquals('FULL_ACCESS', $data['access_mode']);
        $this->assertTrue($data['has_pending_renewal']);
    }

    /**
     * P4-15: Account Owner can redeem an assigned private offer end-to-end
     * Verifies offer_id, payable_amount, target status, redemptions_count, audit log, and replay block.
     */
    public function test_account_owner_can_redeem_assigned_offer_and_cannot_replay(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id'         => $this->publicPlan->id,
            'name'            => 'VIP Offer 2026',
            'offer_code'      => 'REDEEMVIP2026',
            'custom_price'    => 25.00,
            'max_redemptions' => 1,
            'is_active'       => true,
        ]);

        PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id'  => $this->storeAdminA->id,
            'status'   => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code'   => 'REDEEMVIP2026',
                'payment_type' => Subscription::TYPE_MANUAL,
                'notes'        => 'Bank transfer ref #1234',
            ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('subscriptions', [
            'user_id'        => $this->storeAdminA->id,
            'plan_id'        => $this->publicPlan->id,
            'offer_id'       => $offer->id,
            'payable_amount' => 25.00,
            'status'         => Subscription::PENDING,
        ]);

        $this->assertDatabaseHas('private_plan_targets', [
            'offer_id' => $offer->id,
            'user_id'  => $this->storeAdminA->id,
            'status'   => PrivatePlanTarget::STATUS_REDEEMED,
        ]);

        $this->assertEquals(1, $offer->fresh()->redemptions_count);

        $this->assertDatabaseHas('subscription_audit_logs', [
            'user_id'     => $this->storeAdminA->id,
            'action_type' => 'offer_redeemed',
        ]);

        // Replay must be rejected (422)
        $replay = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code'   => 'REDEEMVIP2026',
                'payment_type' => Subscription::TYPE_MANUAL,
            ]);

        $replay->assertStatus(422);
    }

    /**
     * P4-16: Paid private offer cannot be redeemed with TYPE_FREE (422)
     */
    public function test_paid_offer_cannot_be_redeemed_as_free(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id'      => $this->publicPlan->id,
            'name'         => 'Paid Discount Offer',
            'offer_code'   => 'PAIDONLY2026',
            'custom_price' => 19.99,
            'is_active'    => true,
        ]);

        PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id'  => $this->storeAdminA->id,
            'status'   => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code'   => 'PAIDONLY2026',
                'payment_type' => Subscription::TYPE_FREE,
            ]);

        $response->assertStatus(422);
    }

    /**
     * P4-17: Subscription lifecycle states (TRIAL, EXPIRED, SUSPENDED, CANCELLED) map to expected access modes
     */
    public function test_subscription_lifecycle_states_and_access_modes(): void
    {
        // 1. TRIAL -> FULL_ACCESS
        $sub = Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'start_date'   => Carbon::now()->subDays(1),
            'end_date'     => Carbon::now()->addDays(6),
            'trial_ends_at'=> Carbon::now()->addDays(6),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 0,
            'payment_type' => Subscription::TYPE_FREE,
        ]);

        $resTrial = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/account/subscription');
        $resTrial->assertStatus(200);
        $this->assertEquals('TRIAL', $resTrial->json('data.lifecycle_state'));
        $this->assertEquals('FULL_ACCESS', $resTrial->json('data.access_mode'));
        $this->assertTrue($resTrial->json('data.is_trial'));

        // 2. EXPIRED (past end_date & past grace) -> READ_ONLY
        $sub->update([
            'trial_ends_at'        => null,
            'end_date'             => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5),
            'status'               => Subscription::ACTIVE,
        ]);

        $resExpired = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/account/subscription');
        $resExpired->assertStatus(200);
        $this->assertEquals('EXPIRED', $resExpired->json('data.lifecycle_state'));
        $this->assertEquals('READ_ONLY', $resExpired->json('data.access_mode'));

        // 3. SUSPENDED (INACTIVE + future end_date) -> RESTRICTED
        $sub->update([
            'end_date'             => Carbon::now()->addDays(15),
            'grace_period_ends_at' => null,
            'status'               => Subscription::INACTIVE,
        ]);

        $resSuspended = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/account/subscription');
        $resSuspended->assertStatus(200);
        $this->assertEquals('SUSPENDED', $resSuspended->json('data.lifecycle_state'));
        $this->assertEquals('RESTRICTED', $resSuspended->json('data.access_mode'));

        // 4. CANCELLED (REJECTED) -> RESTRICTED
        $sub->update([
            'status' => Subscription::REJECTED,
        ]);

        $resCancelled = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/account/subscription');
        $resCancelled->assertStatus(200);
        $this->assertEquals('CANCELLED', $resCancelled->json('data.lifecycle_state'));
        $this->assertEquals('RESTRICTED', $resCancelled->json('data.access_mode'));
    }

    /**
     * P4-18: Multi-store Account Owner usage aggregates across all owned stores
     */
    public function test_multistore_owner_usage_aggregates_all_owned_stores(): void
    {
        Store::create([
            'name'      => 'Alpha Branch 2',
            'user_id'   => $this->storeAdminA->id,
            'tenant_id' => 'tenant_alpha_2',
        ]);

        \DB::table('products')->insert([
            ['name' => 'Branch 1 Prod', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Branch 2 Prod', 'tenant_id' => 'tenant_alpha_2', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'start_date'   => Carbon::now()->subDays(1),
            'end_date'     => Carbon::now()->addDays(29),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/usage');

        $response->assertStatus(200);
        $this->assertEquals(2, $response->json('data.quotas.stores.used'));
        $this->assertEquals(2, $response->json('data.quotas.products.used'));
    }

    /**
     * P4-19: IDOR query parameter tampering (?user_id=) cannot expose another tenant's history or payments
     */
    public function test_idor_user_id_param_cannot_leak_other_tenant_data(): void
    {
        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'start_date'   => Carbon::now()->subDays(5),
            'end_date'     => Carbon::now()->addDays(25),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        Transaction::create([
            'user_id'        => $this->storeAdminA->id,
            'tenant_id'      => 'tenant_alpha',
            'transaction_id' => 'TXN_SECRET_ALPHA',
            'amount'         => 49.99,
            'type'           => 'manual',
            'status'         => Transaction::PAID,
        ]);

        // storeAdminB tries ?user_id=<storeAdminA->id>
        $historyRes = $this->actingAs($this->storeAdminB, 'sanctum')
            ->getJson('/api/account/subscription/history?user_id=' . $this->storeAdminA->id);
        $historyRes->assertStatus(200);
        $this->assertCount(0, $historyRes->json('data.data'));

        $paymentsRes = $this->actingAs($this->storeAdminB, 'sanctum')
            ->getJson('/api/account/subscription/payments?user_id=' . $this->storeAdminA->id);
        $paymentsRes->assertStatus(200);
        $this->assertCount(0, $paymentsRes->json('data.data'));
    }

    /**
     * P4-20 (SEC-P4-02 Positive): Account Owner can create manual subscription via POST /api/subscription
     * and client-supplied user_id spoofing is ignored.
     */
    public function test_account_owner_can_create_manual_subscription_and_user_id_cannot_be_spoofed(): void
    {
        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id'      => $this->publicPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
                'user_id'      => $this->storeAdminB->id, // spoof attempt
                'notes'        => 'Legitimate owner manual request',
            ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('subscriptions', [
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'status'       => Subscription::PENDING,
        ]);

        $this->assertDatabaseMissing('subscriptions', [
            'user_id' => $this->storeAdminB->id,
            'plan_id' => $this->publicPlan->id,
        ]);
    }

    /**
     * P4-21 (SEC-P4-02 Positive): Account Owner can activate a free ($0) plan via POST /api/subscription
     */
    public function test_account_owner_can_activate_free_plan_via_legacy_endpoint(): void
    {
        $freePlan = Plan::create([
            'name'      => 'Free Starter Plan',
            'price'     => 0,
            'frequency' => Plan::MONTHLY,
            'is_active' => true,
            'is_public' => true,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id'      => $freePlan->id,
                'payment_type' => Subscription::TYPE_FREE,
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('subscriptions', [
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $freePlan->id,
            'payment_type' => Subscription::TYPE_FREE,
            'status'       => Subscription::ACTIVE,
        ]);
    }

    /**
     * P4-22 (SEC-P4-02 Negative): Sub-user (cashier) is blocked from POST /api/subscription (403)
     */
    public function test_cashier_blocked_from_legacy_create_subscription(): void
    {
        $response = $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id'      => $this->publicPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
            ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('subscriptions', [
            'user_id' => $this->cashierA->id,
        ]);
    }

    /**
     * P4-23 (SEC-P4-02 Negative): Account Owner cannot attach another tenant's store IDs (403)
     */
    public function test_account_owner_cannot_attach_other_tenant_store_in_create_subscription(): void
    {
        $betaStore = Store::create([
            'name'      => 'Beta Store',
            'user_id'   => $this->storeAdminB->id,
            'tenant_id' => 'tenant_beta',
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id'      => $this->publicPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
                'stores'       => [$betaStore->id],
            ]);

        $response->assertStatus(403);
    }

    /**
     * P4-24 (SEC-P4-02 Negative): Inactive plan cannot be selected via POST /api/subscription (422)
     */
    public function test_inactive_plan_rejected_in_legacy_create_subscription(): void
    {
        $inactivePlan = Plan::create([
            'name'      => 'Archived Plan',
            'price'     => 19.99,
            'frequency' => Plan::MONTHLY,
            'is_active' => false,
            'is_public' => false,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id'      => $inactivePlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
            ]);

        $response->assertStatus(422);
    }

    /**
     * P4-25 (BUG-5F-01): History endpoint paginates page 2 accurately with ?page=2&per_page=1
     */
    public function test_subscription_history_pagination_returns_page_2(): void
    {
        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'start_date'   => Carbon::now()->subDays(60),
            'end_date'     => Carbon::now()->subDays(30),
            'status'       => Subscription::INACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);
        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->publicPlan->id,
            'start_date'   => Carbon::now()->subDays(29),
            'end_date'     => Carbon::now()->addDays(1),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        $page2 = $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/account/subscription/history?per_page=1&page=2');

        $page2->assertStatus(200);
        $this->assertEquals(2, $page2->json('data.current_page'));
        $this->assertEquals(2, $page2->json('data.last_page'));
        $this->assertCount(1, $page2->json('data.data'));
    }

    /**
     * P4-26 (BUG-5F-02): Zero-price (100% discount) private offer activates immediately via TYPE_FREE (0)
     */
    public function test_zero_price_private_offer_activates_immediately_with_type_free(): void
    {
        $freeOffer = PrivatePlanOffer::create([
            'plan_id'             => $this->publicPlan->id,
            'name'                => '100% Free VIP Offer',
            'offer_code'          => 'FREEVIP100',
            'discount_percentage' => 100,
            'is_active'           => true,
        ]);

        PrivatePlanTarget::create([
            'offer_id' => $freeOffer->id,
            'user_id'  => $this->storeAdminA->id,
            'status'   => PrivatePlanTarget::STATUS_AVAILABLE,
        ]);

        $response = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/account/subscription/redeem-offer', [
                'offer_code'   => 'FREEVIP100',
                'payment_type' => Subscription::TYPE_FREE,
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('subscriptions', [
            'user_id'        => $this->storeAdminA->id,
            'plan_id'        => $this->publicPlan->id,
            'offer_id'       => $freeOffer->id,
            'payable_amount' => 0.0,
            'payment_type'   => Subscription::TYPE_FREE,
            'status'         => Subscription::ACTIVE,
        ]);
    }
}
