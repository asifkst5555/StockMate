<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiActionProposal;
use App\Models\Permission;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\AI\Agents\ConfirmationManager;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIToolCallDTO;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Providers\StubAIProvider;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\AI\Security\RedactionService;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Voice\GroqWhisperVoiceProvider;
use App\Services\AI\Voice\OpenAIVoiceProvider;
use App\Services\Rbac\RoleResolutionService;
use App\Services\Rbac\RoleTemplateRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase16UserWiseRbacAndSecurityTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    private User $superAdmin;
    private array $tenantA;
    private array $tenantB;
    private Store $branchStoreA2;
    private Warehouse $branchWarehouseA2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->buildAllBusinessTables();
        $this->seedAllPermissions();
        $this->seedStubAiProvider('copilot_chat');
        $this->seedStubAiProvider('voice_stt');
        $this->seedStubAiProvider('voice_tts');

        $sadminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Super Admin', 'is_system' => true, 'is_active' => true]
        );
        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sadmin16@stockmate.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($sadminRole);

        $this->tenantA = $this->createTenantWithAiPlan('alpha16', ['ai_copilot', 'ai_actions', 'ai_voice', 'ai_custom_instructions']);
        $this->tenantB = $this->createTenantWithAiPlan('beta16', ['ai_copilot', 'ai_actions', 'ai_voice']);

        $this->branchStoreA2 = Store::create([
            'name' => 'Alpha Branch Two',
            'tenant_id' => $this->tenantA['tenant_id'],
            'user_id' => $this->tenantA['owner']->id,
            'currency_id' => 1,
            'status' => 1,
        ]);
        $this->branchWarehouseA2 = Warehouse::create([
            'tenant_id' => $this->tenantA['tenant_id'],
            'store_id' => $this->branchStoreA2->id,
            'name' => 'Branch Two Warehouse',
            'phone' => '01700000022',
            'country' => 'BD',
            'city' => 'Chattogram',
        ]);

        // Seed 5 predefined system role templates cleanly via RoleResolutionService
        app(RoleResolutionService::class)->ensureAssignableSystemPresets();
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        config(['subscription.enforce_quotas' => false]);
        parent::tearDown();
    }

    public function test_role_wise_access_relies_strictly_on_assigned_permissions_and_preset_templates(): void
    {
        /** @var ToolRegistry $registry */
        $registry = app(ToolRegistry::class);

        // 1. Cashier / POS Operator (system_preset_pos_operator)
        $cashierPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_POS_OPERATOR)->firstOrFail();
        $cashier = $this->createStaffUser($this->tenantA, 'cashier16@alpha.test', $cashierPreset);
        $cashierCtx = AICopilotContext::fromAuthenticatedUser($cashier);

        $this->assertTrue($registry->execute('search_products_info', [], $cashierCtx)->ok);
        $this->assertFalse($registry->execute('get_profit_and_loss', [], $cashierCtx)->ok);
        $this->assertFalse($registry->execute('get_expense_summary', [], $cashierCtx)->ok);
        $this->assertFalse($registry->execute('propose_product_draft', ['name' => 'X', 'product_price' => 10], $cashierCtx)->ok);
        Sanctum::actingAs($cashier);
        $this->putJson('/api/ai/store-settings', ['preferred_language' => 'bn'])->assertStatus(403);
        $this->getJson('/api/ai/user-access')->assertStatus(403);

        // 2. Inventory Staff (system_preset_inventory_staff) has view_operational_reports, NOT expense/P&L perms
        $invPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_INVENTORY_STAFF)->firstOrFail();
        $invUser = $this->createStaffUser($this->tenantA, 'inventory16@alpha.test', $invPreset);
        $invCtx = AICopilotContext::fromAuthenticatedUser($invUser);

        $this->assertTrue($registry->execute('get_inventory_alerts', [], $invCtx)->ok);
        $deniedExpense = $registry->execute('get_expense_summary', [], $invCtx);
        $this->assertFalse($deniedExpense->ok);
        $this->assertStringContainsString('Permission denied', (string) $deniedExpense->error);
        $this->assertFalse($registry->execute('get_profit_and_loss', [], $invCtx)->ok);

        // 3. Manager (system_preset_manager) lacks view_profit_loss_reports & view_cost_margin_reports
        $mgrPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_MANAGER)->firstOrFail();
        $mgrUser = $this->createStaffUser($this->tenantA, 'manager16@alpha.test', $mgrPreset);
        $mgrCtx = AICopilotContext::fromAuthenticatedUser($mgrUser);

        $this->assertFalse($registry->execute('get_profit_and_loss', [], $mgrCtx)->ok);
        $overview = $registry->execute('get_business_overview', [], $mgrCtx);
        $this->assertTrue($overview->ok);
        $this->assertTrue($overview->data['pnl_redacted_by_rbac']);
        $this->assertNull($overview->data['pnl']);

        // 4. Accountant (system_preset_accountant) can view P&L and Expenses, cannot draft products/purchases
        $accPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_ACCOUNTANT)->firstOrFail();
        $accUser = $this->createStaffUser($this->tenantA, 'accountant16@alpha.test', $accPreset);
        $accCtx = AICopilotContext::fromAuthenticatedUser($accUser);

        $pnlRes = $registry->execute('get_profit_and_loss', [], $accCtx);
        $this->assertTrue($pnlRes->ok, (string) $pnlRes->error);
        $this->assertTrue($registry->execute('get_expense_summary', [], $accCtx)->ok);
        $this->assertFalse($registry->execute('propose_product_draft', ['name' => 'Blocked', 'product_price' => 50], $accCtx)->ok);

        // 5. Custom role LITERALLY named 'Manager' or 'Salesperson' gets NO implicit role-name grant
        $customMgrRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'Manager',
            'display_name' => 'Custom Minimal Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA['tenant_id'],
            'owner_user_id' => $this->tenantA['owner']->id,
            'is_active' => true,
        ]);
        $customMgrRole->syncPermissions(['view_sale', 'view_products']); // NO dashboard/expense/P&L/product create!
        $customMgr = $this->createStaffUser($this->tenantA, 'minimalmgr@alpha.test', $customMgrRole);
        $customMgrCtx = AICopilotContext::fromAuthenticatedUser($customMgr);

        $this->assertTrue($registry->execute('get_sales_summary', [], $customMgrCtx)->ok);
        $this->assertFalse($registry->execute('get_profit_and_loss', [], $customMgrCtx)->ok);
        $this->assertFalse($registry->execute('get_expense_summary', [], $customMgrCtx)->ok);
        $this->assertFalse($registry->execute('propose_product_draft', ['name' => 'NoPerm', 'product_price' => 25], $customMgrCtx)->ok);

        // Salesperson with ONLY sale permissions cannot run inventory adjustments/product creation
        $salespersonRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'Salesperson',
            'display_name' => 'Salesperson',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA['tenant_id'],
            'owner_user_id' => $this->tenantA['owner']->id,
            'is_active' => true,
        ]);
        $salespersonRole->syncPermissions(['view_pos_screen', 'view_sale', 'create_sale']);
        $salesperson = $this->createStaffUser($this->tenantA, 'salesperson@alpha.test', $salespersonRole);
        $spCtx = AICopilotContext::fromAuthenticatedUser($salesperson);

        $this->assertTrue($registry->execute('get_sales_summary', [], $spCtx)->ok);
        $this->assertFalse($registry->execute('get_inventory_alerts', [], $spCtx)->ok);
        $this->assertFalse($registry->execute('propose_product_draft', ['name' => 'Blocked', 'product_price' => 25], $spCtx)->ok);
    }

    public function test_subscription_plan_feature_disabling_reports_blocks_ai_report_tools_for_staff(): void
    {
        $accPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_ACCOUNTANT)->firstOrFail();
        $accUser = $this->createStaffUser($this->tenantA, 'acc_plan@alpha.test', $accPreset);

        // Turn off 'reports' legacy module on Tenant A plan
        PlanFeature::where('plan_id', $this->tenantA['plan']->id)->update(['reports' => 0]);

        $registry = app(ToolRegistry::class);
        $accCtx = AICopilotContext::fromAuthenticatedUser($accUser);

        $res = $registry->execute('get_profit_and_loss', [], $accCtx);
        $this->assertFalse($res->ok);
        $this->assertStringContainsString('Permission denied', (string) $res->error);
    }

    public function test_user_wise_ai_settings_enforce_copilot_voice_tools_and_tenant_isolation(): void
    {
        $mgrPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_MANAGER)->firstOrFail();
        $mgrUser = $this->createStaffUser($this->tenantA, 'mgr_policy@alpha.test', $mgrPreset);
        $otherTenantUser = $this->createStaffUser($this->tenantB, 'mgr_beta@beta.test', $mgrPreset);

        // Cashier cannot view or mutate user AI access (403)
        $cashierPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_POS_OPERATOR)->firstOrFail();
        $cashier = $this->createStaffUser($this->tenantA, 'cashier_deny@alpha.test', $cashierPreset);
        Sanctum::actingAs($cashier);
        $this->getJson('/api/ai/user-access')->assertStatus(403);
        $this->putJson("/api/ai/user-access/{$mgrUser->id}", ['copilot_enabled' => false])->assertStatus(403);

        // Tenant Owner cannot configure users from Tenant B (403)
        Sanctum::actingAs($this->tenantA['owner']);
        $this->putJson("/api/ai/user-access/{$otherTenantUser->id}", ['copilot_enabled' => false])->assertStatus(403);

        // Tenant Owner disables Voice AI for mgrUser and limits tools
        $this->putJson("/api/ai/user-access/{$mgrUser->id}", [
            'copilot_enabled' => true,
            'voice_enabled' => false,
            'allowed_tools' => ['get_sales_summary'],
        ])->assertStatus(200)
            ->assertJsonPath('data.voice_enabled', false);

        // Manager tries STT / TTS / Live session -> 403 due to user-wise AI voice restriction
        Sanctum::actingAs($mgrUser);
        $file = UploadedFile::fake()->createWithContent('v.webm', 'WEBM');
        $this->post('/api/ai/voice/transcribe', ['audio' => $file])->assertStatus(403);
        $this->postJson('/api/ai/voice/synthesize', ['text' => 'Test'])->assertStatus(403);
        $this->postJson('/api/ai/voice/live/session', [])->assertStatus(403);

        // Manager disallowed tool via user policy is rejected
        $mgrCtx = AICopilotContext::fromAuthenticatedUser($mgrUser);
        $deniedInv = app(ToolRegistry::class)->execute('get_inventory_alerts', [], $mgrCtx);
        $this->assertFalse($deniedInv->ok);

        // Now Super Admin disables Copilot completely for mgrUser
        Sanctum::actingAs($this->superAdmin);
        $this->putJson("/api/sadmin/ai/permissions/users/{$mgrUser->id}", [
            'copilot_enabled' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.copilot_enabled', false);

        // /api/config reflects disabled AI copilot and backend /api/ai/* returns 403
        Sanctum::actingAs($mgrUser);
        $this->getJson('/api/config')->assertStatus(200)->assertJsonPath('data.entitlements.ai_copilot', false);
        $this->getJson('/api/ai/conversations')->assertStatus(403);
    }

    public function test_unauthorized_live_voice_tool_call_returns_403(): void
    {
        $cashierPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_POS_OPERATOR)->firstOrFail();
        $cashier = $this->createStaffUser($this->tenantA, 'cashier_voice@alpha.test', $cashierPreset);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/live-1'], 200),
        ]);

        // Setup active Gemini live voice model
        $gemini = \App\Models\AI\AiProvider::create([
            'slug' => 'gemini-live-rbac',
            'name' => 'Gemini Live',
            'driver' => \App\Models\AI\AiProvider::DRIVER_GEMINI,
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'is_active' => true,
        ]);
        $gemini->setPlainApiKey('AIzaLiveTestKey1234567');
        $gemini->save();
        $liveModel = \App\Models\AI\AiModel::create([
            'ai_provider_id' => $gemini->id,
            'model_key' => 'gemini-2.5-flash-native-audio-latest',
            'display_name' => 'Gemini Live',
            'capabilities' => ['live_voice'],
            'is_active' => true,
        ]);
        \App\Models\AI\AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_live'], ['primary_model_id' => $liveModel->id, 'is_active' => true]);

        Sanctum::actingAs($cashier);
        $sessionId = $this->postJson('/api/ai/voice/live/session', ['language' => 'en'])
            ->assertStatus(200)
            ->json('data.session_id');

        // Cashier calling P&L tool via Live Voice must get HTTP 403!
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/tool-call", [
            'tool_name' => 'get_profit_and_loss',
        ])->assertStatus(403);
    }

    public function test_confirmation_cannot_bypass_revoked_permissions_or_product_quota(): void
    {
        $role = Role::withoutGlobalScope('tenant')->create([
            'name' => 'catalog_editor_temp',
            'display_name' => 'Temp Catalog Editor',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA['tenant_id'],
            'owner_user_id' => $this->tenantA['owner']->id,
            'is_active' => true,
        ]);
        $role->syncPermissions(['view_products', 'create_products']);
        $editor = $this->createStaffUser($this->tenantA, 'editor16@alpha.test', $role);

        Sanctum::actingAs($editor);
        $propTool = app(\App\Services\AI\Tools\ProposeProductDraftTool::class);
        $res = $propTool->execute([
            'name' => 'Tea Tin',
            'product_price' => 250,
            'product_cost' => 150,
        ], AICopilotContext::fromAuthenticatedUser($editor));
        $this->assertTrue($res->ok);
        $uuid = $res->data['action_proposal']['uuid'];

        // Revoke create_products BEFORE confirmation!
        $role->syncPermissions(['view_products']);
        $editor->unsetRelation('roles');

        $this->postJson("/api/ai/actions/{$uuid}/confirm")->assertStatus(403);
        $this->assertSame(0, DB::table('products')->where('tenant_id', $this->tenantA['tenant_id'])->count());

        // Now restore permission & test SubscriptionQuotaService enforcement on ConfirmationManager
        $role->syncPermissions(['view_products', 'create_products']);
        $editor->unsetRelation('roles');
        DB::table('plan_limits')->insert([
            'plan_id' => $this->tenantA['plan']->id,
            'max_products' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('products')->insert([
            'tenant_id' => $this->tenantA['tenant_id'],
            'name' => 'Existing Slot 1',
            'code' => 'EX-1',
            'product_price' => 100,
            'product_cost' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config(['subscription.enforce_quotas' => true]);

        $this->postJson("/api/ai/actions/{$uuid}/confirm")->assertStatus(403);
    }

    public function test_targeted_security_fixes_customer_warehouse_scope_outbound_pii_and_voice_exceptions(): void
    {
        // 1. CustomerInsightsTool respects branch/warehouse isolation for branch-restricted staff
        $cust1 = DB::table('customers')->insertGetId(['tenant_id' => $this->tenantA['tenant_id'], 'name' => 'Store1 Buyer', 'phone' => '01712345678']);
        $cust2 = DB::table('customers')->insertGetId(['tenant_id' => $this->tenantA['tenant_id'], 'name' => 'Branch2 Buyer', 'phone' => '01887654321']);
        DB::table('sales')->insert([
            ['tenant_id' => $this->tenantA['tenant_id'], 'date' => now()->toDateString(), 'customer_id' => $cust1, 'warehouse_id' => $this->tenantA['warehouse']->id, 'grand_total' => 500, 'paid_amount' => 500],
            ['tenant_id' => $this->tenantA['tenant_id'], 'date' => now()->toDateString(), 'customer_id' => $cust2, 'warehouse_id' => $this->branchWarehouseA2->id, 'grand_total' => 900, 'paid_amount' => 900],
        ]);

        $mgrPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_MANAGER)->firstOrFail();
        // Assigned ONLY to main Store 1 (NOT branchStoreA2!)
        $branchMgr = $this->createStaffUser($this->tenantA, 'branch1mgr@alpha.test', $mgrPreset);
        $branchCustRes = app(ToolRegistry::class)->execute('get_customer_insights', ['period' => 'month'], AICopilotContext::fromAuthenticatedUser($branchMgr));
        $this->assertTrue($branchCustRes->ok);
        $names = array_column($branchCustRes->data['top_customers'], 'name');
        $this->assertContains('Store1 Buyer', $names);
        $this->assertNotContains('Branch2 Buyer', $names);

        // 2. Outbound PII Redaction masks phones/emails before sending tool results to LLM
        $redacted = app(RedactionService::class)->redactOutboundPii('Customer Rahim phone +8801712345678 email rahim@demo.com');
        $this->assertStringNotContainsString('01712345678', $redacted);
        $this->assertStringNotContainsString('rahim@demo.com', $redacted);
        $this->assertStringContainsString('[REDACTED_PHONE]', $redacted);
        $this->assertStringContainsString('[REDACTED_EMAIL]', $redacted);

        // 3. Voice network ConnectionException raises AIProviderException instead of PHP TypeError
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Simulated DNS timeout');
        });
        $tmpFile = tempnam(sys_get_temp_dir(), 'ai_stt_');
        file_put_contents($tmpFile, 'FAKE_AUDIO');

        try {
            $openAiVoice = new OpenAIVoiceProvider('sk-test-123');
            try {
                $openAiVoice->transcribe($tmpFile, 'audio/webm');
                $this->fail('Expected AIProviderException');
            } catch (AIProviderException $e) {
                $this->assertSame('connection_error', $e->errorCode);
            }

            $groqVoice = new GroqWhisperVoiceProvider('gsk-test-123');
            try {
                $groqVoice->transcribe($tmpFile, 'audio/webm');
                $this->fail('Expected AIProviderException');
            } catch (AIProviderException $e) {
                $this->assertSame('connection_error', $e->errorCode);
            }
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_superadmin_ai_permission_center_returns_matrix_edits_custom_roles_and_protects_presets(): void
    {
        $customRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'custom_floor_lead',
            'display_name' => 'Floor Lead',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA['tenant_id'],
            'owner_user_id' => $this->tenantA['owner']->id,
            'is_active' => true,
        ]);
        $customRole->syncPermissions(['view_products']);

        Sanctum::actingAs($this->tenantA['owner']);
        $this->getJson('/api/sadmin/ai/permissions')->assertStatus(403);

        Sanctum::actingAs($this->superAdmin);
        $this->getJson('/api/sadmin/ai/permissions')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['roles', 'capabilities', 'tools', 'permissions', 'report_keys', 'users', 'audit_logs'],
            ]);

        // System preset role cannot be mutated directly (403)
        $presetId = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_MANAGER)->value('id');
        $this->putJson("/api/sadmin/ai/permissions/roles/{$presetId}", [
            'permissions' => ['manage_reports'],
        ])->assertStatus(403);

        // Editable custom role update succeeds and logs audit record
        $this->putJson("/api/sadmin/ai/permissions/roles/{$customRole->id}", [
            'permissions' => ['view_products', 'view_sales_reports'],
        ])->assertStatus(200);

        $this->assertSame(1, DB::table('rbac_audit_logs')->where('event_type', 'role_updated')->where('target_role_id', $customRole->id)->count());
    }

    private function createStaffUser(array $tenant, string $email, Role $role): User
    {
        $user = User::create([
            'first_name' => 'Staff',
            'last_name' => 'User',
            'email' => $email,
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenant['tenant_id'],
            'status' => 1,
        ]);
        $user->assignRole($role);
        UserStore::create(['user_id' => $user->id, 'store_id' => $tenant['store']->id]);

        return $user;
    }

    private function seedAllPermissions(): void
    {
        $names = array_unique(array_merge(
            array_keys(\App\Services\AI\Security\AiPermissionRegistry::PERMISSION_DESCRIPTIONS),
            RoleTemplateRegistry::templates()[RoleTemplateRegistry::PRESET_ADMIN]['permissions']
        ));

        foreach ($names as $name) {
            if (! Permission::where('name', $name)->where('guard_name', 'web')->exists()) {
                $perm = new Permission();
                $perm->name = $name;
                $perm->display_name = ucwords(str_replace('_', ' ', $name));
                $perm->guard_name = 'web';
                $perm->save();
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildAllBusinessTables(): void
    {
        if (! Schema::hasTable('rbac_audit_logs')) {
            Schema::create('rbac_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('owner_user_id')->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('event_type', 64);
                $table->unsignedBigInteger('target_role_id')->nullable();
                $table->unsignedBigInteger('target_user_id')->nullable();
                $table->json('payload_json')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
        Schema::create('plan_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->integer('max_stores')->default(-1);
            $table->integer('max_products')->default(-1);
            $table->integer('max_customers')->default(-1);
            $table->integer('max_suppliers')->default(-1);
            $table->integer('max_warehouses')->default(-1);
            $table->integer('max_users')->default(-1);
            $table->integer('max_monthly_sales')->default(-1);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->string('stock_alert')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->timestamps();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->double('sub_total')->default(0);
            $table->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->double('amount')->default(0);
            $table->timestamps();
        });
        Schema::create('sales_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->integer('status')->default(1);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
        Schema::create('pos_register', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('tenant_id')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reference_code')->nullable();
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
        Schema::create('purchases_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->double('amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
    }
}
