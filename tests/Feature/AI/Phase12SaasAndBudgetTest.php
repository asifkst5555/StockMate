<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiBudgetRule;
use App\Models\AI\AiConversation;
use App\Models\AI\AiMessage;
use App\Models\AI\AiUsageLog;
use App\Models\SadminSetting;
use App\Models\TenantEntitlementOverride;
use App\Services\PlanFeatureService;
use Database\Seeders\AiSaasModulesSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase12SaasAndBudgetTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();
        (new AiSaasModulesSeeder())->run();
    }

    public function test_saas_modules_seeder_and_plan_feature_map_expose_all_four_ai_entitlements_with_dependencies(): void
    {
        foreach (['ai_copilot', 'ai_actions', 'ai_voice', 'ai_custom_instructions'] as $key) {
            $this->assertArrayHasKey($key, PlanFeatureService::FEATURE_PERMISSION_MAP);
        }

        $this->assertSame(3, DB::table('saas_feature_dependencies')->count());

        $tenant = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);
        /** @var PlanFeatureService $planService */
        $planService = app(PlanFeatureService::class);
        $this->assertTrue($planService->hasFeature($tenant['owner'], 'ai_copilot'));
        $this->assertTrue($planService->hasFeature($tenant['owner'], 'ai_voice'));

        // Tenant override disabling base ai_copilot must cascade-disable dependent ai_voice
        TenantEntitlementOverride::create([
            'owner_user_id' => $tenant['owner']->id,
            'tenant_id' => $tenant['tenant_id'],
            'feature_id' => $this->aiSaasFeatures['ai_copilot']->id,
            'scope_key' => 'feature:ai_copilot',
            'override_mode' => TenantEntitlementOverride::MODE_DISABLE,
            'reason' => 'Suspended for QA check',
        ]);

        $this->assertFalse($planService->hasFeature($tenant['owner'], 'ai_voice'));
    }

    public function test_global_tenant_user_budgets_enforce_hard_caps_and_preserve_history_when_disabled(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        Sanctum::actingAs($tenantA['owner']);

        $convUuid = $this->postJson('/api/ai/conversations', ['title' => 'Historical Chat'])->assertStatus(200)->json('data.uuid');
        $this->postJson("/api/ai/conversations/{$convUuid}/messages", ['message' => 'Hello'])->assertStatus(200);

        // Enforce daily request limit = 1 for this tenant -> 2nd message in same day is blocked with 429
        AiBudgetRule::create([
            'scope_type' => AiBudgetRule::SCOPE_TENANT,
            'scope_id' => $tenantA['tenant_id'],
            'daily_request_limit' => 1,
            'hard_stop' => true,
            'is_active' => true,
        ]);

        $this->postJson("/api/ai/conversations/{$convUuid}/messages", ['message' => 'Blocked 2nd message'])
            ->assertStatus(429);

        $this->assertSame(
            1,
            AiUsageLog::where('tenant_id', $tenantA['tenant_id'])
                ->where('status', AiUsageLog::STATUS_BUDGET_BLOCKED)
                ->count()
        );

        // Global monthly USD cap also blocks requests cleanly
        AiBudgetRule::where('scope_type', AiBudgetRule::SCOPE_TENANT)->delete();
        AiUsageLog::create([
            'tenant_id' => 'another-tenant',
            'feature_key' => 'copilot_chat',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'estimated_cost_usd' => 100.00,
            'status' => AiUsageLog::STATUS_SUCCESS,
            'created_at' => now(),
        ]);
        AiBudgetRule::create([
            'scope_type' => AiBudgetRule::SCOPE_GLOBAL,
            'monthly_budget_usd' => 100.00,
            'hard_stop' => true,
            'is_active' => true,
        ]);
        $this->postJson("/api/ai/conversations/{$convUuid}/messages", ['message' => 'Blocked by global budget'])
            ->assertStatus(429);

        // Disabling AI via global SadminSetting blocks new chats (503) WITHOUT deleting historical records!
        AiBudgetRule::query()->delete();
        SadminSetting::create(['key' => 'ai_copilot_enabled', 'value' => '0']);
        $this->postJson("/api/ai/conversations/{$convUuid}/messages", ['message' => 'Blocked by kill switch'])
            ->assertStatus(503);

        $this->assertSame(1, AiConversation::where('uuid', $convUuid)->count());
        $this->assertGreaterThanOrEqual(2, AiMessage::count());
        $this->assertGreaterThanOrEqual(1, AiUsageLog::where('tenant_id', $tenantA['tenant_id'])->count());
    }

    public function test_custom_instructions_require_ai_custom_instructions_entitlement(): void
    {
        $tenantNoCustom = $this->createTenantWithAiPlan('basic-ai', ['ai_copilot']);
        Sanctum::actingAs($tenantNoCustom['owner']);

        $this->putJson('/api/ai/store-settings', [
            'custom_instructions' => 'Do something custom',
            'preferred_language' => 'bn',
        ])->assertStatus(403);

        // Basic language setting without custom_instructions still allowed on ai_copilot
        $this->putJson('/api/ai/store-settings', [
            'custom_instructions' => '',
            'preferred_language' => 'bn',
        ])->assertStatus(200);
    }
}
