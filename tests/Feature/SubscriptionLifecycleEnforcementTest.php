<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 5A — Lifecycle-Aware CheckSubscription Middleware HTTP Feature Tests
 *
 * Uses SQLite in-memory database (never touches MySQL dev database).
 */
class SubscriptionLifecycleEnforcementTest extends TestCase
{
    protected User $superAdmin;
    protected User $storeAdminA;
    protected User $storeAdminB;
    protected User $cashierA;
    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedInitialData();
        $this->registerTestRoutes();
    }

    protected function registerTestRoutes(): void
    {
        Route::middleware(['auth:sanctum', 'check_subscription'])->group(function () {
            Route::get('/api/test-business-read', fn () => response()->json(['ok' => true]));
            Route::post('/api/test-business-write', fn () => response()->json(['ok' => true]));
            Route::put('/api/test-business-update', fn () => response()->json(['ok' => true]));
            Route::delete('/api/test-business-delete', fn () => response()->json(['ok' => true]));

            // Simulate exempted GET and renewal routes even if wrapped in check_subscription
            Route::get('/api/config', fn () => response()->json(['config' => true]));
            Route::get('/api/languages', fn () => response()->json(['languages' => true]));
            Route::get('/api/account/subscription/test-exempt', fn () => response()->json(['portal' => true]));
            Route::post('/api/subscription', fn () => response()->json(['renewed' => true]));
        });
    }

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
                $t->index(['model_id', 'model_type']);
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
                $t->boolean('is_paid')->default(false);
                $t->integer('payment_type')->default(3);
                $t->unsignedBigInteger('offer_id')->nullable();
                $t->timestamps();
            });
        }
    }

    protected function seedInitialData(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['guard_name' => 'web']);
        $adminRole      = Role::firstOrCreate(['name' => Role::ADMIN],       ['guard_name' => 'web']);
        $cashierRole    = Role::firstOrCreate(['name' => 'cashier'],         ['guard_name' => 'web']);

        $currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->plan = Plan::create([
            'name'        => 'Pro Plan',
            'price'       => 49.99,
            'frequency'   => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'tier'        => Plan::TIER_PROFESSIONAL,
            'is_active'   => true,
            'is_public'   => true,
        ]);

        $this->superAdmin = User::create([
            'first_name'        => 'Super',
            'last_name'         => 'Admin',
            'email'             => 'superadmin@p5a.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $superAdminRole->id,
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->storeAdminA = User::create([
            'first_name'        => 'Owner',
            'last_name'         => 'Alpha',
            'email'             => 'alpha@p5a.test',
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
            'email'             => 'beta@p5a.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_beta',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminB->roles()->attach($adminRole->id);

        $this->cashierA = User::create([
            'first_name'        => 'Cashier',
            'last_name'         => 'Alpha',
            'email'             => 'cashier@p5a.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $cashierRole->id,
            'tenant_id'         => 'tenant_alpha',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);

        Store::create([
            'name'      => 'Alpha Store',
            'user_id'   => $this->storeAdminA->id,
            'tenant_id' => 'tenant_alpha',
        ]);
    }

    // ─── Tests ───────────────────────────────────────────────────────────────

    public function test_unauthenticated_request_returns_401(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        $this->getJson('/api/test-business-read')->assertStatus(401);
    }

    public function test_super_admin_bypasses_lifecycle_enforcement(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(200);

        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(200);
    }

    public function test_trial_state_grants_full_access(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'       => $this->storeAdminA->id,
            'plan_id'       => $this->plan->id,
            'start_date'    => Carbon::now()->subDay(),
            'end_date'      => Carbon::now()->addDays(6),
            'trial_ends_at' => Carbon::now()->addDays(6),
            'status'        => Subscription::ACTIVE,
            'plan_amount'   => 0,
            'payment_type'  => Subscription::TYPE_FREE,
        ]);

        $get = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/test-business-read');
        $get->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'FULL_ACCESS')
            ->assertHeader('X-Subscription-Lifecycle-State', 'TRIAL');

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(200);
    }

    public function test_active_state_grants_full_access(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->plan->id,
            'start_date'   => Carbon::now()->subDays(5),
            'end_date'     => Carbon::now()->addDays(25),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'FULL_ACCESS')
            ->assertHeader('X-Subscription-Lifecycle-State', 'ACTIVE');

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(200);
    }

    public function test_grace_period_state_grants_grace_access(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'              => $this->storeAdminA->id,
            'plan_id'              => $this->plan->id,
            'start_date'           => Carbon::now()->subDays(32),
            'end_date'             => Carbon::now()->subDays(2),
            'grace_period_ends_at' => Carbon::now()->addDays(3),
            'status'               => Subscription::ACTIVE,
            'plan_amount'          => 49.99,
            'payment_type'         => Subscription::TYPE_MANUAL,
        ]);

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'GRACE_ACCESS')
            ->assertHeader('X-Subscription-Lifecycle-State', 'GRACE_PERIOD');

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'GRACE_ACCESS');
    }

    public function test_expired_state_enforces_read_only_and_preserves_renewal(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'              => $this->storeAdminA->id,
            'plan_id'              => $this->plan->id,
            'start_date'           => Carbon::now()->subDays(40),
            'end_date'             => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5),
            'status'               => Subscription::ACTIVE,
            'plan_amount'          => 49.99,
            'payment_type'         => Subscription::TYPE_MANUAL,
        ]);

        // GET allowed in READ_ONLY
        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'READ_ONLY')
            ->assertHeader('X-Subscription-Lifecycle-State', 'EXPIRED');

        // POST / PUT / DELETE blocked with structured 403
        foreach (['postJson' => '/api/test-business-write', 'putJson' => '/api/test-business-update', 'deleteJson' => '/api/test-business-delete'] as $method => $uri) {
            $res = $this->actingAs($this->storeAdminA, 'sanctum')->{$method}($uri);
            $res->assertStatus(403)
                ->assertJson([
                    'error'           => true,
                    'error_code'      => 'SUBSCRIPTION_READ_ONLY',
                    'access_mode'     => 'READ_ONLY',
                    'lifecycle_state' => 'EXPIRED',
                ]);
        }

        // Renewal route remains accessible
        $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/subscription')
            ->assertStatus(200);
    }

    public function test_suspended_state_enforces_restricted_and_preserves_exempt_and_recovery_routes(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->plan->id,
            'start_date'   => Carbon::now()->subDays(5),
            'end_date'     => Carbon::now()->addDays(25),
            'status'       => Subscription::INACTIVE, // SUSPENDED
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        // Business GET & POST blocked with SUBSCRIPTION_RESTRICTED
        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(403)
            ->assertJson([
                'error'           => true,
                'error_code'      => 'SUBSCRIPTION_RESTRICTED',
                'access_mode'     => 'RESTRICTED',
                'lifecycle_state' => 'SUSPENDED',
            ]);

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(403)
            ->assertJson([
                'error_code'  => 'SUBSCRIPTION_RESTRICTED',
                'access_mode' => 'RESTRICTED',
            ]);

        // Exempt config/language/portal/renewal routes remain accessible
        $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/config')->assertStatus(200);
        $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/languages')->assertStatus(200);
        $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/account/subscription/test-exempt')->assertStatus(200);
        $this->actingAs($this->storeAdminA, 'sanctum')->postJson('/api/subscription')->assertStatus(200);
    }

    public function test_cancelled_state_enforces_restricted(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->plan->id,
            'start_date'   => Carbon::now()->subDays(5),
            'end_date'     => Carbon::now()->addDays(25),
            'status'       => Subscription::REJECTED, // CANCELLED
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(403)
            ->assertJson([
                'error_code'      => 'SUBSCRIPTION_RESTRICTED',
                'access_mode'     => 'RESTRICTED',
                'lifecycle_state' => 'CANCELLED',
            ]);
    }

    public function test_feature_flag_off_preserves_legacy_binary_behavior(): void
    {
        config(['subscription.enforce_lifecycle_access' => false]);

        // Expired subscription with grace period: legacy mode blocks even GET (no grace, no READ_ONLY)
        Subscription::create([
            'user_id'              => $this->storeAdminA->id,
            'plan_id'              => $this->plan->id,
            'start_date'           => Carbon::now()->subDays(32),
            'end_date'             => Carbon::now()->subDays(2),
            'grace_period_ends_at' => Carbon::now()->addDays(3),
            'status'               => Subscription::ACTIVE,
            'plan_amount'          => 49.99,
            'payment_type'         => Subscription::TYPE_MANUAL,
        ]);

        $res = $this->actingAs($this->storeAdminA, 'sanctum')->getJson('/api/test-business-read');
        $res->assertStatus(403)
            ->assertExactJson([
                'error'   => true,
                'message' => 'You must have an active subscription to access this resource.',
            ]);
    }

    public function test_subuser_tenant_isolation_follows_account_owner_lifecycle(): void
    {
        config(['subscription.enforce_lifecycle_access' => true]);

        // Store Admin B has ACTIVE subscription, Store Admin A is EXPIRED
        Subscription::create([
            'user_id'      => $this->storeAdminB->id,
            'plan_id'      => $this->plan->id,
            'start_date'   => Carbon::now()->subDays(1),
            'end_date'     => Carbon::now()->addDays(29),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 49.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);

        Subscription::create([
            'user_id'              => $this->storeAdminA->id,
            'plan_id'              => $this->plan->id,
            'start_date'           => Carbon::now()->subDays(40),
            'end_date'             => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5),
            'status'               => Subscription::ACTIVE,
            'plan_amount'          => 49.99,
            'payment_type'         => Subscription::TYPE_MANUAL,
        ]);

        // Cashier A belongs to Store Admin A -> must be READ_ONLY (GET 200, POST 403), NOT Store Admin B's ACTIVE
        $this->actingAs($this->cashierA, 'sanctum')
            ->getJson('/api/test-business-read')
            ->assertStatus(200)
            ->assertHeader('X-Subscription-Access-Mode', 'READ_ONLY');

        $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/test-business-write')
            ->assertStatus(403)
            ->assertJson(['error_code' => 'SUBSCRIPTION_READ_ONLY']);
    }
}
