<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GlobalEmailVerificationSettingTest extends TestCase
{
    use DatabaseTransactions;

    private function createStoreAdmin(bool $verified = true): User
    {
        $unique = uniqid();
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Store',
            'last_name' => 'Admin' . $unique,
            'email' => "storeadmin_{$unique}@example.com",
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => $verified ? now() : null,
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);

        $store = Store::create([
            'name' => 'Store ' . $unique,
            'user_id' => $user->id,
            'status' => 1,
        ]);
        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);

        $plan = Plan::first();
        if ($plan) {
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => Carbon::now(),
                'end_date' => Carbon::now()->addDays(30),
                'status' => Subscription::ACTIVE,
            ]);
        }

        return $user->fresh();
    }

    private function createSuperAdmin(bool $verified = true): User
    {
        $unique = uniqid();
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Super',
            'last_name' => 'Admin' . $unique,
            'email' => "superadmin_{$unique}@example.com",
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => $verified ? now() : null,
            'status' => 1,
        ]);
        $user->assignRole(Role::SUPER_ADMIN);

        return $user->fresh();
    }

    public function test_when_email_verification_enabled_unverified_user_cannot_login(): void
    {
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => 'true']);
        isEmailVerificationEnabled(true);

        $unverifiedAdmin = $this->createStoreAdmin(verified: false);

        $response = $this->postJson('/api/login', [
            'email' => $unverifiedAdmin->email,
            'password' => 'Password@123',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => __('messages.error.email_not_verified'),
        ]);
    }

    public function test_when_email_verification_enabled_verified_user_can_login(): void
    {
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => 'true']);
        isEmailVerificationEnabled(true);

        $verifiedAdmin = $this->createStoreAdmin(verified: true);

        $response = $this->postJson('/api/login', [
            'email' => $verifiedAdmin->email,
            'password' => 'Password@123',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => ['token', 'user', 'roles', 'permissions'],
            'message',
        ]);
    }

    public function test_when_email_verification_enabled_unverified_token_blocked_by_verified_middleware(): void
    {
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => 'true']);
        isEmailVerificationEnabled(true);

        $unverifiedAdmin = $this->createStoreAdmin(verified: false);
        $token = $unverifiedAdmin->createToken('test_token')->plainTextToken;

        // Route guarded by verified middleware
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/brands');

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => __('messages.error.email_not_verified'),
        ]);
    }

    public function test_when_email_verification_disabled_unverified_admin_can_login_and_access_app(): void
    {
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => 'false']);
        isEmailVerificationEnabled(true);

        $unverifiedAdmin = $this->createStoreAdmin(verified: false);
        $this->assertNull($unverifiedAdmin->email_verified_at);

        $response = $this->postJson('/api/login', [
            'email' => $unverifiedAdmin->email,
            'password' => 'Password@123',
        ]);

        $response->assertStatus(200);
        $token = $response->json('data.token');
        $this->assertNotEmpty($token);

        // Verify that existing email_verified_at was NOT modified in the database
        $this->assertNull($unverifiedAdmin->fresh()->email_verified_at);

        // Verify protected API route is accessible through verified middleware
        $protectedResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/brands');

        $protectedResponse->assertStatus(200);
    }

    public function test_when_email_verification_disabled_unverified_superadmin_can_login(): void
    {
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => '0']);
        isEmailVerificationEnabled(true);

        $unverifiedSuperAdmin = $this->createSuperAdmin(verified: false);
        $this->assertNull($unverifiedSuperAdmin->email_verified_at);

        $response = $this->postJson('/api/login', [
            'email' => $unverifiedSuperAdmin->email,
            'password' => 'Password@123',
        ]);

        $response->assertStatus(200);
        $token = $response->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertEquals(Role::SUPER_ADMIN, $response->json('data.roles'));

        // Super Admin protected route
        $sadminResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/sadmin/plans');

        $sadminResponse->assertStatus(200);
    }

    public function test_verified_users_continue_to_login_in_both_states(): void
    {
        $verifiedAdmin = $this->createStoreAdmin(verified: true);
        $originalVerifiedAt = $verifiedAdmin->email_verified_at;
        $this->assertNotNull($originalVerifiedAt);

        // State 1: Enabled
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => '1']);
        isEmailVerificationEnabled(true);

        $res1 = $this->postJson('/api/login', [
            'email' => $verifiedAdmin->email,
            'password' => 'Password@123',
        ]);
        $res1->assertStatus(200);

        // State 2: Disabled
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => '0']);
        isEmailVerificationEnabled(true);

        $res2 = $this->postJson('/api/login', [
            'email' => $verifiedAdmin->email,
            'password' => 'Password@123',
        ]);
        $res2->assertStatus(200);

        // Timestamps preserved
        $this->assertEquals(
            $originalVerifiedAt->toDateTimeString(),
            $verifiedAdmin->fresh()->email_verified_at->toDateTimeString()
        );
    }

    public function test_only_superadmin_can_view_and_modify_email_verification_setting(): void
    {
        $storeAdmin = $this->createStoreAdmin(verified: true);

        // Store Admin attempts to view Super Admin settings -> 403 Forbidden
        $adminGet = $this->actingAs($storeAdmin, 'sanctum')
            ->getJson('/api/sadmin/settings');
        $adminGet->assertStatus(403);

        // Store Admin attempts to update Super Admin settings -> 403 Forbidden
        $adminPost = $this->actingAs($storeAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', [
                'email_verification' => '0',
            ]);
        $adminPost->assertStatus(403);

        $superAdmin = User::withoutGlobalScope('tenant')->role(Role::SUPER_ADMIN)->firstOrFail();

        // Super Admin can view settings including email_verification
        $sadminGet = $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/sadmin/settings');
        $sadminGet->assertStatus(200);
        $this->assertArrayHasKey('email_verification', $sadminGet->json('data.attributes'));

        // Super Admin can update email_verification
        $sadminPost = $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', [
                'email_verification' => '0',
            ]);
        $sadminPost->assertStatus(200);

        $this->assertFalse(isEmailVerificationEnabled(true));
        $this->assertEquals('0', SadminSetting::where('key', 'email_verification')->value('value'));
    }

    public function test_dynamic_toggle_takes_effect_immediately_without_restart(): void
    {
        $superAdmin = User::withoutGlobalScope('tenant')->role(Role::SUPER_ADMIN)->firstOrFail();
        $unverifiedAdmin = $this->createStoreAdmin(verified: false);

        // 1. Initially enabled
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', ['email_verification' => '1'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', [
            'email' => $unverifiedAdmin->email,
            'password' => 'Password@123',
        ])->assertStatus(422);

        // 2. Dynamically disable via Super Admin settings API
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', ['email_verification' => '0'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', [
            'email' => $unverifiedAdmin->email,
            'password' => 'Password@123',
        ])->assertStatus(200);

        // 3. Dynamically re-enable via Super Admin settings API
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', ['email_verification' => '1'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', [
            'email' => $unverifiedAdmin->email,
            'password' => 'Password@123',
        ])->assertStatus(422);
    }
}
