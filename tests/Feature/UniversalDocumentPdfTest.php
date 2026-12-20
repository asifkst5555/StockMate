<?php

namespace Tests\Feature;

use App\Http\Controllers\API\UniversalDocumentController;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Documents\DocumentDataService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UniversalDocumentPdfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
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
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('expense_category_id');
            $table->double('amount', 15, 2)->default(0);
            $table->string('reference_code')->nullable();
            $table->string('title')->nullable();
            $table->text('details')->nullable();
            $table->timestamps();
        });
    }

    private function makeTenantUser(string $tenantId, string $email, array $permissions = []): User
    {
        Store::withoutGlobalScope('tenant')->firstOrCreate(
            ['tenant_id' => $tenantId],
            ['name' => 'Store ' . $tenantId, 'status' => 1]
        );

        $user = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Tenant',
            'last_name' => 'User',
            'email' => $email,
            'password' => Hash::make('password'),
            'language' => 'en',
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        if (! empty($permissions)) {
            $role = \App\Models\Role::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenantId,
                'name' => 'role_' . $tenantId . '_' . substr(md5($email), 0, 8),
                'display_name' => 'Tenant Role ' . $tenantId,
                'guard_name' => 'web',
            ]);

            foreach ($permissions as $perm) {
                Permission::findOrCreate($perm, 'web');
                $role->givePermissionTo($perm);
            }

            $user->assignRole($role);
        }

        return $user;
    }

    public function test_unauthorized_user_cannot_generate_document_pdf(): void
    {
        $user = $this->makeTenantUser('tenant-a', 'unauth@example.test');
        Auth::login($user);

        $controller = new UniversalDocumentController();
        $request = Request::create('/api/documents/pdf', 'POST', [
            'document_type' => 'report',
            'format' => 'a4',
            'document_data' => ['title' => 'Test Report', 'columns' => [], 'rows' => []],
        ]);

        $response = $controller->generatePdf($request, new DocumentDataService());
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_cross_tenant_expense_pdf_access_is_blocked(): void
    {
        $tenantAUser = $this->makeTenantUser('tenant-1062', 'a@example.test', ['manage_expenses']);
        $tenantBUser = $this->makeTenantUser('tenant-1063', 'b@example.test', ['manage_expenses']);

        Auth::login($tenantBUser);
        $warehouse = Warehouse::create([
            'tenant_id' => 'tenant-1063',
            'name' => 'Warehouse B',
            'phone' => '01700000000',
            'country' => 'BD',
            'city' => 'Dhaka',
            'email' => 'wb@example.test',
        ]);
        $category = ExpenseCategory::create([
            'tenant_id' => 'tenant-1063',
            'name' => 'Utilities',
        ]);
        $expense = Expense::create([
            'tenant_id' => 'tenant-1063',
            'date' => '2026-12-05',
            'warehouse_id' => $warehouse->id,
            'expense_category_id' => $category->id,
            'amount' => 500,
            'title' => 'Electricity',
            'reference_code' => 'EX-1063',
        ]);

        $service = new DocumentDataService();

        $this->expectException(AuthorizationException::class);
        $service->resolve('expense', $expense->id, null, $tenantAUser);
    }

    public function test_same_tenant_expense_and_bangla_report_resolve_cleanly(): void
    {
        $tenantBUser = $this->makeTenantUser('tenant-1063', 'b2@example.test', ['manage_expenses', 'manage_reports']);

        Auth::login($tenantBUser);
        $warehouse = Warehouse::create([
            'tenant_id' => 'tenant-1063',
            'name' => 'হিসনা গুদাম',
            'phone' => '01700000000',
            'country' => 'BD',
            'city' => 'Dhaka',
            'email' => 'wb@example.test',
        ]);
        $category = ExpenseCategory::create([
            'tenant_id' => 'tenant-1063',
            'name' => 'Utilities',
        ]);
        $expense = Expense::create([
            'tenant_id' => 'tenant-1063',
            'date' => '2026-12-05',
            'warehouse_id' => $warehouse->id,
            'expense_category_id' => $category->id,
            'amount' => 750,
            'title' => 'বিদ্যুৎ বিল',
            'reference_code' => 'EX-1063',
        ]);

        $service = new DocumentDataService();
        $doc = $service->resolve('expense', $expense->id, null, $tenantBUser);

        $this->assertSame('EXPENSE VOUCHER', $doc['title']);
        $this->assertSame('EX-1063', $doc['reference']);
        $this->assertSame(750.0, $doc['summary']['grandTotal']);
        $this->assertSame('বিদ্যুৎ বিল', $doc['items'][0]['name']);

        Auth::login($tenantBUser);
        $controller = new UniversalDocumentController();
        $request = Request::create('/api/documents/pdf', 'POST', [
            'document_type' => 'report',
            'format' => 'a4',
            'document_data' => [
                'title' => 'বিক্রয় প্রতিবেদন',
                'columns' => [
                    ['key' => 'name', 'label' => 'পণ্য'],
                    ['key' => 'total', 'label' => 'মোট', 'align' => 'right'],
                ],
                'rows' => [
                    ['name' => 'চা পাতা ২৫০ গ্রাম', 'total' => '৳500.00'],
                ],
            ],
        ]);

        $response = $controller->generatePdf($request, $service);
        $this->assertSame(200, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertTrue($payload['success']);
        $this->assertNotEmpty($payload['data']['pdf_url']);
    }

    public function test_owning_store_branding_isolation_and_path_traversal_protection(): void
    {
        $tenantAUser = $this->makeTenantUser('tenant-1062', 'a1062@example.test', ['manage_reports']);
        $superAdmin = $this->makeTenantUser('tenant-sadmin', 'sadmin@example.test');
        Permission::findOrCreate('manage_reports', 'web');
        $superAdminRole = \Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web');
        $superAdminRole->givePermissionTo('manage_reports');
        $superAdmin->assignRole($superAdminRole);

        $store1062 = Store::create(['id' => 1062, 'tenant_id' => 'tenant-1062', 'name' => 'Store 1062 Alpha', 'status' => 1]);
        $store1063 = Store::create(['id' => 1063, 'tenant_id' => 'tenant-1063', 'name' => 'Store 1063 Beta', 'status' => 1]);

        foreach ([
            ['tenant_id' => 'tenant-1062', 'key' => 'company_name', 'value' => 'Store 1062 Alpha'],
            ['tenant_id' => 'tenant-1062', 'key' => 'phone', 'value' => '0171062'],
            ['tenant_id' => 'tenant-1062', 'key' => 'website', 'value' => 'https://1062.example.test'],
            ['tenant_id' => 'tenant-1062', 'key' => 'tax_number', 'value' => 'VAT-1062'],
            ['tenant_id' => 'tenant-1063', 'key' => 'company_name', 'value' => 'Store 1063 Beta'],
            ['tenant_id' => 'tenant-1063', 'key' => 'phone', 'value' => '0171063'],
            ['tenant_id' => 'tenant-1063', 'key' => 'store_logo', 'value' => '../secret/leak.png'],
        ] as $row) {
            Setting::create($row);
        }

        $service = new DocumentDataService();

        // Super Admin exporting Store 1062 report gets Store 1062 branding
        $doc1062 = $service->resolve('report', null, ['title' => 'Sadmin Store Report'], $superAdmin, $store1062->id);
        $this->assertSame('Store 1062 Alpha', $doc1062['store']['name']);
        $this->assertSame('0171062', $doc1062['store']['phone']);
        $this->assertSame('https://1062.example.test', $doc1062['store']['website']);
        $this->assertSame('VAT-1062', $doc1062['store']['tax_number']);

        // Store 1063 traversal logo path is rejected safely
        $doc1063 = $service->resolve('report', null, ['title' => 'Store 1063 Report'], $superAdmin, $store1063->id);
        $this->assertSame('Store 1063 Beta', $doc1063['store']['name']);
        $this->assertSame('', $doc1063['store']['logo']);

        // Non-superadmin Store 1062 user cannot request Store 1063 branding
        $this->expectException(AuthorizationException::class);
        $service->resolve('report', null, ['title' => 'Forbidden'], $tenantAUser, $store1063->id);
    }
}
