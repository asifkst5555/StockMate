<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Subscription\SubscriptionAccessService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ConnectionBurstOptimizationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'mysql') {
            $dbName = (string) DB::connection()->getDatabaseName();
            if ($dbName === 'digital_inventory_pos' || ! str_contains($dbName, 'testing')) {
                $this->fail("Unsafe database '{$dbName}' detected.");
            }
        }
    }

    private function seedActiveTenantStoreAdmin(): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Burst',
            'last_name' => 'Owner',
            'email' => 'burst_' . uniqid() . '@example.com',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $perm = Permission::firstOrCreate(
            ['name' => 'manage_dashboard', 'guard_name' => 'web'],
            ['display_name' => 'Manage Dashboard']
        );
        $adminRole->givePermissionTo($perm);
        $user->assignRole($adminRole);

        $store = Store::create([
            'name' => 'Burst Main Store',
            'user_id' => $user->id,
            'status' => 1,
        ]);
        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $currency = Currency::first() ?? Currency::create([
            'name' => 'US Dollar',
            'code' => 'USD',
            'symbol' => '$',
        ]);
        $plan = Plan::create([
            'name' => 'Burst Plan ' . uniqid(),
            'currency_id' => $currency->id,
            'price' => 10,
            'frequency' => Plan::MONTHLY,
            'is_default' => 0,
            'trial_days' => 7,
            'no_of_stores' => 3,
            'is_active' => 1,
        ]);
        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
        ]);

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'plan_amount' => 10,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(20),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        return [$user->fresh(), $store->fresh(), $subscription];
    }

    public function test_subscription_access_summary_reuses_single_lifecycle_evaluation(): void
    {
        [$user, , $subscription] = $this->seedActiveTenantStoreAdmin();

        $service = app(SubscriptionAccessService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $summary = $service->getAccessSummary($user);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(SubscriptionAccessService::MODE_FULL_ACCESS, $summary['access_mode']);
        $this->assertTrue($summary['can_read']);
        $this->assertTrue($summary['can_write']);
        $this->assertFalse($summary['is_read_only']);
        $this->assertSame($subscription->id, $summary['lifecycle']['subscription_id']);

        // Single lifecycle evaluation avoids redundant 4x subscription lookups
        $subscriptionSelects = collect($queries)->filter(
            fn ($q) => str_contains((string) ($q['query'] ?? ''), 'subscriptions')
        );
        $this->assertLessThanOrEqual(3, $subscriptionSelects->count());
    }

    public function test_sadmin_public_settings_cache_invalidates_immediately_on_model_save(): void
    {
        SadminSetting::updateOrCreate(['key' => 'app_name'], ['value' => 'StockMate Original']);
        $this->assertSame('StockMate Original', getAppName());

        SadminSetting::updateOrCreate(['key' => 'app_name'], ['value' => 'StockMate Updated']);
        $this->assertSame('StockMate Updated', getAppName());
    }

    public function test_config_and_front_setting_preserve_rbac_and_minimize_sadmin_queries(): void
    {
        SadminSetting::updateOrCreate(['key' => 'app_name'], ['value' => 'StockMate App']);
        SadminSetting::updateOrCreate(['key' => 'show_version_on_footer'], ['value' => '1']);
        SadminSetting::updateOrCreate(['key' => 'default_country_code'], ['value' => 'BD']);
        SadminSetting::updateOrCreate(['key' => 'footer'], ['value' => 'Footer Text']);

        [$user] = $this->seedActiveTenantStoreAdmin();
        $this->actingAs($user, 'sanctum');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $configRes = $this->getJson('/api/config');
        $configQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $configRes->assertOk()
            ->assertJsonPath('data.has_role', true)
            ->assertJsonPath('data.store_name', 'Burst Main Store');

        // Single public cache load at most instead of per-key individual sadmin queries
        $sadminConfigQueries = collect($configQueries)->filter(
            fn ($q) => str_contains((string) ($q['query'] ?? ''), 'sadmin_settings')
        );
        $this->assertLessThanOrEqual(1, $sadminConfigQueries->count());

        DB::flushQueryLog();
        DB::enableQueryLog();
        $frontRes = $this->getJson('/api/front-setting');
        $frontQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $frontRes->assertOk()
            ->assertJsonPath('data.value.app_name', 'StockMate App');

        // Warm cache from /api/config means 0 sadmin_settings queries on /api/front-setting
        $sadminFrontQueries = collect($frontQueries)->filter(
            fn ($q) => str_contains((string) ($q['query'] ?? ''), 'sadmin_settings')
        );
        $this->assertSame(0, $sadminFrontQueries->count());
    }

    public function test_console_schedule_staggers_heavy_jobs_away_from_top_of_minute_boundary(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->keyBy('description');

        $this->assertTrue($events->has('queue-work-database'));
        $this->assertTrue($events->has('reports-process-scheduled'));
        $this->assertTrue($events->has('exports-purge-expired'));

        $this->assertSame('* * * * *', $events->get('queue-work-database')->expression);
        $this->assertSame('7,22,37,52 * * * *', $events->get('reports-process-scheduled')->expression);
        $this->assertSame('17 * * * *', $events->get('exports-purge-expired')->expression);
    }

    public function test_helpers_isolate_tenant_settings_and_active_store_across_switches(): void
    {
        [$ownerA, $storeA] = $this->seedActiveTenantStoreAdmin();
        [$ownerB, $storeB] = $this->seedActiveTenantStoreAdmin();
        $storeB->update(['name' => 'Burst Store Bravo']);

        \App\Models\Setting::withoutGlobalScopes()->create([
            'tenant_id' => $ownerA->tenant_id,
            'key' => 'store_name',
            'value' => 'Alpha Tenant Label',
        ]);
        \App\Models\Setting::withoutGlobalScopes()->create([
            'tenant_id' => $ownerB->tenant_id,
            'key' => 'store_name',
            'value' => 'Bravo Tenant Label',
        ]);

        $this->actingAs($ownerA);
        $this->assertSame('Burst Main Store', getActiveStoreName());
        $this->assertSame('Alpha Tenant Label', getSettingValue('store_name'));

        $this->actingAs($ownerB);
        $this->assertSame('Burst Store Bravo', getActiveStoreName());
        $this->assertSame('Bravo Tenant Label', getSettingValue('store_name'));
    }

    public function test_sadmin_public_cache_strictly_excludes_payment_secret_keys(): void
    {
        SadminSetting::updateOrCreate(['key' => 'app_name'], ['value' => 'Public App']);
        SadminSetting::updateOrCreate(
            ['key' => 'stripe_secret'],
            ['value' => SadminSetting::encryptSecret('sk_test_sensitive_value')]
        );

        $this->assertSame('Public App', getSadminSettingValue('app_name'));

        $cachedPublicMap = \Illuminate\Support\Facades\Cache::get(SadminSetting::PUBLIC_CACHE_KEY);
        $this->assertIsArray($cachedPublicMap);
        $this->assertArrayHasKey('app_name', $cachedPublicMap);
        foreach (SadminSetting::SECRET_KEYS as $secretKey) {
            $this->assertArrayNotHasKey($secretKey, $cachedPublicMap);
        }

        $this->assertSame('sk_test_sensitive_value', getSadminSettingValue('stripe_secret', true));
    }
}
