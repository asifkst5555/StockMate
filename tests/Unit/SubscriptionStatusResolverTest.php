<?php

namespace Tests\Unit;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscription\SubscriptionGracePeriodService;
use App\Services\Subscription\SubscriptionLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SubscriptionStatusResolverTest extends TestCase
{
    use DatabaseTransactions;

    private SubscriptionLifecycleService $lifecycle;
    private SubscriptionGracePeriodService $graceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lifecycle = app(SubscriptionLifecycleService::class);
        $this->graceService = app(SubscriptionGracePeriodService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        config(['app.timezone' => 'UTC']);
        parent::tearDown();
    }

    public function test_evaluates_all_subscription_lifecycle_states_accurately(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 14, 0, 0, 'UTC'));
        $now = Carbon::now('UTC');

        // 1. Active with future end date
        $active = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(5),
            'end_date' => $now->copy()->addDays(10),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $this->lifecycle->evaluateLifecycleState($active));

        // 2. Expiring today (date-only / midnight boundary extends through end of day)
        $expiringToday = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => '2026-11-01 00:00:00',
            'end_date' => '2026-12-02 00:00:00',
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $this->lifecycle->evaluateLifecycleState($expiringToday));

        // 3. Expired subscription (even with stale DB status = ACTIVE)
        $expired = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(30),
            'end_date' => $now->copy()->subDay(),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_EXPIRED, $this->lifecycle->evaluateLifecycleState($expired));

        // 4. Grace period
        $grace = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => $now->copy()->subDays(30),
            'end_date' => $now->copy()->subDays(2),
            'grace_period_ends_at' => $now->copy()->addDays(3),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_GRACE_PERIOD, $this->lifecycle->evaluateLifecycleState($grace));

        // 5. Suspended subscription
        $suspended = new Subscription([
            'status' => Subscription::INACTIVE,
            'end_date' => $now->copy()->addDays(5),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_SUSPENDED, $this->lifecycle->evaluateLifecycleState($suspended));

        // 6. Revoked / cancelled subscription
        $cancelled = new Subscription([
            'status' => Subscription::REJECTED,
            'end_date' => $now->copy()->addDays(5),
        ]);
        $this->assertSame(SubscriptionLifecycleService::STATE_CANCELLED, $this->lifecycle->evaluateLifecycleState($cancelled));
    }

    public function test_timezone_boundaries_are_respected_consistently(): void
    {
        // At 2026-12-03 03:00:00 UTC:
        // - In Asia/Dhaka (+06:00) it is 2026-12-03 09:00:00 -> 2026-12-02 is EXPIRED
        // - In America/New_York (-05:00) it is 2026-12-02 22:00:00 -> 2026-12-02 is still ACTIVE
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 3, 0, 0, 'UTC'));

        $sub = new Subscription([
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
            'start_date' => '2026-11-01',
            'end_date' => '2026-12-02',
        ]);

        config(['app.timezone' => 'Asia/Dhaka']);
        $this->assertSame(SubscriptionLifecycleService::STATE_EXPIRED, $this->lifecycle->evaluateLifecycleState($sub));

        config(['app.timezone' => 'America/New_York']);
        $this->assertSame(SubscriptionLifecycleService::STATE_ACTIVE, $this->lifecycle->evaluateLifecycleState($sub));
    }

    public function test_manually_extending_expired_subscription_recalculates_effective_status_and_api_attributes(): void
    {
        $currency = Currency::first() ?: Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
        $plan = Plan::first() ?: Plan::create([
            'name' => 'Resolver Plan ' . uniqid(),
            'price' => 10,
            'frequency' => Plan::MONTHLY ?? 1,
            'currency_id' => $currency->id,
        ]);

        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $user = User::create([
            'first_name' => 'Sub',
            'last_name' => 'Owner',
            'email' => 'sub_resolver_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $user->assignRole($adminRole);

        $sub = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'start_date' => Carbon::now()->subDays(30),
            'end_date' => Carbon::now()->subDays(3),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $this->assertSame('EXPIRED', $sub->prepareAttributes()['effective_status']);
        $this->assertSame('Expired', $sub->prepareAttributes()['effective_status_label']);

        // Extend grace period
        $extended = $this->graceService->extendGracePeriod($sub, 5, $user, 'Manual QA grace extension');
        $this->assertSame('GRACE_PERIOD', $extended->prepareAttributes()['effective_status']);
        $this->assertSame('Grace Period', $extended->prepareAttributes()['effective_status_label']);
    }
}
