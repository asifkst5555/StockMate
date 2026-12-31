<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiProvider;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase6SadminAiManagementTest extends TestCase
{
    private User $superAdmin;
    private User $storeAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBaseSchema();
        foreach ([
            'database/migrations/2026_12_30_100001_create_ai_providers_table.php',
            'database/migrations/2026_12_30_100002_create_ai_models_table.php',
            'database/migrations/2026_12_30_100003_create_ai_feature_routes_table.php',
            'database/migrations/2026_12_30_100004_create_ai_usage_logs_table.php',
            'database/migrations/2026_12_30_100005_create_ai_error_logs_table.php',
            'database/migrations/2026_12_30_100006_create_ai_prompt_templates_table.php',
            'database/migrations/2026_12_30_100007_create_ai_agent_configs_table.php',
            'database/migrations/2026_12_30_100008_create_ai_budget_rules_table.php',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => $migration, '--force' => true]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $sadminRole = Role::create(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'display_name' => 'Super Admin']);
        $adminRole = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sadmin@stockmate.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($sadminRole);

        $this->storeAdmin = User::create([
            'first_name' => 'Store',
            'last_name' => 'Owner',
            'email' => 'owner@stockmate.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => 'tenant-1',
            'status' => 1,
        ]);
        $this->storeAdmin->assignRole($adminRole);
    }

    public function test_non_superadmin_is_forbidden_from_all_sadmin_ai_endpoints(): void
    {
        Sanctum::actingAs($this->storeAdmin);

        $this->getJson('/api/sadmin/ai/dashboard')->assertStatus(403);
        $this->getJson('/api/sadmin/ai/providers')->assertStatus(403);
        $this->postJson('/api/sadmin/ai/providers', [])->assertStatus(403);
        $this->getJson('/api/sadmin/ai/budgets')->assertStatus(403);
    }

    public function test_superadmin_can_crud_providers_rotate_masked_keys_and_test_connection(): void
    {
        Sanctum::actingAs($this->superAdmin);

        // SSRF URL blocked
        $this->postJson('/api/sadmin/ai/providers', [
            'slug' => 'bad-local',
            'name' => 'Bad Local',
            'driver' => 'custom',
            'base_url' => 'http://169.254.169.254/latest',
        ])->assertStatus(422);

        // Valid creation
        $createRes = $this->postJson('/api/sadmin/ai/providers', [
            'slug' => 'openai-main',
            'name' => 'OpenAI Main',
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'api_key' => 'sk-live-secret-abcd',
            'is_active' => true,
        ])->assertStatus(200);

        $body = $createRes->json('data');
        $this->assertTrue($body['api_key_configured']);
        $this->assertSame('sk-l••••••••abcd', $body['api_key_masked']);
        $this->assertStringNotContainsString('sk-live-secret-abcd', $createRes->getContent());

        $providerId = $body['id'];

        // Rotate key
        $rotateRes = $this->postJson("/api/sadmin/ai/providers/{$providerId}/rotate-key", [
            'api_key' => 'sk-new-rotated-9999',
        ])->assertStatus(200);
        $this->assertSame('sk-n••••••••9999', $rotateRes->json('data.api_key_masked'));

        // Test connection via Http::fake()
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'OK']]],
                'usage' => ['prompt_tokens' => 4, 'completion_tokens' => 1],
            ], 200),
        ]);

        $testRes = $this->postJson("/api/sadmin/ai/providers/{$providerId}/test", [
            'model_key' => 'gpt-4o-mini',
        ])->assertStatus(200);
        $this->assertTrue($testRes->json('data.ok'));
        $this->assertSame('healthy', AiProvider::find($providerId)->health_status);
    }

    public function test_superadmin_can_manage_models_routing_prompts_budgets_and_dashboard(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $provRes = $this->postJson('/api/sadmin/ai/providers', [
            'slug' => 'gemini-main',
            'name' => 'Gemini',
            'driver' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'api_key' => 'AIzaKey1234567890',
            'is_active' => true,
        ])->assertStatus(200);

        $providerId = $provRes->json('data.id');

        $modelRes = $this->postJson('/api/sadmin/ai/models', [
            'ai_provider_id' => $providerId,
            'model_key' => 'gemini-3.5-flash-lite',
            'display_name' => 'Gemini 3.5 Flash Lite',
            'capabilities' => ['chat', 'streaming', 'tools'],
            'input_cost_per_1m' => 0.10,
            'output_cost_per_1m' => 0.40,
        ])->assertStatus(200);

        $this->postJson('/api/sadmin/ai/models', [
            'ai_provider_id' => $providerId,
            'model_key' => 'gemini-2.5-flash',
            'display_name' => 'Deprecated Gemini 2.5 Flash',
            'is_active' => true,
        ])->assertStatus(422);

        $modelId = $modelRes->json('data.id');

        $this->putJson('/api/sadmin/ai/routing/route', [
            'feature_key' => 'copilot_chat',
            'primary_model_id' => $modelId,
            'temperature' => 0.25,
            'max_tokens' => 1200,
        ])->assertStatus(200);

        $this->putJson('/api/sadmin/ai/routing/settings', [
            'settings' => [
                'ai_copilot_enabled' => '1',
                'ai_security_retention_days' => '60',
            ],
        ])->assertStatus(200);

        $this->postJson('/api/sadmin/ai/prompts', [
            'key' => 'copilot_system_base',
            'system_prompt' => 'Always cite deterministic StockMate metrics.',
        ])->assertStatus(200)->assertJsonPath('data.version', 1);

        $this->postJson('/api/sadmin/ai/budgets', [
            'scope_type' => 'global',
            'monthly_budget_usd' => 250,
            'daily_request_limit' => 2000,
        ])->assertStatus(200);

        $this->getJson('/api/sadmin/ai/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.providers_total', 1);

        $this->getJson('/api/sadmin/ai/logs')->assertStatus(200);
    }

    private function buildBaseSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->boolean('status')->default(1);
            $table->string('language')->default('en');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('display_name')->nullable();
            $table->string('tenant_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('display_name')->nullable();
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_entitlement_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 64);
            $table->string('target_type', 64)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->json('previous_state')->nullable();
            $table->json('new_state')->nullable();
            $table->string('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }
}
