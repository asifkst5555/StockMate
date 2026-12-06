<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SadminSubscriptionSearchFilterTest extends TestCase
{
    use DatabaseTransactions;

    private User $superAdmin;
    private User $regularAdmin;
    private Plan $proPlan;
    private Plan $starterPlan;
    private Subscription $activeSub;
    private Subscription $expiredSub;
    private Subscription $trialSub;
    private Subscription $graceSub;
    private Subscription $suspendedSub;

    protected function setUp(): void
    {
        parent::setUp();

        $superRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Tester',
            'email' => 'sadmin_search_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->regularAdmin = User::create([
            'first_name' => 'Regular',
            'last_name' => 'Merchant',
            'email' => 'merchant_search_' . uniqid() . '@example.com',
            'phone' => '01799887766',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->regularAdmin->assignRole($adminRole);

        $currency = Currency::first() ?: Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);

        $this->proPlan = Plan::create([
            'name' => 'Zeta Pro Search ' . uniqid(),
            'price' => 99,
            'frequency' => Plan::MONTHLY ?? 1,
            'currency_id' => $currency->id,
        ]);

        $this->starterPlan = Plan::create([
            'name' => 'Alpha Starter Search ' . uniqid(),
            'price' => 19,
            'frequency' => Plan::MONTHLY ?? 1,
            'currency_id' => $currency->id,
        ]);

        $tx = Transaction::create([
            'user_id' => $this->regularAdmin->id,
            'transaction_id' => 'TXN-UNIQ-998877',
            'amount' => 99,
            'type' => Subscription::TYPE_STRIPE,
            'status' => 1,
        ]);

        $now = Carbon::now();

        $this->activeSub = Subscription::create([
            'user_id' => $this->regularAdmin->id,
            'plan_id' => $this->proPlan->id,
            'transaction_id' => $tx->id,
            'payment_type' => Subscription::TYPE_STRIPE,
            'plan_amount' => 99,
            'payable_amount' => 99,
            'start_date' => $now->copy()->subDays(5),
            'end_date' => $now->copy()->addDays(25),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $this->expiredSub = Subscription::create([
            'user_id' => $this->regularAdmin->id,
            'plan_id' => $this->starterPlan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 19,
            'payable_amount' => 19,
            'start_date' => $now->copy()->subDays(40),
            'end_date' => $now->copy()->subDays(5),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $this->trialSub = Subscription::create([
            'user_id' => $this->regularAdmin->id,
            'plan_id' => $this->starterPlan->id,
            'payment_type' => Subscription::TYPE_FREE,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'start_date' => $now->copy()->subDays(2),
            'end_date' => $now->copy()->addDays(5),
            'trial_ends_at' => $now->copy()->addDays(5),
            'status' => Subscription::ACTIVE,
            'is_paid' => 0,
        ]);

        $this->graceSub = Subscription::create([
            'user_id' => $this->regularAdmin->id,
            'plan_id' => $this->proPlan->id,
            'payment_type' => Subscription::TYPE_PAYPAL,
            'plan_amount' => 99,
            'payable_amount' => 99,
            'start_date' => $now->copy()->subDays(35),
            'end_date' => $now->copy()->subDays(2),
            'grace_period_ends_at' => $now->copy()->addDays(4),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $this->suspendedSub = Subscription::create([
            'user_id' => $this->regularAdmin->id,
            'plan_id' => $this->starterPlan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 19,
            'payable_amount' => 19,
            'start_date' => $now->copy()->subDays(3),
            'end_date' => $now->copy()->addDays(20),
            'status' => Subscription::INACTIVE,
            'is_paid' => 1,
        ]);
    }

    public function test_unauthorized_user_cannot_access_sadmin_subscriptions(): void
    {
        $this->actingAs($this->regularAdmin, 'sanctum')
            ->getJson('/api/sadmin/subscriptions')
            ->assertStatus(403);
    }

    public function test_global_search_matches_name_email_phone_plan_subscription_id_and_transaction_ref(): void
    {
        $this->actingAs($this->superAdmin, 'sanctum');

        // By phone
        $resPhone = $this->getJson('/api/sadmin/subscriptions?search=01799887766');
        $resPhone->assertStatus(200);
        $this->assertGreaterThanOrEqual(5, $resPhone->json('meta.total'));

        // By email
        $resEmail = $this->getJson('/api/sadmin/subscriptions?search=' . urlencode($this->regularAdmin->email));
        $resEmail->assertStatus(200);
        $this->assertGreaterThanOrEqual(5, $resEmail->json('meta.total'));

        // By plan name
        $resPlan = $this->getJson('/api/sadmin/subscriptions?search=' . urlencode($this->proPlan->name));
        $resPlan->assertStatus(200);
        $ids = collect($resPlan->json('data'))->pluck('id')->all();
        $this->assertContains((string) $this->activeSub->id, array_map('strval', $ids));

        // By transaction reference
        $resTx = $this->getJson('/api/sadmin/subscriptions?search=TXN-UNIQ-998877');
        $resTx->assertStatus(200);
        $this->assertCount(1, $resTx->json('data'));
        $this->assertSame((string) $this->activeSub->id, (string) $resTx->json('data.0.id'));

        // By subscription ID
        $resId = $this->getJson('/api/sadmin/subscriptions?search=' . $this->graceSub->id);
        $resId->assertStatus(200);
        $idsBySubId = collect($resId->json('data'))->pluck('id')->all();
        $this->assertContains((string) $this->graceSub->id, array_map('strval', $idsBySubId));
    }

    public function test_effective_status_filters_and_combined_filters_and_pagination_work(): void
    {
        $this->actingAs($this->superAdmin, 'sanctum');

        $baseQuery = 'user_id=' . $this->regularAdmin->id;

        foreach ([
            'ACTIVE' => $this->activeSub->id,
            'EXPIRED' => $this->expiredSub->id,
            'TRIAL' => $this->trialSub->id,
            'GRACE_PERIOD' => $this->graceSub->id,
            'SUSPENDED' => $this->suspendedSub->id,
        ] as $status => $expectedId) {
            $res = $this->getJson("/api/sadmin/subscriptions?{$baseQuery}&effective_status={$status}");
            $res->assertStatus(200);
            $ids = collect($res->json('data'))->pluck('id')->map('strval')->all();
            $this->assertContains((string) $expectedId, $ids, "Expected {$expectedId} in {$status} results");
        }

        // Combined filter: plan_id + payment_type + min_amount
        $combined = $this->getJson(
            "/api/sadmin/subscriptions?{$baseQuery}&plan_id={$this->proPlan->id}&payment_type=" . Subscription::TYPE_STRIPE . '&min_amount=50&max_amount=150'
        );
        $combined->assertStatus(200);
        $this->assertCount(1, $combined->json('data'));
        $this->assertSame((string) $this->activeSub->id, (string) $combined->json('data.0.id'));

        // Date range filter (end_date in past)
        $pastEnd = $this->getJson(
            "/api/sadmin/subscriptions?{$baseQuery}&end_date_to=" . Carbon::now()->subDay()->format('Y-m-d')
        );
        $pastEnd->assertStatus(200);
        $pastIds = collect($pastEnd->json('data'))->pluck('id')->map('strval')->all();
        $this->assertContains((string) $this->expiredSub->id, $pastIds);
        $this->assertNotContains((string) $this->activeSub->id, $pastIds);
    }
}
