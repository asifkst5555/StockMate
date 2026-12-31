<?php

namespace Tests\Feature\AI\Concerns;

use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

trait BuildsAiTenantTestSchema
{
    protected SaasModule $aiSaasModule;
    /** @var array<string, SaasFeature> */
    protected array $aiSaasFeatures = [];

    protected function setUpAiTenantSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol')->default('$');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->boolean('status')->default(1);
            $table->integer('store_limit_override')->nullable();
            $table->string('language')->default('en');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('holding_number')->nullable();
            $table->string('address_line')->nullable();
            $table->string('area')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('country')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tier')->default('standard');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(2);
            $table->boolean('assign_while_register')->default(0);
            $table->boolean('is_active')->default(1);
            $table->boolean('is_public')->default(1);
            $table->integer('trial_days')->nullable();
            $table->integer('custom_duration_days')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->integer('no_of_stores')->default(-1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->integer('payment_type')->default(0);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(2);
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('grace_period_ends_at')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_paid')->default(1);
            $table->json('data')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('display_name')->nullable();
            $table->string('template_key', 50)->nullable();
            $table->boolean('is_customized')->default(false);
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_preset')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->unsignedBigInteger('deactivated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_primary');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_primary');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_primary');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('phone')->default('01700000000');
            $table->string('country')->default('BD');
            $table->string('city')->default('Dhaka');
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('warehouse_type')->nullable();
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('notifiable_type')->nullable();
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->text('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Core SaaS entitlement registry + AI migrations
        $migrations = [
            'database/migrations/2026_12_05_000001_create_saas_module_feature_registry_tables.php',
            'database/migrations/2026_12_30_100001_create_ai_providers_table.php',
            'database/migrations/2026_12_30_100002_create_ai_models_table.php',
            'database/migrations/2026_12_30_100003_create_ai_feature_routes_table.php',
            'database/migrations/2026_12_30_100004_create_ai_usage_logs_table.php',
            'database/migrations/2026_12_30_100005_create_ai_error_logs_table.php',
            'database/migrations/2026_12_30_100006_create_ai_prompt_templates_table.php',
            'database/migrations/2026_12_30_100007_create_ai_agent_configs_table.php',
            'database/migrations/2026_12_30_100008_create_ai_budget_rules_table.php',
            'database/migrations/2026_12_30_100009_create_ai_conversations_table.php',
            'database/migrations/2026_12_30_100010_create_ai_messages_table.php',
            'database/migrations/2026_12_30_100011_create_ai_store_settings_table.php',
            'database/migrations/2026_12_30_100012_create_ai_action_proposals_table.php',
        ];

        foreach ($migrations as $migration) {
            Artisan::call('migrate', ['--path' => $migration, '--force' => true]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('currencies')->insert([
            'id' => 1,
            'name' => 'Bangladeshi Taka',
            'code' => 'BDT',
            'symbol' => '৳',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->aiSaasModule = SaasModule::create([
            'key' => 'ai_suite',
            'category' => 'ai',
            'name' => 'AI Copilot Suite',
            'is_core' => false,
            'is_active' => true,
            'sort_order' => 90,
        ]);

        foreach (['ai_copilot', 'ai_actions', 'ai_voice', 'ai_custom_instructions'] as $i => $key) {
            $this->aiSaasFeatures[$key] = SaasFeature::create([
                'module_id' => $this->aiSaasModule->id,
                'key' => $key,
                'name' => ucwords(str_replace('_', ' ', $key)),
                'feature_type' => 'boolean',
                'default_enabled' => false,
                'is_active' => true,
                'sort_order' => $i + 1,
            ]);
        }
    }

    protected function seedStubAiProvider(string $featureKey = 'copilot_chat'): AiModel
    {
        $provider = AiProvider::firstOrCreate(
            ['slug' => 'stub-default'],
            [
                'name' => 'Stub Offline AI',
                'driver' => AiProvider::DRIVER_STUB,
                'is_active' => true,
                'is_default' => true,
                'priority' => 1,
                'timeout_seconds' => 30,
            ]
        );

        $model = AiModel::firstOrCreate(
            ['ai_provider_id' => $provider->id, 'model_key' => 'stub-copilot'],
            [
                'display_name' => 'Stub Copilot',
                'capability' => 'chat',
                'is_active' => true,
                'is_default' => true,
                'supports_tools' => true,
                'supports_streaming' => true,
                'input_cost_per_1m' => 0.15,
                'output_cost_per_1m' => 0.60,
            ]
        );

        AiFeatureRoute::updateOrCreate(
            ['feature_key' => $featureKey],
            [
                'primary_model_id' => $model->id,
                'is_enabled' => true,
            ]
        );

        return $model;
    }

    /**
     * @param  array<int, string>  $enabledAiFeatures
     * @return array{tenant_id: string, owner: User, store: Store, warehouse: Warehouse, plan: Plan}
     */
    protected function createTenantWithAiPlan(string $prefix, array $enabledAiFeatures = ['ai_copilot']): array
    {
        $tenantId = "tenant-{$prefix}";
        DB::table('tenants')->insert(['id' => $tenantId, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Admin', 'is_system' => true, 'is_active' => true]
        );

        $owner = User::create([
            'first_name' => ucfirst($prefix),
            'last_name' => 'Owner',
            'email' => "{$prefix}@stockmate.test",
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);
        $owner->assignRole($adminRole);

        $store = Store::create([
            'name' => ucfirst($prefix) . ' Mart',
            'display_name' => ucfirst($prefix) . ' Mart',
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'currency_id' => 1,
            'status' => 1,
        ]);

        DB::table('tenants')->where('id', $tenantId)->update(['store_id' => $store->id]);
        UserStore::create(['user_id' => $owner->id, 'store_id' => $store->id]);

        $warehouse = Warehouse::create([
            'tenant_id' => $tenantId,
            'store_id' => $store->id,
            'name' => ucfirst($prefix) . ' Main Warehouse',
            'phone' => '01700000001',
            'country' => 'BD',
            'city' => 'Dhaka',
        ]);

        $plan = Plan::create([
            'name' => ucfirst($prefix) . ' Plan',
            'tier' => 'pro',
            'price' => 49,
            'frequency' => 2,
            'is_active' => 1,
            'no_of_stores' => 5,
        ]);

        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'reports' => 1,
            'emails_support' => 1,
            'sms_support' => 1,
            'inventory_management' => 1,
            'adjustments' => 1,
            'roles_permission' => 1,
        ]);

        foreach ($this->aiSaasFeatures as $key => $feature) {
            PlanEntitlement::create([
                'plan_id' => $plan->id,
                'module_id' => $this->aiSaasModule->id,
                'feature_id' => $feature->id,
                'entitlement_key' => 'feature:' . $key,
                'is_enabled' => in_array($key, $enabledAiFeatures, true),
            ]);
        }

        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'payment_type' => 1,
            'plan_amount' => 49,
            'payable_amount' => 49,
            'plan_frequency' => 2,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        return [
            'tenant_id' => $tenantId,
            'owner' => $owner,
            'store' => $store,
            'warehouse' => $warehouse,
            'plan' => $plan,
        ];
    }
}
