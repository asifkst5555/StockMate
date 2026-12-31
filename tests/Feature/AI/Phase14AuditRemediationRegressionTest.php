<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiAgentConfig;
use App\Models\AI\AiBudgetRule;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Models\SadminSetting;
use App\Services\AI\Agents\AgentRegistry;
use App\Services\AI\Agents\ConfirmationManager;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Tools\ProposeProductDraftTool;
use App\Services\AI\Tools\ProposePurchaseDraftTool;
use App\Services\AI\Usage\AIBudgetGuard;
use App\Services\AI\Voice\StubVoiceProvider;
use App\Services\AI\Voice\VoiceProviderManager;
use App\Services\AI\Voice\VoiceService;
use Database\Seeders\AiProviderDefaultsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase14AuditRemediationRegressionTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        StubVoiceProvider::fakeTtsUsing(null);
        StubVoiceProvider::fakeSttUsing(null);
    }

    protected function tearDown(): void
    {
        StubVoiceProvider::fakeTtsUsing(null);
        StubVoiceProvider::fakeSttUsing(null);
        parent::tearDown();
    }

    public function test_product_and_purchase_drafts_confirm_cleanly_with_full_strict_schema_fks(): void
    {
        $this->buildStrictProductAndPurchaseTables();
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_actions']);
        Sanctum::actingAs($tenantA['owner']);

        $ctx = AICopilotContext::fromAuthenticatedUser($tenantA['owner']);

        SadminSetting::create(['key' => 'ai_security_action_ttl_minutes', 'value' => '25']);

        /** @var ProposeProductDraftTool $prodTool */
        $prodTool = app(ProposeProductDraftTool::class);
        $prodProposal = $prodTool->execute([
            'name' => 'Premium Date Syrup',
            'product_price' => 450,
            'product_cost' => 300,
        ], $ctx);
        $this->assertTrue($prodProposal->ok);
        $prodUuid = $prodProposal->data['action_proposal']['uuid'];

        /** @var ConfirmationManager $confirmManager */
        $confirmManager = app(ConfirmationManager::class);
        $prodResult = $confirmManager->confirm($prodUuid, $tenantA['owner']);
        $this->assertSame('executed', $prodResult['proposal']->status);
        $createdProduct = DB::table('products')->where('id', $prodResult['result']['product_id'])->first();
        $this->assertNotNull($createdProduct);
        $this->assertNotNull($createdProduct->main_product_id);
        $this->assertGreaterThan(0, (int) $createdProduct->product_category_id);
        $this->assertSame('Premium Date Syrup', $createdProduct->name);
        $this->assertSame(0, (int) $createdProduct->is_active); // Saved safely as inactive draft

        $supId = DB::table('suppliers')->insertGetId(['tenant_id' => $tenantA['tenant_id'], 'name' => 'Dhaka Suppliers']);
        /** @var ProposePurchaseDraftTool $poTool */
        $poTool = app(ProposePurchaseDraftTool::class);
        $poProposal = $poTool->execute([
            'supplier_id' => $supId,
            'warehouse_id' => $tenantA['warehouse']->id,
            'items' => [['product_id' => $createdProduct->id, 'quantity' => 5, 'unit_cost' => 300]],
        ], $ctx);
        $this->assertTrue($poProposal->ok);
        $poUuid = $poProposal->data['action_proposal']['uuid'];

        $poResult = $confirmManager->confirm($poUuid, $tenantA['owner']);
        $this->assertSame(1, $poResult['result']['items_created']);
        $this->assertSame(1, DB::table('purchases')->where('id', $poResult['result']['purchase_id'])->where('lifecycle_state', 'draft')->count());
        $this->assertSame(1, DB::table('purchase_items')->where('purchase_id', $poResult['result']['purchase_id'])->count());
    }

    public function test_voice_manager_selects_stt_and_tts_capabilities_and_logs_errors_safely(): void
    {
        (new AiProviderDefaultsSeeder())->run();

        $openai = AiProvider::where('slug', 'openai')->firstOrFail();
        $openai->is_active = true;
        $openai->setPlainApiKey('sk-voice-check-123456');
        $openai->save();

        /** @var VoiceProviderManager $vpm */
        $vpm = app(VoiceProviderManager::class);
        $stt = $vpm->resolveStt();
        $tts = $vpm->resolveTts();

        $this->assertSame('gpt-4o-mini-transcribe', $stt['model_key']);
        $this->assertSame('gpt-4o-mini-tts', $tts['model_key']);

        // Stub fallback works without null-provider crash & recordError logs properly
        $openai->is_active = false;
        $openai->save();
        AiFeatureRoute::query()->delete();

        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);
        $ctx = AICopilotContext::fromAuthenticatedUser($tenantA['owner']);

        StubVoiceProvider::fakeTtsUsing(function () {
            throw new AIProviderException('Upstream 502 fault', 502, 'upstream_502');
        });

        try {
            app(VoiceService::class)->synthesizeSpeech('Hello', $ctx);
            $this->fail('Expected AIProviderException');
        } catch (AIProviderException $e) {
            $this->assertSame(502, $e->httpStatus);
        }

        $this->assertSame(1, AiErrorLog::where('feature_key', 'voice_tts')->where('error_code', 'upstream_502')->count());
    }

    public function test_agent_registry_honors_is_active_seeder_and_budget_guard_isolates_plan_scope(): void
    {
        (new AiProviderDefaultsSeeder())->run();
        $this->assertSame(8, AiAgentConfig::count());
        $this->assertNotNull(AiFeatureRoute::where('feature_key', 'summarization')->first());
        $this->assertNotNull(AiFeatureRoute::where('feature_key', 'voice_stt')->first());
        $this->assertNotNull(AiFeatureRoute::where('feature_key', 'voice_tts')->first());

        $resolved = app(AgentRegistry::class)->resolve('sales_analyst');
        $this->assertSame('sales_analyst', $resolved['agent_key']);

        // Plan-scoped budget rule for tenant A's plan must NOT count unrelated tenant spend
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot']);

        AiUsageLog::create([
            'tenant_id' => $tenantB['tenant_id'],
            'feature_key' => 'copilot_chat',
            'provider' => 'stub',
            'model' => 'stub-copilot',
            'estimated_cost_usd' => 999.00,
            'status' => AiUsageLog::STATUS_SUCCESS,
            'created_at' => now(),
        ]);

        AiBudgetRule::create([
            'scope_type' => AiBudgetRule::SCOPE_PLAN,
            'scope_id' => (string) $tenantA['plan']->id,
            'monthly_budget_usd' => 50.00,
            'hard_stop' => true,
            'is_active' => true,
        ]);

        $ctxA = AICopilotContext::fromAuthenticatedUser($tenantA['owner']);
        app(AIBudgetGuard::class)->assertAllowed($ctxA, 'copilot_chat');
        $this->assertTrue(true);
    }

    private function buildStrictProductAndPurchaseTables(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('short_name');
            $table->unsignedBigInteger('base_unit');
            $table->timestamps();
        });
        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code');
            $table->string('product_unit')->nullable();
            $table->integer('product_type')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code');
            $table->string('product_code');
            $table->integer('barcode_symbol')->default(1);
            $table->unsignedBigInteger('product_category_id');
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->double('product_cost');
            $table->double('product_price');
            $table->string('product_unit');
            $table->string('sale_unit')->nullable();
            $table->string('purchase_unit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('stock_alert')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('product_category_id')->references('id')->on('product_categories');
        });
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->date('date');
            $table->string('reference_code')->nullable();
            $table->double('grand_total')->nullable();
            $table->double('paid_amount')->nullable();
            $table->integer('status')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_cost')->nullable();
            $table->double('net_unit_cost')->nullable();
            $table->integer('tax_type');
            $table->double('tax_value')->nullable();
            $table->double('tax_amount')->nullable();
            $table->integer('discount_type');
            $table->double('discount_value')->nullable();
            $table->double('discount_amount')->nullable();
            $table->integer('purchase_unit');
            $table->double('quantity')->nullable();
            $table->double('sub_total')->nullable();
            $table->timestamps();
        });
    }
}
