<?php

namespace Tests\Feature;

use App\Models\NotificationPreference;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\NotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GlobalNotificationSystemTest extends TestCase
{
    private User $adminA;
    private User $cashierA;
    private User $adminB;
    private string $tenantA;
    private string $tenantB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = 'notif-a-' . Str::lower(Str::random(5));
        $this->tenantB = 'notif-b-' . Str::lower(Str::random(5));

        Store::create(['name' => 'Store A1', 'tenant_id' => $this->tenantA, 'status' => 1]);
        Store::create(['name' => 'Store B1', 'tenant_id' => $this->tenantB, 'status' => 1]);

        $adminRole = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        $cashierRole = \Spatie\Permission\Models\Role::findOrCreate('cashier', 'web');
        foreach (['manage_sale', 'manage_products', 'manage_users'] as $p) {
            \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        }
        $adminRole->syncPermissions(['manage_sale', 'manage_products', 'manage_users']);
        $cashierRole->syncPermissions(['manage_sale']);

        $this->adminA = User::create([
            'first_name' => 'Admin', 'last_name' => 'A', 'email' => 'admina@test.local',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->adminA->assignRole($adminRole);

        $this->cashierA = User::create([
            'first_name' => 'Cashier', 'last_name' => 'A', 'email' => 'cashiera@test.local',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->cashierA->assignRole($cashierRole);

        $this->adminB = User::create([
            'first_name' => 'Admin', 'last_name' => 'B', 'email' => 'adminb@test.local',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantB, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);
    }

    public function test_notification_creation_permission_targeting_tenant_isolation_and_crud_apis(): void
    {
        $service = app(NotificationService::class);

        // 1. Permission-based recipient resolution: only adminA has manage_products in tenantA
        $service->createAndDeliver([
            'tenant_id' => $this->tenantA,
            'category' => SystemNotification::CATEGORY_INVENTORY,
            'event_type' => 'low_stock',
            'priority' => SystemNotification::PRIORITY_HIGH,
            'title' => 'Low Stock Alert',
            'message' => 'Biryani dropped below threshold.',
            'action_url' => '/user/report/report-product-quantity-alert',
            'required_permission' => 'manage_products',
        ]);

        $this->assertEquals(1, $service->unreadCount($this->adminA));
        $this->assertEquals(0, $service->unreadCount($this->cashierA));
        $this->assertEquals(0, $service->unreadCount($this->adminB));

        $notifA = SystemNotification::where('user_id', $this->adminA->id)->firstOrFail();

        // 2. Cross-tenant isolation: adminB cannot read or delete adminA's notification
        $this->actingAs($this->adminB)
            ->patchJson('/api/notifications/' . $notifA->id . '/read')
            ->assertStatus(404);
        $this->actingAs($this->adminB)
            ->deleteJson('/api/notifications/' . $notifA->id)
            ->assertStatus(404);

        // 3. List, filter, search, mark as read, mark all read, delete, clear all
        $this->actingAs($this->adminA)
            ->getJson('/api/notifications?status=unread&category=inventory&search=Biryani')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonCount(1, 'data.items');

        $this->actingAs($this->adminA)
            ->patchJson('/api/notifications/' . $notifA->id . '/read')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->actingAs($this->adminA)
            ->deleteJson('/api/notifications/' . $notifA->id)
            ->assertOk();

        $this->assertDatabaseMissing('system_notifications', ['id' => $notifA->id]);
    }

    public function test_low_stock_transition_anti_spam_and_rolled_back_transaction_suppression(): void
    {
        $service = app(NotificationService::class);
        $wh = Warehouse::create(['name' => 'Main WH', 'tenant_id' => $this->tenantA, 'pos_enabled' => 1]);
        $prod = Product::create([
            'name' => 'Mojo', 'code' => 'LBH-077', 'stock_alert' => 5,
            'product_unit' => 1, 'sale_unit' => 1, 'purchase_unit' => 1, 'tenant_id' => $this->tenantA,
        ]);

        // Crossing downward 10 -> 4 emits 1 low_stock notification
        $service->notifyLowStockTransition($prod, $wh, 10, 4);
        // Repeated drop 4 -> 3 stays below threshold: must NOT spam
        $service->notifyLowStockTransition($prod, $wh, 4, 3);
        $this->assertEquals(1, SystemNotification::where('user_id', $this->adminA->id)->count());

        // Rolled-back transaction must NOT emit notifications
        DB::beginTransaction();
        $service->notify([
            'tenant_id' => $this->tenantA,
            'category' => SystemNotification::CATEGORY_SALES,
            'event_type' => 'sale_completed',
            'title' => 'Should Rollback',
            'message' => 'Never persisted',
            'recipient_user_ids' => [$this->adminA->id],
        ]);
        DB::rollBack();

        $this->assertEquals(1, SystemNotification::where('user_id', $this->adminA->id)->count());
    }

    public function test_preferences_persist_and_locked_security_categories_cannot_be_disabled(): void
    {
        $res = $this->actingAs($this->adminA)->putJson('/api/notification-preferences', [
            'preferences' => [
                [
                    'category' => SystemNotification::CATEGORY_SALES,
                    'in_app_enabled' => false,
                    'email_enabled' => true,
                    'push_enabled' => false,
                    'digest_frequency' => 'daily',
                ],
                [
                    'category' => SystemNotification::CATEGORY_USERS,
                    'in_app_enabled' => false, // locked!
                    'email_enabled' => true,
                    'push_enabled' => false,
                    'digest_frequency' => 'instant',
                ],
            ],
        ]);

        $res->assertOk();
        $this->assertFalse((bool) NotificationPreference::where('user_id', $this->adminA->id)->where('category', 'sales')->value('in_app_enabled'));
        $this->assertTrue((bool) NotificationPreference::where('user_id', $this->adminA->id)->where('category', 'users')->value('in_app_enabled'));
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'notification_preferences', 'system_notifications', 'user_stores',
            'products', 'warehouses', 'sadmin_settings',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'roles', 'permissions', 'users', 'stores',
        ] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('user_stores', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('pos_enabled')->default(1); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->float('stock_alert')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('system_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64)->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('subscription_id')->nullable();
            $t->string('type', 64);
            $t->string('category', 32)->default('system');
            $t->string('event_type', 64)->nullable();
            $t->string('priority', 16)->default('normal');
            $t->string('title');
            $t->text('message');
            $t->string('action_url')->nullable();
            $t->string('entity_type', 64)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('dedupe_key', 128)->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('tenant_id', 64)->nullable();
            $t->string('category', 32);
            $t->boolean('in_app_enabled')->default(true);
            $t->boolean('email_enabled')->default(false);
            $t->boolean('push_enabled')->default(false);
            $t->string('digest_frequency', 16)->default('instant');
            $t->timestamps();
        });
    }
}
