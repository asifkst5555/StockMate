<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase4Step2aCustomerSupplierRouteAuthTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenantUser(array $planFeatures, array $permissionNames, array $supplierExtras = []): array
    {
        $suffix = Str::lower(Str::random(8));
        $tenantId = 'p4s2a_' . $suffix;

        MultiTenant::create([
            'id' => $tenantId,
            'store_id' => 'store_' . $suffix,
        ]);

        $owner = User::withoutGlobalScopes()->create([
            'first_name' => 'Owner',
            'last_name' => $suffix,
            'email' => "owner.{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);

        Store::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'tenant_id' => $tenantId,
            'name' => "Store {$suffix}",
            'status' => 1,
        ]);

        $currency = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$']
        );

        $plan = Plan::create([
            'name' => "Plan {$suffix}",
            'currency_id' => $currency->id,
            'price' => 25,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 1,
            'is_active' => 1,
        ]);

        PlanFeature::create(array_merge([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'inventory_management' => 1,
            'reports' => 1,
            'emails_support' => 0,
            'sms_support' => 0,
            'adjustments' => 1,
            'roles_permission' => 1,
        ], $planFeatures));

        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'plan_amount' => 25,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'payable_amount' => 25,
        ]);

        $actor = User::withoutGlobalScopes()->create([
            'first_name' => 'Actor',
            'last_name' => $suffix,
            'email' => "actor.{$suffix}@stockmate.test",
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);

        $role = Role::withoutGlobalScopes()->create([
            'name' => "role_{$suffix}",
            'display_name' => 'Step 2A Test Role',
            'guard_name' => 'web',
            'tenant_id' => $tenantId,
        ]);

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::findOrCreate($permissionName, 'web');
            $role->givePermissionTo($permission);
        }

        $actor->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $actor->unsetRelation('roles')->unsetRelation('permissions');

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'name' => "Customer {$suffix}",
            'email' => "cust.{$suffix}@example.com",
            'phone' => '01700000001',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'address' => 'Test Address',
            'dob' => '1992-05-10',
        ]);

        $supplier = Supplier::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $tenantId,
            'name' => "Supplier {$suffix}",
            'email' => "supp.{$suffix}@example.com",
            'phone' => '01800000001',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'address' => 'Test Supplier Address',
            'opening_balance' => 750.25,
            'opening_balance_type' => Supplier::OPENING_PAYABLE,
            'opening_balance_date' => '2026-01-15',
            'opening_balance_notes' => 'Confidential audit note',
            'opening_balance_updated_by' => $owner->id,
        ], $supplierExtras));

        return [$actor, $customer, $supplier, $tenantId];
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/customers')->assertStatus(401);
        $this->getJson('/api/suppliers')->assertStatus(401);
    }

    public function test_unauthorized_user_without_permissions_is_rejected_on_customer_and_supplier_indexes(): void
    {
        [$actor] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 1],
            []
        );

        $this->actingAs($actor, 'sanctum');

        $this->getJson('/api/customers')->assertStatus(403);
        $this->getJson('/api/suppliers')->assertStatus(403);
    }

    public function test_all_customer_index_permission_alternatives_work_and_transfers_no_longer_access_suppliers(): void
    {
        $customerPermissions = [
            'view_customers',
            'manage_customers',
            'manage_pos_screen',
            'view_sale',
            'create_sale',
            'edit_sale',
            'manage_sale',
            'manage_quotations',
            'view_sale_return',
            'create_sale_return',
            'edit_sale_return',
            'manage_sale_return',
            'manage_reports',
            'manage_setting',
        ];

        foreach ($customerPermissions as $permission) {
            [$actor, $customer] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$permission]
            );

            $this->actingAs($actor, 'sanctum');
            $this->getJson('/api/customers?page[size]=0')
                ->assertStatus(200)
                ->assertJsonPath('data.0.id', $customer->id)
                ->assertJsonPath('data.0.attributes.name', $customer->name);

            // Customer-only permissions must not grant supplier enumeration
            // (manage_reports is shared with Purchase/PurchaseReturn report filters)
            if ($permission !== 'manage_reports') {
                $this->getJson('/api/suppliers')->assertStatus(403);
            }
        }
    }

    public function test_all_supplier_index_permission_alternatives_work_and_transfer_roles_are_blocked(): void
    {
        $supplierPermissions = [
            'view_suppliers',
            'manage_suppliers',
            'view_purchase',
            'create_purchase',
            'edit_purchase',
            'manage_purchase',
            'view_purchase_return',
            'create_purchase_return',
            'edit_purchase_return',
            'manage_purchase_return',
            'create_products',
            'edit_products',
            'manage_products',
            'manage_reports',
        ];

        foreach ($supplierPermissions as $permission) {
            [$actor, $_, $supplier] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$permission]
            );

            $this->actingAs($actor, 'sanctum');
            $this->getJson('/api/suppliers?page[size]=0')
                ->assertStatus(200)
                ->assertJsonPath('data.0.id', $supplier->id)
                ->assertJsonPath('data.0.attributes.name', $supplier->name);
        }

        // Transfers no longer fetch suppliers, so transfer permissions must be rejected
        foreach (['create_transfers', 'edit_transfers', 'manage_transfers'] as $transferPerm) {
            [$transferActor] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$transferPerm]
            );

            $this->actingAs($transferActor, 'sanctum');
            $this->getJson('/api/suppliers')->assertStatus(403);
            $this->getJson('/api/customers')->assertStatus(403);
        }
    }

    public function test_missing_subscription_plan_feature_blocks_customer_and_supplier_indexes_even_with_permission(): void
    {
        [$noPosUser] = $this->seedTenantUser(
            ['pos_management' => 0, 'inventory_management' => 1],
            ['manage_customers', 'manage_pos_screen', 'view_suppliers']
        );

        $this->actingAs($noPosUser, 'sanctum');
        $this->getJson('/api/customers')->assertStatus(403);
        $this->getJson('/api/suppliers')->assertStatus(200);

        [$noInventoryUser] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 0],
            ['manage_customers', 'manage_suppliers', 'view_suppliers']
        );

        $this->actingAs($noInventoryUser, 'sanctum');
        $this->getJson('/api/suppliers')->assertStatus(403);
        $this->getJson('/api/customers')->assertStatus(200);
    }

    public function test_dropdown_only_roles_cannot_access_customer_or_supplier_show_endpoints(): void
    {
        [$posUser, $customer, $supplier] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 1],
            ['manage_pos_screen', 'create_sale', 'manage_setting', 'view_customers']
        );
        $this->actingAs($posUser, 'sanctum');
        $this->getJson("/api/customers/{$customer->id}")->assertStatus(403);

        [$productUser, $_c, $supplier2] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 1],
            ['create_products', 'edit_products', 'manage_products', 'create_purchase', 'view_purchase', 'create_purchase_return', 'view_purchase_return']
        );
        $this->actingAs($productUser, 'sanctum');
        $this->getJson("/api/suppliers/{$supplier2->id}")->assertStatus(403);
    }

    public function test_cross_tenant_isolation_blocks_tenant_a_from_reading_tenant_b_customers_and_suppliers(): void
    {
        [$actorA, $custA, $suppA] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 1],
            ['manage_customers', 'view_suppliers']
        );
        [$_actorB, $custB, $suppB] = $this->seedTenantUser(
            ['pos_management' => 1, 'inventory_management' => 1],
            ['manage_customers', 'view_suppliers']
        );

        $this->actingAs($actorA, 'sanctum');

        $custIds = collect($this->getJson('/api/customers?page[size]=0')->assertStatus(200)->json('data'))->pluck('id')->all();
        $this->assertContains($custA->id, $custIds);
        $this->assertNotContains($custB->id, $custIds);

        $suppIds = collect($this->getJson('/api/suppliers?page[size]=0')->assertStatus(200)->json('data'))->pluck('id')->all();
        $this->assertContains($suppA->id, $suppIds);
        $this->assertNotContains($suppB->id, $suppIds);

        // Cross-tenant direct show must fail
        $this->assertContains($this->getJson("/api/customers/{$custB->id}")->getStatusCode(), [403, 404]);
        $this->assertContains($this->getJson("/api/suppliers/{$suppB->id}")->getStatusCode(), [403, 404]);
    }

    public function test_super_admin_bypasses_subscription_and_plan_feature_gates_with_full_payloads(): void
    {
        [$_tenantActor, $customer, $supplier, $tenantId] = $this->seedTenantUser(
            ['pos_management' => 0, 'inventory_management' => 0],
            []
        );

        $superAdminRole = Role::findOrCreate(Role::SUPER_ADMIN, 'web');
        $custPerm = Permission::findOrCreate('manage_customers', 'web');
        $suppPerm = Permission::findOrCreate('view_suppliers', 'web');
        $superAdminRole->givePermissionTo([$custPerm, $suppPerm]);

        $superAdmin = User::withoutGlobalScopes()->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sa.' . Str::random(8) . '@stockmate.test',
            'password' => Hash::make('Secret@123'),
            'tenant_id' => $tenantId,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $superAdmin->assignRole($superAdminRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $superAdmin->unsetRelation('roles')->unsetRelation('permissions');

        $this->actingAs($superAdmin, 'sanctum');

        $custRes = $this->getJson('/api/customers?page[size]=50')->assertStatus(200);
        $custAttr = collect($custRes->json('data'))->firstWhere('id', $customer->id)['attributes'] ?? [];
        $this->assertSame($customer->email, $custAttr['email'] ?? null);

        $suppRes = $this->getJson('/api/suppliers?page[size]=50')->assertStatus(200);
        $suppAttr = collect($suppRes->json('data'))->firstWhere('id', $supplier->id)['attributes'] ?? [];
        $this->assertSame($supplier->opening_balance_notes, $suppAttr['opening_balance_notes'] ?? null);

        // Also verify tenant_id = null Super Admin passes subscription/plan gates cleanly
        $superAdminNoTenant = User::withoutGlobalScopes()->create([
            'first_name' => 'SuperRoot',
            'last_name' => 'Admin',
            'email' => 'sa.root.' . Str::random(8) . '@stockmate.test',
            'password' => Hash::make('Secret@123'),
            'tenant_id' => null,
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $superAdminNoTenant->assignRole($superAdminRole);
        $superAdminNoTenant->unsetRelation('roles')->unsetRelation('permissions');
        $this->actingAs($superAdminNoTenant, 'sanctum');
        $this->getJson('/api/customers')->assertStatus(200);
        $this->getJson('/api/suppliers')->assertStatus(200);
    }

    public function test_customer_response_fields_are_restricted_to_role_scope(): void
    {
        // Settings/Report-only role gets ONLY name (no PII)
        foreach (['manage_setting', 'manage_reports'] as $dropdownPerm) {
            [$actor, $customer] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$dropdownPerm]
            );

            $this->actingAs($actor, 'sanctum');
            $res = $this->getJson('/api/customers?page[size]=0')->assertStatus(200);
            $attrs = $res->json('data.0.attributes');

            $this->assertSame(['name' => $customer->name], $attrs);
            $this->assertArrayNotHasKey('email', $attrs);
            $this->assertArrayNotHasKey('phone', $attrs);
            $this->assertArrayNotHasKey('address', $attrs);
            $this->assertArrayNotHasKey('dob', $attrs);
        }

        // POS / Sales / Customer-management roles retain full fields required for POS phone search and customer CRUD
        foreach (['manage_pos_screen', 'manage_sale', 'manage_customers'] as $fullPerm) {
            [$actor, $customer] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$fullPerm]
            );

            $this->actingAs($actor, 'sanctum');
            $res = $this->getJson('/api/customers?page[size]=0')->assertStatus(200);
            $attrs = $res->json('data.0.attributes');

            $this->assertSame($customer->name, $attrs['name']);
            $this->assertSame($customer->phone, $attrs['phone']);
            $this->assertSame($customer->email, $attrs['email']);
        }
    }

    public function test_supplier_response_fields_protect_pii_and_opening_balance_for_non_supplier_roles(): void
    {
        // Product / Purchase / PurchaseReturn / Report dropdown roles receive ONLY name
        foreach (['create_products', 'manage_products', 'create_purchase', 'manage_purchase', 'create_purchase_return', 'manage_reports'] as $dropdownPerm) {
            [$actor, $_c, $supplier] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$dropdownPerm]
            );

            $this->actingAs($actor, 'sanctum');
            $res = $this->getJson('/api/suppliers?page[size]=0')->assertStatus(200);
            $attrs = $res->json('data.0.attributes');

            $this->assertSame(['name' => $supplier->name], $attrs);
            $this->assertArrayNotHasKey('email', $attrs);
            $this->assertArrayNotHasKey('phone', $attrs);
            $this->assertArrayNotHasKey('address', $attrs);
            $this->assertArrayNotHasKey('opening_balance', $attrs);
            $this->assertArrayNotHasKey('opening_balance_type', $attrs);
            $this->assertArrayNotHasKey('opening_balance_notes', $attrs);
            $this->assertArrayNotHasKey('opening_balance_updated_by', $attrs);
        }

        // Supplier management roles retain full PII and financial opening balance metadata
        foreach (['view_suppliers', 'manage_suppliers'] as $fullPerm) {
            [$actor, $_c, $supplier] = $this->seedTenantUser(
                ['pos_management' => 1, 'inventory_management' => 1],
                [$fullPerm]
            );

            $this->actingAs($actor, 'sanctum');
            $res = $this->getJson('/api/suppliers?page[size]=0')->assertStatus(200);
            $attrs = $res->json('data.0.attributes');

            $this->assertSame($supplier->name, $attrs['name']);
            $this->assertSame($supplier->email, $attrs['email']);
            $this->assertSame($supplier->phone, $attrs['phone']);
            $this->assertEquals(750.25, $attrs['opening_balance']);
            $this->assertSame('Confidential audit note', $attrs['opening_balance_notes']);
            $this->assertNotNull($attrs['opening_balance_updated_by']);
        }
    }
}
