<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiAgentConfig;
use App\Models\AI\AiPromptTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStore;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\Providers\StubAIProvider;
use Database\Seeders\AiProviderDefaultsSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase15SafeSettingsConfigurationTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();
        StubAIProvider::fakeUsing(null);

        foreach (['view_pos_screen', 'manage_setting'] as $permName) {
            $perm = new Permission();
            $perm->name = $permName;
            $perm->display_name = $permName;
            $perm->guard_name = 'web';
            $perm->save();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $sadminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Super Admin', 'is_system' => true, 'is_active' => true]
        );
        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sadmin-settings@stockmate.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($sadminRole);
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        parent::tearDown();
    }

    public function test_superadmin_validates_global_voice_and_language_settings_and_blocks_non_superadmin(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);

        Sanctum::actingAs($tenantA['owner']);
        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_default_language' => 'bn'],
        ])->assertStatus(403);

        Sanctum::actingAs($this->superAdmin);

        // Invalid values rejected with 422
        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_default_language' => 'fr'],
        ])->assertStatus(422);

        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_default_tone' => 'invalid_tone'],
        ])->assertStatus(422);

        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_voice_speaking_speed' => '3.5'],
        ])->assertStatus(422);

        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_voice_max_seconds' => '999'],
        ])->assertStatus(422);

        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => ['ai_voice_default_voice' => 'UnknownVoice'],
        ])->assertStatus(422);

        // Valid global preferences saved cleanly
        $res = $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => [
                'ai_default_language' => 'bn',
                'ai_default_tone' => 'concise',
                'ai_voice_default_language' => 'bn',
                'ai_voice_default_voice' => 'Aoede',
                'ai_voice_speaking_speed' => '1.15',
                'ai_voice_max_seconds' => '90',
                'ai_voice_max_tts_chars' => '2000',
                'ai_voice_max_session_seconds' => '600',
                'ai_voice_auto_play_default' => '1',
            ],
        ])->assertStatus(200);

        $res->assertJsonPath('data.settings.ai_default_language', 'bn')
            ->assertJsonPath('data.settings.ai_default_tone', 'concise')
            ->assertJsonPath('data.settings.ai_voice_default_voice', 'Aoede')
            ->assertJsonPath('data.settings.ai_voice_speaking_speed', '1.15')
            ->assertJsonPath('data.settings.ai_voice_max_seconds', '90')
            ->assertJsonPath('data.settings.ai_voice_max_tts_chars', '2000')
            ->assertJsonPath('data.settings.ai_voice_auto_play_default', '1');

        $this->assertNotEmpty($res->json('data.setting_definitions.ai_voice_default_voice.options'));
    }

    public function test_superadmin_can_configure_agent_allowed_tools_and_preserve_prompt_versions(): void
    {
        (new AiProviderDefaultsSeeder())->run();
        Sanctum::actingAs($this->superAdmin);

        $paRes = $this->getJson('/api/sadmin/ai/prompts-agents')->assertStatus(200);
        $this->assertNotEmpty($paRes->json('data.available_tools'));
        $this->assertNotEmpty($paRes->json('data.default_agents.sales_analyst.system_prompt'));

        $salesAgent = AiAgentConfig::where('agent_key', 'sales_analyst')->firstOrFail();

        // Unknown / unregistered tool rejected with 422
        $this->putJson("/api/sadmin/ai/agents/{$salesAgent->id}", [
            'allowed_tools' => ['execute_raw_sql'],
        ])->assertStatus(422);

        // Valid registered tool subset persisted cleanly
        $this->putJson("/api/sadmin/ai/agents/{$salesAgent->id}", [
            'name' => 'Sales Analyst Pro',
            'allowed_tools' => ['get_sales_summary', 'get_top_selling_products'],
            'is_active' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.name', 'Sales Analyst Pro')
            ->assertJsonPath('data.allowed_tools', ['get_sales_summary', 'get_top_selling_products']);

        // Versioned prompt creation & rollback preservation
        $v1 = $this->postJson('/api/sadmin/ai/prompts', [
            'key' => 'agent_sales_analyst',
            'agent_key' => 'sales_analyst',
            'system_prompt' => 'V1 sales analyst prompt.',
        ])->assertStatus(200)->json('data.id');

        $v2 = $this->postJson('/api/sadmin/ai/prompts', [
            'key' => 'agent_sales_analyst',
            'agent_key' => 'sales_analyst',
            'system_prompt' => 'V2 sales analyst prompt.',
        ])->assertStatus(200)->assertJsonPath('data.version', 2)->json('data.id');

        $this->assertFalse((bool) AiPromptTemplate::find($v1)->is_active);
        $this->assertTrue((bool) AiPromptTemplate::find($v2)->is_active);

        $this->postJson("/api/sadmin/ai/prompts/{$v1}/activate")->assertStatus(200);
        $this->assertTrue((bool) AiPromptTemplate::find($v1)->is_active);
        $this->assertFalse((bool) AiPromptTemplate::find($v2)->is_active);

        // Invalid agent_key blocked
        $this->postJson('/api/sadmin/ai/prompts', [
            'key' => 'invalid_scope',
            'agent_key' => 'nonexistent_agent',
            'system_prompt' => 'Should fail.',
        ])->assertStatus(422);
    }

    public function test_store_ai_settings_enforce_authorization_tenant_isolation_and_apply_tone_in_orchestrator(): void
    {
        Sanctum::actingAs($this->superAdmin);
        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => [
                'ai_default_language' => 'bn',
                'ai_default_tone' => 'friendly',
                'ai_voice_auto_play_default' => '1',
            ],
        ])->assertStatus(200);

        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice', 'ai_custom_instructions']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot']);

        // Cashier without manage_setting cannot modify store-wide AI settings
        $cashierRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'cashier',
            'guard_name' => 'web',
            'tenant_id' => $tenantA['tenant_id'],
            'display_name' => 'Cashier',
            'is_active' => true,
        ]);
        $cashierRole->syncPermissions(['view_pos_screen']);
        $cashier = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'User',
            'email' => 'cashier-settings@alpha.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantA['tenant_id'],
            'status' => 1,
        ]);
        $cashier->assignRole($cashierRole);
        UserStore::create(['user_id' => $cashier->id, 'store_id' => $tenantA['store']->id]);

        Sanctum::actingAs($cashier);
        $this->getJson('/api/ai/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.can_edit_store_settings', false)
            ->assertJsonPath('data.preferred_language', 'bn')
            ->assertJsonPath('data.tone', 'friendly');

        $this->putJson('/api/ai/store-settings', [
            'preferred_language' => 'en',
            'tone' => 'concise',
        ])->assertStatus(403);

        // Manager with manage_setting can update authorized store settings
        $managerRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'store_manager',
            'guard_name' => 'web',
            'tenant_id' => $tenantA['tenant_id'],
            'display_name' => 'Manager',
            'is_active' => true,
        ]);
        $managerRole->syncPermissions(['view_pos_screen', 'manage_setting']);
        $manager = User::create([
            'first_name' => 'Store',
            'last_name' => 'Manager',
            'email' => 'manager-settings@alpha.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantA['tenant_id'],
            'status' => 1,
        ]);
        $manager->assignRole($managerRole);
        UserStore::create(['user_id' => $manager->id, 'store_id' => $tenantA['store']->id]);

        Sanctum::actingAs($manager);
        $this->getJson('/api/ai/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.can_edit_store_settings', true);

        $this->putJson('/api/ai/store-settings', [
            'preferred_language' => 'bn',
            'tone' => 'concise',
            'voice_auto_play' => true,
            'custom_instructions' => 'Always reply in BDT.',
        ])->assertStatus(200)
            ->assertJsonPath('data.tone', 'concise');

        // Verify Tenant B remains isolated and cannot enable voice_auto_play without ai_voice
        Sanctum::actingAs($tenantB['owner']);
        $this->getJson('/api/ai/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.custom_instructions', null);
        $this->putJson('/api/ai/store-settings', [
            'preferred_language' => 'en',
            'voice_auto_play' => true,
        ])->assertStatus(403);

        // Verify orchestrator injects Tenant A's tone & language into system prompt
        $capturedSystemPrompt = '';
        StubAIProvider::fakeUsing(function (AIRequestDTO $req) use (&$capturedSystemPrompt): AIResponseDTO {
            $capturedSystemPrompt = $req->systemPrompt;
            return new AIResponseDTO(content: 'Concise Bangla reply', provider: 'stub', model: 'stub-copilot');
        });

        Sanctum::actingAs($tenantA['owner']);
        $uuid = $this->postJson('/api/ai/conversations')->assertStatus(200)->json('data.uuid');
        $this->postJson("/api/ai/conversations/{$uuid}/messages", ['message' => 'Hello'])->assertStatus(200);

        $this->assertStringContainsString('Preferred Language: bn', $capturedSystemPrompt);
        $this->assertStringContainsString('Language Policy:', $capturedSystemPrompt);
        $this->assertStringContainsString('Response Tone: concise', $capturedSystemPrompt);
        $this->assertStringContainsString('Always reply in BDT.', $capturedSystemPrompt);
    }

    public function test_store_language_auto_en_bn_all_persist_and_apply_bilingual_prompt_policy(): void
    {
        Sanctum::actingAs($this->superAdmin);
        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => [
                'ai_default_language' => 'auto',
            ],
        ])->assertStatus(200);

        $tenant = $this->createTenantWithAiPlan('bilingual_prefs', ['ai_copilot', 'ai_voice']);
        Sanctum::actingAs($tenant['owner']);

        // Default inherits 'auto' cleanly
        $this->getJson('/api/ai/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.preferred_language', 'auto');

        // Saving 'en', 'bn', and 'auto' all persist accurately
        $this->putJson('/api/ai/store-settings', ['preferred_language' => 'en'])
            ->assertStatus(200)
            ->assertJsonPath('data.preferred_language', 'en');
        $this->putJson('/api/ai/store-settings', ['preferred_language' => 'bn'])
            ->assertStatus(200)
            ->assertJsonPath('data.preferred_language', 'bn');
        $this->putJson('/api/ai/store-settings', ['preferred_language' => 'auto'])
            ->assertStatus(200)
            ->assertJsonPath('data.preferred_language', 'auto');

        $capturedPrompt = '';
        StubAIProvider::fakeUsing(function (AIRequestDTO $req) use (&$capturedPrompt): AIResponseDTO {
            $capturedPrompt = $req->systemPrompt;
            return new AIResponseDTO(content: 'বাংলা এবং ইংরেজি দুইটিই বুঝতে পারছি।', provider: 'stub', model: 'stub-copilot');
        });

        $uuid = $this->postJson('/api/ai/conversations')->assertStatus(200)->json('data.uuid');
        $this->postJson("/api/ai/conversations/{$uuid}/messages", ['message' => 'আজকের বিক্রি কত?'])->assertStatus(200);
        $this->assertStringContainsString('Preferred Language: auto', $capturedPrompt);
        $this->assertStringContainsString('Automatically detect', $capturedPrompt);
    }
}
