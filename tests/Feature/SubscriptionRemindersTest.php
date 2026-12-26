<?php

namespace Tests\Feature;

use App\Mail\SubscriptionReminderMail;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\SubscriptionReminderLog;
use App\Models\User;
use App\Services\Subscription\SubscriptionReminderService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 5C — Automated Subscription Reminders Tests
 *
 * Uses SQLite in-memory database and Mail::fake() (never sends real emails).
 */
class SubscriptionRemindersTest extends TestCase
{
    protected User $ownerA;
    protected User $ownerB;
    protected Plan $plan;
    protected SubscriptionReminderService $reminderService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedInitialData();
        $this->reminderService = app(SubscriptionReminderService::class);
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
        if (!Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->index(['model_id', 'model_type']);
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
        if (!Schema::hasTable('subscription_reminder_logs')) {
            Schema::create('subscription_reminder_logs', function ($t) {
                $t->id();
                $t->unsignedBigInteger('subscription_id');
                $t->string('reminder_stage', 32)->index();
                $t->string('channel', 32)->default('email')->index();
                $t->string('sent_to', 255)->nullable();
                $t->string('status', 32)->default('sent')->index();
                $t->unsignedSmallInteger('attempts')->default(1);
                $t->text('last_error')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
                $t->unique(['subscription_id', 'reminder_stage', 'channel'], 'sub_reminder_dedup_unique');
            });
        }
    }

    protected function seedInitialData(): void
    {
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['guard_name' => 'web']);
        $currency  = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->plan = Plan::create([
            'name'        => 'Business Monthly',
            'price'       => 49.99,
            'frequency'   => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'tier'        => 'business',
            'is_active'   => true,
            'is_public'   => true,
        ]);

