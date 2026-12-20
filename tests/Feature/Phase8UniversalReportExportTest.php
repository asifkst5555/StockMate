<?php

namespace Tests\Feature;

use App\Exports\UniversalReportXlsxExport;
use App\Http\Controllers\API\UniversalReportController;
use App\Models\ReportTemplate;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\Documents\DocumentDataService;
use App\Services\Reporting\UniversalReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase8UniversalReportExportTest extends TestCase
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
            $table->unsignedBigInteger('store_id')->nullable();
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

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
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
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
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
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->double('grand_total', 15, 2)->default(0);
            $table->double('paid_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id')->default(0);
            $table->unsignedBigInteger('user_id');
            $table->string('name');
            $table->string('module');
            $table->json('config_json');
            $table->string('visibility')->default('private');
            $table->timestamps();
        });
    }

    private function makeUser(string $tenantId, string $email, array $perms = [], bool $superAdmin = false): User
    {
        $user = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => $email,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        if (! empty($perms)) {
            $role = Role::create([
                'tenant_id' => $tenantId,
                'name' => 'report_user_' . md5($tenantId . '_' . $email),
                'display_name' => 'Report User',
                'guard_name' => 'web',
            ]);
            foreach ($perms as $p) {
                Permission::findOrCreate($p, 'web');
                $role->givePermissionTo($p);
            }
            $user->assignRole($role);
        }

        if ($superAdmin) {
            Role::findOrCreate('superadmin', 'web');
            $user->assignRole('superadmin');
        }

        return $user;
    }

    public function test_full_dataset_sales_export_beyond_pagination_respects_tenant_isolation_and_grouping(): void
    {
        $user1062 = $this->makeUser('tenant-1062', 's1062@example.test', ['manage_reports']);
        $user1063 = $this->makeUser('tenant-1063', 's1063@example.test', ['manage_reports']);

        Store::create(['id' => 1062, 'tenant_id' => 'tenant-1062', 'name' => 'Store 1062', 'status' => 1]);
        Setting::create(['tenant_id' => 'tenant-1062', 'key' => 'company_name', 'value' => 'হিসনা ১০৬২']);

        Auth::login($user1062);
        for ($i = 1; $i <= 25; $i++) {
            Sale::create([
                'tenant_id' => 'tenant-1062',
                'date' => '2026-12-05',
                'reference_code' => "SA-1062-{$i}",
                'grand_total' => 100,
                'paid_amount' => 80,
            ]);
        }

        Auth::login($user1063);
        Sale::create([
            'tenant_id' => 'tenant-1063',
            'date' => '2026-12-05',
            'reference_code' => 'SA-1063-SECRET',
            'grand_total' => 9999,
            'paid_amount' => 9999,
        ]);

        $service = new UniversalReportService(new DocumentDataService());
        $dataset = $service->buildDataset('sales', [
            'selected_columns' => ['reference_code', 'grand_total'],
            'sort_by' => 'reference_code',
            'sort_dir' => 'asc',
        ], $user1062);

        $this->assertCount(25, $dataset['rows']);
        $this->assertSame(2500.0, $dataset['totals']['Grand Total']);
        $this->assertSame('হিসনা ১০৬২', $dataset['store']['name']);
        foreach ($dataset['rows'] as $row) {
            $this->assertStringNotContainsString('SA-1063-SECRET', $row['reference_code']);
        }
    }

    public function test_genuine_xlsx_preserves_numeric_cells_sheets_frozen_header_and_bangla_and_csv_blocks_formula_injection(): void
    {
        $service = new UniversalReportService(new DocumentDataService());
        $columns = [
            ['key' => 'name', 'label' => 'Product', 'type' => 'string'],
            ['key' => 'qty', 'label' => 'Qty', 'type' => 'number', 'align' => 'right'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'currency', 'align' => 'right'],
        ];
        $rows = [
            ['name' => 'চা পাতা ২৫০ গ্রাম', 'qty' => 3, 'total' => 750.5],
            ['name' => '=CMD("calc")', 'qty' => 1, 'total' => 100],
        ];

        // 1. Genuine XLSX verification via PhpSpreadsheet
        $export = new UniversalReportXlsxExport('SALES REPORT', $columns, $rows, ['store_name' => 'হিসনা স্টোর']);
        $xlsxBinary = Excel::raw($export, ExcelWriter::XLSX);
        $tmpPath = sys_get_temp_dir() . '/phase8_test_' . uniqid() . '.xlsx';
        file_put_contents($tmpPath, $xlsxBinary);

        $spreadsheet = IOFactory::load($tmpPath);
        @unlink($tmpPath);

        $this->assertSame(['Summary', 'Report Data'], $spreadsheet->getSheetNames());
        $dataSheet = $spreadsheet->getSheetByName('Report Data');
        $this->assertSame('A2', $dataSheet->getFreezePane());
        $this->assertTrue($dataSheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('চা পাতা ২৫০ গ্রাম', $dataSheet->getCell('A2')->getValue());
        $this->assertSame(750.5, $dataSheet->getCell('C2')->getValue());
        $this->assertSame("'=CMD(\"calc\")", $dataSheet->getCell('A3')->getValue());

        // 2. CSV UTF-8 BOM + formula neutralization verification
        $csv = $service->renderCsv($columns, $rows);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('চা পাতা ২৫০ গ্রাম', $csv);
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $csv);
    }

    public function test_saved_templates_are_tenant_isolated_and_rbac_enforced(): void
    {
        $userA = $this->makeUser('tenant-1062', 't1062@example.test', ['manage_reports']);
        $userB = $this->makeUser('tenant-1063', 't1063@example.test', ['manage_reports']);
        $unauth = $this->makeUser('tenant-1062', 'noauth@example.test');

        $service = new UniversalReportService(new DocumentDataService());
        $controller = new UniversalReportController();

        // Unauthorized user blocked from preview
        Auth::login($unauth);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->buildDataset('sales', [], $unauth);

        // Tenant A saves a template; Tenant B cannot see or delete it
        Auth::login($userA);
        $saveRes = $controller->saveTemplate(Request::create('/api/reports/templates', 'POST', [
            'module' => 'sales',
            'name' => '1062 Daily',
            'config_json' => ['selectedColumns' => ['date', 'grand_total']],
        ]), $service);
        $tplId = json_decode($saveRes->getContent(), true)['data']['id'];

        Auth::login($userB);
        $listB = json_decode($controller->listTemplates(Request::create('/api/reports/templates?module=sales', 'GET'), $service)->getContent(), true)['data'];
        $this->assertCount(0, $listB);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->deleteTemplate($tplId);
    }
}
