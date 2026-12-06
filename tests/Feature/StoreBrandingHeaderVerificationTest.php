<?php

namespace Tests\Feature;

use App\Http\Controllers\API\UniversalDocumentController;
use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\Documents\DocumentDataService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StoreBrandingHeaderVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSchema(): void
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

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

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
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_05_180000_add_profile_fields_to_stores_table.php');
        $migration->up();

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_store_1062_and_1063_backend_pdf_and_blade_header_never_render_stockmate_as_store_name(): void
    {
        $perm = \Spatie\Permission\Models\Permission::create(['name' => 'manage_reports', 'guard_name' => 'web']);
        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $role->givePermissionTo($perm);
        $user1062 = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'owner1062@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1062->assignRole($role);

        $user1063 = User::create([
            'tenant_id' => 'tenant-1063',
            'email' => 'owner1063@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1063->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        $store1062 = new Store([
            'name' => 'Store 1062',
            'display_name' => 'Hishna Kushtia 1062',
            'phone' => '01749-560393',
            'address_line' => 'Mirpur, Kushtia',
            'tenant_id' => 'tenant-1062',
            'user_id' => $user1062->id,
            'status' => true,
        ]);
        $store1062->id = 1062;
        $store1062->save();

        $store1063 = new Store([
            'name' => 'Store 1063',
            'display_name' => 'Dhaka Retail 1063',
            'phone' => '01800-001063',
            'address_line' => 'Banani, Dhaka',
            'tenant_id' => 'tenant-1063',
            'user_id' => $user1063->id,
            'status' => true,
        ]);
        $store1063->id = 1063;
        $store1063->save();

        $docService = app(DocumentDataService::class);
        $controller = app(UniversalDocumentController::class);

        foreach ([
            ['user' => $user1062, 'tenant' => 'tenant-1062', 'storeId' => 1062, 'expectedName' => 'Hishna Kushtia 1062', 'forbiddenName' => 'Dhaka Retail 1063'],
            ['user' => $user1063, 'tenant' => 'tenant-1063', 'storeId' => 1063, 'expectedName' => 'Dhaka Retail 1063', 'forbiddenName' => 'Hishna Kushtia 1062'],
        ] as $case) {
            Auth::login($case['user']);

            $resolved = $docService->resolve('report', null, [
                'title' => 'SALES REPORT',
                'store' => ['name' => 'StockMate'], // simulate stale/legacy payload
                'columns' => [['key' => 'ref', 'label' => 'Ref']],
                'rows' => [['ref' => 'SA-001']],
            ], $case['user'], $case['storeId']);

            $this->assertSame($case['expectedName'], $resolved['store']['name']);
            $this->assertNotSame('StockMate', $resolved['store']['name']);

            foreach (['a4', '80mm', '58mm'] as $format) {
                $html = view('pdf.universal-document-pdf', [
                    'doc' => $resolved,
                    'format' => $format,
                ])->render();

                $headerEnd = strpos($html, '<div class="footer">');
                $headerAndBody = $headerEnd !== false ? substr($html, 0, $headerEnd) : $html;
                $footerHtml = $headerEnd !== false ? substr($html, $headerEnd) : '';

                $this->assertStringContainsString($case['expectedName'], $headerAndBody);
                $this->assertStringNotContainsString($case['forbiddenName'], $headerAndBody);
                $this->assertStringNotContainsString('StockMate', $headerAndBody);
                $this->assertStringContainsString('Generated by StockMate', $footerHtml);

                // Also verify Save as PDF endpoint succeeds for each format
                $req = Request::create('/api/documents/pdf', 'POST', [
                    'document_type' => 'report',
                    'format' => $format,
                    'store_id' => $case['storeId'],
                    'document_data' => [
                        'title' => 'SALES REPORT',
                        'columns' => [['key' => 'ref', 'label' => 'Ref']],
                        'rows' => [['ref' => 'SA-001']],
                    ],
                ]);
                $resp = $controller->generatePdf($req, $docService);
                $this->assertSame(200, $resp->getStatusCode());
                $payload = $resp->getData(true);
                $this->assertNotEmpty($payload['data']['pdf_url'] ?? null);
            }
        }
    }
}