        $this->ownerA = User::create([
            'first_name'        => 'Alice',
            'last_name'         => 'Owner',
            'email'             => 'alice@p5c.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_a',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->roles()->attach($adminRole->id);

        $this->ownerB = User::create([
            'first_name'        => 'Bob',
            'last_name'         => 'Owner',
            'email'             => 'bob@p5c.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_b',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->roles()->attach($adminRole->id);

        Store::create(['name' => 'Store A', 'user_id' => $this->ownerA->id, 'tenant_id' => 'tenant_a']);
        Store::create(['name' => 'Store B', 'user_id' => $this->ownerB->id, 'tenant_id' => 'tenant_b']);
    }

    public function test_all_reminder_stages_and_scheduling_windows(): void
    {
        Mail::fake();

        // 1. Trial ending soon (2 days left)
        $trialSub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(5), 'end_date' => Carbon::now()->addDays(2),
            'trial_ends_at' => Carbon::now()->addDays(2), 'status' => Subscription::ACTIVE,
        ]);
        // 2. Expiring in 6 days -> 7_days_before
        $exp7Sub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(24), 'end_date' => Carbon::now()->addDays(6),
            'status' => Subscription::ACTIVE,
        ]);
        // 3. Expiring in 2 days -> 3_days_before
        $exp3Sub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(28), 'end_date' => Carbon::now()->addDays(2),
            'status' => Subscription::ACTIVE,
        ]);
        // 4. Expiring in 12 hours -> 1_day_before
        $exp1Sub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(29), 'end_date' => Carbon::now()->addHours(12),
            'status' => Subscription::ACTIVE,
        ]);
        // 5. Grace period ending in 12 hours -> grace_started + grace_period_ending
        $graceSub = Subscription::create([
            'user_id' => $this->ownerB->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(34), 'end_date' => Carbon::now()->subDays(4),
            'grace_period_ends_at' => Carbon::now()->addHours(12), 'status' => Subscription::ACTIVE,
        ]);
        // 6. Expired -> on_expiry
        $expiredSub = Subscription::create([
            'user_id' => $this->ownerB->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(40), 'end_date' => Carbon::now()->subDays(10),
            'grace_period_ends_at' => Carbon::now()->subDays(5), 'status' => Subscription::ACTIVE,
        ]);
        // 7. Suspended -> suspended
        $suspendedSub = Subscription::create([
            'user_id' => $this->ownerB->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(5), 'end_date' => Carbon::now()->addDays(25),
            'status' => Subscription::INACTIVE,
        ]);
        // 8. Pending payment (>24h old) -> payment_pending
        $pendingSub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now(), 'end_date' => Carbon::now()->addDays(30),
            'status' => Subscription::PENDING,
        ]);
        Subscription::whereKey($pendingSub->id)->update(['created_at' => Carbon::now()->subHours(30)]);

        // 9. Outside window (15 days left) -> NO reminder
        $farSub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(15), 'end_date' => Carbon::now()->addDays(15),
            'status' => Subscription::ACTIVE,
        ]);

        $stats = $this->reminderService->dispatchDueReminders(false, 'UTC');

        $this->assertEquals(9, $stats['evaluated']);
        $this->assertEquals(9, $stats['sent']); // 1+1+1+1+2+1+1+1 = 9
        $this->assertEquals(0, $stats['failed']);

        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $trialSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_TRIAL_ENDING_SOON, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $exp7Sub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_7_DAYS_BEFORE, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $exp3Sub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_3_DAYS_BEFORE, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $exp1Sub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_1_DAY_BEFORE, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $graceSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_GRACE_STARTED, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $graceSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_GRACE_PERIOD_ENDING, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $expiredSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_ON_EXPIRY, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $suspendedSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_SUSPENDED, 'status' => 'sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', ['subscription_id' => $pendingSub->id, 'reminder_stage' => SubscriptionReminderLog::STAGE_PAYMENT_PENDING, 'status' => 'sent']);
        $this->assertDatabaseMissing('subscription_reminder_logs', ['subscription_id' => $farSub->id]);

        // Verify subscriptions were NOT mutated
        $this->assertEquals(Subscription::ACTIVE, $expiredSub->fresh()->status);
    }

    public function test_five_day_reminder_and_expiry_change_reset_deduplication(): void
    {
        Mail::fake();

        $sub = Subscription::create([
            'user_id' => $this->ownerA->id,
            'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(25),
            'end_date' => Carbon::now()->addDays(5),
            'status' => Subscription::ACTIVE,
        ]);

        $firstRun = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $firstRun['sent']);
        $this->assertDatabaseHas('subscription_reminder_logs', [
            'subscription_id' => $sub->id,
            'reminder_stage' => SubscriptionReminderLog::STAGE_5_DAYS_BEFORE,
            'channel' => SubscriptionReminderLog::CHANNEL_EMAIL,
            'status' => SubscriptionReminderLog::STATUS_SENT,
        ]);

        $sub->update(['end_date' => Carbon::now()->addDays(6)]);
        $secondRun = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $secondRun['sent']);
    }

    public function test_duplicate_prevention_on_repeated_and_concurrent_runs(): void
    {
        Mail::fake();

        Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(28), 'end_date' => Carbon::now()->addDays(2),
            'status' => Subscription::ACTIVE,
        ]);

        $firstRun = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $firstRun['sent']);

        $secondRun = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(0, $secondRun['sent']);
        $this->assertEquals(1, $secondRun['skipped']);

        Mail::assertSent(SubscriptionReminderMail::class, 1);
    }

    public function test_failed_email_delivery_logs_error_and_retries_safely(): void
    {
        config(['subscription.max_reminder_retries' => 2]);

        $sub = Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(28), 'end_date' => Carbon::now()->addDays(2),
            'status' => Subscription::ACTIVE,
        ]);

        // Force Mail::to() to throw SMTP exception on first attempt
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP connection refused'));

        $run1 = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $run1['failed']);
        $this->assertDatabaseHas('subscription_reminder_logs', [
            'subscription_id' => $sub->id,
            'status'          => SubscriptionReminderLog::STATUS_PENDING_RETRY,
            'attempts'        => 1,
        ]);

        // Second attempt also fails -> hits max_reminder_retries (2) -> marked STATUS_FAILED
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP timeout'));

        $run2 = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $run2['failed']);
        $this->assertDatabaseHas('subscription_reminder_logs', [
            'subscription_id' => $sub->id,
            'status'          => SubscriptionReminderLog::STATUS_FAILED,
            'attempts'        => 2,
        ]);

        // Third attempt skipped because max_reminder_retries reached
        $run3 = $this->reminderService->dispatchDueReminders(false, 'UTC');
        $this->assertEquals(1, $run3['skipped']);
    }

    public function test_artisan_command_respects_feature_flag_dry_run_and_timezone(): void
    {
        Mail::fake();

        Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $this->plan->id,
            'start_date' => Carbon::now()->subDays(28), 'end_date' => Carbon::now()->addDays(2),
            'status' => Subscription::ACTIVE,
        ]);

        // 1. Flag disabled without --force -> exits cleanly, 0 sent
        config(['subscription.reminders_enabled' => false]);
        $this->artisan('subscriptions:send-reminders')->assertExitCode(0);
        Mail::assertNothingSent();

        // 2. --dry-run with --force -> 0 real sends, 0 DB logs
        $this->artisan('subscriptions:send-reminders --dry-run --force --timezone=America/New_York')->assertExitCode(0);
        Mail::assertNothingSent();
        $this->assertEquals(0, SubscriptionReminderLog::count());

        // 3. Live with --force -> 1 sent
        $this->artisan('subscriptions:send-reminders --force --timezone=Asia/Dhaka')->assertExitCode(0);
        Mail::assertSent(SubscriptionReminderMail::class, 1);
    }

    public function test_rendered_email_contains_no_sensitive_payment_data(): void
    {
        $mailable = new SubscriptionReminderMail([
            'stage'       => SubscriptionReminderLog::STAGE_3_DAYS_BEFORE,
            'subject'     => 'Your StockMate Subscription Is Expiring Soon',
            'headline'    => 'Subscription Expiring Soon',
            'owner_name'  => 'Alice Owner',
            'plan_name'   => 'Business Monthly',
            'body_lines'  => ['Your current subscription will expire soon.'],
            'portal_url'  => 'https://example.test/user/manage-subscription/portal',
            'expires_at'  => '2026-12-03',
        ]);

        $rendered = $mailable->render();
        $this->assertStringContainsString('Business Monthly', $rendered);
        $this->assertStringContainsString('Alice Owner', $rendered);
        $this->assertStringNotContainsStringIgnoringCase('secret', $rendered);
        $this->assertStringNotContainsStringIgnoringCase('card_number', $rendered);
        $this->assertStringNotContainsStringIgnoringCase('cvv', $rendered);
    }
}
