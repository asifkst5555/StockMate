<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Rbac\RoleResolutionService;
use App\Services\Rbac\RoleTemplateRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PredefinedRoleTemplatesRbacTest extends TestCase
{
    private string $tenantAId;
    private string $tenantBId;
    private User $superAdmin;
    private User $ownerA;
    private User $ownerB;
    private Store $storeA;
    private Store $storeB;
    private Warehouse $warehouseA;
    private Unit $unitA;
    private ProductCategory $catA;
    private Brand $brandA;
    private Supplier $supplierA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => '0']);
        isEmailVerificationEnabled(true);

        $this->seedAllLivePermissions();

        $suffix = Str::lower(Str::random(6));
        $this->tenantAId = 'rbac-a-' . $suffix;
        $this->tenantBId = 'rbac-b-' . $suffix;

        DB::table('tenants')->insert([
            ['id' => $this->tenantAId, 'store_id' => 'rbact_s1_' . $suffix, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantBId, 'store_id' => 'rbact_s2_' . $suffix, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $superRole = Role::firstOrCreate(
            ['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'owner_user_id' => null, 'store_id' => null],
            [
                'display_name' => 'Super Admin',
                'is_system' => true,
                'is_system_preset' => false,
                'is_active' => true,
            ]
        );
        $superRole->syncPermissions(Permission::pluck('id')->all());

        $adminRole = Role::firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web', 'owner_user_id' => null, 'store_id' => null],
            [
                'display_name' => 'Admin',
                'is_system' => true,
                'is_system_preset' => false,
                'is_active' => true,
            ]
        );
        $adminRole->syncPermissions(Permission::pluck('id')->all());

        $this->superAdmin = User::create([
            'first_name' => 'Super', 'last_name' => 'Admin',
            'email' => "super-{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->ownerA = User::create([
            'first_name' => 'Owner', 'last_name' => 'Alpha',
            'email' => "owner-a-{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $this->tenantAId,
            'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->ownerA->assignRole($adminRole);

        $this->ownerB = User::create([
            'first_name' => 'Owner', 'last_name' => 'Beta',
            'email' => "owner-b-{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $this->tenantBId,
            'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->ownerB->assignRole($adminRole);

        $this->storeA = Store::create(['name' => 'Alpha Store', 'tenant_id' => $this->tenantAId, 'user_id' => $this->ownerA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => 'Beta Store', 'tenant_id' => $this->tenantBId, 'user_id' => $this->ownerB->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->ownerA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->ownerB->id, 'store_id' => $this->storeB->id]);

        $currency = Currency::first() ?: Currency::create(['name' => 'USD', 'code' => 'USD', 'symbol' => '$']);
        $planAttrs = ['name' => 'Pro ' . $suffix, 'price' => 100, 'no_of_stores' => 5];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAttrs['currency_id'] = $currency->id;
        }
        if (Schema::hasColumn('plans', 'status')) {
            $planAttrs['status'] = 1;
        }
        $plan = Plan::create($planAttrs);
        PlanFeature::create([
            'plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1,
            'reports' => 1, 'emails_support' => 1, 'sms_support' => 1, 'adjustments' => 1, 'roles_permission' => 1,
        ]);
        Subscription::create([
            'user_id' => $this->ownerA->id, 'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);
        Subscription::create([
            'user_id' => $this->ownerB->id, 'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);

        $this->warehouseA = Warehouse::create(['name' => 'Alpha WH', 'tenant_id' => $this->tenantAId, 'pos_enabled' => 1]);
        $base = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantAId]);
        $this->unitA = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantAId]);
        $this->catA = ProductCategory::create(['name' => 'Beverages', 'tenant_id' => $this->tenantAId]);
        $this->brandA = Brand::create(['name' => 'BrandA', 'tenant_id' => $this->tenantAId]);
        $this->supplierA = Supplier::create(['name' => 'SupA', 'tenant_id' => $this->tenantAId]);

        app(RoleResolutionService::class)->ensureAssignableSystemPresets();
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_all_five_predefined_templates_exist_once_idempotently_and_superadmin_never_exposed(): void
    {
        $resolver = app(RoleResolutionService::class);
        $resolver->ensureAssignableSystemPresets();
        $resolver->ensureAssignableSystemPresets();

        foreach (array_keys(RoleTemplateRegistry::templates()) as $presetName) {
            $count = Role::withoutGlobalScope('tenant')->where('name', $presetName)->count();
            $this->assertSame(1, $count, "Preset {$presetName} must exist exactly once");
        }

        $assignable = $this->actingAs($this->ownerA, 'sanctum')
            ->getJson('/api/roles/assignable')
            ->assertStatus(200);

        $names = collect($assignable->json('data'))->pluck('attributes.name')->all();
        $this->assertContains(RoleTemplateRegistry::PRESET_ADMIN, $names);
        $this->assertContains(RoleTemplateRegistry::PRESET_MANAGER, $names);
        $this->assertContains(RoleTemplateRegistry::PRESET_POS_OPERATOR, $names);
        $this->assertContains(RoleTemplateRegistry::PRESET_INVENTORY_STAFF, $names);
        $this->assertContains(RoleTemplateRegistry::PRESET_ACCOUNTANT, $names);
        $this->assertNotContains(Role::SUPER_ADMIN, $names);
        $this->assertNotContains(Role::ADMIN, $names);
        $this->assertFalse($assignable->json('meta.requires_create_role_first'));
        $this->assertTrue($assignable->json('meta.can_customize_permissions'));
    }

    public function test_roleless_and_superadmin_user_creation_are_rejected(): void
    {
        $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
            'first_name' => 'No',
            'last_name' => 'Role',
            'email' => 'no.role@stockmate.test',
            'phone' => '17000001001',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'stores' => [$this->storeA->id],
        ])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'no.role@stockmate.test']);

        $superRoleId = Role::withoutGlobalScope('tenant')->where('name', Role::SUPER_ADMIN)->value('id');
        $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Esc',
            'last_name' => 'Super',
            'email' => 'esc.super@stockmate.test',
            'phone' => '17000001002',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $superRoleId,
            'stores' => [$this->storeA->id],
        ])->assertStatus(403);
        $this->assertDatabaseMissing('users', ['email' => 'esc.super@stockmate.test']);
    }

    public function test_admin_only_product_delete_across_all_five_templates_and_custom_roles(): void
    {
        $createStaffWithPreset = function (string $presetName, string $emailSlug) {
            $roleId = Role::withoutGlobalScope('tenant')->where('name', $presetName)->value('id');
            $res = $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
                'first_name' => ucfirst($emailSlug),
                'last_name' => 'Tester',
                'email' => "{$emailSlug}@stockmate.test",
                'phone' => '17000' . random_int(10000, 99999),
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $roleId,
                'stores' => [$this->storeA->id],
            ]);
            $this->assertSame(201, $res->status(), $res->getContent());

            return User::withoutGlobalScopes()->findOrFail($res->json('data.id'));
        };

        $adminStaff = $createStaffWithPreset(RoleTemplateRegistry::PRESET_ADMIN, 'tmpl-admin');
        $managerStaff = $createStaffWithPreset(RoleTemplateRegistry::PRESET_MANAGER, 'tmpl-manager');
        $cashierStaff = $createStaffWithPreset(RoleTemplateRegistry::PRESET_POS_OPERATOR, 'tmpl-cashier');
        $inventoryStaff = $createStaffWithPreset(RoleTemplateRegistry::PRESET_INVENTORY_STAFF, 'tmpl-inventory');
        $accountantStaff = $createStaffWithPreset(RoleTemplateRegistry::PRESET_ACCOUNTANT, 'tmpl-accountant');

        $this->assertTrue($adminStaff->hasPermissionTo('delete_products'));
        $this->assertFalse($managerStaff->hasPermissionTo('delete_products'));
        $this->assertFalse($cashierStaff->hasPermissionTo('delete_products'));
        $this->assertFalse($inventoryStaff->hasPermissionTo('delete_products'));
        $this->assertFalse($accountantStaff->hasPermissionTo('delete_products'));

        // Custom role cloned with manage_products ONLY (without delete_products) also gets 403
        $legacyManageOnlyRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'ManageProductsOnly',
            'display_name' => 'ManageProductsOnly',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantAId,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
            'is_system' => false,
            'is_system_preset' => false,
        ]);
        $legacyManageOnlyRole->syncPermissions(
            Permission::whereIn('name', ['view_products', 'edit_products', 'create_products', 'manage_products'])->pluck('id')->all()
        );
        $manageOnlyUser = User::create([
            'first_name' => 'NoDel', 'last_name' => 'User',
            'email' => 'nodel@stockmate.test',
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $this->tenantAId,
            'status' => 1, 'email_verified_at' => now(),
        ]);
        $manageOnlyUser->assignRole($legacyManageOnlyRole);
        UserStore::create(['user_id' => $manageOnlyUser->id, 'store_id' => $this->storeA->id]);

        [$mpEligible, $prodEligible] = $this->makeProduct($this->tenantAId, false);

        // Non-admin roles MUST receive 403 on BOTH /api/main-products/{id} and /api/products/{id}
        foreach ([$managerStaff, $cashierStaff, $inventoryStaff, $accountantStaff, $manageOnlyUser] as $nonAdmin) {
            $this->actingAs($nonAdmin, 'sanctum')->deleteJson('/api/main-products/' . $mpEligible->id)->assertStatus(403);
            $this->actingAs($nonAdmin, 'sanctum')->deleteJson('/api/products/' . $prodEligible->id)->assertStatus(403);
        }
        $this->assertDatabaseHas('main_products', ['id' => $mpEligible->id]);

        // Manager & Inventory Staff CAN still view/create/edit products; Cashier can open POS
        $this->actingAs($managerStaff, 'sanctum')->getJson('/api/main-products')->assertStatus(200);
        $this->actingAs($inventoryStaff, 'sanctum')->getJson('/api/main-products')->assertStatus(200);
        $this->actingAs($cashierStaff, 'sanctum')->getJson('/api/main-products')->assertStatus(200);

        // Admin template staff CAN delete an eligible (0-stock, unlinked) product
        $this->actingAs($adminStaff, 'sanctum')->deleteJson('/api/main-products/' . $mpEligible->id)->assertStatus(200);
        $this->assertDatabaseMissing('main_products', ['id' => $mpEligible->id]);

        // Admin still cannot force-delete product with historical purchase/stock
        [$mpBlocked] = $this->makeProduct($this->tenantAId, true);
        $this->actingAs($adminStaff, 'sanctum')->deleteJson('/api/main-products/' . $mpBlocked->id)->assertStatus(422);
        $this->assertDatabaseHas('main_products', ['id' => $mpBlocked->id]);
    }

    public function test_customizing_permissions_during_user_creation_and_cloning_preserves_predefined_templates(): void
    {
        $managerPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_MANAGER)->firstOrFail();
        $originalManagerPermCount = $managerPreset->permissions()->count();

        // Create baseline Manager user (gets predefined template directly)
        $baseUserRes = $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Standard',
            'last_name' => 'Manager',
            'email' => 'std.mgr@stockmate.test',
            'phone' => '17000111222',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $managerPreset->id,
            'stores' => [$this->storeA->id],
        ])->assertStatus(201);

        // Create customized Manager user -> spawns dedicated custom role without changing Manager preset or Standard Manager
        $viewProductsId = Permission::where('name', 'view_products')->value('id');
        $viewDashboardId = Permission::where('name', 'view_dashboard')->value('id');
        $customUserRes = $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Custom',
            'last_name' => 'Manager',
            'email' => 'cust.mgr@stockmate.test',
            'phone' => '17000111333',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $managerPreset->id,
            'stores' => [$this->storeA->id],
            'custom_permissions' => [$viewProductsId, $viewDashboardId],
        ])->assertStatus(201);

        $baseUser = User::withoutGlobalScopes()->findOrFail($baseUserRes->json('data.id'));
        $customUser = User::withoutGlobalScopes()->findOrFail($customUserRes->json('data.id'));

        $this->assertSame($originalManagerPermCount, $managerPreset->fresh('permissions')->permissions->count());
        $this->assertTrue($baseUser->hasPermissionTo('create_products'));
        $this->assertFalse($customUser->hasPermissionTo('create_products'));
        $this->assertTrue($customUser->hasPermissionTo('view_products'));

        // Clone Admin preset without explicit permissions strips delete_products by default
        $adminPreset = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_ADMIN)->firstOrFail();
        $cloneRes = $this->actingAs($this->ownerA, 'sanctum')->postJson("/api/roles/{$adminPreset->id}/clone", [
            'name' => 'Store Lead Custom',
        ])->assertStatus(201);
        $clonedPerms = $cloneRes->json('data.attributes.assigned_permission_names');
        $this->assertNotContains('delete_products', $clonedPerms);

        // System templates cannot be edited or deleted directly
        $this->actingAs($this->ownerA, 'sanctum')->putJson("/api/roles/{$managerPreset->id}", [
            'name' => 'Hacked',
            'permissions' => [$viewProductsId],
        ])->assertStatus(403);
        $this->actingAs($this->ownerA, 'sanctum')->deleteJson("/api/roles/{$managerPreset->id}")->assertStatus(403);

        // Scoped user counts never leak Beta Store users into Alpha Store's /api/roles response
        $this->actingAs($this->ownerB, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Beta',
            'last_name' => 'Cashier',
            'email' => 'beta.cashier@stockmate.test',
            'phone' => '17000222444',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_POS_OPERATOR)->value('id'),
            'stores' => [$this->storeB->id],
        ])->assertStatus(201);

        $rolesA = $this->actingAs($this->ownerA, 'sanctum')->getJson('/api/roles')->assertStatus(200);
        $posRowA = collect($rolesA->json('data'))->firstWhere('attributes.name', RoleTemplateRegistry::PRESET_POS_OPERATOR);
        $this->assertSame(0, $posRowA['attributes']['users_count']);
    }

    public function test_cross_tenant_role_assignment_and_non_owner_admin_template_escalation_are_blocked(): void
    {
        $roleB = Role::withoutGlobalScope('tenant')->create([
            'name' => 'BetaCustom',
            'display_name' => 'BetaCustom',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantBId,
            'owner_user_id' => $this->ownerB->id,
            'store_id' => $this->storeB->id,
            'is_active' => true,
        ]);
        $roleB->syncPermissions([Permission::where('name', 'view_products')->value('id')]);

        // Owner A cannot assign Owner B's custom role
        $this->actingAs($this->ownerA, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Cross',
            'last_name' => 'Tenant',
            'email' => 'cross.tenant@stockmate.test',
            'phone' => '17000333111',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $roleB->id,
            'stores' => [$this->storeA->id],
        ])->assertStatus(403);

        // Non-owner user-manager CANNOT assign Admin template (system_preset_admin)
        $userMgrRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'UserProvStaff',
            'display_name' => 'UserProvStaff',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantAId,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
        ]);
        $userMgrRole->syncPermissions(Permission::whereIn('name', ['view_users', 'create_users', 'view_products'])->pluck('id')->all());
        $userMgr = User::create([
            'first_name' => 'HR', 'last_name' => 'Lead',
            'email' => 'hr.lead@stockmate.test',
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $this->tenantAId,
            'status' => 1, 'email_verified_at' => now(),
        ]);
        $userMgr->assignRole($userMgrRole);
        UserStore::create(['user_id' => $userMgr->id, 'store_id' => $this->storeA->id]);

        $adminPresetId = Role::withoutGlobalScope('tenant')->where('name', RoleTemplateRegistry::PRESET_ADMIN)->value('id');
        $this->actingAs($userMgr, 'sanctum')->postJson('/api/users', [
            'first_name' => 'Esc',
            'last_name' => 'Admin',
            'email' => 'esc.admin@stockmate.test',
            'phone' => '17000333999',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $adminPresetId,
            'stores' => [$this->storeA->id],
        ])->assertStatus(403);
    }

    private function makeProduct(string $tenantId, bool $withHistory): array
    {
        $code = 'P-' . Str::upper(Str::random(6));
        $mp = MainProduct::create([
            'name' => 'Prod ' . $code, 'code' => $code,
            'product_unit' => (string) $this->unitA->id, 'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $tenantId,
        ]);
        $prod = Product::create([
            'main_product_id' => $mp->id, 'name' => 'Prod ' . $code, 'code' => $code, 'product_code' => $code,
            'product_category_id' => $this->catA->id, 'brand_id' => $this->brandA->id,
            'product_cost' => 10, 'product_price' => 20,
            'product_unit' => (string) $this->unitA->id, 'sale_unit' => (string) $this->unitA->id, 'purchase_unit' => (string) $this->unitA->id,
            'barcode_symbol' => Product::CODE128, 'tax_type' => 1, 'order_tax' => 0, 'tenant_id' => $tenantId,
        ]);
        ManageStock::create([
            'warehouse_id' => $this->warehouseA->id, 'product_id' => $prod->id,
            'quantity' => $withHistory ? 10 : 0, 'tenant_id' => $tenantId,
        ]);
        if ($withHistory) {
            $pur = Purchase::create([
                'date' => now()->toDateString(), 'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseA->id, 'reference_code' => 'PU_' . $mp->id,
                'grand_total' => 100, 'status' => 1, 'tenant_id' => $tenantId,
            ]);
            PurchaseItem::create([
                'purchase_id' => $pur->id, 'product_id' => $prod->id, 'product_cost' => 10, 'net_unit_cost' => 10,
                'quantity' => 10, 'sub_total' => 100, 'purchase_unit' => $this->unitA->id,
            ]);
            StockMovement::create([
                'tenant_id' => $tenantId, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $prod->id,
                'type' => 'purchase', 'quantity_change' => 10, 'quantity_before' => 0, 'quantity_after' => 10,
                'user_id' => $this->ownerA->id,
            ]);
        }

        return [$mp, $prod];
    }

    private function seedAllLivePermissions(): void
    {
        $allNames = array_values(array_unique(array_merge(
            ...array_map(fn ($t) => $t['permissions'], array_values(RoleTemplateRegistry::templates()))
        )));
        foreach ($allNames as $name) {
            Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['display_name' => ucwords(str_replace('_', ' ', $name))]
            );
        }
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'rbac_audit_logs', 'system_notifications', 'user_notification_preferences',
            'variation_products', 'variation_types', 'variations', 'stock_movements', 'media', 'hold_items', 'quotation_items',
            'transfer_items', 'adjustment_items', 'sale_return_items', 'purchases_return_items',
            'sale_items', 'purchase_items', 'purchases', 'manage_stocks', 'products', 'main_products',
            'suppliers', 'brands', 'product_categories', 'units', 'base_units', 'warehouses',
            'currencies', 'settings', 'sadmin_settings', 'subscriptions', 'plan_features', 'plans',
            'user_stores', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->string('store_id')->nullable(); $t->text('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('phone')->nullable(); $t->string('region')->nullable(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->string('language')->default('en'); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('user_stores', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('template_key', 50)->nullable(); $t->tinyInteger('is_customized')->default(0); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->timestamp('deactivated_at')->nullable(); $t->unsignedBigInteger('deactivated_by')->nullable(); $t->tinyInteger('is_system')->default(0); $t->tinyInteger('is_system_preset')->default(0); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('rbac_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('event_type', 64); $t->unsignedBigInteger('target_role_id')->nullable(); $t->unsignedBigInteger('target_user_id')->nullable(); $t->json('payload_json')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('system_notifications', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('category')->nullable(); $t->string('event_type')->nullable(); $t->string('priority')->nullable(); $t->string('title')->nullable(); $t->text('message')->nullable(); $t->string('action_url')->nullable(); $t->string('entity_type')->nullable(); $t->unsignedBigInteger('entity_id')->nullable(); $t->string('required_permission')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        Schema::create('user_notification_preferences', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('currencies', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('symbol'); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->tinyInteger('emails_support')->default(1); $t->tinyInteger('sms_support')->default(1); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('adjustments')->default(1); $t->tinyInteger('roles_permission')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('pos_enabled')->default(1); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('suppliers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('product_unit')->default('1'); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->string('product_code')->nullable(); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->string('product_unit')->default('1'); $t->string('sale_unit')->nullable(); $t->string('purchase_unit')->nullable(); $t->integer('barcode_symbol')->nullable(); $t->string('tax_type')->nullable(); $t->float('order_tax')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variations', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('variation_types', function (Blueprint $t) { $t->id(); $t->string('name'); $t->unsignedBigInteger('variation_id'); $t->timestamps(); });
        Schema::create('variation_products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('variation_id')->default(1); $t->unsignedBigInteger('variation_type_id')->default(1); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchases', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchase_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_id'); $t->unsignedBigInteger('product_id'); $t->float('product_cost')->default(0); $t->float('net_unit_cost')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('purchase_unit')->default(1); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('purchases_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('adjustment_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('transfer_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('quotation_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('hold_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
    }
}
