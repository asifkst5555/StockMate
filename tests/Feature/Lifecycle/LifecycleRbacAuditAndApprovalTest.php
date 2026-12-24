<?php

namespace Tests\Feature\Lifecycle;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\LifecycleApprovalRequest;
use App\Models\LifecycleAuditLog;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\POSRegister;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Lifecycle\AuditPayloadSanitizer;
use App\Services\Rbac\RoleTemplateRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LifecycleRbacAuditAndApprovalTest extends TestCase
{
    private string $tenantA;
    private string $tenantB;
    private User $cashierA;
    private User $managerA;
    private User $adminB;
    private Warehouse $whA;
    private Product $productA;
    private Customer $customerA;
    private int $paymentTypeA;
    private int $planId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSqliteSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->tenantA = 'rbacA-' . Str::lower(Str::random(5));
        $this->tenantB = 'rbacB-' . Str::lower(Str::random(5));

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'st_' . $this->tenantA, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'st_' . $this->tenantB, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $ownerRole = Role::findOrCreate(Role::ADMIN, 'web');
        $ownerA = User::create([
            'first_name' => 'OwnerA', 'email' => 'owner-' . $this->tenantA . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $ownerA->assignRole($ownerRole);

        $storeA = Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $ownerA->id, 'status' => 1]);

        $this->adminB = User::create([
            'first_name' => 'AdminB', 'email' => 'admin-' . $this->tenantB . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantB, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($ownerRole);
        Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'status' => 1]);

        $cashierRole = Role::forceCreate(['name' => 'pos_operator_' . $this->tenantA, 'guard_name' => 'web', 'tenant_id' => $this->tenantA]);
        $managerRole = Role::forceCreate(['name' => 'manager_' . $this->tenantA, 'guard_name' => 'web', 'tenant_id' => $this->tenantA]);

        foreach (['view_sale', 'reverse_sales', 'approve_sensitive_operations', 'view_lifecycle_audit', 'manage_products', 'archive_products'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $cashierRole->syncPermissions(['view_sale']);
        $managerRole->syncPermissions(['view_sale', 'reverse_sales', 'approve_sensitive_operations', 'view_lifecycle_audit']);

        $this->cashierA = User::create([
            'first_name' => 'Cashier', 'email' => 'cashier-' . $this->tenantA . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->cashierA->assignRole($cashierRole);

        $this->managerA = User::create([
            'first_name' => 'Manager', 'email' => 'mgr-' . $this->tenantA . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->managerA->assignRole($managerRole);

        $planAttrs = ['name' => 'Standard', 'price' => 0, 'no_of_stores' => 5, 'status' => 1];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAttrs['currency_id'] = \App\Models\Currency::first()?->id ?? 1;
        }
        $plan = Plan::create($planAttrs);
        $this->planId = (int) $plan->id;
        PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1]);
        foreach ([$ownerA, $this->cashierA, $this->managerA] as $u) {
            UserStore::create(['user_id' => $u->id, 'store_id' => $storeA->id]);
            Subscription::create(['user_id' => $u->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);
        }
        Subscription::create(['user_id' => $this->adminB->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);

        $this->whA = Warehouse::create(['name' => 'WH A', 'tenant_id' => $this->tenantA, 'status' => 1]);
        $this->customerA = Customer::create(['name' => 'Cust A', 'tenant_id' => $this->tenantA]);
        $pm = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantA]);
        $this->paymentTypeA = $pm->id;
        $base = BaseUnit::create(['name' => 'Piece', 'is_default' => 1, 'tenant_id' => $this->tenantA]);
        $unit = Unit::create(['name' => 'Pc', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantA]);
        $cat = ProductCategory::create(['name' => 'General', 'tenant_id' => $this->tenantA]);
        $brand = Brand::create(['name' => 'Generic', 'tenant_id' => $this->tenantA]);
        $mp = MainProduct::create(['name' => 'Audit Tea', 'code' => 'TEA-1', 'product_unit' => $unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantA]);
        $this->productA = Product::create(['main_product_id' => $mp->id, 'name' => 'Audit Tea', 'code' => 'TEA-1', 'product_category_id' => $cat->id, 'brand_id' => $brand->id, 'product_price' => 50, 'product_cost' => 30, 'product_unit' => $unit->id, 'sale_unit' => $unit->id, 'purchase_unit' => $unit->id, 'tenant_id' => $this->tenantA]);
        ManageStock::create(['warehouse_id' => $this->whA->id, 'product_id' => $this->productA->id, 'quantity' => 5, 'tenant_id' => $this->tenantA]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_rbac_and_cross_tenant_isolation_block_unauthorized_requests(): void
    {
        $sale = Sale::create([
            'date' => now()->toDateString(), 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_TEN_1', 'grand_total' => 100, 'paid_amount' => 100, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentTypeA, 'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
        ]);

        // Cashier without reverse_sales gets 403
        $this->actingAs($this->cashierA)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Unauthorized'])
            ->assertStatus(403);

        // Tenant B Admin cannot inspect or reverse Tenant A sale (404/403)
        $crossInspect = $this->actingAs($this->adminB)
            ->getJson('/api/lifecycle/sale/' . $sale->id . '/eligibility');
        $this->assertContains($crossInspect->status(), [403, 404]);

        $crossReverse = $this->actingAs($this->adminB)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Cross tenant probe']);
        $this->assertContains($crossReverse->status(), [403, 404]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'lifecycle_state' => 'posted']);
    }

    public function test_closed_register_maker_checker_approval_workflow_and_immutable_audit_sanitization(): void
    {
        POSRegister::forceCreate([
            'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
            'cash_in_hand' => 100, 'total_sale' => 50, 'total_amount' => 50,
            'created_at' => now()->subHours(3), 'closed_at' => now()->subHour(),
        ]);

        $sale = Sale::forceCreate([
            'date' => now()->toDateString(), 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_MC_1', 'grand_total' => 50, 'paid_amount' => 50, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentTypeA, 'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
            'created_at' => now()->subHours(2),
        ]);
        $sale->saleItems()->create([
            'product_id' => $this->productA->id, 'product_price' => 50, 'product_cost' => 30,
            'net_unit_price' => 50, 'quantity' => 1, 'sub_total' => 50, 'sale_unit' => $this->productA->sale_unit,
        ]);

        // Manager requests reversal on closed register -> queued (202 Pending Approval)
        $reqRes = $this->actingAs($this->managerA)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Wrong tender type after register closed']);
        $this->assertSame(202, $reqRes->status(), $reqRes->getContent());
        $reqRes->assertJsonPath('data.pending_approval', true);

        $approvalId = $reqRes->json('data.approval_request_id');
        $this->assertNotNull($approvalId);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'lifecycle_state' => 'posted']);

        // Self-approval by requester is strictly blocked (403/422)
        $selfApprove = $this->actingAs($this->managerA)
            ->postJson('/api/lifecycle/approvals/' . $approvalId . '/approve', ['notes' => 'Approving my own']);
        $this->assertContains($selfApprove->status(), [403, 422]);

        // Second approver in same tenant approves -> executes reversal + increments stock + writes audit
        $approver2Role = Role::forceCreate(['name' => 'second_approver_' . $this->tenantA, 'guard_name' => 'web', 'tenant_id' => $this->tenantA]);
        $approver2Role->syncPermissions(['view_sale', 'reverse_sales', 'approve_sensitive_operations', 'view_lifecycle_audit']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $approver2 = User::create([
            'first_name' => 'Supervisor', 'email' => 'sup-' . $this->tenantA . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $approver2->assignRole($approver2Role);
        UserStore::create(['user_id' => $approver2->id, 'store_id' => Store::where('tenant_id', $this->tenantA)->value('id')]);
        Subscription::create(['user_id' => $approver2->id, 'plan_id' => $this->planId, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);

        $this->actingAs($approver2)
            ->postJson('/api/lifecycle/approvals/' . $approvalId . '/approve', ['notes' => 'Verified shift tape'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'lifecycle_state' => 'reversed']);
        $this->assertDatabaseHas('lifecycle_approval_requests', ['id' => $approvalId, 'status' => 'approved', 'reviewed_by' => $approver2->id]);
        $this->assertEquals(6.0, (float) ManageStock::where('product_id', $this->productA->id)->value('quantity'));

        // Audit log is append-only (update/delete throw LogicException)
        $audit = LifecycleAuditLog::where('entity_type', 'sale')
            ->where('entity_id', (string) $sale->id)
            ->where('action', 'reverse')
            ->firstOrFail();
        $this->assertSame((int) $approvalId, (int) $audit->approval_request_id);
        $this->assertSame((int) $approver2->id, (int) $audit->approved_by_user_id);

        $this->expectException(LogicException::class);
        $audit->update(['reason' => 'Tampered']);
    }

    public function test_audit_payload_sanitizer_strips_credentials_and_secrets(): void
    {
        $sanitized = app(AuditPayloadSanitizer::class)->sanitize([
            'email' => 'user@example.com',
            'password' => 'SuperSecret123!',
            'api_token' => 'tok_live_999',
            'nested' => [
                'client_secret' => 'sec_abc',
                'note' => 'safe note',
            ],
        ]);

        $this->assertSame('user@example.com', $sanitized['email']);
        $this->assertSame('[REDACTED]', $sanitized['password']);
        $this->assertSame('[REDACTED]', $sanitized['api_token']);
        $this->assertSame('[REDACTED]', $sanitized['nested']['client_secret']);
        $this->assertSame('safe note', $sanitized['nested']['note']);
    }

    public function test_stale_target_state_hash_causes_409_conflict_and_reject_works_with_note(): void
    {
        POSRegister::forceCreate([
            'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
            'cash_in_hand' => 100, 'total_sale' => 50, 'total_amount' => 50,
            'created_at' => now()->subHours(3), 'closed_at' => now()->subHour(),
        ]);

        $sale = Sale::forceCreate([
            'date' => now()->toDateString(), 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_HASH_1', 'grand_total' => 50, 'paid_amount' => 50, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentTypeA, 'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
            'created_at' => now()->subHours(2),
        ]);

        $reqRes = $this->actingAs($this->managerA)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Closed register fix'])
            ->assertStatus(202);
        $approvalId = $reqRes->json('data.approval_request_id');

        // Mutate sale while pending -> approval must return 409 Conflict
        $sale->forceFill(['grand_total' => 75])->save();

        $approverRole = Role::forceCreate(['name' => 'approver_hash_' . $this->tenantA, 'guard_name' => 'web', 'tenant_id' => $this->tenantA]);
        $approverRole->syncPermissions(['view_sale', 'reverse_sales', 'approve_sensitive_operations', 'view_lifecycle_audit']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $approver = User::create([
            'first_name' => 'Checker', 'email' => 'chk-' . $this->tenantA . '@test.local',
            'password' => Hash::make('pass1234'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $approver->assignRole($approverRole);
        UserStore::create(['user_id' => $approver->id, 'store_id' => Store::where('tenant_id', $this->tenantA)->value('id')]);
        Subscription::create(['user_id' => $approver->id, 'plan_id' => $this->planId, 'status' => Subscription::ACTIVE, 'start_date' => now()->subDay(), 'end_date' => now()->addYear()]);

        $this->actingAs($approver)
            ->postJson('/api/lifecycle/approvals/' . $approvalId . '/approve', ['note' => 'Trying stale approve'])
            ->assertStatus(409);

        // Reject works cleanly with `note`
        $this->actingAs($approver)
            ->postJson('/api/lifecycle/approvals/' . $approvalId . '/reject', ['note' => 'Sale amount changed; resubmit'])
            ->assertOk();

        $this->assertDatabaseHas('lifecycle_approval_requests', ['id' => $approvalId, 'status' => 'rejected']);
    }

    public function test_disabled_plan_feature_blocks_lifecycle_mutation_with_403(): void
    {
        $sale = Sale::forceCreate([
            'date' => now()->toDateString(), 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_PLAN_1', 'grand_total' => 50, 'paid_amount' => 50, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentTypeA, 'user_id' => $this->cashierA->id, 'tenant_id' => $this->tenantA,
        ]);

        PlanFeature::where('plan_id', $this->planId)->update(['pos_management' => 0]);

        $this->actingAs($this->managerA)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Plan feature disabled'])
            ->assertStatus(403);
    }

    public function test_all_five_predefined_role_templates_enforce_lifecycle_rbac_and_audit_fields(): void
    {
        $templates = RoleTemplateRegistry::templates();
        $storeAId = (int) Store::where('tenant_id', $this->tenantA)->value('id');
        $unitId = (int) $this->productA->product_unit;
        $catId = (int) $this->productA->product_category_id;
        $brandId = (int) $this->productA->brand_id;

        foreach (array_unique(array_merge(...array_values(array_map(fn ($t) => $t['permissions'], $templates)))) as $permName) {
            Permission::findOrCreate($permName, 'web');
        }

        $roleUsers = [];
        foreach ($templates as $roleName => $meta) {
            $role = Role::withoutGlobalScopes()->firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                ['display_name' => $meta['display_name'], 'is_system' => true, 'is_system_preset' => true, 'is_active' => true]
            );
            $role->syncPermissions($meta['permissions']);

            $user = User::create([
                'first_name' => $meta['template_key'],
                'email' => $meta['template_key'] . '-' . $this->tenantA . '@test.local',
                'password' => Hash::make('pass1234'),
                'tenant_id' => $this->tenantA,
                'status' => 1,
                'email_verified_at' => now(),
            ]);
            $user->assignRole($role);
            UserStore::create(['user_id' => $user->id, 'store_id' => $storeAId]);
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $this->planId,
                'status' => Subscription::ACTIVE,
                'start_date' => now()->subDay(),
                'end_date' => now()->addYear(),
            ]);
            $roleUsers[$roleName] = $user;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $makeCleanProduct = function (string $code) use ($unitId, $catId, $brandId): Product {
            $mp = MainProduct::create([
                'name' => 'RoleProd ' . $code,
                'code' => $code,
                'product_unit' => $unitId,
                'product_type' => MainProduct::SINGLE_PRODUCT,
                'tenant_id' => $this->tenantA,
            ]);

            return Product::create([
                'main_product_id' => $mp->id,
                'name' => 'RoleProd ' . $code,
                'code' => $code,
                'product_category_id' => $catId,
                'brand_id' => $brandId,
                'product_price' => 25,
                'product_cost' => 15,
                'product_unit' => $unitId,
                'sale_unit' => $unitId,
                'purchase_unit' => $unitId,
                'tenant_id' => $this->tenantA,
            ]);
        };

        $prod1 = $makeCleanProduct('RP1-' . $this->tenantA);
        $prod2 = $makeCleanProduct('RP2-' . $this->tenantA);
        $openSale = Sale::forceCreate([
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_5ROLE_1',
            'grand_total' => 50,
            'paid_amount' => 50,
            'status' => 1,
            'payment_status' => 1,
            'payment_type' => $this->paymentTypeA,
            'user_id' => $roleUsers[RoleTemplateRegistry::PRESET_POS_OPERATOR]->id,
            'tenant_id' => $this->tenantA,
        ]);

        // 1. POS Operator: cannot archive, delete, reverse sale, or view lifecycle audit
        $posUser = $roleUsers[RoleTemplateRegistry::PRESET_POS_OPERATOR];
        $this->actingAs($posUser)->postJson('/api/lifecycle/product/' . $prod1->id . '/archive', ['reason' => 'Unauthorized'])->assertStatus(403);
        $this->actingAs($posUser)->postJson('/api/lifecycle/sale/' . $openSale->id . '/reverse', ['reason' => 'Unauthorized'])->assertStatus(403);
        $this->actingAs($posUser)->getJson('/api/lifecycle/audit-logs')->assertStatus(403);

        // 2. Inventory Staff: can archive product, CANNOT restore, delete product, reverse sale, or view audit
        $invUser = $roleUsers[RoleTemplateRegistry::PRESET_INVENTORY_STAFF];
        $this->actingAs($invUser)->postJson('/api/lifecycle/product/' . $prod1->id . '/archive', ['reason' => 'Seasonal hold'])->assertOk();
        $this->actingAs($invUser)->postJson('/api/lifecycle/product/' . $prod1->id . '/restore', ['reason' => 'Unauthorized restore'])->assertStatus(403);
        $this->actingAs($invUser)->deleteJson('/api/products/' . $prod2->id)->assertStatus(403);
        $this->actingAs($invUser)->postJson('/api/lifecycle/sale/' . $openSale->id . '/reverse', ['reason' => 'Unauthorized'])->assertStatus(403);
        $this->actingAs($invUser)->getJson('/api/lifecycle/audit-logs')->assertStatus(403);

        // 3. Accountant: can view lifecycle audit, CANNOT archive/restore products or reverse sales
        $accUser = $roleUsers[RoleTemplateRegistry::PRESET_ACCOUNTANT];
        $this->actingAs($accUser)->getJson('/api/lifecycle/audit-logs')->assertOk();
        $this->actingAs($accUser)->postJson('/api/lifecycle/product/' . $prod1->id . '/restore', ['reason' => 'Unauthorized'])->assertStatus(403);
        $this->actingAs($accUser)->postJson('/api/lifecycle/sale/' . $openSale->id . '/reverse', ['reason' => 'Unauthorized'])->assertStatus(403);

        // 4. Manager: can restore product, reverse open sale, view audit; CANNOT permanently delete product
        $mgrUser = $roleUsers[RoleTemplateRegistry::PRESET_MANAGER];
        $this->actingAs($mgrUser)->postJson('/api/lifecycle/product/' . $prod1->id . '/restore', ['reason' => 'Restored by manager'])->assertOk();
        $this->actingAs($mgrUser)->deleteJson('/api/products/' . $prod2->id)->assertStatus(403);
        $this->actingAs($mgrUser)->postJson('/api/lifecycle/sale/' . $openSale->id . '/reverse', ['reason' => 'Reversed by manager'])->assertOk();
        $this->actingAs($mgrUser)->getJson('/api/lifecycle/audit-logs')->assertOk();

        // 5. Delegated Store Admin: can permanently delete clean unreferenced product and inspect audit with full attribution
        $adminUser = $roleUsers[RoleTemplateRegistry::PRESET_ADMIN];
        $this->actingAs($adminUser)->deleteJson('/api/products/' . $prod2->id)->assertOk();
        $this->assertDatabaseMissing('products', ['id' => $prod2->id]);

        $auditRow = LifecycleAuditLog::where('entity_type', 'product')
            ->where('entity_id', (string) $prod1->id)
            ->where('action', 'restore')
            ->firstOrFail();
        $this->assertSame((int) $mgrUser->id, (int) $auditRow->actor_user_id);
        $this->assertSame('Restored by manager', $auditRow->reason);
        $this->assertNotEmpty($auditRow->correlation_id);
        $this->assertNotEmpty($auditRow->actor_role);
        $this->assertNotNull($auditRow->before_values);
        $this->assertNotNull($auditRow->after_values);
    }

    private function createSqliteSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'media', 'variation_products', 'lifecycle_approval_requests', 'lifecycle_audit_logs', 'pos_register', 'stock_movements',
            'inventory_cost_layers', 'sale_return_items', 'sales_return', 'sales_payments',
            'sale_items', 'sales', 'manage_stocks', 'products', 'main_products',
            'units', 'base_units', 'brands', 'product_categories', 'payment_methods', 'customers', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'settings', 'sadmin_settings',
            'user_stores', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->unsignedBigInteger('store_id')->nullable(); $t->json('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('user_stores', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('template_key', 50)->nullable(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->tinyInteger('is_system')->default(0); $t->tinyInteger('is_system_preset')->default(0); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_unit')->default(1); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->string('tenant_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
        Schema::create('variation_products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('variation_id')->default(1); $t->unsignedBigInteger('variation_type_id')->default(1); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('inventory_cost_layers', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('source_type'); $t->unsignedBigInteger('source_id'); $t->unsignedBigInteger('source_item_id')->nullable(); $t->float('unit_cost')->default(0); $t->float('quantity_initial')->default(0); $t->float('quantity_remaining')->default(0); $t->timestamp('received_at')->nullable(); $t->string('status')->default('active'); $t->timestamp('reversed_at')->nullable(); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->float('unit_cost')->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('note')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(1); $t->tinyInteger('payment_type')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('voided_at')->nullable(); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('voided_by')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->unsignedBigInteger('reverses_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->float('product_price')->default(0); $t->float('product_cost')->nullable(); $t->float('net_unit_price')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('sale_unit')->default(1); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->float('amount')->default(0); $t->string('entry_type')->default('payment'); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sales_return', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('sale_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->float('cash_in_hand')->default(0); $t->float('total_sale')->default(0); $t->float('total_return')->default(0); $t->float('total_amount')->default(0); $t->timestamp('closed_at')->nullable(); $t->timestamps(); });
        Schema::create('lifecycle_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('actor_name')->nullable(); $t->string('actor_role')->nullable(); $t->string('entity_type'); $t->string('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->string('reason')->nullable(); $t->json('before_values')->nullable(); $t->json('after_values')->nullable(); $t->json('related_transaction_ids')->nullable(); $t->unsignedBigInteger('approval_request_id')->nullable(); $t->unsignedBigInteger('approved_by_user_id')->nullable(); $t->string('approved_by_role')->nullable(); $t->string('correlation_id')->nullable(); $t->string('ip_address')->nullable(); $t->string('user_agent')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('lifecycle_approval_requests', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->string('entity_type'); $t->unsignedBigInteger('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->json('payload_json')->nullable(); $t->string('reason'); $t->string('target_state_hash')->nullable(); $t->string('status')->default('pending'); $t->unsignedBigInteger('requested_by'); $t->string('requested_role')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->string('reviewed_role')->nullable(); $t->string('review_note')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
    }
}
