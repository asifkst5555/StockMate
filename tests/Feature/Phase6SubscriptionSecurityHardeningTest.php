<?php

namespace Tests\Feature;

use App\Http\Controllers\StripePaymentController;
use App\Models\Currency;
use App\Models\PaymentIntent;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Repositories\SubscriptionRepository;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase6SubscriptionSecurityHardeningTest extends TestCase
{
    protected User $superAdmin;
    protected User $ownerA;
    protected User $ownerB;
    protected User $cashierA;
    protected Plan $freePlan;
    protected Plan $paidPlan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedUsersAndPlans();
    }

    protected function createSchemaTables(): void
    {
        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->string('tenant_id')->nullable();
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
        if (! Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->unsignedBigInteger('role_id');
            });
        }
        if (! Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function ($t) {
                $t->unsignedBigInteger('role_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
            });
        }
        if (! Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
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
        if (! Schema::hasTable('private_plan_offers')) {
            Schema::create('private_plan_offers', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id');
                $t->string('name');
                $t->string('offer_code');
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
        if (! Schema::hasTable('transactions')) {
            Schema::create('transactions', function ($t) {
                $t->id();
                $t->string('transaction_id')->nullable();
                $t->string('provider_payment_intent_id')->nullable();
                $t->double('amount')->default(0);
                $t->integer('type')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->integer('status')->default(1);
                $t->unsignedBigInteger('payment_intent_id')->nullable();
                $t->text('meta')->nullable();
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
        if (! Schema::hasTable('payment_intents')) {
            Schema::create('payment_intents', function ($t) {
                $t->id();
                $t->string('reference')->unique();
                $t->unsignedBigInteger('user_id');
                $t->string('tenant_id')->nullable();
                $t->unsignedBigInteger('plan_id');
                $t->integer('gateway');
                $t->integer('amount_minor');
                $t->double('amount_decimal');
                $t->string('currency', 10);
                $t->string('provider_reference')->nullable();
                $t->string('provider_payment_intent_id')->nullable();
                $t->string('status', 30);
                $t->text('stores')->nullable();
                $t->unsignedBigInteger('transaction_id')->nullable();
                $t->unsignedBigInteger('subscription_id')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->text('meta')->nullable();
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
                $t->unsignedBigInteger('size');
                $t->text('manipulations')->nullable();
                $t->text('custom_properties')->nullable();
                $t->text('generated_conversions')->nullable();
                $t->text('responsive_images')->nullable();
                $t->unsignedInteger('order_column')->nullable();
                $t->timestamps();
            });
        }
    }

    protected function seedUsersAndPlans(): void
    {
        $saRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['display_name' => 'Admin', 'guard_name' => 'web']);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier'], ['display_name' => 'Cashier', 'guard_name' => 'web']);
        $currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->freePlan = Plan::create([
            'name' => 'Free Plan',
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'is_active' => true,
            'is_public' => true,
        ]);
        $this->paidPlan = Plan::create([
            'name' => 'Pro Plan',
            'price' => 99,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sa6@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->ownerA = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Alpha',
            'email' => 'ownerA6@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a6',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->roles()->attach($adminRole->id);
        Store::create(['name' => 'Store A', 'tenant_id' => 't_a6', 'user_id' => $this->ownerA->id, 'status' => 1]);

        $this->ownerB = User::create([
            'first_name' => 'Owner',
            'last_name' => 'Beta',
            'email' => 'ownerB6@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_b6',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->roles()->attach($adminRole->id);
        Store::create(['name' => 'Store B', 'tenant_id' => 't_b6', 'user_id' => $this->ownerB->id, 'status' => 1]);

        $this->cashierA = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'Alpha',
            'email' => 'cashierA6@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'tenant_id' => 't_a6',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);
    }

    // =========================================================================
    // Phase 6A — Payment Receipt / Attachment Security
    // =========================================================================

    public function test_6a_receipt_upload_stores_on_private_disk_and_enforces_authorized_download(): void
    {
        Storage::fake('local_protected');

        $file = UploadedFile::fake()->image('../../../../evil_receipt.png', 200, 200)->size(100);

        $this->actingAs($this->ownerA, 'sanctum')
            ->post('/api/subscription', [
                'plan_id' => $this->paidPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
                'notes' => 'bKash receipt',
                'attachment' => $file,
            ])
            ->assertStatus(200);

        $sub = Subscription::where('user_id', $this->ownerA->id)->latest('id')->firstOrFail();
        $media = $sub->getMedia(Subscription::ATTACHMENT)->first();
        $this->assertNotNull($media);
        $this->assertSame('local_protected', $media->disk);
        $this->assertStringNotContainsString('evil_receipt', $media->file_name);
        $this->assertStringNotContainsString('..', $media->file_name);
        $this->assertSame(url("/api/subscriptions/{$sub->id}/attachment"), $sub->attachment_url);

        // Unauthenticated -> 401
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/subscriptions/{$sub->id}/attachment")->assertStatus(401);

        // Cashier -> 403
        $this->actingAs($this->cashierA, 'sanctum')
            ->getJson("/api/subscriptions/{$sub->id}/attachment")
            ->assertStatus(403);

        // Cross-tenant owner B -> 403
        $this->actingAs($this->ownerB, 'sanctum')
            ->getJson("/api/subscriptions/{$sub->id}/attachment")
            ->assertStatus(403);

        // Owning Account Owner -> 200 with nosniff header
        $this->actingAs($this->ownerA, 'sanctum')
            ->get("/api/subscriptions/{$sub->id}/attachment")
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Super Admin -> 200
        $this->actingAs($this->superAdmin, 'sanctum')
            ->get("/api/subscriptions/{$sub->id}/attachment")
            ->assertStatus(200);
    }

    public function test_6a_receipt_upload_rejects_invalid_mime_and_oversized_files_and_handles_missing_file(): void
    {
        Storage::fake('local_protected');

        // Executable / PHP script rejected -> 422
        $badFile = UploadedFile::fake()->create('shell.php', 10, 'application/x-httpd-php');
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id' => $this->paidPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
                'attachment' => $badFile,
            ])
            ->assertStatus(422);

        // Oversized (> 5120 KB) rejected -> 422
        $bigFile = UploadedFile::fake()->image('huge.png')->size(6000);
        $this->actingAs($this->ownerA, 'sanctum')
            ->postJson('/api/subscription', [
                'plan_id' => $this->paidPlan->id,
                'payment_type' => Subscription::TYPE_MANUAL,
                'attachment' => $bigFile,
            ])
            ->assertStatus(422);

        // Subscription without attachment -> 404
        $sub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->paidPlan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'status' => Subscription::PENDING,
        ]);
        $this->actingAs($this->ownerA, 'sanctum')
            ->getJson("/api/subscriptions/{$sub->id}/attachment")
            ->assertStatus(404);
    }

    // =========================================================================
    // Phase 6B — Plan Deletion Protection
    // =========================================================================

    public function test_6b_plan_deletion_protects_active_and_historical_subscriptions_and_allows_unused_delete(): void
    {
        $unusedPlan = Plan::create([
            'name' => 'Unused Plan',
            'price' => 19,
            'frequency' => Plan::MONTHLY,
            'currency_id' => 1,
        ]);

        // Unauthorized deletion by ownerA -> 403
        $this->actingAs($this->ownerA, 'sanctum')
            ->deleteJson("/api/sadmin/plans/{$unusedPlan->id}")
            ->assertStatus(403);

        // Unused plan can be deleted by Super Admin -> 200
        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/plans/{$unusedPlan->id}")
            ->assertStatus(200);
        $this->assertDatabaseMissing('plans', ['id' => $unusedPlan->id]);

        // Plan with ACTIVE subscription -> 422 PLAN_HAS_SUBSCRIPTIONS
        $activeSub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->paidPlan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now(),
            'end_date' => now()->addMonth(),
        ]);
        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/plans/{$this->paidPlan->id}")
            ->assertStatus(422)
            ->assertJson(['error_code' => 'PLAN_HAS_SUBSCRIPTIONS', 'can_deactivate' => true]);
        $this->assertDatabaseHas('subscriptions', ['id' => $activeSub->id]);

        // Plan with EXPIRED/INACTIVE historical subscription -> still blocked (422)
        $activeSub->update(['status' => Subscription::INACTIVE, 'end_date' => now()->subDay()]);
        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/plans/{$this->paidPlan->id}")
            ->assertStatus(422)
            ->assertJson(['error_code' => 'PLAN_HAS_SUBSCRIPTIONS']);
        $this->assertDatabaseHas('subscriptions', ['id' => $activeSub->id]);

        // Deactivate (archive) succeeds -> 200
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/plans/{$this->paidPlan->id}/toggle-active")
            ->assertStatus(200);
        $this->assertFalse((bool) $this->paidPlan->fresh()->is_active);
    }

    // =========================================================================
    // Phase 6C — Payment Gateway Secret Encryption
    // =========================================================================

    public function test_6c_gateway_secrets_are_encrypted_at_rest_masked_in_api_and_preserve_unchanged_or_legacy(): void
    {
        // Save new secret via Super Admin API
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/payment-settings', [
                'stripe_enabled' => true,
                'stripe_key' => 'pk_test_123',
                'stripe_secret' => 'sk_test_secret_alpha',
                'razorpay_secret' => 'rzp_secret_alpha',
            ])
            ->assertStatus(200);

        $row = SadminSetting::where('key', 'stripe_secret')->firstOrFail();
        $this->assertNotSame('sk_test_secret_alpha', $row->value);
        $this->assertTrue(SadminSetting::looksLikeEncryptedPayload($row->value));
        $this->assertSame('sk_test_secret_alpha', Crypt::decryptString($row->value));
        $this->assertSame('sk_test_secret_alpha', getSadminSettingValue('stripe_secret', true));

        // API response masks secrets
        $resp = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/sadmin/payment-settings')
            ->assertStatus(200);
        $this->assertSame('', $resp->json('data.attributes.stripe_secret'));
        $this->assertTrue($resp->json('data.attributes.stripe_secret_configured'));
        $this->assertStringNotContainsString('sk_test_secret_alpha', $resp->getContent());

        // Updating without re-entering secret ('********' or '') preserves existing encrypted secret
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/payment-settings', [
                'stripe_enabled' => true,
                'stripe_key' => 'pk_test_456',
                'stripe_secret' => '********',
                'razorpay_secret' => '',
            ])
            ->assertStatus(200);
        $this->assertSame('sk_test_secret_alpha', getSadminSettingValue('stripe_secret', true));
        $this->assertSame('rzp_secret_alpha', getSadminSettingValue('razorpay_secret', true));

        // Replacing secret updates ciphertext
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/payment-settings', [
                'stripe_secret' => 'sk_test_secret_beta',
            ])
            ->assertStatus(200);
        $this->assertSame('sk_test_secret_beta', getSadminSettingValue('stripe_secret', true));

        // Legacy plaintext compatibility
        SadminSetting::updateOrCreate(['key' => 'paystack_secret'], ['value' => 'sk_legacy_plaintext_value']);
        $this->assertSame('sk_legacy_plaintext_value', getSadminSettingValue('paystack_secret', true));

        // Corrupted/invalid encrypted payload returns null safely
        $corrupted = base64_encode(json_encode(['iv' => 'bad', 'value' => 'bad', 'mac' => 'bad']));
        SadminSetting::updateOrCreate(['key' => 'paypal_secret'], ['value' => $corrupted]);
        $this->assertNull(getSadminSettingValue('paypal_secret', true));
    }

    // =========================================================================
    // Phase 6D — Additional Callback Edge Cases (Missing Sig & Unknown Ref)
    // =========================================================================

    public function test_6d_missing_signature_and_unknown_reference_are_rejected(): void
    {
        SadminSetting::updateOrCreate(['key' => 'razorpay_key'], ['value' => 'rzp_k']);
        SadminSetting::updateOrCreate(['key' => 'razorpay_secret'], ['value' => SadminSetting::encryptSecret('rzp_s')]);

        // Missing Razorpay signature -> payment-failed redirect, no subscription created
        $this->post('/razorpay/success', [
            'razorpay_order_id' => 'order_missing_sig',
            'razorpay_payment_id' => 'pay_missing_sig',
        ])->assertRedirect('/user/payment-failed?status=false');
        $this->assertCount(0, Subscription::all());

        // Unknown Stripe session ID -> payment-failed redirect
        $mock = $this->getMockBuilder(StripePaymentController::class)
            ->setConstructorArgs([app(SubscriptionRepository::class)])
            ->onlyMethods(['retrieveStripeSession'])
            ->getMock();
        $mock->method('retrieveStripeSession')->willReturn((object) [
            'id' => 'cs_unknown_999',
            'payment_status' => 'paid',
            'status' => 'complete',
            'amount_total' => 9900,
            'currency' => 'usd',
            'client_reference_id' => 'pi_nonexistent',
            'metadata' => (object) ['intent_ref' => 'pi_nonexistent'],
        ]);
        $this->app->instance(StripePaymentController::class, $mock);

        $this->get('/stripe/payment-success?session_id=cs_unknown_999')
            ->assertRedirect('/user/payment-failed?status=false');
        $this->assertCount(0, Subscription::all());
    }
}
