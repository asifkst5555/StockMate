<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Role;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubscriptionPhase3PrivateOffersHttpTest extends TestCase
{
    protected User $superAdmin;
    protected User $storeAdminA;
    protected User $storeAdminB;
    protected User $cashierUser;
    protected Plan $testPlan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaTables();
        $this->seedInitialData();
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

        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function ($table) {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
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
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('owner_id')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('media')) {
            Schema::create('media', function ($table) {
                $table->id();
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->uuid('uuid')->nullable();
                $table->string('collection_name');
                $table->string('name');
                $table->string('file_name');
                $table->string('mime_type')->nullable();
                $table->string('disk');
                $table->string('conversions_disk')->nullable();
                $table->unsignedBigInteger('size');
                $table->text('manipulations')->nullable();
                $table->text('custom_properties')->nullable();
                $table->text('generated_conversions')->nullable();
                $table->text('responsive_images')->nullable();
                $table->unsignedInteger('order_column')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function ($table) {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('tenant_id')->nullable();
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

        if (!Schema::hasTable('media')) {
            Schema::create('media', function ($table) {
                $table->id();
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->uuid('uuid')->nullable();
                $table->string('collection_name');
                $table->string('name');
                $table->string('file_name');
                $table->string('mime_type')->nullable();
                $table->string('disk');
                $table->string('conversions_disk')->nullable();
                $table->unsignedBigInteger('size');
                $table->text('manipulations')->nullable();
                $table->text('custom_properties')->nullable();
                $table->text('generated_conversions')->nullable();
                $table->text('responsive_images')->nullable();
                $table->unsignedInteger('order_column')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function ($table) {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('tenant_id')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('plan_id');
                $table->unsignedBigInteger('offer_id')->nullable();
                $table->string('plan_name')->nullable();
                $table->integer('plan_frequency')->nullable();
                $table->dateTime('start_date')->nullable();
                $table->dateTime('end_date')->nullable();
                $table->dateTime('trial_ends_at')->nullable();
                $table->dateTime('grace_period_ends_at')->nullable();
                $table->integer('status')->default(1);
                $table->boolean('is_paid')->default(false);
                $table->double('plan_amount')->default(0);
                $table->double('payable_amount')->default(0);
                $table->integer('payment_type')->default(1);
                $table->text('data')->nullable();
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

        if (!Schema::hasTable('sadmin_settings')) {
            Schema::create('sadmin_settings', function ($table) {
                $table->id();
                $table->string('key');
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function seedInitialData(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['guard_name' => 'web']);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier'], ['guard_name' => 'web']);

        $currency = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$']
        );

        $this->testPlan = Plan::create([
            'name' => 'Professional Tier Plan',
            'price' => 49.99,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'tier' => Plan::TIER_PROFESSIONAL,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin@example.com',
            'password' => Hash::make('Secret123'),
            'role_id' => $superAdminRole->id,
            'status' => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->storeAdminA = User::create([
            'first_name' => 'Store',
            'last_name' => 'Owner Alpha',
            'email' => 'owner_alpha@example.com',
            'password' => Hash::make('Secret123'),
            'role_id' => $adminRole->id,
            'status' => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminA->roles()->attach($adminRole->id);

        $this->storeAdminB = User::create([
            'first_name' => 'Store',
            'last_name' => 'Owner Beta',
            'email' => 'owner_beta@example.com',
            'password' => Hash::make('Secret123'),
            'role_id' => $adminRole->id,
            'status' => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminB->roles()->attach($adminRole->id);

        $this->cashierUser = User::create([
            'first_name' => 'Store',
            'last_name' => 'Cashier',
            'email' => 'cashier@example.com',
            'password' => Hash::make('Secret123'),
            'role_id' => $cashierRole->id,
            'status' => true,
            'email_verified_at' => now(),
        ]);
        $this->cashierUser->roles()->attach($cashierRole->id);
    }

    /**
     * Test A1: Super Admin can create a private plan offer with a valid payload
     */
    public function test_super_admin_can_create_private_plan_offer_with_valid_payload(): void
    {
        $payload = [
            'plan_id' => $this->testPlan->id,
            'name' => 'Enterprise VIP Exclusive Discount',
            'offer_code' => 'ENTVIP2026',
            'custom_price' => 29.99,
            'starts_at' => Carbon::now()->format('Y-m-d H:i:s'),
            'expires_at' => Carbon::now()->addDays(30)->format('Y-m-d H:i:s'),
            'notes' => 'Negotiated enterprise tier custom discount',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/private-offers', $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Private offer created successfully',
        ]);

        $this->assertDatabaseHas('private_plan_offers', [
            'plan_id' => $this->testPlan->id,
            'name' => 'Enterprise VIP Exclusive Discount',
            'offer_code' => 'ENTVIP2026',
            'custom_price' => 29.99,
            'created_by' => $this->superAdmin->id,
            'redemptions_count' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * Test A2: Private offer creation rejects missing required 'name' (or mismatched 'offer_name')
     */
    public function test_private_offer_creation_rejects_missing_name_or_mismatched_key(): void
    {
        // Erroneously sending 'offer_name' instead of required 'name'
        $payload = [
            'plan_id' => $this->testPlan->id,
            'offer_name' => 'Mismatched Key Offer',
            'offer_code' => 'MISMATCH01',
            'custom_price' => 19.99,
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/private-offers', $payload);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('name', strtolower($response->json('message')));
    }

    /**
     * Test A3: Private offer creation rejects invalid date range (expires_at < starts_at)
     */
    public function test_private_offer_creation_rejects_invalid_date_range(): void
    {
        $payload = [
            'plan_id' => $this->testPlan->id,
            'name' => 'Invalid Date Range Offer',
            'offer_code' => 'INVDATE01',
            'starts_at' => Carbon::now()->addDays(15)->format('Y-m-d H:i:s'),
            'expires_at' => Carbon::now()->addDays(5)->format('Y-m-d H:i:s'),
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/private-offers', $payload);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('expires', strtolower($response->json('message')));
    }

    /**
     * Test A4: Unauthorized users are blocked from creating private offers (401 / 403)
     */
    public function test_unauthorized_users_are_blocked_from_creating_private_offers(): void
    {
        $payload = [
            'plan_id' => $this->testPlan->id,
            'name' => 'Unauthorized Attempt Offer',
            'offer_code' => 'UNAUTH01',
        ];

        // 1. Unauthenticated guest -> 401 Unauthorized
        $guestResponse = $this->postJson('/api/sadmin/private-offers', $payload);
        $guestResponse->assertStatus(401);

        // 2. Store Admin (Role::ADMIN) -> 403 Forbidden
        $storeAdminResponse = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson('/api/sadmin/private-offers', $payload);
        $storeAdminResponse->assertStatus(403);

        // 3. Cashier -> 403 Forbidden
        $cashierResponse = $this->actingAs($this->cashierUser, 'sanctum')
            ->postJson('/api/sadmin/private-offers', $payload);
        $cashierResponse->assertStatus(403);
    }

    /**
     * Test B1: Super Admin can assign targets using aligned 'user_ids' payload
     */
    public function test_super_admin_can_assign_targets_using_aligned_user_ids_payload(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Target Assignment Offer',
            'offer_code' => 'TARGETTEST01',
            'custom_price' => 15.00,
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);

        $payload = [
            'user_ids' => [$this->storeAdminA->id, $this->storeAdminB->id],
            'reason' => 'Annual account retention incentive',
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Offer assigned to Account Owners successfully',
        ]);

        // Verify target records created in database
        $this->assertDatabaseHas('private_plan_targets', [
            'offer_id' => $offer->id,
            'user_id' => $this->storeAdminA->id,
            'status' => 'available',
        ]);

        $this->assertDatabaseHas('private_plan_targets', [
            'offer_id' => $offer->id,
            'user_id' => $this->storeAdminB->id,
            'status' => 'available',
        ]);

        // Verify audit logs generated
        $this->assertDatabaseHas('subscription_audit_logs', [
            'action_type' => SubscriptionAuditLog::ACTION_OFFER_ASSIGNED,
            'performed_by' => $this->superAdmin->id,
        ]);
    }

    /**
     * Test B2: Target assignment rejects mismatched key 'target_user_ids' (requires 'user_ids')
     */
    public function test_target_assignment_rejects_mismatched_target_user_ids_key(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Mismatched Target Key Offer',
            'offer_code' => 'TARGETKEY01',
            'created_by' => $this->superAdmin->id,
        ]);

        // Sending old frontend key 'target_user_ids' instead of 'user_ids'
        $payload = [
            'target_user_ids' => [$this->storeAdminA->id],
            'reason' => 'Testing validation key rejection',
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('user', strtolower($response->json('message')));
    }

    /**
     * Test B3: Target assignment rejects non-Account Owner users (e.g., cashiers)
     */
    public function test_target_assignment_rejects_non_account_owner_users(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Invalid Target Role Offer',
            'offer_code' => 'ROLECHECK01',
            'created_by' => $this->superAdmin->id,
        ]);

        $payload = [
            'user_ids' => [$this->cashierUser->id],
            'reason' => 'Erroneously targeting a cashier',
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString(
            'Cannot assign private offer to non-Account Owner users',
            $response->json('message')
        );
    }

    /**
     * Test B4: Unauthorized users are blocked from assigning targets (401 / 403)
     */
    public function test_unauthorized_users_are_blocked_from_assigning_targets(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Restricted Assign Offer',
            'offer_code' => 'RESTR01',
            'created_by' => $this->superAdmin->id,
        ]);

        $payload = [
            'user_ids' => [$this->storeAdminA->id],
            'reason' => 'Unauthorized attempt',
        ];

        // 1. Guest -> 401 Unauthorized
        $guestResponse = $this->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);
        $guestResponse->assertStatus(401);

        // 2. Store Admin -> 403 Forbidden
        $storeAdminResponse = $this->actingAs($this->storeAdminA, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);
        $storeAdminResponse->assertStatus(403);

        // 3. Cashier -> 403 Forbidden
        $cashierResponse = $this->actingAs($this->cashierUser, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/assign", $payload);
        $cashierResponse->assertStatus(403);
    }

    /**
     * Test B5: Super Admin can revoke a previously assigned target
     */
    public function test_super_admin_can_revoke_target_assignment(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Revocation Test Offer',
            'offer_code' => 'REVOKETEST01',
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);

        $target = PrivatePlanTarget::create([
            'offer_id' => $offer->id,
            'user_id' => $this->storeAdminA->id,
            'status' => 'available',
        ]);

        $payload = [
            'user_id' => $this->storeAdminA->id,
            'reason' => 'Customer negotiated standard pricing instead',
        ];

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/revoke", $payload);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $this->assertDatabaseHas('private_plan_targets', [
            'id' => $target->id,
            'status' => 'revoked',
        ]);
    }

    /**
     * Test B6: Super Admin can toggle active status of private offer
     */
    public function test_super_admin_can_toggle_offer_status(): void
    {
        $offer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Toggle Status Offer',
            'offer_code' => 'TOGGLE01',
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/toggle-status");

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $this->assertEquals(false, $offer->fresh()->is_active);

        // Toggle back to active
        $response2 = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/private-offers/{$offer->id}/toggle-status");

        $response2->assertStatus(200);
        $this->assertEquals(true, $offer->fresh()->is_active);
    }

    public function test_super_admin_can_list_filter_edit_and_view_redemption_history_for_offers(): void
    {
        $offer1 = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Alpha VIP Offer',
            'offer_code' => 'ALPHA10',
            'custom_price' => 25.00,
            'expires_at' => Carbon::now()->addDays(15),
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);
        PrivatePlanTarget::create([
            'offer_id' => $offer1->id,
            'user_id' => $this->storeAdminA->id,
            'status' => 'redeemed',
        ]);
        \App\Models\Subscription::create([
            'user_id' => $this->storeAdminA->id,
            'plan_id' => $this->testPlan->id,
            'offer_id' => $offer1->id,
            'payment_type' => \App\Models\Subscription::TYPE_MANUAL,
            'plan_amount' => 49.99,
            'payable_amount' => 25.00,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addMonth(),
            'status' => \App\Models\Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        // List + filter by plan_id & user_id
        $listRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/sadmin/private-offers?plan_id={$this->testPlan->id}&user_id={$this->storeAdminA->id}&is_active=1");
        $listRes->assertStatus(200);
        $this->assertCount(1, $listRes->json('data.data'));

        // Edit offer
        $editRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson("/api/sadmin/private-offers/{$offer1->id}", [
                'plan_id' => $this->testPlan->id,
                'name' => 'Alpha VIP Updated',
                'offer_code' => 'ALPHA10',
                'custom_price' => 29.00,
                'is_active' => true,
            ]);
        $editRes->assertStatus(200);
        $this->assertEquals('Alpha VIP Updated', $offer1->fresh()->name);

        // Show with redemption history (subscriptions.user)
        $showRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/sadmin/private-offers/{$offer1->id}");
        $showRes->assertStatus(200);
        $this->assertCount(1, $showRes->json('data.subscriptions'));
        $this->assertEquals('owner_alpha@example.com', $showRes->json('data.subscriptions.0.user.email'));
    }

    public function test_offer_with_redemptions_cannot_be_deleted_but_unused_offer_can(): void
    {
        $usedOffer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Used Offer',
            'offer_code' => 'USED01',
            'redemptions_count' => 1,
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);
        $unusedOffer = PrivatePlanOffer::create([
            'plan_id' => $this->testPlan->id,
            'name' => 'Unused Offer',
            'offer_code' => 'UNUSED01',
            'redemptions_count' => 0,
            'created_by' => $this->superAdmin->id,
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/private-offers/{$usedOffer->id}")
            ->assertStatus(422);
        $this->assertDatabaseHas('private_plan_offers', ['id' => $usedOffer->id]);

        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/private-offers/{$unusedOffer->id}")
            ->assertStatus(200);
        $this->assertDatabaseMissing('private_plan_offers', ['id' => $unusedOffer->id]);
    }

    public function test_update_status_and_end_date_update_record_audit_logs_and_support_filters(): void
    {
        $sub = \App\Models\Subscription::create([
            'user_id' => $this->storeAdminA->id,
            'plan_id' => $this->testPlan->id,
            'payment_type' => \App\Models\Subscription::TYPE_MANUAL,
            'plan_amount' => 49.99,
            'payable_amount' => 49.99,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => Carbon::now(),
            'end_date' => Carbon::now()->addMonth(),
            'status' => \App\Models\Subscription::PENDING,
            'is_paid' => 0,
        ]);

        // Approve pending subscription -> records status_updated
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/status", [
                'status' => \App\Models\Subscription::ACTIVE,
                'reason' => 'Verified manual receipt',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('subscription_audit_logs', [
            'subscription_id' => $sub->id,
            'user_id' => $this->storeAdminA->id,
            'performed_by' => $this->superAdmin->id,
            'action_type' => 'status_updated',
            'reason' => 'Verified manual receipt',
        ]);

        // Extend end date -> records subscription_extended
        $newEnd = Carbon::now()->addMonths(2)->format('Y-m-d H:i:s');
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/subscriptions/{$sub->id}/update", [
                'end_date' => $newEnd,
                'reason' => 'Compensation extension',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('subscription_audit_logs', [
            'subscription_id' => $sub->id,
            'action_type' => 'subscription_extended',
            'reason' => 'Compensation extension',
        ]);

        // Filter audit logs by action_type, user_id, search, date_from
        $today = Carbon::now()->format('Y-m-d');
        $auditRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/sadmin/subscription-audit-logs?action_type=status_updated&user_id={$this->storeAdminA->id}&search=Verified&date_from={$today}%2000:00:00");
        $auditRes->assertStatus(200);
        $this->assertCount(1, $auditRes->json('data.data'));

        // Non-superadmin blocked from audit logs
        $this->actingAs($this->storeAdminA, 'sanctum')
            ->getJson('/api/sadmin/subscription-audit-logs')
            ->assertStatus(403);
        $this->actingAs($this->cashierUser, 'sanctum')
            ->getJson('/api/sadmin/subscription-audit-logs')
            ->assertStatus(403);
    }
}
